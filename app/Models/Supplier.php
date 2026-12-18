<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Outstanding payable: unpaid purchase balances minus unallocated payment credit. */
    public function outstanding(): float
    {
        $balances = (float) $this->purchases()->whereIn('status', ['received', 'partially_received', 'partially_paid'])->sum('balance');
        $credit = (float) $this->payments()->whereNull('voided_at')->sum('unallocated');

        return $balances - $credit;
    }

    public function lifetimeSpend(): float
    {
        return (float) $this->purchases()->whereNotIn('status', ['draft', 'submitted', 'cancelled'])->sum('total')
            - (float) $this->returns()->where('status', 'posted')->sum('total');
    }
}
