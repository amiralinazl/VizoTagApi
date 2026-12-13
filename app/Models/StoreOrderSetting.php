<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreOrderSetting extends Model
{
    protected $fillable = [
        'business_id', 'enable_card_to_card', 'card_instructions',
        'enable_custom_gateway', 'custom_gateway_provider', 'custom_gateway_merchant',
        'enable_vizotag_gateway', 'settlement_sheba',
    ];

    protected $casts = [
        'enable_card_to_card'    => 'boolean',
        'enable_custom_gateway'  => 'boolean',
        'enable_vizotag_gateway' => 'boolean',
    ];
}