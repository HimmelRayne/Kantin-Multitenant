<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Payments\PaymentGatewayManager;
use Illuminate\Http\JsonResponse;

/**
 * Konfigurasi publik untuk klien (web pelanggan & desktop), agar alamat WebSocket
 * dan kunci VAPID tidak perlu disalin manual ke tiap aplikasi.
 */
class ConfigController extends Controller
{
    public function __invoke(PaymentGatewayManager $gateways): JsonResponse
    {
        $realtime = config('kantin.realtime');
        $realtimeOn = config('broadcasting.default') === 'reverb' && filled($realtime['key']);
        $vapid = config('kantin.push.public_key');
        $provider = config('payment.default');

        return response()->json(['data' => [
            'payment' => [
                'provider' => $provider,
                'sandbox' => $gateways->driver($provider)->isSandbox(),
            ],
            'realtime' => $realtimeOn ? [
                'key' => $realtime['key'],
                'host' => $realtime['host'],
                'port' => $realtime['port'],
                'scheme' => $realtime['scheme'],
            ] : null,
            'push' => filled($vapid) ? ['vapid_public_key' => $vapid] : null,
            'customer_url' => config('kantin.customer_url'),
        ]]);
    }
}
