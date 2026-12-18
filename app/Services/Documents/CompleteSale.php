<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit;
use App\Services\DocumentNumber;
use App\Services\PriceResolver;
use App\Services\Settings;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * M15 - Completes a sale: one Sale movement per stock-tracked line, kits exploded to components
 * (FR-SAL-01, FR-SAL-02, FR-SAL-04, FR-SAL-07). Used by the web screen and the REST API alike.
 *
 * $lines: [['product_id', 'variant_id'?, 'qty', 'unit_price'?, 'discount_percent'?, 'tax_percent'?, 'batch_id'?], ...]
 */
class CompleteSale
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(Store $store, User $user, array $lines, array $meta = []): Sale
    {
        if (! $store->is_active) {
            throw new StockException(__('The store is inactive and accepts no new transactions.'));
        }
        if (empty($lines)) {
            throw new StockException(__('A sale needs at least one line.'));
        }

        $allowNegative = Settings::allowOverselling() && $user->hasPermission('inventory.sell_below_stock');
        $allowExpired = ! Settings::bool('block_expired_batches') || $user->hasPermission('inventory.sell_expired');

        return DB::transaction(function () use ($store, $user, $lines, $meta, $allowNegative, $allowExpired) {
            $sale = Sale::create([
                'number' => DocumentNumber::next('sale', $store, isset($meta['sold_at']) ? \Carbon\Carbon::parse($meta['sold_at']) : now()),
                'store_id' => $store->id,
                'sold_at' => $meta['sold_at'] ?? now(),
                'customer_name' => $meta['customer_name'] ?? null,
                'channel' => $meta['channel'] ?? 'counter',
                'external_ref' => $meta['external_ref'] ?? null,
                'notes' => $meta['notes'] ?? null,
                'user_id' => $user->id,
            ]);

            $subtotal = $discount = $tax = $costTotal = 0.0;

            foreach ($lines as $input) {
                $product = Product::with('unit')->findOrFail($input['product_id']);
                $variant = ! empty($input['variant_id']) ? ProductVariant::findOrFail($input['variant_id']) : null;
                if (! $product->is_active || ! $product->available_for_sale) {
                    throw new StockException(__(':product is not available for sale.', ['product' => $product->name]));
                }
                $qty = round((float) $input['qty'], 4);
                if ($qty <= 0) {
                    throw new StockException(__(':product: quantity must be positive.', ['product' => $product->name]));
                }
                $batch = ! empty($input['batch_id']) ? Batch::find($input['batch_id']) : null;
                if ($batch && $batch->isExpired() && ! $allowExpired) {
                    throw new StockException(__('Batch :batch of :product has expired.', ['batch' => $batch->batch_number, 'product' => $product->name])); // FR-BAT-05
                }

                $unitPrice = isset($input['unit_price']) && $input['unit_price'] !== '' && $input['unit_price'] !== null
                    ? (float) $input['unit_price']
                    : PriceResolver::sellingPrice($product, $variant, $store, $batch);
                $discountPct = (float) ($input['discount_percent'] ?? 0);
                $taxPct = isset($input['tax_percent']) && $input['tax_percent'] !== '' ? (float) $input['tax_percent'] : $product->taxRatePercent();

                $gross = $qty * $unitPrice;
                $lineDiscount = $gross * $discountPct / 100;
                $net = $gross - $lineDiscount;
                $lineTax = $net * $taxPct / 100;

                // Cost of goods and stock movements.
                $unitCost = 0.0;
                if ($product->type === 'kit') {
                    foreach ($product->kitComponents()->with('component')->get() as $component) {
                        $compQty = $qty * (float) $component->qty;
                        $compCost = $this->ledger->averageCost($component->component_product_id, $component->component_variant_id, $store->id);
                        $unitCost += (float) $component->qty * $compCost;
                        $this->ledger->post([
                            'product' => $component->component,
                            'variant_id' => $component->component_variant_id,
                            'store_id' => $store->id,
                            'type' => 'sale',
                            'qty' => -$compQty,
                            'allow_negative' => $allowNegative,
                            'allow_expired' => $allowExpired,
                            'reference_type' => 'sale',
                            'reference_id' => $sale->id,
                            'reference_number' => $sale->number,
                            'reason' => 'Kit: '.$product->name,
                            'occurred_at' => $sale->sold_at,
                            'user_id' => $user->id,
                        ]);
                    }
                } elseif ($product->holdsStock()) {
                    $unitCost = ($batch && Settings::pricingMethod() === 'batch' && $batch->purchase_price)
                        ? (float) $batch->purchase_price
                        : $this->ledger->averageCost($product->id, $variant?->id, $store->id);
                    $movements = $this->ledger->post([
                        'product' => $product,
                        'variant_id' => $variant?->id,
                        'store_id' => $store->id,
                        'type' => 'sale',
                        'qty' => -$qty,
                        'batch_id' => $batch?->id,
                        'allow_negative' => $allowNegative,
                        'allow_expired' => $allowExpired,
                        'reference_type' => 'sale',
                        'reference_id' => $sale->id,
                        'reference_number' => $sale->number,
                        'occurred_at' => $sale->sold_at,
                        'user_id' => $user->id,
                    ]);
                    // Remember which batch FEFO picked so a refund can restock the same batch.
                    if (! $batch && count($movements) === 1 && $movements[0]->batch_id) {
                        $batch = Batch::find($movements[0]->batch_id);
                    }
                }

                $sale->lines()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'batch_id' => $batch?->id,
                    'qty' => $qty,
                    'unit_price' => round($unitPrice, 4),
                    'discount_percent' => $discountPct,
                    'tax_percent' => $taxPct,
                    'line_total' => round($net + $lineTax, 4),
                    'unit_cost' => round($unitCost, 4),
                ]);

                $subtotal += $gross;
                $discount += $lineDiscount;
                $tax += $lineTax;
                $costTotal += $qty * $unitCost;
            }

            $sale->update([
                'subtotal' => round($subtotal, 4),
                'discount' => round($discount, 4),
                'tax' => round($tax, 4),
                'total' => round($subtotal - $discount + $tax, 4),
                'cost_total' => round($costTotal, 4),
            ]);
            Audit::log('completed', $sale);

            return $sale;
        });
    }
}
