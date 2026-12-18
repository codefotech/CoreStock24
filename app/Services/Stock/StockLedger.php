<?php

namespace App\Services\Stock;

use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * The only class allowed to write stock_movements (Section 6 business rules).
 *
 * post() writes one movement and updates the stock level (and batch) inside a transaction
 * with a row lock, so concurrent documents never lose an update (BR-STK-09, FR-LED-03).
 *
 * Expected attributes:
 *  product (Product)      variant_id (?int)       store_id (int)
 *  type (string)          qty (float, signed)     unit_cost (?float; required for incoming stock)
 *  batch (?array)         batch_id (?int)         allow_negative (bool, default false)
 *  reference_type, reference_id, reference_number, reason, occurred_at, user_id
 *
 * For batch-tracked products an outgoing movement without a batch is split FEFO over
 * the live batches (earliest expiry first). Returns the movements created.
 *
 * @return StockMovement[]
 */
class StockLedger
{
    public function post(array $attrs): array
    {
        /** @var Product $product */
        $product = $attrs['product'];
        $qty = round((float) $attrs['qty'], 4);

        if (! $product->holdsStock() || $qty == 0.0) {
            return []; // BR-STK-06, BR-STK-07
        }

        return DB::transaction(function () use ($product, $qty, $attrs) {
            $tracksBatches = $product->tracksBatches();

            if ($tracksBatches && $qty < 0 && empty($attrs['batch_id']) && empty($attrs['batch']['number'])) {
                return $this->postFefo($product, $qty, $attrs);
            }

            return [$this->postOne($product, $qty, $attrs)];
        });
    }

    /** Current stock level row (never creates one). */
    public function level(int $productId, ?int $variantId, int $storeId): ?StockLevel
    {
        return StockLevel::query()
            ->where('product_id', $productId)->where('variant_id', $variantId)->where('store_id', $storeId)
            ->first();
    }

    public function onHand(int $productId, ?int $variantId, int $storeId): float
    {
        return (float) ($this->level($productId, $variantId, $storeId)?->on_hand ?? 0);
    }

    public function available(int $productId, ?int $variantId, int $storeId): float
    {
        $level = $this->level($productId, $variantId, $storeId);

        return $level ? $level->available : 0.0;
    }

    public function averageCost(int $productId, ?int $variantId, int $storeId): float
    {
        return (float) ($this->level($productId, $variantId, $storeId)?->avg_cost ?? 0);
    }

    // ---------------------------------------------------------------------------------

    private function postOne(Product $product, float $qty, array $attrs): StockMovement
    {
        $variantId = $attrs['variant_id'] ?? null;
        $storeId = (int) $attrs['store_id'];
        $allowNegative = (bool) ($attrs['allow_negative'] ?? false);

        // Lock the level row (FR-LVL-01: created on first movement).
        $level = StockLevel::query()
            ->where('product_id', $product->id)->where('variant_id', $variantId)->where('store_id', $storeId)
            ->lockForUpdate()->first();
        if (! $level) {
            $level = StockLevel::create(['product_id' => $product->id, 'variant_id' => $variantId, 'store_id' => $storeId]);
            $level = StockLevel::query()->whereKey($level->id)->lockForUpdate()->first();
        }

        $onHand = (float) $level->on_hand;
        $newBalance = round($onHand + $qty, 4);

        if ($qty < 0 && $newBalance < 0) {
            if ($product->tracksBatches() || ! $allowNegative) {   // BR-STK-04, BR-STK-05
                throw new StockException(__(':product: only :qty :unit on hand at this store, cannot take out :wanted.', [
                    'product' => $this->label($product, $variantId), 'qty' => $this->fmt($onHand), 'unit' => $product->unit?->code, 'wanted' => $this->fmt(abs($qty)),
                ]));
            }
        }

        // Costing (BR-COST-01..03)
        $avgCost = (float) $level->avg_cost;
        $unitCost = isset($attrs['unit_cost']) && $attrs['unit_cost'] !== null && $attrs['unit_cost'] !== '' ? (float) $attrs['unit_cost'] : null;
        if ($qty > 0 && $unitCost !== null) {
            $avgCost = $onHand <= 0 ? $unitCost : round(($onHand * $avgCost + $qty * $unitCost) / ($onHand + $qty), 4);
        } elseif ($unitCost === null) {
            $unitCost = $avgCost;
        }

        // Batch handling (M8)
        $batch = $this->resolveBatch($product, $variantId, $storeId, $qty, $unitCost, $attrs);

        $movement = StockMovement::create([
            'occurred_at' => $attrs['occurred_at'] ?? now(),
            'product_id' => $product->id,
            'variant_id' => $variantId,
            'store_id' => $storeId,
            'batch_id' => $batch?->id,
            'type' => $attrs['type'],
            'qty' => $qty,
            'balance_after' => $newBalance,
            'unit_cost' => round($unitCost, 4),
            'reference_type' => $attrs['reference_type'] ?? null,
            'reference_id' => $attrs['reference_id'] ?? null,
            'reference_number' => $attrs['reference_number'] ?? null,
            'reason' => $attrs['reason'] ?? null,
            'user_id' => $attrs['user_id'] ?? auth()->id(),
        ]);

        $level->on_hand = $newBalance;
        $level->avg_cost = $avgCost;
        $level->last_movement_at = $movement->occurred_at;
        $level->save();

        return $movement;
    }

    /** Pick batches earliest-expiry-first for an outgoing movement (BR-EXP-01). */
    private function postFefo(Product $product, float $qty, array $attrs): array
    {
        $allowExpired = (bool) ($attrs['allow_expired'] ?? false);
        $remaining = abs($qty);
        $batches = Batch::query()
            ->where('product_id', $product->id)
            ->where('variant_id', $attrs['variant_id'] ?? null)
            ->where('store_id', $attrs['store_id'])
            ->whereNull('archived_at')
            ->where('on_hand', '>', 0)
            ->orderByRaw('expires_at IS NULL, expires_at ASC')
            ->orderBy('received_at')
            ->lockForUpdate()
            ->get();

        $movements = [];
        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            if ($batch->isExpired() && ! $allowExpired) {
                continue;
            }
            $take = min($remaining, (float) $batch->on_hand);
            $movements[] = $this->postOne($product, -$take, array_merge($attrs, ['batch_id' => $batch->id]));
            $remaining = round($remaining - $take, 4);
        }

        if ($remaining > 0) {
            throw new StockException(__(':product: not enough batch stock (short by :qty). Expired batches are not used.', [
                'product' => $this->label($product, $attrs['variant_id'] ?? null), 'qty' => $this->fmt($remaining),
            ]));
        }

        return $movements;
    }

    private function resolveBatch(Product $product, ?int $variantId, int $storeId, float $qty, ?float $unitCost, array $attrs): ?Batch
    {
        if (! $product->tracksBatches()) {
            return null;
        }

        $batch = null;
        if (! empty($attrs['batch_id'])) {
            $batch = Batch::query()->whereKey($attrs['batch_id'])->lockForUpdate()->first();
        } elseif (! empty($attrs['batch']['number'])) {
            $number = trim($attrs['batch']['number']);
            $batch = Batch::query()
                ->where('product_id', $product->id)->where('variant_id', $variantId)
                ->where('store_id', $storeId)->where('batch_number', $number)
                ->lockForUpdate()->first();
            if (! $batch && $qty > 0) {
                $batch = Batch::create([
                    'product_id' => $product->id,
                    'variant_id' => $variantId,
                    'store_id' => $storeId,
                    'batch_number' => $number,
                    'manufactured_at' => $attrs['batch']['manufactured_at'] ?? null,
                    'expires_at' => $attrs['batch']['expires_at'] ?? $product->default_expiry_date,  // FR-BAT-02
                    'purchase_price' => $attrs['batch']['purchase_price'] ?? $unitCost,
                    'selling_price' => $attrs['batch']['selling_price'] ?? null,
                    'mrp' => $attrs['batch']['mrp'] ?? null,
                    'received_at' => now(),
                ]);
            }
        }

        if (! $batch) {
            throw new StockException(__(':product is batch-tracked: a batch number is required.', ['product' => $this->label($product, $variantId)]));
        }

        $newBatchQty = round((float) $batch->on_hand + $qty, 4);
        if ($newBatchQty < 0) {
            throw new StockException(__('Batch :batch of :product has only :qty on hand.', ['batch' => $batch->batch_number, 'product' => $this->label($product, $variantId), 'qty' => $this->fmt($batch->on_hand)]));
        }
        if ($qty > 0 && $batch->archived_at) {
            $batch->archived_at = null;
        }
        $batch->on_hand = $newBatchQty;
        if ($qty > 0 && isset($attrs['batch']['expires_at']) && $attrs['batch']['expires_at']) {
            $batch->expires_at = $attrs['batch']['expires_at'];
        }
        $batch->save();

        return $batch;
    }

    private function label(Product $product, ?int $variantId): string
    {
        return $product->name.($variantId ? ' '.__('(variant #:id)', ['id' => $variantId]) : '');
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
    }
}
