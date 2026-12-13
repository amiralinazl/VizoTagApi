<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\OrderSmsNotificationService;
use \Illuminate\Support\Facades\Log;

class BusinessStoreOrder extends Model
{
    protected $table = 'business_store_orders';

    protected $fillable = [
        'order_code', 'business_id', 'customer_name', 'customer_phone',
        'address', 'postal_code', 'latitude', 'longitude', 'total_amount',
        'payment_method', 'payment_status', 'order_status',
        'receipt_text', 'receipt_image', 'authority', 'reference_id',
        'vizotag_fee', 'is_settled', 'settled_at', 'expires_at', 'paid_at',
    ];

    protected $casts = [
        'latitude'     => 'float',
        'longitude'    => 'float',
        'total_amount' => 'integer',
        'vizotag_fee'  => 'integer',
        'is_settled'   => 'boolean',
        'settled_at'   => 'datetime',
        'expires_at'   => 'datetime',
        'paid_at'      => 'datetime',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BusinessStoreOrderItem::class, 'business_store_order_id');
    }

    protected static function booted(): void
    {
        static::created(function (BusinessStoreOrder $order) {
            try {
                app(OrderSmsNotificationService::class)->handleNewOrderNotifications($order);
            } catch (\Throwable $e) {
                Log::error('Auto new order SMS error: ' . $e->getMessage());
            }
        });
    }

}