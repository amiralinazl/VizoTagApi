<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycPayment extends Model
{
    protected $table = 'kyc_payments';

    protected $fillable = [
        'user_id',
        'discount_code_id',
        'amount',
        'authority',
        'reference_id',
        'status',
        'paid_at',
    ];

    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class, 'discount_code_id');
    }

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}