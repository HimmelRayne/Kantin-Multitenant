<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicOrderResource;
use App\Models\DiningTable;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * QR meja: pelanggan memindai QR di meja lalu menautkan pesanannya.
 */
class TableController extends Controller
{
    /**
     * GET /public/tables/{qr_token}
     */
    public function show(DiningTable $table): JsonResponse
    {
        abort_unless($table->is_active, 404);

        return response()->json(['data' => ['number' => $table->number]]);
    }

    /**
     * POST /public/orders/{public_token}/table  { "qr_token": "..." }
     * Hanya sesi pelanggan pemilik pesanan yang boleh menautkan.
     */
    public function link(Request $request, Order $order, OrderService $orders): PublicOrderResource
    {
        $data = $request->validate(['qr_token' => ['required', 'string', 'max:64']]);

        $session = (string) $request->header('X-Customer-Session');
        abort_unless($session !== '' && hash_equals($order->customer_session_id, $session), 403, 'Pesanan ini bukan milik sesi Anda.');

        $table = DiningTable::query()->where('qr_token', $data['qr_token'])->where('is_active', true)->first();
        abort_if($table === null, 404, 'QR meja tidak dikenal atau meja tidak aktif.');

        $order = $orders->linkTable($order, $table);

        return new PublicOrderResource($order->load(['items', 'tenant', 'table']));
    }
}
