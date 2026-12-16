<?php

namespace App\Http\Controllers\Api\V1\Webhook;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/webhooks/payments/{provider}
 * Untuk Midtrans: daftarkan URL ini sebagai "Payment Notification URL" di dashboard.
 *
 * 200 = diproses / duplikat (penyedia tidak perlu mengirim ulang)
 * 403 = tanda tangan tidak valid, 404 = transaksi/penyedia tidak dikenal
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $payload = $request->json()->all() ?: $request->all();

        $result = $payments->handleNotification($provider, $payload);

        return response()->json(['status' => $result]);
    }
}
