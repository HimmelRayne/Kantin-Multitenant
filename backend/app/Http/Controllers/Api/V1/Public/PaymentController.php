<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PublicOrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentGatewayManager;
use App\Payments\SandboxGateway;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pembayaran QRIS dinamis dari halaman pesanan pelanggan.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Ambil QR yang masih berlaku atau buat QR baru.
     */
    public function store(Order $order): PaymentResource
    {
        return new PaymentResource($this->payments->start($order));
    }

    /**
     * Tombol "Saya sudah bayar": status ditanyakan ke penyedia, bukan dipercaya dari klien.
     */
    public function check(Order $order): JsonResponse
    {
        $payment = $this->payments->check($order);

        return response()->json([
            'data' => [
                'order' => new PublicOrderResource($order->refresh()->load(['items', 'tenant', 'table'])),
                'payment' => $payment === null ? null : new PaymentResource($payment),
            ],
        ]);
    }

    /**
     * Pembatalan hanya oleh sesi pelanggan pembuat pesanan (header X-Customer-Session).
     */
    public function cancel(Request $request, Order $order): PublicOrderResource
    {
        $session = (string) $request->header('X-Customer-Session');
        abort_unless($session !== '' && hash_equals($order->customer_session_id, $session), 403, 'Pesanan ini bukan milik sesi Anda.');

        $order = $this->payments->cancelOrder($order);

        return new PublicOrderResource($order->load(['items', 'tenant', 'table']));
    }

    /**
     * ==== SIMULATOR SANDBOX LOKAL — bukan pembayaran nyata ====
     * Hanya aktif bila transaksi memakai penyedia "sandbox" dan APP_ENV=local (atau testing).
     * Tetap melewati jalur webhook yang sama (verifikasi tanda tangan, anti-ganda).
     */
    public function simulate(string $reference, PaymentGatewayManager $gateways): JsonResponse
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $payment = Payment::query()
            ->where('provider', 'sandbox')
            ->where('merchant_reference', $reference)
            ->firstOrFail();

        /** @var SandboxGateway $sandbox */
        $sandbox = $gateways->driver('sandbox');
        $result = $this->payments->handleNotification('sandbox', $sandbox->buildNotification($payment));

        return response()->json([
            'message' => 'SIMULASI: pembayaran sandbox ditandai berhasil (bukan pembayaran nyata).',
            'result' => $result,
        ]);
    }
}
