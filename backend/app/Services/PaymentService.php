<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Tenant;
use App\Payments\InvalidWebhookSignature;
use App\Payments\PaymentGatewayManager;
use App\Payments\StatusResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Alur pembayaran QRIS dinamis:
 *
 *   start()  -> buat/ambil QR yang masih berlaku untuk pesanan MENUNGGU_BAYAR
 *   webhook  -> handleNotification(): verifikasi tanda tangan, cegah ganda, terapkan status
 *   check()  -> tanya status langsung ke penyedia (tombol "Cek status" pelanggan)
 *   reconcile() -> terjadwal tiap menit: sinkronkan transaksi PENDING & kedaluwarsakan pesanan
 *
 * Status DIBAYAR tidak pernah ditetapkan dari redirect atau klaim klien; hanya dari
 * webhook bertanda tangan sah atau jawaban API penyedia.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly OrderService $orders,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * QR untuk pesanan. QR yang masih berlaku dipakai ulang (tidak membuat transaksi ganda).
     */
    public function start(Order $order): Payment
    {
        $this->assertAwaitingPayment($order);
        $tenant = $order->tenant;

        // QR lama yang sudah/hampir habis: pastikan dulu ke penyedia bahwa belum dibayar,
        // dan batalkan di penyedia, agar pelanggan tidak membayar dua kali dengan QR baru.
        $stale = $order->payments()->where('status', PaymentStatus::PENDING->value)->latest('id')->first();
        if ($stale !== null && ! $stale->expires_at?->gt(now()->addSeconds(30))) {
            $stale = $this->retireStale($stale, $tenant);
            if ($stale->status === PaymentStatus::BERHASIL) {
                return $stale;
            }
        }

        if ($this->windowClosed($order)) {
            $this->orders->markExpired($order);
            throw new InvalidOrderTransition('Batas waktu pembayaran pesanan ini sudah habis. Silakan pesan ulang.');
        }

        $gateway = $this->gateways->forTenant($tenant);
        $minutes = (int) config('payment.qris_expiry_minutes');

        // Tahap 1 (transaksi singkat): pakai ulang QR berlaku, atau siapkan baris percobaan baru.
        [$payment, $isNew] = DB::transaction(function () use ($order, $gateway, $minutes) {
            Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            $pending = $order->payments()
                ->where('status', PaymentStatus::PENDING->value)
                ->latest('id')
                ->first();

            if ($pending !== null && $pending->expires_at?->gt(now()->addSeconds(30))) {
                return [$pending, false];
            }

            if ($pending !== null) {
                $pending->forceFill(['status' => PaymentStatus::KEDALUWARSA])->save();
            }

            $payment = new Payment([
                'order_id' => $order->getKey(),
                'tenant_id' => $order->tenant_id,
                'provider' => $gateway->name(),
                'merchant_reference' => $this->newReference($order),
                'amount' => $order->total_amount,
                'expires_at' => now()->addMinutes($minutes),
            ]);
            $payment->forceFill(['status' => PaymentStatus::PENDING])->save();

            return [$payment, true];
        });

        if (! $isNew) {
            return $payment;
        }

        // Tahap 2 (di luar transaksi): panggil penyedia.
        try {
            $charge = $gateway->createQris($payment, $tenant);
        } catch (Throwable $e) {
            $payment->forceFill([
                'status' => PaymentStatus::GAGAL,
                'failure_reason' => Str::limit($e->getMessage(), 250, ''),
            ])->save();
            Log::error('Gagal membuat QRIS', ['payment' => $payment->merchant_reference, 'error' => $e->getMessage()]);
            throw $e;
        }

        $payment->forceFill([
            'provider_reference' => $charge->providerReference,
            'qr_string' => $charge->qrString,
            'qr_image_url' => $charge->qrImageUrl,
            'expires_at' => $charge->expiresAt ?? $payment->expires_at,
            'provider_payload' => $charge->raw,
        ])->save();

        return $payment->refresh();
    }

    /**
     * "Saya sudah bayar": tanya status ke penyedia untuk percobaan terakhir yang PENDING.
     */
    /**
     * Cek status QR lama ke penyedia; bila masih menunggu, batalkan di penyedia.
     * Kegagalan jaringan tidak menghalangi pembuatan QR baru (QR lama tetap ditandai habis),
     * dan pembayaran terlambat atas QR lama tetap tercatat lewat webhook/rekonsiliasi.
     */
    private function retireStale(Payment $payment, Tenant $tenant): Payment
    {
        $gateway = $this->gateways->driver($payment->provider);

        try {
            $payment = $this->apply($payment, $gateway->fetchStatus($payment, $tenant));
            if ($payment->status === PaymentStatus::PENDING) {
                $payment = $this->apply($payment, $gateway->cancel($payment, $tenant));
            }
        } catch (Throwable $e) {
            Log::warning('Gagal memeriksa QR lama sebelum membuat QR baru', [
                'payment' => $payment->merchant_reference,
                'error' => $e->getMessage(),
            ]);
        }

        return $payment;
    }

    public function check(Order $order): ?Payment
    {
        $payment = $order->payments()->latest('id')->first();
        if ($payment === null || $payment->status !== PaymentStatus::PENDING) {
            return $payment;
        }

        $result = $this->gateways->driver($payment->provider)->fetchStatus($payment, $order->tenant);

        return $this->apply($payment, $result);
    }

    /**
     * Pelanggan membatalkan pesanan yang belum dibayar.
     */
    public function cancelOrder(Order $order): Order
    {
        $this->assertAwaitingPayment($order);

        foreach ($order->payments()->where('status', PaymentStatus::PENDING->value)->get() as $payment) {
            try {
                $result = $this->gateways->driver($payment->provider)->cancel($payment, $order->tenant);
            } catch (Throwable $e) {
                Log::warning('Pembatalan di penyedia gagal; tetap dibatalkan lokal', ['payment' => $payment->merchant_reference, 'error' => $e->getMessage()]);
                $result = new StatusResult(PaymentStatus::DIBATALKAN);
            }

            $payment = $this->apply($payment, $result);

            if ($payment->status === PaymentStatus::BERHASIL) {
                // Ternyata sudah dibayar: pesanan diteruskan, bukan dibatalkan.
                return $order->refresh();
            }

            if ($payment->status === PaymentStatus::PENDING) {
                $payment->forceFill(['status' => PaymentStatus::DIBATALKAN])->save();
            }
        }

        return $this->orders->markCancelled($order);
    }

    /**
     * Memproses webhook penyedia.
     *
     * @param  array<string, mixed>  $payload
     * @return string processed|duplicate|ignored
     */
    public function handleNotification(string $provider, array $payload): string
    {
        try {
            $gateway = $this->gateways->driver($provider);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException('Penyedia tidak dikenal.');
        }

        $reference = $gateway->referenceFromNotification($payload);
        $payment = $reference === null ? null : Payment::query()
            ->where('provider', $gateway->name())
            ->where('merchant_reference', $reference)
            ->first();

        if ($payment === null) {
            Log::warning('Webhook untuk transaksi tidak dikenal', ['provider' => $provider, 'reference' => $reference]);
            throw new NotFoundHttpException('Transaksi tidak dikenal.');
        }

        if (! $gateway->verifyNotification($payload, $payment->tenant)) {
            // Dicatat dengan kunci acak agar webhook palsu tidak bisa "memakai" kunci kejadian asli.
            $this->recordEvent($provider, 'invalid:'.Str::uuid(), $payment, false, $payload, 'Tanda tangan tidak valid');
            Log::warning('Webhook bertanda tangan tidak valid', ['reference' => $reference]);
            throw new InvalidWebhookSignature;
        }

        try {
            $event = $this->recordEvent($provider, $gateway->eventKey($payload), $payment, true, $payload);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        $amount = $gateway->amountFromNotification($payload);
        if ($amount !== null && $amount !== $payment->amount) {
            $event->forceFill(['processing_error' => "Nominal tidak cocok ({$amount} vs {$payment->amount})"])->save();
            Log::error('Nominal webhook tidak cocok dengan transaksi', ['reference' => $reference, 'amount' => $amount]);

            return 'ignored';
        }

        $this->apply($payment, $gateway->statusFromNotification($payload));
        $event->forceFill(['processed_at' => now()])->save();

        return 'processed';
    }

    /**
     * Menerapkan status dari penyedia. Status BERHASIL tidak pernah diturunkan.
     */
    public function apply(Payment $payment, StatusResult $result): Payment
    {
        if ($result->status === null) {
            return $payment;
        }

        $becamePaid = false;

        $payment = DB::transaction(function () use ($payment, $result, &$becamePaid) {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::BERHASIL || $locked->status === $result->status) {
                return $locked;
            }

            $locked->forceFill([
                'status' => $result->status,
                'provider_reference' => $locked->provider_reference ?? $result->providerReference,
                'paid_at' => $result->status === PaymentStatus::BERHASIL ? ($result->paidAt ?? now()) : $locked->paid_at,
                'failure_reason' => $result->status === PaymentStatus::GAGAL ? Str::limit((string) $result->reason, 250, '') : $locked->failure_reason,
                'provider_payload' => array_merge($locked->provider_payload ?? [], ['last_status' => Arr::except($result->raw, ['signature_key', 'signature'])]),
            ])->save();

            $becamePaid = $result->status === PaymentStatus::BERHASIL;

            return $locked;
        });

        if ($becamePaid) {
            $this->onPaid($payment);
        }

        return $payment;
    }

    /**
     * Dijalankan terjadwal tiap menit (kantin:sinkron-pembayaran).
     *
     * @return array{checked:int, expired_orders:int}
     */
    public function reconcile(): array
    {
        $checked = 0;
        $pending = Payment::query()
            ->with('tenant')
            ->where('status', PaymentStatus::PENDING->value)
            ->where(fn ($q) => $q->where('expires_at', '<', now())->orWhere('created_at', '<', now()->subMinutes(2)))
            ->limit(100)
            ->get();

        foreach ($pending as $payment) {
            try {
                $payment = $this->apply($payment, $this->gateways->driver($payment->provider)->fetchStatus($payment, $payment->tenant));
                $checked++;
            } catch (Throwable $e) {
                Log::warning('Sinkronisasi status pembayaran gagal', ['payment' => $payment->merchant_reference, 'error' => $e->getMessage()]);
            }

            if ($payment->status === PaymentStatus::PENDING && $payment->expires_at?->lt(now()->subMinute())) {
                $payment->forceFill(['status' => PaymentStatus::KEDALUWARSA])->save();
            }
        }

        $expired = 0;
        $deadline = now()->subMinutes((int) config('payment.order_payment_window_minutes'));
        $stale = Order::query()
            ->where('status', OrderStatus::MENUNGGU_BAYAR->value)
            ->where('created_at', '<', $deadline)
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', PaymentStatus::PENDING->value))
            ->limit(200)
            ->get();

        foreach ($stale as $order) {
            $this->orders->markExpired($order);
            $expired++;
        }

        return ['checked' => $checked, 'expired_orders' => $expired];
    }

    private function onPaid(Payment $payment): void
    {
        $order = Order::query()->findOrFail($payment->order_id);

        if ($order->status === OrderStatus::MENUNGGU_BAYAR) {
            $this->orders->markPaid($order, $payment->paid_at);

            return;
        }

        if (in_array($order->status, [OrderStatus::KEDALUWARSA, OrderStatus::DIBATALKAN], true)) {
            // Uang masuk setelah pesanan ditutup: perlu pengembalian dana manual oleh pengelola.
            Log::warning('Pembayaran berhasil untuk pesanan yang sudah ditutup', ['order' => $order->order_number, 'payment' => $payment->merchant_reference]);
            $this->activity->log('payment.late_success', null, $payment, [
                'order_number' => $order->order_number,
                'order_status' => $order->status->value,
            ]);
        }
    }

    private function assertAwaitingPayment(Order $order): void
    {
        if ($order->status !== OrderStatus::MENUNGGU_BAYAR) {
            throw new InvalidOrderTransition("Pesanan {$order->order_number} tidak sedang menunggu pembayaran.");
        }
    }

    private function windowClosed(Order $order): bool
    {
        return $order->created_at->lt(now()->subMinutes((int) config('payment.order_payment_window_minutes')));
    }

    private function newReference(Order $order): string
    {
        // Unik per percobaan; dipakai sebagai order_id di penyedia (maks. 50 karakter).
        return sprintf('KNT-%s-%s-%s', $order->order_number, str_replace('-', '', $order->order_date), Str::upper(Str::random(6)));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordEvent(string $provider, string $key, Payment $payment, bool $valid, array $payload, ?string $error = null): PaymentWebhookEvent
    {
        return PaymentWebhookEvent::create([
            'provider' => $provider,
            'event_key' => Str::limit($key, 150, ''),
            'payment_id' => $payment->getKey(),
            'signature_valid' => $valid,
            'payload' => Arr::except($payload, ['signature_key', 'signature']),
            'processing_error' => $error,
        ]);
    }
}
