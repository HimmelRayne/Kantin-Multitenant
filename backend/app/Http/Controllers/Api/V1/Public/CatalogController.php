<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicTenantResource;
use App\Models\Tenant;
use App\Services\TenantLoadService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Katalog untuk web pelanggan. Tanpa login.
 */
class CatalogController extends Controller
{
    public function __construct(private readonly TenantLoadService $loads) {}

    public function index(): AnonymousResourceCollection
    {
        $tenants = Tenant::query()->active()->orderBy('code')->get();
        $this->loads->prime($tenants);

        return PublicTenantResource::collection($tenants);
    }

    public function show(Tenant $tenant): PublicTenantResource
    {
        abort_unless($tenant->is_active, 404);

        // Semua menu ditampilkan beserta status ketersediaannya (menu habis tetap terlihat).
        $tenant->load(['menus' => fn ($query) => $query->orderByDesc('is_available')->orderBy('name')]);

        return new PublicTenantResource($tenant);
    }
}
