<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TagScan extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'tag_code',
        'ip_address',
        'scanned_date',
    ];

    protected $casts = [
        'scanned_date' => 'date',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}