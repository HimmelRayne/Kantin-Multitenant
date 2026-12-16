<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MenuRequest;
use App\Http\Resources\MenuResource;
use App\Models\Menu;
use App\Models\Tenant;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Kelola menu, harga, dan ketersediaan. Pengelola: semua tenant. Staf: tenant sendiri.
 * Daftar menu: GET /admin/tenants/{tenant}/menus (TenantController::menus).
 */
class MenuController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function store(MenuRequest $request, Tenant $tenant): JsonResponse
    {
        $menu = $tenant->menus()->create($request->validated())->refresh();

        $this->activity->log('menu.created', $request->user(), $menu, ['name' => $menu->name, 'price' => $menu->price]);

        return (new MenuResource($menu))->response()->setStatusCode(201);
    }

    public function update(MenuRequest $request, Menu $menu): MenuResource
    {
        $menu->fill($request->validated())->save();

        $this->activity->log('menu.updated', $request->user(), $menu, [
            'changes' => Arr::except($menu->getChanges(), ['updated_at']),
        ]);

        return new MenuResource($menu);
    }

    /**
     * Tombol cepat "Tersedia / Habis".
     */
    public function updateAvailability(Request $request, Menu $menu): MenuResource
    {
        Gate::authorize('update', $menu);

        $data = $request->validate(['is_available' => ['required', 'boolean']]);
        $menu->forceFill(['is_available' => $data['is_available']])->save();

        $this->activity->log('menu.availability_changed', $request->user(), $menu, ['is_available' => $menu->is_available]);

        return new MenuResource($menu);
    }

    /**
     * Soft delete: menu hilang dari katalog, riwayat pesanan tetap utuh.
     */
    public function destroy(Request $request, Menu $menu): Response
    {
        Gate::authorize('delete', $menu);

        $menu->delete();
        $this->activity->log('menu.deleted', $request->user(), $menu, ['name' => $menu->name]);

        return response()->noContent();
    }
}
