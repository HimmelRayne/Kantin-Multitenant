<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dikirim setiap status/meja pesanan berubah.
 *
 * Kanal:
 * - private-tenant.{id}   : aplikasi desktop staf & pengelola (perlu login)
 * - order.{public_token}  : halaman status pelanggan (token rahasia milik pelanggan)
 * - queue-board           : layar antrean publik
 *
 * Payload sengaja minimal dan tidak memuat public_token, ID sesi, atau harga;
 * klien memuat ulang detail lewat REST API.
 */
class OrderStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->order->tenant_id),
            new Channel('order.'.$this->order->public_token),
            new Channel('queue-board'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'tenant_id' => $this->order->tenant_id,
            'status' => $this->order->status->value,
            'table_number' => $this->order->table?->number,
            'updated_at' => $this->order->updated_at?->toIso8601String(),
        ];
    }
}
