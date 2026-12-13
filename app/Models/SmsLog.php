<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLog extends Model
{
    protected $table = 'sms_logs';

    protected $fillable = [
        'business_id',
        'order_id',
        'recipient_type',
        'event',
        'mobile',
        'template_id',
        'cost',
        'status',
        'provider_message_id',
        'provider_response',
    ];

    protected $casts = [
        'cost' => 'integer',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
