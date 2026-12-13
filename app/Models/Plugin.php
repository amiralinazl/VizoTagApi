<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plugin extends Model
{
    protected $fillable = [
        'key', 'title', 'subtitle', 'description', 'price',
        'billing_type', 'icon', 'badge', 'features', 'is_active',
    ];

    protected $casts = [
        'price'     => 'integer',
        'features'  => 'array',
        'is_active' => 'boolean',
    ];
}