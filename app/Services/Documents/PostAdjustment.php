<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\Audit;
use App\Services\Settings;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/** M5 - Posts a draft stock adjustment to the ledger (FR-ADJ-01..06). */
class PostAdjustment
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(StockAdjustment $adjustment, User $user): void
    {
        if (! $adjustment->isDraft()) {
            throw new StockException(__('This adjustment is already posted.'));
        }
        if (! $adjustment->store->is_active) {
            throw new StockException(__('The store is inactive and accepts no new transactions.'));
        }
        $adjustment->load('lines.product.unit', 'reason');
        if ($adjustment->lines->isEmpty()) {
            throw new StockException(__('Add at least one line before posting.'));
        }

        $isOpening = $adjustment->reason?->code === 'opening_stock';
        $allowNegative = Settings::allowOverselling() && $user->hasPermission('inventory.sell_below_stock');

        DB::transaction(function () use ($adjustment, $user, $isOpening, $allowNegative) {
            foreach ($adjustment->lines as $line) {
                $unitCost = $line->direction === 'in'
                    ? ($line->unit_cost ?? $line->product->cost_price)
                    : null;

                $this->ledger->post([
                    'product' => $line->product,
                    'variant_id' => $line->variant_id,
                    'store_id' => $adjustment->store_id,
                    'type' => $isOpening ? 'opening' : 'adjustment',
                    'qty' => $line->signedQty(),
                    'unit_cost' => $unitCost,
                    'batch' => ['number' => $line->batch_number, 'expires_at' => $line->expires_at],
                    'allow_negative' => $allowNegative,
                    'reference_type' => 'stock_adjustment',
                    'reference_id' => $adjustment->id,
                    'reference_number' => $adjustment->number,
                    'reason' => $adjustment->reason?->name ?? $adjustment->reason_text,
                    'occurred_at' => $adjustment->adjustment_date->isToday() ? now() : $adjustment->adjustment_date->endOfDay(),
                    'user_id' => $user->id,
                ]);
            }

            $adjustment->update(['status' => 'posted', 'posted_by' => $user->id, 'posted_at' => now()]);
            Audit::log('posted', $adjustment);
        });
    }
}
