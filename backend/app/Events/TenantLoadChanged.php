<?php

namespace App\Events;

use App\Services\TenantLoad;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Status beban tenant berubah (katalog pelanggan & dashboard pengelola).
 */
class TenantLoadChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly TenantLoad $load) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel('tenant-load')];
    }

    public function broadcastAs(): string
    {
        return 'tenant.load';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tenant_id' => $this->load->tenantId,
            'load' => [
                'status' => $this->load->status->value,
                'active_orders' => $this->load->activeOrders,
                'estimated_minutes' => $this->load->estimatedMinutes,
            ],
        ];
    }
}
