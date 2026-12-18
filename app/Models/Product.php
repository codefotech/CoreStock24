<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    public const TYPES = ['simple' => 'Simple', 'variant' => 'Variant', 'kit' => 'Kit'];

    protected $guarded = [];

    protected $attributes = ['type' => 'simple', 'track_stock' => true, 'is_active' => true, 'available_for_sale' => true];

    protected $casts = [
        'available_for_sale' => 'boolean',
        'is_featured' => 'boolean',
        'is_tax_inclusive' => 'boolean',
        'track_stock' => 'boolean',
        'sold_by_weight' => 'boolean',
        'track_batches' => 'boolean',
        'track_expiry' => 'boolean',
        'is_active' => 'boolean',
        'default_expiry_date' => 'date',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function taxRule(): BelongsTo
    {
        return $this->belongsTo(TaxRule::class);
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function kitComponents(): HasMany
    {
        return $this->hasMany(KitComponent::class, 'kit_product_id');
    }

    public function storePrices(): HasMany
    {
        return $this->hasMany(StorePrice::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(ProductLocation::class);
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Products that physically hold stock (kits and non-tracked items do not). */
    public function holdsStock(): bool
    {
        return $this->track_stock && $this->type !== 'kit';
    }

    public function tracksBatches(): bool
    {
        return $this->track_batches || $this->track_expiry;
    }

    /** Factor from the product's purchase unit to its stock unit (FR-UOM-02 / FR-UOM-04). */
    public function purchaseUnitFactor(): float
    {
        if ($this->purchase_unit_factor) {
            return (float) $this->purchase_unit_factor;
        }
        if ($this->purchase_unit_id && $this->purchaseUnit && $this->unit) {
            return $this->purchaseUnit->factorTo($this->unit);
        }

        return 1.0;
    }

    /** Effective tax rate: product rule, else category rule, else 0. */
    public function taxRatePercent(): float
    {
        $rule = $this->taxRule ?? $this->category?->taxRule;

        return $rule ? (float) $rule->rate_percent : 0.0;
    }

    public function hasHistory(): bool
    {
        return $this->movements()->exists();
    }

    public function marginPercent(): ?float
    {
        $s = (float) $this->selling_price;
        $c = (float) $this->cost_price;

        return $s > 0 ? round(($s - $c) / $s * 100, 2) : null;
    }

    public function markupPercent(): ?float
    {
        $s = (float) $this->selling_price;
        $c = (float) $this->cost_price;

        return $c > 0 ? round(($s - $c) / $c * 100, 2) : null;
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
