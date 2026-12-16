<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Payments\PaymentGatewayManager;
use App\Payments\SandboxGateway;
use App\Services\ActivityLogger;
use App\Services\PaymentService;
use Illuminate\Console\Command;

/**
 * ============================================================================
 *  SIMULASI PEMBAYARAN — BUKAN PEMBAYARAN NYATA.
 *  Hanya untuk tenant yang memakai penyedia "sandbox" (simulator lokal) dan
 *  hanya di APP_ENV=local/testing. Jalurnya sama dengan webhook sungguhan:
 *  QR dibuat lewat PaymentService, lalu notifikasi bertanda tangan diproses.
 *  Untuk Midtrans sandbox, bayar memakai simulator QRIS dari Midtrans.
 * ============================================================================
 */
class SimulatePayment extends Command
{
    protected $signature = 'kantin:simulasi-bayar
        {nomor? : Nomor pesanan hari ini (mis. T01-003) atau public token}
        {--semua : Tandai semua pesanan MENUNGGU_BAYAR hari ini sebagai DIBAYAR}';

    protected $description = 'SIMULASI pembayaran sandbox lokal (bukan pembayaran nyata; hanya APP_ENV=local)';

    public function handle(PaymentService $payments, PaymentGatewayManager $gateways, ActivityLogger $activity): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Simulasi pembayaran hanya boleh dijalankan di APP_ENV=local.');

            return self::FAILURE;
        }

        $this->warn('SIMULASI — bukan pembayaran nyata.');

        $today = now(config('kantin.timezone'))->toDateString();
        $query = Order::query()->with('tenant')->where('status', OrderStatus::MENUNGGU_BAYAR->value);
        $nomor = trim((string) $this->argument('nomor'));

        if ($this->option('semua')) {
            $query->where('order_date', $today);
        } elseif ($nomor !== '') {
            $query->where(fn ($q) => $q
                ->where('public_token', $nomor)
                ->orWhere(fn ($q) => $q->where('order_number', strtoupper($nomor))->where('order_date', $today)));
        } else {
            $this->error('Sebutkan nomor pesanan (mis. T01-003) atau pakai --semua.');

            return self::INVALID;
        }

        $targets = $query->orderBy('id')->get();
        if ($targets->isEmpty()) {
            $this->error('Tidak ada pesanan MENUNGGU_BAYAR yang cocok.');

            return self::FAILURE;
        }

        /** @var SandboxGateway $sandbox */
        $sandbox = $gateways->driver('sandbox');
        $done = 0;

        foreach ($targets as $order) {
            if ($gateways->forTenant($order->tenant)->name() !== 'sandbox') {
                $this->line("  {$order->order_number} dilewati: tenant memakai penyedia nyata, bayar lewat simulator penyedia.");

                continue;
            }

            $payment = $payments->start($order);
            $payments->handleNotification('sandbox', $sandbox->buildNotification($payment));
            $activity->log('payment.simulated', null, $payment, ['order_number' => $order->order_number]);

            $this->line("  {$order->order_number} -> {$order->refresh()->status->value}");
            $done++;
        }

        $this->info("{$done} pesanan ditandai DIBAYAR (simulasi).");

        return $done > 0 ? self::SUCCESS : self::FAILURE;
    }
}
