<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseLine extends Model
{
    protected $guarded = [];

    protected $casts = ['manufactured_at' => 'date', 'expires_at' => 'date'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function outstandingQty(): float
    {
        return max(0, (float) $this->qty - (float) $this->received_qty);
    }

    /** Received quantity in the stock unit. */
    public function receivedStockQty(): float
    {
        return (float) $this->received_qty * (float) $this->unit_factor;
    }

    /** Landed unit cost per stock unit in base currency (BR-COST-05). */
    public function landedUnitCostBase(): float
    {
        $rate = (float) ($this->purchase->exchange_rate_to_base ?: 1);
        $perPurchaseUnit = (float) $this->unit_cost * (1 - (float) $this->discount_percent / 100) * $rate;

        return $perPurchaseUnit / max((float) $this->unit_factor, 0.0001);
    }
}
