<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Autentikasi aplikasi desktop memakai Sanctum personal access token (Bearer).
 * Karena token tidak dikirim lewat cookie, request ini tidak rentan CSRF.
 */
class AuthController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $username = $request->string('username')->trim()->lower()->toString();
        $password = $request->string('password')->toString();

        $user = User::query()->with('tenant')->where('username', $username)->first();

        // Tetap jalankan Hash::check walau user tidak ada, agar waktu respons serupa.
        $passwordValid = Hash::check($password, $user?->password ?? '$2y$12$'.str_repeat('a', 53));

        if ($user === null || ! $passwordValid) {
            $this->activity->log('auth.login_failed', $user, properties: ['username' => $username]);

            throw ValidationException::withMessages([
                'username' => 'Username atau kata sandi salah.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'username' => 'Akun dinonaktifkan. Hubungi pengelola kantin.',
            ]);
        }

        if ($user->isStafTenant() && ($user->tenant === null || ! $user->tenant->is_active)) {
            throw ValidationException::withMessages([
                'username' => 'Tenant Anda sedang nonaktif. Hubungi pengelola kantin.',
            ]);
        }

        $expiresAt = now()->addHours(config('kantin.token_ttl_hours'));
        $token = $user->createToken(
            $request->string('device_name')->limit(100, '')->toString() ?: 'desktop',
            ['*'],
            $expiresAt,
        );

        $user->forceFill(['last_login_at' => now()])->save();
        $this->activity->log('auth.login', $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->loadMissing('tenant'));
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        $this->activity->log('auth.logout', $user);

        return response()->noContent();
    }
}
