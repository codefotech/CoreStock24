<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AdjustmentReason extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order');
    }

    public function isUsedOnPostedDocument(): bool
    {
        return StockAdjustment::where('reason_id', $this->id)->where('status', 'posted')->exists();
    }
}
