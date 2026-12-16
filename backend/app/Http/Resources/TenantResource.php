<?php

namespace App\Http\Resources;

use App\Services\TenantLoadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi tenant untuk aplikasi desktop (pengelola & staf).
 *
 * @mixin \App\Models\Tenant
 */
class TenantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isPengelola = (bool) $request->user()?->isPengelola();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'busy_threshold' => $this->busy_threshold,
            'full_threshold' => $this->full_threshold,
            'default_estimate_minutes' => $this->default_estimate_minutes,
            'menus_count' => $this->whenCounted('menus'),
            'load' => app(TenantLoadService::class)->forTenant($this->resource)->toArray(),
            // Data merchant hanya untuk pengelola; kredensial tidak pernah dikirim.
            'payment' => $this->when($isPengelola, fn () => [
                'provider' => $this->payment_provider,
                'merchant_id' => $this->payment_merchant_id,
                'has_credentials' => $this->payment_credentials !== null,
            ]),
        ];
    }
}
