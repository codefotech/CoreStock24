<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Audit;
use App\Services\DocumentNumber;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * M15 - Customer refund against a sale (FR-RFD-01..04).
 *
 * $lines keyed by sale line id: ['qty' => x, 'restock' => bool].
 * Restocked lines create Return movements at the original sale cost (BR-COST-04).
 */
class CompleteRefund
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(Sale $sale, User $user, array $lines, ?int $reasonId = null, ?string $notes = null): Refund
    {
        $sale->load('lines.product', 'store');
        $wanted = array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0);
        if (empty($wanted)) {
            throw new StockException(__('Enter a refund quantity on at least one line.'));
        }

        return DB::transaction(function () use ($sale, $user, $wanted, $reasonId, $notes) {
            $refund = Refund::create([
                'number' => DocumentNumber::next('refund', $sale->store),
                'sale_id' => $sale->id,
                'store_id' => $sale->store_id,
                'refunded_at' => now(),
                'reason_id' => $reasonId,
                'notes' => $notes,
                'user_id' => $user->id,
            ]);

            $total = 0.0;
            foreach ($wanted as $saleLineId => $input) {
                $saleLine = $sale->lines->firstWhere('id', (int) $saleLineId);
                if (! $saleLine) {
                    throw new StockException(__('Refund line does not belong to this sale.'));
                }
                $qty = round((float) $input['qty'], 4);
                if ($qty > $saleLine->refundableQty() + 0.0001) {
                    throw new StockException(__(':product: only :qty can still be refunded.', ['product' => $saleLine->product->name, 'qty' => $saleLine->refundableQty() + 0]));
                }
                $restock = (bool) ($input['restock'] ?? true);

                if ($restock && $saleLine->product->type !== 'kit') {   // FR-RFD-02
                    $batchId = $saleLine->batch_id;
                    if (! $batchId && $saleLine->product->tracksBatches()) {
                        // The sale was split over several batches by FEFO: restock into the batch that moved last.
                        $batchId = StockMovement::query()->where('reference_type', 'sale')->where('reference_id', $sale->id)
                            ->where('product_id', $saleLine->product_id)->where('variant_id', $saleLine->variant_id)
                            ->whereNotNull('batch_id')->orderByDesc('id')->value('batch_id');
                    }
                    $this->ledger->post([
                        'product' => $saleLine->product,
                        'variant_id' => $saleLine->variant_id,
                        'store_id' => $sale->store_id,
                        'type' => 'return',
                        'qty' => $qty,
                        'unit_cost' => $saleLine->unit_cost,
                        'batch_id' => $batchId,
                        'reference_type' => 'refund',
                        'reference_id' => $refund->id,
                        'reference_number' => $refund->number,
                        'user_id' => $user->id,
                    ]);
                }

                $unitNet = (float) $saleLine->unit_price * (1 - (float) $saleLine->discount_percent / 100);
                $lineTotal = round($qty * $unitNet * (1 + (float) $saleLine->tax_percent / 100), 4);
                $refund->lines()->create([
                    'sale_line_id' => $saleLine->id,
                    'product_id' => $saleLine->product_id,
                    'variant_id' => $saleLine->variant_id,
                    'qty' => $qty,
                    'unit_price' => $saleLine->unit_price,
                    'unit_cost' => $saleLine->unit_cost,
                    'line_total' => $lineTotal,
                    'restock' => $restock,
                ]);
                $saleLine->refunded_qty = round((float) $saleLine->refunded_qty + $qty, 4);
                $saleLine->save();
                $total += $lineTotal;
            }

            $refund->update(['total' => round($total, 4)]);
            Audit::log('completed', $refund);

            return $refund;
        });
    }

    /** FR-RFD-04 - Void a refund: reverse its restock movements and refunded quantities. */
    public function void(Refund $refund, User $user): void
    {
        if ($refund->status === 'voided') {
            throw new StockException(__('This refund is already voided.'));
        }
        $refund->load('lines.product', 'lines.saleLine');
        DB::transaction(function () use ($refund, $user) {
            foreach ($refund->lines as $line) {
                if ($line->restock && $line->product->type !== 'kit') {
                    $this->ledger->post([
                        'product' => $line->product,
                        'variant_id' => $line->variant_id,
                        'store_id' => $refund->store_id,
                        'type' => 'sale',
                        'qty' => -(float) $line->qty,
                        'batch_id' => $line->saleLine?->batch_id,
                        'allow_negative' => true,
                        'allow_expired' => true,
                        'reference_type' => 'refund',
                        'reference_id' => $refund->id,
                        'reference_number' => $refund->number,
                        'reason' => 'Refund voided',
                        'user_id' => $user->id,
                    ]);
                }
                if ($line->saleLine) {
                    $line->saleLine->refunded_qty = max(0, round((float) $line->saleLine->refunded_qty - (float) $line->qty, 4));
                    $line->saleLine->save();
                }
            }
            $refund->update(['status' => 'voided', 'voided_at' => now(), 'voided_by' => $user->id]);
            Audit::log('voided', $refund);
        });
    }
}
