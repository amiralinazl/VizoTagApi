<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'business_id',
        'plan_id',
        'amount',
        'discount_amount',
        'vat_amount',
        'authority',
        'tracking_code',
        'status',
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}