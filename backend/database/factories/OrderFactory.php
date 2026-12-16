<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Hanya untuk pengujian. Pembuatan pesanan sungguhan dilakukan service layer (Tahap 2).
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = ++self::$sequence;

        return [
            'tenant_id' => Tenant::factory(),
            'table_id' => null,
            'order_date' => now()->toDateString(),
            'daily_sequence' => $sequence,
            'order_number' => 'TST-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            'public_token' => (string) Str::uuid(),
            'customer_session_id' => Str::random(32),
            'type' => OrderType::TAKEAWAY,
            'status' => OrderStatus::MENUNGGU_BAYAR,
            'total_amount' => 15000,
        ];
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(function () use ($status) {
            $paidAt = now()->subMinutes(5);

            return match ($status) {
                OrderStatus::MENUNGGU_BAYAR => ['status' => $status],
                OrderStatus::DIBAYAR => ['status' => $status, 'paid_at' => $paidAt],
                OrderStatus::DIMASAK => ['status' => $status, 'paid_at' => $paidAt, 'cooking_started_at' => now()->subMinutes(3)],
                default => ['status' => $status, 'paid_at' => $paidAt],
            };
        });
    }

    /**
     * Pesanan yang sudah SIAP_DIAMBIL dengan durasi proses tertentu (detik).
     */
    public function readyAfter(int $seconds, ?Carbon $readyAt = null): static
    {
        return $this->state(function () use ($seconds, $readyAt) {
            $readyAt ??= now();

            return [
                'status' => OrderStatus::SIAP_DIAMBIL,
                'paid_at' => $readyAt->copy()->subSeconds($seconds),
                'cooking_started_at' => $readyAt->copy()->subSeconds((int) ($seconds / 2)),
                'ready_at' => $readyAt,
            ];
        });
    }
}
