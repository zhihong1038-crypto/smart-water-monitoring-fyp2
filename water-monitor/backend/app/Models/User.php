<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'phone', 'houseowner_id',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isHouseowner(): bool
    {
        return $this->role === 'houseowner';
    }

    public function isResident(): bool
    {
        return $this->role === 'resident';
    }

    /** Units this user owns (houseowner). */
    public function subUnitsOwned(): HasMany
    {
        return $this->hasMany(SubUnit::class, 'houseowner_id');
    }

    /** Units this user lives in (resident). */
    public function subUnitsAssigned(): HasMany
    {
        return $this->hasMany(SubUnit::class, 'resident_id');
    }

    /** Units the user is allowed to see, regardless of role. */
    public function accessibleSubUnits()
    {
        return $this->isHouseowner()
            ? $this->subUnitsOwned()
            : $this->subUnitsAssigned();
    }

    public function houseowner()
    {
        return $this->belongsTo(User::class, 'houseowner_id');
    }

    public function residents(): HasMany
    {
        return $this->hasMany(User::class, 'houseowner_id');
    }
}
