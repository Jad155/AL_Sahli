<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** كلمة سر حسابات التجربة. الكود عام، فممنوعة برّا بيئة التجربة */
    public const DEFAULT_PASSWORD = 'password';

    public const DEMO_ENVIRONMENTS = ['local', 'testing'];

    protected $fillable = ['name', 'email', 'password', 'role', 'phone', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function hasDefaultPassword(): bool
    {
        return Hash::check(self::DEFAULT_PASSWORD, $this->password);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'seller_id');
    }
}