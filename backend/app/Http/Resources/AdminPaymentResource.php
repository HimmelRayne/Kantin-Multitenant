<?php

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Status pembayaran untuk pengelola.
 *
 * @mixin \App\Models\Payment
 */
class AdminPaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->merchant_reference,
            'provider' => $this->provider,
            'provider_reference' => $this->provider_reference,
            'amount' => $this->amount,
            'status' => $this->status->value,
            'failure_reason' => $this->failure_reason,
            'order' => $this->whenLoaded('order', fn () => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'status' => $this->order->status->value,
            ]),
            'tenant' => $this->whenLoaded('tenant', fn () => [
                'id' => $this->tenant->id,
                'code' => $this->tenant->code,
                'name' => $this->tenant->name,
            ]),
            // Uang masuk tetapi pesanan sudah ditutup -> pengembalian dana manual.
            'needs_refund' => $this->whenLoaded('order', fn () => $this->status === PaymentStatus::BERHASIL
                && in_array($this->order->status, [OrderStatus::KEDALUWARSA, OrderStatus::DIBATALKAN], true)),
            'created_at' => $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
