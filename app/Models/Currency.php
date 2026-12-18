<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One ISO currency. exchange_rate = units of this currency per 1 unit of the base currency. */
class Currency extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $casts = [
        'exchange_rate' => 'decimal:8',
        'is_base' => 'boolean',
        'is_active' => 'boolean',
        'rate_updated_at' => 'datetime',
        'decimals' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Is this currency used on any purchase document? Then it cannot be deleted. */
    public function isInUse(): bool
    {
        return $this->is_base || Purchase::where('currency_code', $this->code)->exists();
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }
}
