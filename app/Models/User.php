<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'password',
        'username',
        'role',
        'is_verified',
        'national_code',
        'city',
        'birth_date',
        'kyc_step',
        'birth_date',
        'city',
        'accepted_rules_at',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_verified'       => 'boolean',
        'kyc_step'          => 'integer',
        'accepted_rules_at' => 'datetime',
    ];

    public function business()
    {
        return $this->hasOne(\App\Models\Business::class);
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_password_change_at' => 'datetime',
        ];
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function agentSales()
    {
        return $this->hasMany(AgentSale::class, 'agent_id');
    }

}