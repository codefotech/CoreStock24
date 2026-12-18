<?php

namespace App\Models;

use App\Services\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Batch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'manufactured_at' => 'date',
        'expires_at' => 'date',
        'received_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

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

    /** live | expiring_soon | expired | archived */
    public function status(): string
    {
        if ($this->archived_at) {
            return 'archived';
        }
        if ($this->expires_at) {
            if ($this->expires_at->isPast()) {
                return 'expired';
            }
            if ($this->expires_at->lte(now()->addDays(Settings::expiringSoonDays()))) {
                return 'expiring_soon';
            }
        }

        return 'live';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')->whereDate('expires_at', '<', today());
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')
            ->whereDate('expires_at', '>=', today())
            ->whereDate('expires_at', '<=', today()->addDays(Settings::expiringSoonDays()));
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('expires_at')->orWhereDate('expires_at', '>', today()->addDays(Settings::expiringSoonDays()));
        });
    }
}
