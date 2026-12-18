<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Unit extends Model
{
    protected $guarded = [];

    protected $casts = ['is_base' => 'boolean', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(UnitCategory::class, 'unit_category_id');
    }

    /** Factor to convert 1 of this unit into $target (same measurement category only, FR-UOM-03). */
    public function factorTo(Unit $target): float
    {
        if ($this->unit_category_id !== $target->unit_category_id) {
            throw new \InvalidArgumentException("Cannot convert {$this->code} to {$target->code}: different measurement categories.");
        }

        return (float) $this->factor_to_base / (float) $target->factor_to_base;
    }

    public function isInUse(): bool
    {
        return Product::where('unit_id', $this->id)->orWhere('purchase_unit_id', $this->id)->exists();
    }
}
