<?php

namespace App\Services;

use App\Exceptions\StockException;
use App\Models\NumberSequence;
use App\Models\Store;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Generates document numbers from format strings such as "PUR-{store}-{Ym}-{seq:04}" (M17 Numbering).
 *
 * Tokens: {store} {Y} {y} {m} {d} {Ym} {Ymd} {seq} {seq:04}. The sequence is kept per
 * document type, per store and per period (the date part of the format), and never reused.
 */
class DocumentNumber
{
    public static function next(string $type, ?Store $store = null, ?CarbonInterface $date = null): string
    {
        $date ??= now();
        // Blank SKUs use the SKU format setting; every document type has a numbering_* setting.
        $format = $type === 'sku'
            ? (string) Settings::get('sku_format', 'SKU-{seq:05}')
            : (string) Settings::get("numbering_{$type}", '{seq:04}');
        self::validateFormat($format);

        $periodKey = self::periodKey($format, $date);
        $usesStore = str_contains($format, '{store}');

        return DB::transaction(function () use ($type, $store, $date, $format, $periodKey, $usesStore) {
            $sequence = NumberSequence::query()
                ->where('document_type', $type)
                ->where('store_id', $usesStore ? $store?->id : null)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = NumberSequence::create([
                    'document_type' => $type,
                    'store_id' => $usesStore ? $store?->id : null,
                    'period_key' => $periodKey,
                    'last_seq' => 0,
                ]);
            }
            $sequence->last_seq++;
            $sequence->save();

            return self::render($format, $store, $date, $sequence->last_seq);
        });
    }

    public static function validateFormat(string $format): void
    {
        if (! preg_match('/\{seq(?::\d+)?\}/', $format)) {
            throw new StockException(__('A numbering format must contain {seq}.'));
        }
    }

    public static function render(string $format, ?Store $store, CarbonInterface $date, int $seq): string
    {
        $replacements = [
            '{store}' => $store?->code ?? '',
            '{Ymd}' => $date->format('Ymd'),
            '{Ym}' => $date->format('Ym'),
            '{Y}' => $date->format('Y'),
            '{y}' => $date->format('y'),
            '{m}' => $date->format('m'),
            '{d}' => $date->format('d'),
        ];
        $out = strtr($format, $replacements);

        return preg_replace_callback('/\{seq(?::(\d+))?\}/', function ($m) use ($seq) {
            $width = isset($m[1]) ? (int) $m[1] : 0;

            return str_pad((string) $seq, $width, '0', STR_PAD_LEFT);
        }, $out);
    }

    /** The date tokens in the format decide when the sequence resets. */
    private static function periodKey(string $format, CarbonInterface $date): string
    {
        $key = '';
        foreach (['{Ymd}' => 'Ymd', '{Ym}' => 'Ym', '{Y}' => 'Y', '{y}' => 'Y', '{m}' => 'm', '{d}' => 'd'] as $token => $fmt) {
            if (str_contains($format, $token)) {
                $key .= $date->format($fmt);
            }
        }

        return $key;
    }
}
