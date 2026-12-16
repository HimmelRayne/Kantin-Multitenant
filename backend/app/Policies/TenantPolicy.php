<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Staf yang mencoba membuka tenant lain mendapat 404 (bukan 403)
 * agar keberadaan data tenant lain tidak bocor.
 */
class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // daftar selalu difilter dengan Tenant::visibleTo()
    }

    public function view(User $user, Tenant $tenant): Response
    {
        return $user->canAccessTenant($tenant)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isPengelola();
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->isPengelola();
    }

    public function updateThresholds(User $user, Tenant $tenant): bool
    {
        return $user->isPengelola();
    }

    /**
     * Mengelola menu & ketersediaan: pengelola, atau staf tenant itu sendiri.
     */
    public function manageMenus(User $user, Tenant $tenant): Response
    {
        return $user->canAccessTenant($tenant)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
