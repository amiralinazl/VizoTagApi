<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $table = 'expenses';

    protected $fillable = [
        'title',
        'category',
        'amount',
        'description',
        'spent_at',
    ];

    protected $casts = [
        'amount'   => 'float',
        'spent_at' => 'date:Y-m-d',
    ];
}