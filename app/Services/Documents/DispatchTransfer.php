<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Audit;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/** M7 - Dispatch: stock leaves the source store (FR-TRF-01, FR-TRF-02). */
class DispatchTransfer
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(StockTransfer $transfer, User $user): void
    {
        if ($transfer->status !== 'draft') {
            throw new StockException(__('Only draft transfers can be dispatched.'));
        }
        if ($transfer->from_store_id === $transfer->to_store_id) {
            throw new StockException(__('Source and destination stores must differ.'));
        }
        if (! $transfer->fromStore->is_active || ! $transfer->toStore->is_active) {
            throw new StockException(__('Both stores must be active.'));
        }
        $transfer->load('lines.product');
        if ($transfer->lines->isEmpty()) {
            throw new StockException(__('Add at least one line before dispatching.'));
        }

        DB::transaction(function () use ($transfer, $user) {
            foreach ($transfer->lines as $line) {
                $available = $this->ledger->available($line->product_id, $line->variant_id, $transfer->from_store_id);
                if ($line->product->holdsStock() && (float) $line->qty > $available) {
                    throw new StockException(__(':product: only :qty available at :store.', ['product' => $line->product->name, 'qty' => $available + 0, 'store' => $transfer->fromStore->name]));
                }
                $unitCost = $this->ledger->averageCost($line->product_id, $line->variant_id, $transfer->from_store_id);
                $line->update(['unit_cost' => $unitCost]);

                $this->ledger->post([
                    'product' => $line->product,
                    'variant_id' => $line->variant_id,
                    'store_id' => $transfer->from_store_id,
                    'type' => 'transfer_out',
                    'qty' => -(float) $line->qty,
                    'batch' => ['number' => $line->batch_number],
                    'allow_negative' => false,
                    'reference_type' => 'stock_transfer',
                    'reference_id' => $transfer->id,
                    'reference_number' => $transfer->number,
                    'user_id' => $user->id,
                ]);
            }
            $transfer->update(['status' => 'in_transit', 'dispatched_by' => $user->id, 'dispatched_at' => now()]);
            Audit::log('dispatched', $transfer, $transfer->number, null, null, $transfer->from_store_id);
        });
    }
}
