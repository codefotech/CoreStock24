<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable row per quantity change. Only App\Services\Stock\StockLedger creates these.
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'opening' => 'Opening',
        'adjustment' => 'Adjustment',
        'purchase' => 'Purchase',
        'purchase_return' => 'Purchase return',
        'sale' => 'Sale',
        'return' => 'Return',
        'transfer_out' => 'Transfer out',
        'transfer_in' => 'Transfer in',
    ];

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime', 'created_at' => 'datetime'];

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

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? ucfirst($this->type));
    }

    /** Route to the document that created this movement, when we know how to show it. */
    public function referenceUrl(): ?string
    {
        return match ($this->reference_type) {
            'stock_adjustment' => route('adjustments.show', $this->reference_id),
            'stock_take' => route('stock-takes.show', $this->reference_id),
            'stock_transfer' => route('transfers.show', $this->reference_id),
            'purchase' => route('purchases.show', $this->reference_id),
            'purchase_return' => route('purchase-returns.show', $this->reference_id),
            'sale' => route('sales.show', $this->reference_id),
            'refund' => route('refunds.show', $this->reference_id),
            default => null,
        };
    }

    // Movements are immutable (FR-LED-01).
    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    /** TYPES with translated labels, for select options and filters. */
    public static function typeLabels(): array
    {
        return array_map(fn ($label) => __($label), self::TYPES);
    }
}
