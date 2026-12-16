<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak token milik akun yang sudah dinonaktifkan, atau staf yang tenantnya nonaktif,
 * walaupun token tersebut belum kedaluwarsa.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $inactive = ! $user->is_active
            || ($user->isStafTenant() && ($user->tenant === null || ! $user->tenant->is_active));

        if ($inactive) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }
            abort(Response::HTTP_FORBIDDEN, 'Akun atau tenant Anda sedang nonaktif. Hubungi pengelola kantin.');
        }

        return $next($request);
    }
}
