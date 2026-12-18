<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class UnitCategory extends Model
{
    protected $guarded = [];

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class)->orderByDesc('is_base')->orderBy('name');
    }

    public function baseUnit(): HasOne
    {
        return $this->hasOne(Unit::class)->where('is_base', true);
    }
}
