<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    public const TYPES = ['retail' => 'Retail', 'restaurant' => 'Restaurant', 'warehouse' => 'Warehouse'];

    protected $guarded = [];

    protected $casts = [
        'enforce_shifts' => 'boolean',
        'tax_inclusive_pricing' => 'boolean',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'discount_threshold_percent' => 'decimal:2',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }

    /** A store with stock, documents or ledger history can only be deactivated (FR-STR-03). */
    public function hasHistory(): bool
    {
        return StockMovement::where('store_id', $this->id)->exists()
            || StockAdjustment::where('store_id', $this->id)->exists()
            || Purchase::where('store_id', $this->id)->exists()
            || StockTransfer::where('from_store_id', $this->id)->orWhere('to_store_id', $this->id)->exists();
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->store_type] ?? ucfirst($this->store_type));
    }

    /** TYPES with translated labels, for select options and filters. */
    public static function typeLabels(): array
    {
        return array_map(fn ($label) => __($label), self::TYPES);
    }
}
