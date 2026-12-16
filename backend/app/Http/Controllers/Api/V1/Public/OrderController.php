<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Enums\OrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StoreOrderRequest;
use App\Http\Resources\PublicOrderResource;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Checkout dan halaman status pesanan pelanggan (tanpa login).
 */
class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderService $orders): JsonResponse
    {
        $data = $request->validated();

        $table = null;
        if (filled($data['table_token'] ?? null)) {
            $table = DiningTable::query()->where('qr_token', $data['table_token'])->where('is_active', true)->first();
            if ($table === null) {
                throw ValidationException::withMessages(['table_token' => 'QR meja tidak dikenal atau meja tidak aktif. Pindai ulang QR di meja.']);
            }
        }

        [$order, $created] = $orders->create(
            Tenant::query()->findOrFail($data['tenant_id']),
            OrderType::from($data['type']),
            $data['items'],
            $data['customer_session'],
            $data['idempotency_key'],
            $table,
        );

        return (new PublicOrderResource($order->load(['items', 'tenant', 'table'])))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    /**
     * public_token adalah UUID acak, sehingga pesanan orang lain tidak bisa ditebak.
     */
    public function show(Order $order): PublicOrderResource
    {
        return new PublicOrderResource($order->load(['items', 'tenant', 'table']));
    }
}
