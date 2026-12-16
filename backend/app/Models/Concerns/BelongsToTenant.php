<?php

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dipakai oleh model yang memiliki kolom tenant_id.
 *
 * scopeVisibleTo() adalah titik isolasi data antar-tenant di backend:
 * pengelola melihat semua data, staf hanya data tenant miliknya.
 */
trait BelongsToTenant
{
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isPengelola()) {
            return $query;
        }

        // Staf tanpa tenant tidak boleh melihat apa pun.
        return $query->where($this->qualifyColumn('tenant_id'), $user->tenant_id ?? 0);
    }
}
