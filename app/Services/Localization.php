<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Supported languages: names, text direction, date and number formats (config/corestock.php 'locales').
 * The active locale is chosen per request by App\Http\Middleware\SetLocale.
 */
class Localization
{
    public static function locales(): array
    {
        return config('corestock.locales', []);
    }

    public static function isSupported(?string $code): bool
    {
        return $code !== null && isset(self::locales()[$code]);
    }

    public static function current(): string
    {
        return app()->getLocale();
    }

    public static function meta(?string $code = null): array
    {
        return self::locales()[$code ?? self::current()] ?? self::locales()['en'];
    }

    /** 'ltr' or 'rtl' for the <html dir> attribute. */
    public static function direction(?string $code = null): string
    {
        return self::meta($code)['dir'] ?? 'ltr';
    }

    public static function isRtl(): bool
    {
        return self::direction() === 'rtl';
    }

    public static function datePattern(): string
    {
        return self::meta()['date'] ?? 'd M Y';
    }

    public static function dateTimePattern(): string
    {
        return self::meta()['datetime'] ?? 'd M Y H:i';
    }

    /** ['decimal' => '.', 'thousands' => ','] */
    public static function numberFormat(): array
    {
        return self::meta()['number'] ?? ['decimal' => '.', 'thousands' => ','];
    }

    /** Switch the application and Carbon locale for this request. */
    public static function apply(string $code): void
    {
        if (! self::isSupported($code)) {
            $code = config('app.locale', 'en');
        }
        app()->setLocale($code);
        Carbon::setLocale($code);
    }
}
