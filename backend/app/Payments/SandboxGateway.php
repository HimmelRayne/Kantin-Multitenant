<?php

namespace App\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  SIMULATOR PEMBAYARAN LOKAL — BUKAN PEMBAYARAN NYATA.
 *  QR yang dihasilkan tidak bisa dibayar dengan aplikasi e-wallet. Pembayaran
 *  "berhasil" hanya bisa disimulasikan (tombol SANDBOX di web pelanggan atau
 *  perintah kantin:simulasi-bayar) dan tetap melewati verifikasi tanda tangan.
 * ============================================================================
 */
class SandboxGateway implements PaymentGateway
{
    public const LABEL = 'SANDBOX LOKAL - bukan pembayaran nyata';

    public function name(): string
    {
        return 'sandbox';
    }

    public function isSandbox(): bool
    {
        return true;
    }

    public function createQris(Payment $payment, Tenant $tenant): ChargeResult
    {
        return new ChargeResult(
            providerReference: 'SBX-'.Str::upper(Str::random(12)),
            qrString: "SANDBOX-KANTIN|{$payment->merchant_reference}|{$payment->amount}",
            qrImageUrl: null,
            expiresAt: now()->addMinutes(config('payment.qris_expiry_minutes')),
            raw: ['label' => self::LABEL],
        );
    }

    public function fetchStatus(Payment $payment, Tenant $tenant): StatusResult
    {
        if ($payment->status === PaymentStatus::PENDING && $payment->expires_at?->isPast()) {
            return new StatusResult(PaymentStatus::KEDALUWARSA, raw: ['label' => self::LABEL]);
        }

        return StatusResult::unknown();
    }

    public function cancel(Payment $payment, Tenant $tenant): StatusResult
    {
        return new StatusResult(PaymentStatus::DIBATALKAN, raw: ['label' => self::LABEL]);
    }

    /**
     * Payload webhook tiruan bertanda tangan, berformat seperti notifikasi penyedia.
     *
     * @return array<string, string>
     */
    public function buildNotification(Payment $payment, string $transactionStatus = 'settlement'): array
    {
        $payload = [
            'order_id' => $payment->merchant_reference,
            'transaction_id' => (string) $payment->provider_reference,
            'transaction_status' => $transactionStatus,
            'gross_amount' => number_format($payment->amount, 2, '.', ''),
            'label' => self::LABEL,
        ];
        $payload['signature'] = $this->sign($payload);

        return $payload;
    }

    public function referenceFromNotification(array $payload): ?string
    {
        return isset($payload['order_id']) ? (string) $payload['order_id'] : null;
    }

    public function verifyNotification(array $payload, Tenant $tenant): bool
    {
        return is_string($payload['signature'] ?? null)
            && hash_equals($this->sign($payload), $payload['signature']);
    }

    public function statusFromNotification(array $payload): StatusResult
    {
        return new StatusResult(
            status: StatusMapper::fromTransaction($payload),
            providerReference: $payload['transaction_id'] ?? null,
            paidAt: ($payload['transaction_status'] ?? null) === 'settlement' ? now() : null,
            raw: $payload,
        );
    }

    public function eventKey(array $payload): string
    {
        return 'sandbox:'.($payload['order_id'] ?? '').':'.($payload['transaction_status'] ?? '');
    }

    public function amountFromNotification(array $payload): ?int
    {
        return isset($payload['gross_amount']) ? (int) round((float) $payload['gross_amount']) : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sign(array $payload): string
    {
        $secret = hash('sha256', 'kantin-sandbox|'.config('app.key'));
        $message = implode('|', [
            $payload['order_id'] ?? '',
            $payload['transaction_status'] ?? '',
            $payload['gross_amount'] ?? '',
        ]);

        return hash_hmac('sha256', $message, $secret);
    }
}
