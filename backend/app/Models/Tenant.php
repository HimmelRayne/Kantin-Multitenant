<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'is_active',
        'busy_threshold',
        'full_threshold',
        'default_estimate_minutes',
        'payment_provider',
        'payment_merchant_id',
        'payment_credentials',
    ];

    protected $hidden = [
        'payment_credentials',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'busy_threshold' => 'integer',
            'full_threshold' => 'integer',
            'default_estimate_minutes' => 'integer',
            'payment_credentials' => 'encrypted:array',
        ];
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class)->where('role', UserRole::STAF_TENANT->value);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function operationalReports(): HasMany
    {
        return $this->hasMany(OperationalReport::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Isolasi data: staf hanya melihat tenant miliknya.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isPengelola()) {
            return $query;
        }

        return $query->whereKey($user->tenant_id ?? 0);
    }
}
