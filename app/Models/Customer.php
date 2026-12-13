<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'phone',
        'birth_day',
        'birth_month',
        'birth_year',
        'category',
        'description',
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}