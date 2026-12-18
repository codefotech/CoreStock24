<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\StockLevel;
use App\Models\User;
use App\Notifications\StockAlertDigest;
use App\Services\Settings;
use Illuminate\Console\Command;

/**
 * FR-ALR-06 / FR-BAT-09: daily low-stock digest and expiring / expired batch alerts, emailed to
 * every active user whose role carries an inventory permission. Scheduled in routes/console.php.
 */
class SendStockAlerts extends Command
{
    protected $signature = 'corestock:send-alerts {--dry-run : Print the digest instead of emailing it}';

    protected $description = 'Email the daily low-stock and expiry digest to inventory users';

    public function handle(): int
    {
        $lowStock = StockLevel::query()
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('products.is_active', true)
            ->whereRaw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) > 0')
            ->whereRaw('stock_levels.on_hand <= COALESCE(stock_levels.reorder_level_override, products.reorder_level)')
            ->select('stock_levels.*')
            ->with(['product', 'variant', 'store'])
            ->orderByRaw('(stock_levels.on_hand - COALESCE(stock_levels.reorder_level_override, products.reorder_level)) ASC')
            ->get();

        $expiring = Batch::with(['product', 'store'])->notArchived()->where('on_hand', '>', 0)->expiringSoon()->orderBy('expires_at')->get();
        $expired = Batch::with(['product', 'store'])->notArchived()->where('on_hand', '>', 0)->expired()->orderBy('expires_at')->get();

        $this->info(sprintf('%d low-stock rows, %d expiring within %d days, %d expired.', $lowStock->count(), $expiring->count(), Settings::expiringSoonDays(), $expired->count()));

        if ($lowStock->isEmpty() && $expiring->isEmpty() && $expired->isEmpty()) {
            return self::SUCCESS;
        }

        $recipients = User::query()->where('is_active', true)->with('role')->get()
            ->filter(fn (User $u) => $u->hasPermission('products.adjust_stock') || $u->hasPermission('purchases.create'));

        if ($this->option('dry-run')) {
            foreach ($lowStock as $l) {
                $this->line(sprintf('  LOW  %-40s %-6s on hand %s / reorder at %s', $l->product->name, $l->store->code, $l->on_hand + 0, $l->effectiveReorderLevel()));
            }
            foreach ($expiring as $b) {
                $this->line(sprintf('  EXP  %-40s %-6s batch %s expires %s', $b->product->name, $b->store->code, $b->batch_number, $b->expires_at->toDateString()));
            }
            foreach ($expired as $b) {
                $this->line(sprintf('  DEAD %-40s %-6s batch %s expired %s', $b->product->name, $b->store->code, $b->batch_number, $b->expires_at->toDateString()));
            }
            $this->info('Would email: '.$recipients->pluck('email')->implode(', '));

            return self::SUCCESS;
        }

        foreach ($recipients as $user) {
            $user->notify(new StockAlertDigest($lowStock, $expiring, $expired));
        }
        $this->info('Digest sent to '.$recipients->count().' user(s).');

        return self::SUCCESS;
    }
}
