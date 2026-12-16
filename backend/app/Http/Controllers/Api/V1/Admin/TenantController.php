<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TenantRequest;
use App\Http\Resources\MenuResource;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TenantLoadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Data tenant untuk aplikasi desktop. Isolasi tenant diterapkan di query (visibleTo)
 * dan di policy, bukan hanya di tampilan.
 */
class TenantController extends Controller
{
    public function __construct(
        private readonly TenantLoadService $loads,
        private readonly ActivityLogger $activity,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $tenants = Tenant::query()
            ->visibleTo($request->user())
            ->withCount('menus')
            ->orderBy('code')
            ->get();

        $this->loads->prime($tenants);

        return TenantResource::collection($tenants);
    }

    public function show(Tenant $tenant): TenantResource
    {
        Gate::authorize('view', $tenant);

        $tenant->loadCount('menus');

        return new TenantResource($tenant);
    }

    public function store(TenantRequest $request): JsonResponse
    {
        $data = $this->withCredentials($request->validated());

        $tenant = Tenant::create([
            ...$data,
            'slug' => $this->uniqueSlug($data['name']),
        ])->refresh();

        $this->activity->log('tenant.created', $request->user(), $tenant, ['code' => $tenant->code]);

        return (new TenantResource($tenant->loadCount('menus')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Ubah data, ambang beban, atau aktif/nonaktif (is_active).
     */
    public function update(TenantRequest $request, Tenant $tenant): TenantResource
    {
        $tenant->fill($this->withCredentials($request->validated(), $tenant))->save();

        if ($tenant->wasChanged('is_active') && ! $tenant->is_active) {
            // Staf tenant nonaktif langsung keluar dari aplikasi desktop.
            PersonalAccessToken::query()
                ->where('tokenable_type', (new User)->getMorphClass())
                ->whereIn('tokenable_id', $tenant->staff()->select('id'))
                ->delete();
        }

        $this->activity->log('tenant.updated', $request->user(), $tenant, [
            'changes' => Arr::except($tenant->getChanges(), ['updated_at', 'payment_credentials']),
            'payment_credentials_changed' => $tenant->wasChanged('payment_credentials'),
        ]);

        $this->loads->forget($tenant);

        return new TenantResource($tenant->loadCount('menus'));
    }

    public function menus(Tenant $tenant): AnonymousResourceCollection
    {
        Gate::authorize('view', $tenant);

        return MenuResource::collection($tenant->menus()->orderBy('name')->get());
    }

    /**
     * payment_server_key (input) -> payment_credentials terenkripsi. String kosong menghapus kunci.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withCredentials(array $data, ?Tenant $tenant = null): array
    {
        if (! array_key_exists('payment_server_key', $data)) {
            return $data;
        }

        $key = trim((string) $data['payment_server_key']);
        unset($data['payment_server_key']);

        $credentials = $tenant?->payment_credentials ?? [];
        if ($key === '') {
            unset($credentials['server_key']);
        } else {
            $credentials['server_key'] = $key;
        }
        $data['payment_credentials'] = $credentials === [] ? null : $credentials;

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'tenant';
        $slug = $base;

        for ($i = 2; Tenant::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
