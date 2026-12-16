<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pesanan untuk halaman status pelanggan. Tidak memuat ID sesi atau kunci idempotensi.
 *
 * @mixin \App\Models\Order
 */
class PublicOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_token' => $this->public_token,
            'order_number' => $this->order_number,
            'tenant' => $this->whenLoaded('tenant', fn () => [
                'code' => $this->tenant->code,
                'name' => $this->tenant->name,
                'slug' => $this->tenant->slug,
            ]),
            'type' => $this->type->value,
            'effective_type' => $this->effectiveType()->value,
            'table_number' => $this->whenLoaded('table', fn () => $this->table?->number),
            'status' => $this->status->value,
            'total_amount' => $this->total_amount,
            'estimated_minutes' => $this->estimated_minutes,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
