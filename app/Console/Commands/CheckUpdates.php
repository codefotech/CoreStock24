<?php

namespace App\Console\Commands;

use App\Services\Settings;
use App\Services\UpdateCheck;
use Illuminate\Console\Command;

/** Daily update check (see App\Services\UpdateCheck). Scheduled in routes/console.php. */
class CheckUpdates extends Command
{
    protected $signature = 'corestock:check-updates {--dry-run : Show what would be sent without sending it}';

    protected $description = 'Ask CodeFoTech whether a newer CoreStock24 version is available';

    public function handle(): int
    {
        if ($this->option('dry-run')) {
            $this->line('POST '.(config('corestock.update_check_url') ?: '(no update URL configured)'));
            $this->line(json_encode(UpdateCheck::payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $this->line(UpdateCheck::enabled() ? 'The check is on.' : 'The check is off, so nothing is sent.');

            return self::SUCCESS;
        }
        if (! UpdateCheck::enabled()) {
            $this->info('The update check is turned off. Nothing was sent.');

            return self::SUCCESS;
        }
        if (! UpdateCheck::run()) {
            $this->warn('Update check failed: '.Settings::get('update_error'));

            return self::SUCCESS; // a missing network is not an error worth alerting on
        }
        $update = UpdateCheck::available();
        $this->info($update ? "CoreStock24 {$update['version']} is available: {$update['url']}" : 'CoreStock24 '.UpdateCheck::version().' is up to date.');

        return self::SUCCESS;
    }
}
