<?php

use App\Models\Store;
use App\Services\Localization;
use App\Services\Money;
use App\Services\Settings;

if (! function_exists('money')) {
    /**
     * Format an amount for display in the user's chosen currency and locale, e.g. "$ 1,250.00".
     * $currency = the currency the amount is stored in (null = base); $convert = convert to the display currency.
     */
    function money(float|int|string|null $amount, bool $withSymbol = true, ?string $currency = null, bool $convert = true): string
    {
        return Money::format($amount, $withSymbol, $currency, $convert);
    }
}

if (! function_exists('qty')) {
    /** Format a quantity: whole numbers without decimals, fractions to at most 4 places. */
    function qty(float|int|string|null $value): string
    {
        $value = (float) $value;
        $fmt = Localization::numberFormat();
        if (abs($value - round($value)) < 0.00005) {
            return number_format($value, 0, $fmt['decimal'], $fmt['thousands']);
        }

        return rtrim(rtrim(number_format($value, 4, $fmt['decimal'], $fmt['thousands']), '0'), $fmt['decimal']);
    }
}

if (! function_exists('fmt_date')) {
    /** A date in the current language's format, e.g. "Dec 17, 2026" / "17/12/2026". */
    function fmt_date(mixed $date): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->translatedFormat(Localization::datePattern()) : '';
    }
}

if (! function_exists('fmt_datetime')) {
    function fmt_datetime(mixed $date): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->translatedFormat(Localization::dateTimePattern()) : '';
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('current_store')) {
    /** The store the signed-in user is currently working in. */
    function current_store(): ?Store
    {
        return auth()->user()?->workingStore();
    }
}

if (! function_exists('accessible_stores')) {
    /** Stores the signed-in user may work in, for filters and pickers. */
    function accessible_stores(): \Illuminate\Support\Collection
    {
        $user = auth()->user();
        if (! $user) {
            return collect();
        }

        return Store::query()->whereIn('id', $user->accessibleStoreIds())->orderByDesc('is_default')->orderBy('name')->get();
    }
}
