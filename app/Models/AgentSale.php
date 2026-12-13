<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentSale extends Model
{
    use HasFactory;

    protected $fillable = [
        'agent_id',
        'business_id',
        'manual_business_name', // اضافه شد
        'item_name',
        'tag_codes',            // اضافه شد
        'total_amount',
        'agent_profit',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}