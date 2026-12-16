<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Antrean pesanan untuk staf (otomatis hanya tenant sendiri) dan pemantauan pengelola.
 */
class OrderController extends Controller
{
    /**
     * scope=active (bawaan): DIBAYAR, DIMASAK, SIAP_DIAMBIL, urut dari yang paling lama dibayar.
     * scope=today          : semua pesanan hari ini, terbaru dulu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['active', 'today'])],
            'tenant_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $query = Order::query()
            ->visibleTo($user)
            ->with(['items', 'table', 'tenant']);

        if ($user->isPengelola() && isset($data['tenant_id'])) {
            $query->where('tenant_id', $data['tenant_id']);
        }

        if (($data['scope'] ?? 'active') === 'today') {
            $query->where('order_date', now(config('kantin.timezone'))->toDateString())
                ->orderByDesc('id')
                ->limit(300);
        } else {
            $query->whereIn('status', [
                OrderStatus::DIBAYAR->value,
                OrderStatus::DIMASAK->value,
                OrderStatus::SIAP_DIAMBIL->value,
            ])->orderBy('paid_at')->orderBy('id');
        }

        return OrderResource::collection($query->get())->additional([
            'meta' => ['server_time' => now()->toIso8601String()],
        ]);
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load(['items', 'table', 'tenant']));
    }

    /**
     * Tombol staf: DIMASAK ("Mulai Masak"), SIAP_DIAMBIL ("Siap Diambil"), SELESAI ("Sudah Diambil").
     */
    public function updateStatus(Request $request, Order $order, OrderService $orders): OrderResource
    {
        Gate::authorize('updateStatus', $order);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s) => $s->value, OrderService::STAFF_TARGETS))],
        ]);

        $order = $orders->changeStatus($order, OrderStatus::from($data['status']), $request->user());

        return new OrderResource($order->load(['items', 'table', 'tenant']));
    }
}
