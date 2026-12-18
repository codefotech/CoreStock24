<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\Batch;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\User;
use App\Services\Audit;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * M7 - Receive: stock arrives at the destination (FR-TRF-03, FR-TRF-04, FR-TRF-06).
 *
 * $received is keyed by line id: ['received_qty' => x, 'returned_qty' => y, 'written_off_qty' => z].
 * received + returned + written_off must equal the dispatched qty.
 */
class ReceiveTransfer
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(StockTransfer $transfer, User $user, array $received): void
    {
        if ($transfer->status !== 'in_transit') {
            throw new StockException(__('Only in-transit transfers can be received.'));
        }
        $transfer->load('lines.product');

        DB::transaction(function () use ($transfer, $user, $received) {
            foreach ($transfer->lines as $line) {
                $input = $received[$line->id] ?? [];
                $recv = round((float) ($input['received_qty'] ?? $line->qty), 4);
                $ret = round((float) ($input['returned_qty'] ?? 0), 4);
                $off = round((float) ($input['written_off_qty'] ?? 0), 4);
                if ($recv < 0 || $ret < 0 || $off < 0 || abs($recv + $ret + $off - (float) $line->qty) > 0.0001) {
                    throw new StockException(__(':product: received + returned + written off must equal :qty.', ['product' => $line->product->name, 'qty' => $line->qty + 0]));
                }

                $batchData = $this->batchDataFor($line, $transfer);

                if ($recv > 0) {
                    $this->ledger->post([
                        'product' => $line->product,
                        'variant_id' => $line->variant_id,
                        'store_id' => $transfer->to_store_id,
                        'type' => 'transfer_in',
                        'qty' => $recv,
                        'unit_cost' => $line->unit_cost,
                        'batch' => $batchData,
                        'reference_type' => 'stock_transfer',
                        'reference_id' => $transfer->id,
                        'reference_number' => $transfer->number,
                        'user_id' => $user->id,
                    ]);
                }
                if ($ret > 0) {   // shortfall sent back to the source
                    $this->ledger->post([
                        'product' => $line->product,
                        'variant_id' => $line->variant_id,
                        'store_id' => $transfer->from_store_id,
                        'type' => 'transfer_in',
                        'qty' => $ret,
                        'unit_cost' => $line->unit_cost,
                        'batch' => $batchData,
                        'reference_type' => 'stock_transfer',
                        'reference_id' => $transfer->id,
                        'reference_number' => $transfer->number,
                        'reason' => 'Returned to source',
                        'user_id' => $user->id,
                    ]);
                }
                // Written off: the stock already left the source at dispatch; the quantity is kept on the line.
                $line->update(['received_qty' => $recv, 'returned_qty' => $ret, 'written_off_qty' => $off]);
            }
            $transfer->update(['status' => 'received', 'received_by' => $user->id, 'received_at' => now()]);
            Audit::log('received', $transfer, $transfer->number, null, null, $transfer->to_store_id);
        });
    }

    /** Batch number, expiry and prices travel with the stock (FR-TRF-06). */
    private function batchDataFor(StockTransferLine $line, StockTransfer $transfer): array
    {
        if (! $line->batch_number) {
            return [];
        }
        $source = Batch::query()->where('product_id', $line->product_id)->where('variant_id', $line->variant_id)
            ->where('store_id', $transfer->from_store_id)->where('batch_number', $line->batch_number)->first();

        return [
            'number' => $line->batch_number,
            'expires_at' => $source?->expires_at,
            'manufactured_at' => $source?->manufactured_at,
            'purchase_price' => $source?->purchase_price,
            'selling_price' => $source?->selling_price,
            'mrp' => $source?->mrp,
        ];
    }
}
