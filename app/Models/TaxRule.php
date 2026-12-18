<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'rate_percent' => 'decimal:3'];
}
