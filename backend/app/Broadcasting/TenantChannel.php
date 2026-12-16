<?php

namespace App\Broadcasting;

use App\Models\User;

/**
 * Otorisasi kanal privat "tenant.{id}": staf hanya tenant miliknya, pengelola semua.
 */
class TenantChannel
{
    public function join(User $user, int|string $tenantId): bool
    {
        return $user->is_active && $user->canAccessTenant((int) $tenantId);
    }
}
