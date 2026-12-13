<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'plans';

    protected $fillable = [
        'slug',
        'name',
        'description',
        'base_price',
        'duration_days',
        'discount_percent',
        'popular',
        'max_products',
        'max_services',
        'max_customers',
        'theme_access',
        'features',
        'is_active',
    ];

    protected $casts = [
        'base_price'       => 'integer',
        'duration_days'    => 'integer',
        'discount_percent' => 'integer',
        'popular'          => 'boolean',
        'max_products'     => 'integer',
        'max_services'     => 'integer',
        'max_customers'    => 'integer',
        'features'         => 'array',
        'is_active'        => 'boolean',
    ];
}