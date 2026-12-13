<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsPluginSetting extends Model
{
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

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
