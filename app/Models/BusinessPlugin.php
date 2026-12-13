<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessPlugin extends Model
{
    protected $fillable = [
        'business_id', 'plugin_key', 'is_purchased', 'paid_amount', 'authority', 'purchased_at',
    ];

    protected $casts = [
        'is_purchased' => 'boolean',
        'paid_amount'  => 'integer',
        'purchased_at' => 'datetime',
    ];
}