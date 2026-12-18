<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Audit;
use App\Services\DocumentNumber;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * M12 - Receives goods against a purchase, fully or partially (GRN) (FR-PUR-01..04).
 *
 * $quantities is keyed by purchase line id: qty received now, in the purchase unit.
 */
class ReceivePurchase
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(Purchase $purchase, User $user, array $quantities, bool $applyMarkup, ?string $receivedDate = null, ?string $notes = null): void
    {
        if (! $purchase->canReceive()) {
            throw new StockException(__('This purchase cannot be received in its current status.'));
        }
        if (! $purchase->store->is_active) {
            throw new StockException(__('The receiving store is inactive.'));
        }
        $purchase->load('lines.product.unit', 'supplier');
        $anything = false;
        foreach ($purchase->lines as $line) {
            if ((float) ($quantities[$line->id] ?? 0) > 0) {
                $anything = true;
            }
        }
        if (! $anything) {
            throw new StockException(__('Enter a received quantity on at least one line.'));
        }

        DB::transaction(function () use ($purchase, $user, $quantities, $applyMarkup, $receivedDate, $notes) {
            $receipt = $purchase->receipts()->create([
                'number' => DocumentNumber::next('grn', $purchase->store),
                'received_date' => $receivedDate ?: today(),
                'notes' => $notes,
                'received_by' => $user->id,
            ]);

            foreach ($purchase->lines as $line) {
                $qty = round((float) ($quantities[$line->id] ?? 0), 4);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > $line->outstandingQty() + 0.0001) {
                    throw new StockException(__(':product: only :qty still outstanding on this purchase.', ['product' => $line->product->name, 'qty' => $line->outstandingQty() + 0]));
                }

                $stockQty = round($qty * (float) $line->unit_factor, 4);
                $unitCostBase = round($line->landedUnitCostBase(), 4);

                $this->ledger->post([
                    'product' => $line->product,
                    'variant_id' => $line->variant_id,
                    'store_id' => $purchase->store_id,
                    'type' => 'purchase',
                    'qty' => $stockQty,
                    'unit_cost' => $unitCostBase,
                    'batch' => [
                        'number' => $line->batch_number,
                        'manufactured_at' => $line->manufactured_at,
                        'expires_at' => $line->expires_at,
                        'purchase_price' => $unitCostBase,
                        'selling_price' => $line->batch_selling_price,
                        'mrp' => $line->batch_mrp,
                    ],
                    'reference_type' => 'purchase',
                    'reference_id' => $purchase->id,
                    'reference_number' => $purchase->number,
                    'user_id' => $user->id,
                ]);

                $receipt->lines()->create(['purchase_line_id' => $line->id, 'qty' => $qty, 'unit_cost_base' => $unitCostBase]);
                $line->received_qty = round((float) $line->received_qty + $qty, 4);
                $line->save();

                // Product-level cost memory and optional markup repricing (FR-PRD-06, BR-COST-07).
                $product = $line->product;
                $product->last_purchase_cost = $unitCostBase;
                if ($line->variant_id === null) {
                    $product->cost_price = $unitCostBase;
                    if ($applyMarkup && $product->markup_percent !== null) {
                        $product->selling_price = round($unitCostBase * (1 + (float) $product->markup_percent / 100), 4);
                    }
                }
                $product->save();
            }

            $purchase->refresh();
            $fullyReceived = $purchase->lines->every(fn ($l) => $l->outstandingQty() <= 0.0001);
            $purchase->status = $fullyReceived ? 'received' : 'partially_received';
            if (! $purchase->received_at) {
                $purchase->received_by = $user->id;
                $purchase->received_at = now();
            }
            if ($fullyReceived) {
                $purchase->refreshBalance();
            }
            $purchase->save();
            Audit::log('received', $purchase, $purchase->number, null, ['grn' => $receipt->number]);
        });
    }
}
