<?php

namespace App\Services\Documents;

use App\Exceptions\StockException;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\User;
use App\Services\Audit;
use App\Services\Stock\StockLedger;
use Illuminate\Support\Facades\DB;

/**
 * M6 - Posts a count: one adjustment movement per non-zero variance (FR-STK-02..04).
 * Posted on-hand = counted + movements since the snapshot.
 */
class PostStockTake
{
    public function __construct(private StockLedger $ledger) {}

    /** @return array{posted:int, skipped:int} */
    public function handle(StockTake $take, User $user): array
    {
        if (! $take->isDraft()) {
            throw new StockException(__('This stock take is not a draft.'));
        }
        $take->load('lines.product', 'lines.batch');
        $treatUncountedAsZero = $take->uncounted_policy === 'zero';
        $posted = $skipped = 0;

        DB::transaction(function () use ($take, $user, $treatUncountedAsZero, &$posted, &$skipped) {
            foreach ($take->lines as $line) {
                if ($line->counted_qty === null) {
                    if (! $treatUncountedAsZero) {
                        $skipped++;

                        continue;
                    }
                    $line->counted_qty = 0;
                    $line->save();
                }

                // Movements that happened after the expected quantity was frozen.
                $since = StockMovement::query()
                    ->where('product_id', $line->product_id)->where('variant_id', $line->variant_id)
                    ->where('store_id', $take->store_id)
                    ->when($line->batch_id, fn ($q) => $q->where('batch_id', $line->batch_id))
                    ->where('created_at', '>', $line->snapshot_at ?? $line->created_at)
                    ->sum('qty');

                $target = (float) $line->counted_qty + (float) $since;
                $current = $line->batch_id
                    ? (float) $line->batch->fresh()->on_hand
                    : $this->ledger->onHand($line->product_id, $line->variant_id, $take->store_id);
                $delta = round($target - $current, 4);
                if ($delta == 0.0) {
                    continue;
                }

                $this->ledger->post([
                    'product' => $line->product,
                    'variant_id' => $line->variant_id,
                    'store_id' => $take->store_id,
                    'type' => 'adjustment',
                    'qty' => $delta,
                    'unit_cost' => $delta > 0 ? $this->ledger->averageCost($line->product_id, $line->variant_id, $take->store_id) : null,
                    'batch_id' => $line->batch_id,
                    'allow_negative' => false,
                    'reference_type' => 'stock_take',
                    'reference_id' => $take->id,
                    'reference_number' => $take->number,
                    'reason' => 'Physical stock count correction',
                    'user_id' => $user->id,
                ]);
                $posted++;
            }

            $take->update(['status' => 'posted', 'posted_by' => $user->id, 'posted_at' => now()]);
            Audit::log('posted', $take, $take->number, null, ['variances_posted' => $posted, 'uncounted_skipped' => $skipped]);
        });

        return ['posted' => $posted, 'skipped' => $skipped];
    }
}
