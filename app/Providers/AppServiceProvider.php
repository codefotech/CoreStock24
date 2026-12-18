<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('components.pagination');
        Paginator::defaultSimpleView('components.pagination');

        // Every permission key becomes a Gate ability, e.g. @can('purchases.receive') or ->middleware('can:products.view').
        foreach (Permissions::all() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

        // Blade helpers used across the UI.
        Blade::directive('money', fn ($expr) => "<?php echo money($expr); ?>");
        Blade::directive('qty', fn ($expr) => "<?php echo qty($expr); ?>");
        Blade::directive('date', fn ($expr) => "<?php echo fmt_date($expr); ?>");
        Blade::directive('datetime', fn ($expr) => "<?php echo fmt_datetime($expr); ?>");
    }
}
