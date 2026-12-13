<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsWalletTransaction extends Model
{
    protected $table = 'sms_wallet_transactions';

    protected $fillable = [
        'business_id',
        'user_id',
        'type',
        'amount',
        'balance_after',
        'status',
        'gateway',
        'authority',
        'ref_id',
        'description',
        'meta',
    ];

    protected $casts = [
        'amount'        => 'integer',
        'balance_after' => 'integer',
        'meta'          => 'array',
    ];
}
