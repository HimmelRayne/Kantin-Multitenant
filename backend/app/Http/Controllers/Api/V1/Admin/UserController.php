<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Kelola akun staf tenant (khusus pengelola, dibatasi di route dengan role:PENGELOLA).
 * Akun pengelola tidak bisa diubah lewat endpoint ini.
 */
class UserController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(): AnonymousResourceCollection
    {
        $users = User::query()
            ->with('tenant')
            ->orderBy('role')
            ->orderBy('username')
            ->get();

        return UserResource::collection($users);
    }

    public function store(StaffUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            ...$data,
            'role' => UserRole::STAF_TENANT,
            'is_active' => $data['is_active'] ?? true,
        ])->refresh();

        $this->activity->log('user.created', $request->user(), $user, ['username' => $user->username]);

        return (new UserResource($user->load('tenant')))->response()->setStatusCode(201);
    }

    /**
     * Ubah data, pindah tenant, reset kata sandi, atau nonaktifkan (is_active=false).
     * Perubahan kata sandi/status/tenant/username mencabut semua token login akun itu.
     */
    public function update(StaffUserRequest $request, User $user): UserResource
    {
        abort_unless($user->isStafTenant(), 404);

        $data = $request->validated();
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->fill($data)->save();

        if ($user->wasChanged(['password', 'is_active', 'tenant_id', 'username'])) {
            $user->tokens()->delete();
        }

        $this->activity->log('user.updated', $request->user(), $user, [
            'changed' => array_values(array_diff(array_keys($user->getChanges()), ['updated_at', 'password'])),
            'password_reset' => $user->wasChanged('password'),
        ]);

        return new UserResource($user->load('tenant'));
    }
}
