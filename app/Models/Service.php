<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'price',
        'duration_value',
        'duration_unit',
        'image',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}