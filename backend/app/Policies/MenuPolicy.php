<?php

namespace App\Policies;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Pengelola boleh mengelola semua menu; staf hanya menu tenant miliknya.
 */
class MenuPolicy
{
    public function update(User $user, Menu $menu): Response
    {
        return $user->canAccessTenant($menu->tenant_id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, Menu $menu): Response
    {
        return $this->update($user, $menu);
    }
}
