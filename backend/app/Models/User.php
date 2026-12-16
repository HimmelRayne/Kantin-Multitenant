<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Kelas Pengguna pada class diagram. Turunan StafTenant dan Pengelola
 * dibedakan melalui kolom role (single-table).
 *
 * Trait Notifiable bawaan sengaja tidak dipakai karena tabel "notifications"
 * pada sistem ini adalah catatan notifikasi pesanan, bukan notifikasi database Laravel.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'username',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPengelola(): bool
    {
        return $this->role === UserRole::PENGELOLA;
    }

    public function isStafTenant(): bool
    {
        return $this->role === UserRole::STAF_TENANT;
    }

    public function canAccessTenant(Tenant|int|null $tenant): bool
    {
        if ($this->isPengelola()) {
            return true;
        }

        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->tenant_id !== null
            && $tenantId !== null
            && (int) $this->tenant_id === (int) $tenantId;
    }
}
