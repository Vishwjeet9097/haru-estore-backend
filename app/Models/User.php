<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone',
        'city',
        'state',
        'age_confirmed_18_plus',
        'auth_provider',
        'google_id',
        'email_verified_at',
        'joined_at',
        'staff_role',
        'staff_permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'age_confirmed_18_plus' => 'boolean',
            'joined_at' => 'date:Y-m-d',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function toApiArray(): array
    {
        return [
            'id' => 'usr-' . $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'phone' => $this->phone ?? '',
            'city' => $this->city ?? '',
            'state' => $this->state ?? 'Karnataka',
            'ageConfirmed18Plus' => (bool) $this->age_confirmed_18_plus,
            'emailVerified' => $this->email_verified_at !== null,
            'joinedAt' => $this->joined_at ? $this->joined_at->format('Y-m-d') : $this->created_at?->format('Y-m-d'),
            'authProvider' => $this->auth_provider ?? 'email',
        ];
    }
}
