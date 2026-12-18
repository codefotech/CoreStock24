<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLevel extends Model
{
    protected $guarded = [];

    protected $casts = ['last_movement_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function getAvailableAttribute(): float
    {
        return (float) $this->on_hand - (float) $this->reserved;
    }

    /** Store override if set, else the product's reorder level (BR-REP-01). */
    public function effectiveReorderLevel(): float
    {
        return $this->reorder_level_override !== null
            ? (float) $this->reorder_level_override
            : (float) ($this->product->reorder_level ?? 0);
    }

    public function isLow(): bool
    {
        $level = $this->effectiveReorderLevel();

        return $level > 0 && (float) $this->on_hand <= $level;
    }

    public function isOversold(): bool
    {
        return (float) $this->on_hand < 0;
    }
}
