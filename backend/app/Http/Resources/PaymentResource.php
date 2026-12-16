<?php

namespace App\Http\Resources;

use App\Payments\PaymentGatewayManager;
use App\Payments\SandboxGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Percobaan pembayaran untuk halaman pelanggan (QR yang harus dipindai).
 *
 * @mixin \App\Models\Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sandbox = app(PaymentGatewayManager::class)->driver($this->provider)->isSandbox();

        return [
            'reference' => $this->merchant_reference,
            'provider' => $this->provider,
            'sandbox' => $sandbox,
            'sandbox_label' => $this->provider === 'sandbox' ? SandboxGateway::LABEL : null,
            'amount' => $this->amount,
            'status' => $this->status->value,
            'qr_string' => $this->qr_string,
            'qr_image_url' => $this->qr_image_url,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
