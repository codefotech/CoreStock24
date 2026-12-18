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
