<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsGlobalSetting extends Model
{
    protected $table = 'sms_global_settings';

    protected $fillable = [
        'cost_per_sms',
        'min_charge_amount',
        'owner_new_order_template_id',
        'customer_new_order_template_id',
        'customer_status_template_id',
        'is_plugin_enabled',
    ];

    protected $casts = [
        'cost_per_sms'      => 'integer',
        'min_charge_amount' => 'integer',
        'is_plugin_enabled' => 'boolean',
    ];

    public static function current(): self
    {
        return static::firstOrCreate(
            ['id' => 1],
            [
                'cost_per_sms'      => 1500,
                'min_charge_amount' => 50000,
                'is_plugin_enabled' => true,
            ]
        );
    }
}
