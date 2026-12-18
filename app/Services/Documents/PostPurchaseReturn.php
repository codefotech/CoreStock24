<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\PurchaseReturn;
use App\Models\User;
use App\Services\Audit;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/** M13 - Posts a purchase return: stock out (lines with Deduct stock) and supplier balance reduced (FR-PRT-02..04). */
class PostPurchaseReturn
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(PurchaseReturn $return, User $user): void
    {
        if (! $return->isDraft()) {
            throw new StockException(__('This return is already posted.'));
        }
        $return->load('lines.product', 'lines.purchaseLine', 'purchase');
        if ($return->lines->isEmpty()) {
            throw new StockException(__('Add at least one line with a return quantity.'));
        }

        DB::transaction(function () use ($return, $user) {
            foreach ($return->lines as $line) {
                $pl = $line->purchaseLine;
                $returnable = $pl->receivedStockQty() - (float) $pl->returned_qty;
                if ((float) $line->qty > $returnable + 0.0001) {
                    throw new StockException(__(':product: only :qty can still be returned.', ['product' => $line->product->name, 'qty' => $returnable + 0]));
                }
                if ($line->deduct_stock) {
                    $this->ledger->post([
                        'product' => $line->product,
                        'variant_id' => $line->variant_id,
                        'store_id' => $return->store_id,
                        'type' => 'purchase_return',
                        'qty' => -(float) $line->qty,
                        'unit_cost' => null,
                        'batch' => ['number' => $line->batch_number],
                        'allow_negative' => false,
                        'reference_type' => 'purchase_return',
                        'reference_id' => $return->id,
                        'reference_number' => $return->number,
                        'user_id' => $user->id,
                    ]);
                }
                $pl->returned_qty = round((float) $pl->returned_qty + (float) $line->qty, 4);
                $pl->save();
            }

            $return->recalculateTotals();
            $return->status = 'posted';
            $return->posted_by = $user->id;
            $return->posted_at = now();
            $return->save();

            $purchase = $return->purchase;
            $purchase->returned = round((float) $purchase->returned + (float) $return->total, 4);
            $purchase->refreshBalance();   // a negative balance is supplier credit (FR-PRT-04)
            $purchase->save();

            Audit::log('posted', $return);
        });
    }
}
