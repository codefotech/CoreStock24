<?php

/**
 * Opens every GET screen of CoreStock24, by default as the first Owner / Admin user, and reports errors.
 * Screens come from the route list, so new modules are covered automatically. Only GET requests are
 * sent, and the database transaction is rolled back at the end.
 *
 *   php scripts/check-pages.php [--locale=fr,ar | --locale=all] [--only=text] [--user=email] [-v]
 *
 * With --user the pages are opened as that user, and a 403 is listed as "deny" instead of a failure.
 */

use App\Http\Controllers\Reports\ReportController;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
require "$root/vendor/autoload.php";
$app = require "$root/bootstrap/app.php";
$app->make(ConsoleKernel::class)->bootstrap();

$options = getopt('v', ['locale:', 'only:', 'user:']);
$known = array_keys(config('corestock.locales'));
$wanted = $options['locale'] ?? 'en';
$locales = $wanted === 'all' ? $known : explode(',', $wanted);
if ($unknown = array_diff($locales, $known)) {
    fwrite(STDERR, 'Unknown locale: '.implode(', ', $unknown)."\n");
    exit(2);
}

$users = User::with('role')->where('is_active', true)->get();
$user = isset($options['user'])
    ? $users->firstWhere('email', $options['user'])
    : $users->first(fn (User $u) => in_array('*', $u->role?->permissions ?? [], true));
if (! $user) {
    fwrite(STDERR, isset($options['user']) ? "No active user with that email.\n" : "No active Owner / Admin user found. Seed the database first.\n");
    exit(2);
}

/** Values to try for a route parameter: first and last record, or every report. Null = cannot guess. */
$valuesFor = function ($route, string $name): ?array {
    if ($name === 'report') {
        return array_keys(ReportController::REPORTS);
    }
    foreach ($route->signatureParameters() as $parameter) {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
        if (in_array($parameter->getName(), [$name, Str::camel($name)], true) && is_subclass_of($class, Model::class)) {
            $key = (new $class)->getRouteKeyName();

            return array_values(array_unique(array_filter([$class::query()->min($key), $class::query()->max($key)])));
        }
    }

    return null;
};

$urls = $skipped = [];
foreach (Route::getRoutes() as $route) {
    if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true)) {
        continue;
    }
    $candidates = ['/'.ltrim($route->uri(), '/')];
    foreach ($route->parameterNames() as $name) {
        $values = $valuesFor($route, $name);
        if (! $values) {
            $skipped[] = '/'.$route->uri().($values === null ? ' (unknown parameter)' : ' (no record yet)');

            continue 2;
        }
        $next = [];
        foreach ($candidates as $candidate) {
            foreach ($values as $value) {
                $next[] = preg_replace('/\{'.$name.'\??\}/', rawurlencode((string) $value), $candidate);
            }
        }
        $candidates = $next;
    }
    $urls = array_merge($urls, $candidates);
}
if (isset($options['only'])) {
    $matches = fn (string $url) => str_contains($url, $options['only']);
    $urls = array_filter($urls, $matches);
    $skipped = array_filter($skipped, $matches);
}

$kernel = $app->make(HttpKernel::class);
$opened = $failures = $denied = 0;
DB::beginTransaction();
try {
    foreach ($locales as $locale) {
        $user->locale = $locale;   // in memory only
        foreach ($urls as $url) {
            auth()->guard('web')->setUser($user);
            $response = $kernel->handle(Request::create($url, 'GET'));
            $status = $response->getStatusCode();
            $error = $response->exception ?? null;
            // A fixed page that looks up a record from its query string, e.g. /refunds/create?sale_id=1
            $missingRecord = $error instanceof ModelNotFoundException || $error?->getPrevious() instanceof ModelNotFoundException;
            if ($status === 404 && $missingRecord && ! preg_match('#/\d+(/|$)#', $url)) {
                $skipped[] = "$url (needs a query parameter)";

                continue;
            }
            $opened++;
            // A redirect (editing a posted document, a lookup that needs input) is normal; 422 likewise.
            if ($status === 403 && isset($options['user'])) {
                $denied++;
                echo "deny [$locale] $url\n";
            } elseif ($status >= 400 && $status !== 422) {
                $failures++;
                echo "FAIL [$locale] $status $url\n";
                if ($error) {
                    echo '     '.$error->getMessage()."\n     ".$error->getFile().':'.$error->getLine()."\n";
                }
            } elseif (isset($options['v'])) {
                echo "ok   [$locale] $status $url\n";
            }
        }
    }
} finally {
    DB::rollBack();
}

$skipped = array_unique($skipped);
foreach ($skipped as $url) {
    echo "skip $url\n";
}
echo "$opened pages opened, $failures failed, ".(isset($options['user']) ? "$denied denied, " : '').count($skipped)." skipped\n";
exit($failures || ! $opened ? 1 : 0);
