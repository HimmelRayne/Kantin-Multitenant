<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pesanan untuk aplikasi desktop (antrean staf / pemantauan pengelola).
 *
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'tenant' => $this->whenLoaded('tenant', fn () => [
                'id' => $this->tenant->id,
                'code' => $this->tenant->code,
                'name' => $this->tenant->name,
            ]),
            'type' => $this->type->value,
            'effective_type' => $this->effectiveType()->value,
            'table' => $this->whenLoaded('table', fn () => $this->table === null ? null : [
                'id' => $this->table->id,
                'number' => $this->table->number,
            ]),
            'status' => $this->status->value,
            'total_amount' => $this->total_amount,
            'estimated_minutes' => $this->estimated_minutes,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cooking_started_at' => $this->cooking_started_at?->toIso8601String(),
            'ready_at' => $this->ready_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'late_at' => $this->lateAt()?->toIso8601String(),
            'is_late' => $this->isLate(),
        ];
    }
}
