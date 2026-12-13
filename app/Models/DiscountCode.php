<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class DiscountCode extends Model
{
    protected $table = 'discount_codes';

    protected $fillable = [
        'code',
        'title',
        'percent',
        'final_amount',
        'discount_amount',
        'max_uses',
        'used_count',
        'expires_at',
        'is_active',
    ];

    protected $casts = [
        'percent'         => 'integer',
        'final_amount'    => 'integer',
        'discount_amount' => 'integer',
        'max_uses'        => 'integer',
        'used_count'      => 'integer',
        'expires_at'      => 'datetime',
        'is_active'       => 'boolean',
    ];

    public function calculateForBaseAmount(int $baseAmount): ?array
    {
        if (!$this->is_active) {
            return null;
        }

        if ($this->expires_at && Carbon::now()->greaterThan($this->expires_at)) {
            return null;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return null;
        }

        if ($this->percent !== null && $this->percent > 0) {
            $percent        = min(100, max(1, (int) $this->percent));
            $discountAmount = (int) round(($baseAmount * $percent) / 100);
            $finalAmount    = max(0, $baseAmount - $discountAmount);
        } elseif ($this->final_amount !== null) {
            $finalAmount    = max(0, min($baseAmount, (int) $this->final_amount));
            $discountAmount = $baseAmount - $finalAmount;
        } elseif ($this->discount_amount !== null) {
            $discountAmount = max(0, min($baseAmount, (int) $this->discount_amount));
            $finalAmount    = $baseAmount - $discountAmount;
        } else {
            return null;
        }

        return [
            'code'            => $this->code,
            'percent'         => $this->percent,
            'final_amount'    => $finalAmount,
            'discount_amount' => $discountAmount,
            'title'           => $this->title ?: 'کد تخفیف فعال‌سازی ویژه',
        ];
    }
}