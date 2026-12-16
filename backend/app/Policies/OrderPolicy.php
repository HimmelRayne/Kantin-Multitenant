<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function view(User $user, Order $order): Response
    {
        return $user->canAccessTenant($order->tenant_id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Sesuai proposal, status pesanan diubah oleh staf tenant pemilik pesanan.
     * Pengelola hanya memantau.
     */
    public function updateStatus(User $user, Order $order): Response
    {
        if (! $user->canAccessTenant($order->tenant_id)) {
            return Response::denyAsNotFound();
        }

        return $user->isStafTenant()
            ? Response::allow()
            : Response::deny('Status pesanan diubah oleh staf tenant.');
    }
}
