<?php

namespace App\Services;

use App\Events\OrderStatusChanged;
use App\Events\TenantLoadChanged;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengirim event WebSocket. Dipanggil SETELAH transaksi database selesai, dan
 * kegagalan server WebSocket (mis. Reverb mati) tidak boleh menggagalkan proses
 * pesanan: klien tetap punya polling sebagai cadangan.
 */
class Realtime
{
    public function __construct(private readonly TenantLoadService $loads) {}

    public function orderChanged(Order $order, bool $withLoad = true): void
    {
        $order->loadMissing('table');
        $this->dispatch(new OrderStatusChanged($order));

        if ($withLoad) {
            $tenant = Tenant::query()->find($order->tenant_id);
            if ($tenant !== null) {
                $this->loads->forget($tenant);
                $this->dispatch(new TenantLoadChanged($this->loads->forTenant($tenant)));
            }
        }
    }

    private function dispatch(object $event): void
    {
        try {
            event($event);
        } catch (Throwable $e) {
            Log::warning('Broadcast WebSocket gagal; klien memakai polling.', [
                'event' => $event::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
