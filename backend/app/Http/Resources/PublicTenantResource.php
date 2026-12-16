<?php

namespace App\Http\Resources;

use App\Services\TenantLoadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi tenant untuk web pelanggan (tanpa data internal seperti ambang & merchant).
 *
 * @mixin \App\Models\Tenant
 */
class PublicTenantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $load = app(TenantLoadService::class)->forTenant($this->resource);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'load' => [
                'status' => $load->status->value,
                'active_orders' => $load->activeOrders,
                'estimated_minutes' => $load->estimatedMinutes,
            ],
            'menus' => MenuResource::collection($this->whenLoaded('menus')),
        ];
    }
}
