<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessStoreOrderItem extends Model
{
    protected $table = 'business_store_order_items';

    protected $fillable = [
        'business_store_order_id', 'product_id', 'name', 'price', 'quantity',
    ];

    protected $casts = [
        'price'    => 'integer',
        'quantity' => 'integer',
    ];
}