<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian di route: ->middleware('role:PENGELOLA') atau 'role:PENGELOLA,STAF_TENANT'.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = array_map(fn (string $role) => UserRole::from($role), $roles);

        if ($user === null || ! in_array($user->role, $allowed, true)) {
            abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki akses ke fitur ini.');
        }

        return $next($request);
    }
}
