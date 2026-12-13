<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreOrder extends Model
{
    protected $table = 'store_orders';

    protected $fillable = [
        'order_number',
        'customer_name',
        'national_code',
        'phone',
        'province',
        'postal_code',
        'address',
        'notes',
        'subtotal_amount',
        'shipping_fee',
        'total_amount',
        'status',
        'authority',
        'reference_id',
        'postal_tracking_code',
        'paid_at',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class, 'order_id');
    }
}