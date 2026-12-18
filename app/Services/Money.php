<?php

namespace App\Services;

use App\Models\Currency;
use Illuminate\Support\Facades\Schema;

/**
 * Currency conversion and locale-aware number formatting.
 *
 * - Every amount stored in the database is in the BASE currency (currencies.is_base).
 * - Users can pick a DISPLAY currency; money() converts base amounts to it for display only.
 * - Formatting uses the current locale's separators from config('corestock.locales') and the
 *   currency's own decimals/symbol. No intl extension is required.
 */
class Money
{
    private static ?array $currencies = null;

    /** All currencies keyed by code (cached per request). */
    public static function all(): array
    {
        if (self::$currencies === null) {
            self::$currencies = [];
            if (Schema::hasTable('currencies')) {
                foreach (Currency::all() as $c) {
                    self::$currencies[$c->code] = $c;
                }
            }
            if (! self::$currencies) {
                // Before the currencies table is seeded fall back to the configured base currency.
                self::$currencies[config('corestock.base_currency')] = new Currency([
                    'code' => config('corestock.base_currency'), 'name' => config('corestock.base_currency'),
                    'symbol' => config('corestock.currency_symbol'), 'decimals' => config('corestock.decimals', 2),
                    'symbol_position' => 'before', 'exchange_rate' => 1, 'is_base' => true, 'is_active' => true,
                ]);
            }
        }

        return self::$currencies;
    }

    public static function forget(): void
    {
        self::$currencies = null;
    }

    public static function get(?string $code): ?Currency
    {
        return $code ? (self::all()[strtoupper($code)] ?? null) : null;
    }

    public static function base(): Currency
    {
        foreach (self::all() as $c) {
            if ($c->is_base) {
                return $c;
            }
        }

        return reset(self::$currencies);
    }

    /** The currency the signed-in user wants to see amounts in. */
    public static function display(): Currency
    {
        $code = auth()->user()?->currency_code ?: session('currency_code');
        $currency = self::get($code);

        return $currency && $currency->is_active ? $currency : self::base();
    }

    /** Convert a base-currency amount into another currency. */
    public static function fromBase(float $amount, string $toCode): float
    {
        $to = self::get($toCode) ?? self::base();

        return $amount * (float) $to->exchange_rate / (float) self::base()->exchange_rate;
    }

    /** Convert an amount in some currency into the base currency. */
    public static function toBase(float $amount, string $fromCode): float
    {
        $from = self::get($fromCode) ?? self::base();

        return $amount / ((float) $from->exchange_rate / (float) self::base()->exchange_rate);
    }

    /** Rate to multiply an amount in $code by to get base units (what purchases store as exchange_rate_to_base). */
    public static function rateToBase(string $code): float
    {
        $from = self::get($code) ?? self::base();

        return (float) self::base()->exchange_rate / (float) $from->exchange_rate;
    }

    /**
     * Format an amount for display.
     *
     * @param  string|null  $currency  The currency the amount is IN (null = base).
     * @param  bool  $convert  Convert from that currency to the user's display currency first.
     */
    public static function format(float|int|string|null $amount, bool $withSymbol = true, ?string $currency = null, bool $convert = true): string
    {
        $amount = (float) $amount;
        $in = self::get($currency) ?? self::base();
        $out = $in;

        if ($convert) {
            $out = self::display();
            if ($out->code !== $in->code) {
                $amount = self::fromBase(self::toBase($amount, $in->code), $out->code);
            }
        }

        $number = self::number($amount, (int) $out->decimals);
        if (! $withSymbol) {
            return $number;
        }

        return $out->symbol_position === 'after' ? $number.' '.$out->symbol : $out->symbol.' '.$number;
    }

    /** Plain number in the current locale's separators. */
    public static function number(float $value, int $decimals = 2): string
    {
        $fmt = Localization::numberFormat();

        return number_format($value, $decimals, $fmt['decimal'], $fmt['thousands']);
    }
}
