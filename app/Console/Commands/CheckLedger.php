<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Console\Command;

/**
 * BR-STK-01: on hand at a store must equal the sum of its movements. Runs nightly and flags any
 * stock level or batch that disagrees with the ledger. With --fix the stored figure is corrected.
 */
class CheckLedger extends Command
{
    protected $signature = 'corestock:check-ledger {--fix : Correct stored on-hand figures from the ledger}';

    protected $description = 'Verify stock levels and batches against the stock ledger';

    public function handle(): int
    {
        $problems = 0;

        StockLevel::with(['product', 'store'])->chunk(500, function ($levels) use (&$problems) {
            foreach ($levels as $level) {
                $ledger = (float) StockMovement::query()
                    ->where('product_id', $level->product_id)
                    ->where('variant_id', $level->variant_id)
                    ->where('store_id', $level->store_id)
                    ->sum('qty');
                if (abs($ledger - (float) $level->on_hand) > 0.0001) {
                    $problems++;
                    $this->warn(sprintf('Level mismatch: %s @ %s stored %s, ledger %s', $level->product->name, $level->store->code, $level->on_hand, $ledger));
                    if ($this->option('fix')) {
                        $level->update(['on_hand' => $ledger]);
                    }
                }
            }
        });

        Batch::chunk(500, function ($batches) use (&$problems) {
            foreach ($batches as $batch) {
                $ledger = (float) StockMovement::where('batch_id', $batch->id)->sum('qty');
                if (abs($ledger - (float) $batch->on_hand) > 0.0001) {
                    $problems++;
                    $this->warn(sprintf('Batch mismatch: %s (#%d) stored %s, ledger %s', $batch->batch_number, $batch->id, $batch->on_hand, $ledger));
                    if ($this->option('fix')) {
                        $batch->update(['on_hand' => $ledger]);
                    }
                }
            }
        });

        $this->info($problems === 0 ? 'Ledger check passed: every stock level and batch agrees with the ledger.' : "Ledger check found {$problems} mismatch(es).");

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
