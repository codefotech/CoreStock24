<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['return_date' => 'date', 'posted_at' => 'datetime'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function recalculateTotals(): void
    {
        $subtotal = $tax = 0.0;
        foreach ($this->lines as $line) {
            $net = (float) $line->qty * (float) $line->unit_cost;
            $subtotal += $net;
            $tax += $net * (float) $line->tax_percent / 100;
        }
        $this->subtotal = round($subtotal, 4);
        $this->tax = round($tax, 4);
        $this->total = round($subtotal + $tax, 4);
    }
}
