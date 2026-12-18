<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value application settings (M17). Defaults come from config/corestock.php.
 */
class Settings
{
    private const CACHE_KEY = 'corestock.settings';

    public static function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());

        return array_merge(config('corestock.settings'), $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function bool(string $key): bool
    {
        return in_array(self::get($key), [1, '1', true, 'true', 'on'], true);
    }

    /** Save a value and audit the change (FR-SET-01). */
    public static function set(string $key, mixed $value): void
    {
        $old = self::get($key);
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
        if ((string) $old !== (string) $value) {
            Audit::log('settings', null, $key, ['value' => $old], ['value' => $value]);
        }
    }

    public static function expiringSoonDays(): int
    {
        return (int) self::get('expiring_soon_days', 30);
    }

    public static function allowOverselling(): bool
    {
        return self::bool('allow_overselling');
    }

    public static function pricingMethod(): string
    {
        return self::get('pricing_method', 'product');
    }

    /** Location coordinates that are switched on, as [field => label] (FR-LOC-01). */
    public static function locationFields(): array
    {
        $fields = [];
        foreach (['aisle', 'rack', 'shelf', 'bin'] as $field) {
            if (self::bool("location_{$field}_enabled")) {
                $fields[$field] = self::get("location_{$field}_label", ucfirst($field));
            }
        }

        return $fields;
    }
}
