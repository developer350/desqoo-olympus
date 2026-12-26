<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Notifications\SpartaResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'is_system' => 'boolean',
            'last_login_at' => 'datetime',
            'session_version' => 'integer',
        ];
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return $this->role !== null && in_array($this->role, $roles, true);
    }

    public function hasPermission(string $permission): bool
    {
        return $this->role !== null && in_array($permission, $this->role->permissions(), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canManageUsers(): bool
    {
        return $this->role !== null && $this->role->canManageUsers();
    }

    /**
     * Send the password reset notification using Desqoo Sparta branding.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new SpartaResetPasswordNotification($token));
    }
}
