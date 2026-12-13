<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $table = 'sales';

    protected $fillable = [
        'order_number',
        'customer_name',
        'customer_phone',
        'business_id',
        'item_type',
        'item_title',
        'quantity',
        'unit_price',
        'unit_cost',
        'discount_amount',
        'payment_method',
        'sold_at',
    ];

    protected $casts = [
        'quantity'        => 'integer',
        'unit_price'      => 'float',
        'unit_cost'       => 'float',
        'discount_amount' => 'float',
        'total_amount'    => 'float',
        'sold_at'         => 'date:Y-m-d',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}