<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',          // حتماً باید باشد
        'category',
        'is_featured',
        'description',
        'price',
        'image',
        'is_active',
    ];


    protected $casts =[
        'is_featured'
    ];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}