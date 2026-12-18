<?php

namespace App\Services\Documents;

use App\Models\Batch;
use App\Models\ProductLocation;
use App\Models\StockLevel;
use App\Models\StockTake;

/** M6 - Fills the count sheet with a frozen snapshot of expected quantities (FR-STK-02, FR-STK-07, FR-STK-08). */
class StockTakeBuilder
{
    public function buildLines(StockTake $take): int
    {
        $levels = StockLevel::query()
            ->with('product')
            ->where('store_id', $take->store_id)
            ->whereHas('product', function ($q) use ($take) {
                $q->where('is_active', true)->where('track_stock', true)->where('type', '!=', 'kit');
                if ($take->scope_type === 'category' && $take->scope_category_id) {
                    $q->where('category_id', $take->scope_category_id);
                }
            })
            ->get();

        $locations = ProductLocation::query()->where('store_id', $take->store_id)->where('type', 'main')->get()->keyBy('product_id');
        $count = 0;

        foreach ($levels as $level) {
            $location = $locations[$level->product_id] ?? null;
            $locationLabel = $location?->label;
            if ($take->scope_type === 'location' && $take->scope_location) {
                if (! $locationLabel || stripos($locationLabel, $take->scope_location) === false) {
                    continue;
                }
            }

            if ($level->product->tracksBatches()) {
                $batches = Batch::query()->where('product_id', $level->product_id)->where('variant_id', $level->variant_id)
                    ->where('store_id', $take->store_id)->whereNull('archived_at')->get();
                foreach ($batches as $batch) {
                    $take->lines()->create([
                        'product_id' => $level->product_id,
                        'variant_id' => $level->variant_id,
                        'batch_id' => $batch->id,
                        'location' => $locationLabel,
                        'expected_qty' => $batch->on_hand,
                        'unit_cost' => $level->avg_cost,
                        'snapshot_at' => now(),
                    ]);
                    $count++;
                }

                continue;
            }

            $take->lines()->create([
                'product_id' => $level->product_id,
                'variant_id' => $level->variant_id,
                'location' => $locationLabel,
                'expected_qty' => $level->on_hand,
                'unit_cost' => $level->avg_cost,
                'snapshot_at' => now(),
            ]);
            $count++;
        }

        return $count;
    }
}
