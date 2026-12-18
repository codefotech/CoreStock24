<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductLocation extends Model
{
    public const TYPES = [
        'main' => 'Main shelf',
        'back' => 'Back stock',
        'refrigerated' => 'Refrigerated',
        'locked' => 'Locked cabinet',
        'other' => 'Other',
    ];

    protected $guarded = [];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** "A3 / R2 / S1 / B4" using only the coordinates that are filled in. */
    public function getLabelAttribute(): string
    {
        $parts = array_filter([$this->aisle, $this->rack, $this->shelf, $this->bin]);

        return implode(' / ', $parts);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** TYPES with translated labels, for select options and filters. */
    public static function typeLabels(): array
    {
        return array_map(fn ($label) => __($label), self::TYPES);
    }
}
