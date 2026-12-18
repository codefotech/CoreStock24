<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler (SRS 4.17 "one cron job")
|--------------------------------------------------------------------------
| Add this single cron entry on the server:
|   * * * * * cd /path/to/corestock24 && php artisan schedule:run >> /dev/null 2>&1
| (on Windows run `php artisan schedule:work` in a terminal or as a service)
*/

Schedule::command('corestock:send-alerts')->dailyAt('07:00');   // low-stock digest + expiry alerts
Schedule::command('corestock:check-ledger')->dailyAt('02:30');  // BR-STK-01 nightly recompute
// Update check: a minute that differs per installation, so servers do not all ask at once.
Schedule::command('corestock:check-updates')->dailyAt('04:'.str_pad((string) (crc32((string) config('app.key')) % 60), 2, '0', STR_PAD_LEFT));
