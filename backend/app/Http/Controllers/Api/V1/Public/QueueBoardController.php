<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;

/**
 * Data layar antrean publik: nomor pesanan yang sedang dimasak dan siap diambil, per tenant.
 * Pembaruan seketika lewat kanal WebSocket publik "queue-board".
 */
class QueueBoardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $tenants = Tenant::query()->active()->orderBy('code')->get(['id', 'code', 'name']);

        $orders = Order::query()
            ->with('table:id,number')
            ->whereIn('tenant_id', $tenants->modelKeys())
            ->where('order_date', now(config('kantin.timezone'))->toDateString())
            ->whereIn('status', [OrderStatus::DIMASAK->value, OrderStatus::SIAP_DIAMBIL->value])
            ->orderBy('ready_at')
            ->orderBy('paid_at')
            ->get(['id', 'tenant_id', 'table_id', 'order_number', 'status', 'paid_at', 'ready_at'])
            ->groupBy('tenant_id');

        $entry = fn (Order $o) => [
            'order_number' => $o->order_number,
            'table_number' => $o->table?->number,
        ];

        return response()->json([
            'data' => $tenants->map(function (Tenant $tenant) use ($orders, $entry) {
                $list = $orders->get($tenant->id, collect());

                return [
                    'tenant' => ['id' => $tenant->id, 'code' => $tenant->code, 'name' => $tenant->name],
                    'cooking' => $list->where('status', OrderStatus::DIMASAK)->values()->map($entry),
                    'ready' => $list->where('status', OrderStatus::SIAP_DIAMBIL)->values()->map($entry),
                ];
            })->values(),
            'meta' => ['generated_at' => now()->toIso8601String()],
        ]);
    }
}
