<?php

namespace App\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Tenant;
use InvalidArgumentException;

/**
 * Memilih adapter penyedia: pengaturan tenant (payment_provider) atau PAYMENT_PROVIDER.
 */
class PaymentGatewayManager
{
    public const PROVIDERS = ['sandbox', 'midtrans'];

    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function forTenant(Tenant $tenant): PaymentGateway
    {
        return $this->driver($tenant->payment_provider ?: config('payment.default'));
    }

    public function driver(string $name): PaymentGateway
    {
        return $this->resolved[$name] ??= match ($name) {
            'sandbox' => new SandboxGateway,
            'midtrans' => new MidtransGateway(config('payment.midtrans')),
            default => throw new InvalidArgumentException("Penyedia pembayaran [{$name}] tidak dikenal."),
        };
    }

    /** Untuk pengujian: ganti adapter dengan tiruan. */
    public function extend(string $name, PaymentGateway $gateway): void
    {
        $this->resolved[$name] = $gateway;
    }
}
