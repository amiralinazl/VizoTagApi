<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessSmsSetting extends Model
{
    protected $table = 'business_sms_settings';

    protected $fillable = [
        'business_id',
        'wallet_balance',
        'owner_phone',
        'notify_owner_on_new_order',
        'notify_customer_on_new_order',
        'notify_customer_on_order_status',
    ];

    protected $casts = [
        'wallet_balance'                  => 'integer',
        'notify_owner_on_new_order'       => 'boolean',
        'notify_customer_on_new_order'    => 'boolean',
        'notify_customer_on_order_status' => 'boolean',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public static function forBusiness(int $businessId, ?string $defaultPhone = null): self
    {
        return static::firstOrCreate(
            ['business_id' => $businessId],
            [
                'wallet_balance'                  => 0,
                'owner_phone'                     => $defaultPhone,
                'notify_owner_on_new_order'       => true,
                'notify_customer_on_new_order'    => true,
                'notify_customer_on_order_status' => true,
            ]
        );
    }
}
