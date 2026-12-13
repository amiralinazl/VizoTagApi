<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreProduct extends Model
{
    protected $table = 'store_products';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['id', 'title', 'price', 'is_active'];
}