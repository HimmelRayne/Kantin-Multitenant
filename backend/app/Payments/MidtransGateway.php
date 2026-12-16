<?php

namespace App\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Payment;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Midtrans Core API — QRIS dinamis.
 *
 * - Charge  : POST {base}/v2/charge, payment_type "qris"; respons berisi qr_string dan
 *             actions "generate-qr-code" (URL gambar QR).
 * - Status  : GET  {base}/v2/{order_id}/status
 * - Batal   : POST {base}/v2/{order_id}/cancel
 * - Webhook : signature_key = SHA512(order_id + status_code + gross_amount + server_key)
 * - Auth    : Basic base64(server_key + ":")
 *
 * Server key diambil dari kredensial tenant (dana masuk ke akun merchant tenant itu);
 * bila kosong memakai MIDTRANS_SERVER_KEY global (mode satu akun untuk uji coba).
 * Split settlement TIDAK diasumsikan tersedia.
 */
class MidtransGateway implements PaymentGateway
{
    private const TIMEZONE = 'Asia/Jakarta';

    /**
     * @param  array{server_key:?string, production:bool, acquirer:?string, timeout:int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'midtrans';
    }

    public function isSandbox(): bool
    {
        return ! ($this->config['production'] ?? false);
    }

    public function createQris(Payment $payment, Tenant $tenant): ChargeResult
    {
        $minutes = max(1, (int) config('payment.qris_expiry_minutes'));

        $data = $this->send($tenant, fn (PendingRequest $http) => $http->post('/v2/charge', [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $payment->merchant_reference,
                'gross_amount' => $payment->amount,
            ],
            'qris' => ['acquirer' => $this->config['acquirer'] ?? 'gopay'],
            'custom_expiry' => [
                'order_time' => now(self::TIMEZONE)->format('Y-m-d H:i:s O'),
                'expiry_duration' => $minutes,
                'unit' => 'minute',
            ],
        ]), ['200', '201']);

        $imageUrl = null;
        foreach ($data['actions'] ?? [] as $action) {
            if (in_array($action['name'] ?? null, ['generate-qr-code', 'generate-qr-code-v2'], true)) {
                $imageUrl = $action['url'] ?? null;
                break;
            }
        }

        if (empty($data['qr_string']) && $imageUrl === null) {
            throw new PaymentGatewayException('Midtrans tidak mengembalikan QR. Coba lagi.');
        }

        return new ChargeResult(
            providerReference: $data['transaction_id'] ?? null,
            qrString: $data['qr_string'] ?? null,
            qrImageUrl: $imageUrl,
            expiresAt: $this->parseTime($data['expiry_time'] ?? null) ?? now()->addMinutes($minutes),
            raw: $data,
        );
    }

    public function fetchStatus(Payment $payment, Tenant $tenant): StatusResult
    {
        $data = $this->send(
            $tenant,
            fn (PendingRequest $http) => $http->get('/v2/'.rawurlencode($payment->merchant_reference).'/status'),
            ['200', '201', '202', '407', '404'],
        );

        if (($data['status_code'] ?? null) === '404') {
            return StatusResult::unknown($data);
        }

        return $this->toStatus($data);
    }

    public function cancel(Payment $payment, Tenant $tenant): StatusResult
    {
        $data = $this->send(
            $tenant,
            fn (PendingRequest $http) => $http->post('/v2/'.rawurlencode($payment->merchant_reference).'/cancel'),
            ['200', '201', '412', '404'],
        );

        return $this->toStatus($data);
    }

    public function referenceFromNotification(array $payload): ?string
    {
        return isset($payload['order_id']) ? (string) $payload['order_id'] : null;
    }

    public function verifyNotification(array $payload, Tenant $tenant): bool
    {
        $signature = $payload['signature_key'] ?? null;
        if (! is_string($signature)) {
            return false;
        }

        $expected = hash('sha512',
            ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$this->serverKey($tenant)
        );

        return hash_equals($expected, $signature);
    }

    public function statusFromNotification(array $payload): StatusResult
    {
        return $this->toStatus($payload);
    }

    public function eventKey(array $payload): string
    {
        return implode(':', [
            $payload['transaction_id'] ?? $payload['order_id'] ?? '',
            $payload['transaction_status'] ?? '',
            $payload['status_code'] ?? '',
        ]);
    }

    public function amountFromNotification(array $payload): ?int
    {
        return isset($payload['gross_amount']) ? (int) round((float) $payload['gross_amount']) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function toStatus(array $data): StatusResult
    {
        $status = StatusMapper::fromTransaction($data);

        return new StatusResult(
            status: $status,
            providerReference: $data['transaction_id'] ?? null,
            paidAt: $this->parseTime($data['settlement_time'] ?? null)
                ?? ($status === \App\Enums\PaymentStatus::BERHASIL ? $this->parseTime($data['transaction_time'] ?? null) : null),
            reason: $data['status_message'] ?? null,
            raw: $data,
        );
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @param  list<string>  $acceptedCodes  status_code (di body) yang dianggap respons sah
     * @return array<string, mixed>
     */
    private function send(Tenant $tenant, callable $call, array $acceptedCodes): array
    {
        $http = Http::baseUrl($this->isSandbox() ? 'https://api.sandbox.midtrans.com' : 'https://api.midtrans.com')
            ->acceptJson()
            ->asJson()
            ->timeout($this->config['timeout'] ?? 15)
            ->withBasicAuth($this->serverKey($tenant), '');

        try {
            $response = $call($http);
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Midtrans tidak dapat dihubungi. Coba lagi sebentar.', 502, $e);
        }

        $data = $response->json() ?? [];
        $code = (string) ($data['status_code'] ?? $response->status());

        if ($response->serverError() || ! in_array($code, $acceptedCodes, true)) {
            throw new PaymentGatewayException(
                'Midtrans menolak permintaan: '.($data['status_message'] ?? 'HTTP '.$response->status()),
            );
        }

        return $data;
    }

    private function serverKey(Tenant $tenant): string
    {
        $key = $tenant->payment_credentials['server_key'] ?? $this->config['server_key'] ?? null;

        if (blank($key)) {
            throw new PaymentGatewayException('Server key Midtrans untuk tenant ini belum diatur.', 503);
        }

        return $key;
    }

    private function parseTime(?string $value): ?CarbonInterface
    {
        return blank($value) ? null : Carbon::parse($value, self::TIMEZONE)->utc();
    }
}
