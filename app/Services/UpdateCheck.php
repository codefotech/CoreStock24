<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Daily check for a new CoreStock24 version, in the open like other self-hosted software.
 *
 * Sends only technical facts (payload()) plus, when the admin opts in, the registration contact.
 * An admin can turn it off under Settings -> Updates & registration, or a server owner with
 * CORESTOCK_UPDATE_URL= (empty). Failures are recorded and never break the app.
 */
class UpdateCheck
{
    /** Internal state, kept out of the settings form and the audit log. */
    private const STATE = ['install_id', 'update_latest_version', 'update_release_url', 'update_security', 'update_message', 'update_checked_at', 'update_error'];

    public static function version(): string
    {
        return (string) config('corestock.version');
    }

    public static function enabled(): bool
    {
        return Settings::bool('update_check_enabled') && (string) config('corestock.update_check_url') !== '';
    }

    /** A random id for this installation; it identifies nothing but the installation. */
    public static function installId(): string
    {
        $id = (string) Settings::get('install_id', '');
        if (! Str::isUuid($id)) {
            $id = (string) Str::uuid();
            self::remember(['install_id' => $id]);
        }

        return $id;
    }

    /** Exactly what is sent. The settings page shows this to the admin. */
    public static function payload(): array
    {
        $payload = [
            'product' => 'corestock24',
            'install_id' => self::installId(),
            'version' => self::version(),
            'php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
            'laravel' => app()->version(),
            'database' => self::database(),
            'language' => (string) Settings::get('default_locale', 'en'),
        ];
        if (Settings::bool('registration_enabled') && Settings::get('registration_email')) {
            $payload['registration'] = [
                'company' => (string) Settings::get('registration_company', ''),
                'email' => (string) Settings::get('registration_email', ''),
            ];
        }

        return $payload;
    }

    /** Ask the update server; returns false on any failure, which is recorded for the settings page. */
    public static function run(): bool
    {
        if (! self::enabled()) {
            return false;
        }
        try {
            $response = Http::acceptJson()->timeout(8)->connectTimeout(5)
                ->withUserAgent('CoreStock24/'.self::version())
                ->post((string) config('corestock.update_check_url'), self::payload());
            if (! $response->successful()) {
                throw new \RuntimeException('HTTP '.$response->status());
            }
            $latest = (string) $response->json('latest_version', '');
            self::remember([
                'update_latest_version' => preg_match('/^\d+\.\d+\.\d+$/', $latest) ? $latest : '',
                'update_release_url' => filter_var($response->json('release_url'), FILTER_VALIDATE_URL) ? (string) $response->json('release_url') : '',
                'update_security' => $response->json('security') ? '1' : '0',
                'update_message' => Str::limit(strip_tags((string) $response->json('message', '')), 300, ''),
                'update_checked_at' => now()->toIso8601String(),
                'update_error' => '',
            ]);

            return true;
        } catch (Throwable $e) {
            $error = $e instanceof ConnectionException
                ? 'Cannot connect to '.(parse_url((string) config('corestock.update_check_url'), PHP_URL_HOST) ?: 'the update server')
                : Str::limit($e->getMessage(), 200, '');
            self::remember(['update_checked_at' => now()->toIso8601String(), 'update_error' => $error]);

            return false;
        }
    }

    /** The newer release the last check reported, or null when this installation is up to date. */
    public static function available(): ?array
    {
        $latest = (string) Settings::get('update_latest_version', '');
        if ($latest === '' || ! version_compare($latest, self::version(), '>')) {
            return null;
        }

        return [
            'version' => $latest,
            'url' => (string) Settings::get('update_release_url', '') ?: (string) config('corestock.source_url'),
            'security' => Settings::bool('update_security'),
            'message' => (string) Settings::get('update_message', ''),
        ];
    }

    private static function database(): string
    {
        try {
            $driver = DB::connection()->getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                return str_contains(strtolower((string) DB::selectOne('select version() as v')->v), 'mariadb') ? 'mariadb' : 'mysql';
            }

            return $driver;
        } catch (Throwable) {
            return 'unknown';
        }
    }

    private static function remember(array $values): void
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::STATE, true)) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }
        Cache::forget('corestock.settings');
    }
}
