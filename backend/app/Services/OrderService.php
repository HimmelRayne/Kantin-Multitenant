<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Exceptions\InvalidOrderTransition;
use App\Jobs\SendOrderReadyPush;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Seluruh perubahan pesanan lewat kelas ini:
 * - create()        : checkout pelanggan (harga dari server, satu tenant, anti-duplikasi)
 * - markPaid()      : dipanggil PaymentService setelah pembayaran terverifikasi
 * - changeStatus()  : tombol staf DIMASAK / SIAP_DIAMBIL / SELESAI ("Sudah Diambil")
 * - markExpired()   : batas waktu pembayaran habis
 * - markCancelled() : pelanggan membatalkan pesanan yang belum dibayar
 * - linkTable()     : pelanggan memindai QR meja
 *
 * Event WebSocket dikirim setelah transaksi database selesai.
 */
class OrderService
{
    /** Status yang boleh diset staf lewat aplikasi desktop. */
    public const STAFF_TARGETS = [
        OrderStatus::DIMASAK,
        OrderStatus::SIAP_DIAMBIL,
        OrderStatus::SELESAI,
    ];

    /** Status yang masih boleh ditautkan ke meja. */
    public const LINKABLE = [
        OrderStatus::MENUNGGU_BAYAR,
        OrderStatus::DIBAYAR,
        OrderStatus::DIMASAK,
        OrderStatus::SIAP_DIAMBIL,
    ];

    private const TIMESTAMP_COLUMNS = [
        'DIBAYAR' => 'paid_at',
        'DIMASAK' => 'cooking_started_at',
        'SIAP_DIAMBIL' => 'ready_at',
        'SELESAI' => 'completed_at',
        'DIBATALKAN' => 'cancelled_at',
        'KEDALUWARSA' => 'expired_at',
    ];

    public function __construct(
        private readonly TenantLoadService $loads,
        private readonly ActivityLogger $activity,
        private readonly Realtime $realtime,
    ) {}

    /**
     * Membuat pesanan berstatus MENUNGGU_BAYAR.
     *
     * Bila idempotency key sudah pernah dipakai oleh sesi yang sama, pesanan lama
     * dikembalikan (created = false) sehingga checkout yang terkirim dua kali tidak
     * menghasilkan dua pesanan. Bila pelanggan sudah memindai QR meja sebelum memesan,
     * pesanan langsung ditautkan ke meja itu.
     *
     * @param  array<int, array{menu_id:int|string, quantity:int|string, note?:string|null}>  $items
     * @return array{0: Order, 1: bool} [pesanan, apakah baru dibuat]
     */
    public function create(
        Tenant $tenant,
        OrderType $type,
        array $items,
        string $customerSessionId,
        string $idempotencyKey,
        ?DiningTable $table = null,
    ): array {
        $existing = $this->findByIdempotencyKey($idempotencyKey, $customerSessionId);
        if ($existing !== null) {
            return [$existing, false];
        }

        if (! $tenant->is_active) {
            throw ValidationException::withMessages([
                'tenant_id' => 'Tenant ini sedang tidak menerima pesanan.',
            ]);
        }

        $lines = $this->priceLines($tenant, $items);
        $total = array_sum(array_column($lines, 'subtotal'));
        $estimate = $this->loads->forTenant($tenant)->estimatedMinutes;

        try {
            $order = DB::transaction(function () use ($tenant, $type, $lines, $total, $estimate, $customerSessionId, $idempotencyKey, $table) {
                // Kunci baris tenant agar nomor urut harian tidak bentrok saat checkout bersamaan.
                Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->first();

                $today = now(config('kantin.timezone'))->toDateString();
                $sequence = 1 + (int) Order::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('order_date', $today)
                    ->max('daily_sequence');

                $order = new Order([
                    'tenant_id' => $tenant->getKey(),
                    'customer_session_id' => $customerSessionId,
                    'idempotency_key' => $idempotencyKey,
                    'type' => $table !== null ? OrderType::DINE_IN : $type,
                    'table_id' => $table?->getKey(),
                ]);
                $order->forceFill([
                    'order_date' => $today,
                    'daily_sequence' => $sequence,
                    'order_number' => sprintf('%s-%03d', $tenant->code, $sequence),
                    'public_token' => (string) Str::uuid(),
                    'status' => OrderStatus::MENUNGGU_BAYAR,
                    'total_amount' => $total,
                    'estimated_minutes' => $estimate,
                    'table_linked_at' => $table !== null ? now() : null,
                ])->save();

                $order->items()->createMany($lines);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dua request dengan idempotency key yang sama tiba bersamaan.
            $existing = $this->findByIdempotencyKey($idempotencyKey, $customerSessionId);
            if ($existing !== null) {
                return [$existing, false];
            }
            throw $e;
        }

        // refresh(): muat kolom bernilai default dari database (paid_at, dll.).
        return [$order->refresh(), true];
    }

    /**
     * Menandai pesanan sudah dibayar. Aman dipanggil berulang (webhook bisa dikirim ulang).
     */
    public function markPaid(Order $order, ?CarbonInterface $paidAt = null): Order
    {
        $changed = false;

        $order = DB::transaction(function () use ($order, $paidAt, &$changed) {
            $locked = $this->lock($order);

            if (in_array($locked->status, [OrderStatus::DIBAYAR, OrderStatus::DIMASAK, OrderStatus::SIAP_DIAMBIL, OrderStatus::SELESAI], true)) {
                return $locked;
            }

            $this->assertTransition($locked, OrderStatus::DIBAYAR);

            $tenant = $locked->tenant;
            $this->loads->forget($tenant);

            $locked->forceFill([
                'status' => OrderStatus::DIBAYAR,
                'paid_at' => $paidAt ?? now(),
                // Estimasi saat dibayar menjadi dasar pengingat 1,5x ke staf.
                'estimated_minutes' => $this->loads->forTenant($tenant)->estimatedMinutes,
            ])->save();
            $changed = true;

            return $locked;
        });

        if ($changed) {
            $this->realtime->orderChanged($order);
        }

        return $order;
    }

    /**
     * Perubahan status oleh staf tenant. Ketukan ganda ke status yang sama tidak dianggap error.
     */
    public function changeStatus(Order $order, OrderStatus $target, User $actor): Order
    {
        if (! in_array($target, self::STAFF_TARGETS, true)) {
            throw InvalidOrderTransition::make($order, $target);
        }

        $changed = false;

        $order = DB::transaction(function () use ($order, $target, $actor, &$changed) {
            $locked = $this->lock($order);

            if ($locked->status === $target) {
                return $locked;
            }

            $from = $this->applyTransition($locked, $target);
            $changed = true;

            $this->activity->log('order.status_changed', $actor, $locked, [
                'order_number' => $locked->order_number,
                'from' => $from->value,
                'to' => $target->value,
            ]);

            return $locked;
        });

        if ($changed) {
            $this->realtime->orderChanged($order);

            if ($target === OrderStatus::SIAP_DIAMBIL) {
                SendOrderReadyPush::dispatch($order->id);
            }
        }

        return $order;
    }

    public function markExpired(Order $order): Order
    {
        return $this->closeUnpaid($order, OrderStatus::KEDALUWARSA);
    }

    public function markCancelled(Order $order): Order
    {
        return $this->closeUnpaid($order, OrderStatus::DIBATALKAN);
    }

    /**
     * Menautkan pesanan ke meja (QR meja). Pesanan bertaut meja dianggap DINE_IN.
     */
    public function linkTable(Order $order, DiningTable $table): Order
    {
        $order = DB::transaction(function () use ($order, $table) {
            $locked = $this->lock($order);

            if (! in_array($locked->status, self::LINKABLE, true)) {
                throw new InvalidOrderTransition("Pesanan {$locked->order_number} sudah selesai dan tidak bisa ditautkan ke meja.");
            }

            $locked->forceFill([
                'table_id' => $table->getKey(),
                'type' => OrderType::DINE_IN,
                'table_linked_at' => now(),
            ])->save();

            return $locked;
        });

        $this->realtime->orderChanged($order->setRelation('table', $table), withLoad: false);

        return $order;
    }

    private function closeUnpaid(Order $order, OrderStatus $target): Order
    {
        $changed = false;

        $order = DB::transaction(function () use ($order, $target, &$changed) {
            $locked = $this->lock($order);

            if ($locked->status === $target) {
                return $locked;
            }

            $this->applyTransition($locked, $target);
            $changed = true;

            return $locked;
        });

        if ($changed) {
            $this->realtime->orderChanged($order, withLoad: false);
        }

        return $order;
    }

    /**
     * @return OrderStatus status sebelum diubah
     */
    private function applyTransition(Order $locked, OrderStatus $target): OrderStatus
    {
        $this->assertTransition($locked, $target);
        $from = $locked->status;

        $locked->forceFill([
            'status' => $target,
            self::TIMESTAMP_COLUMNS[$target->value] => now(),
        ])->save();

        $this->loads->forget();

        return $from;
    }

    /**
     * Harga, nama, dan subtotal diambil dari database, bukan dari input pelanggan.
     *
     * @param  array<int, array{menu_id:int|string, quantity:int|string, note?:string|null}>  $items
     * @return list<array{menu_id:int, menu_name:string, unit_price:int, quantity:int, note:?string, subtotal:int}>
     */
    private function priceLines(Tenant $tenant, array $items): array
    {
        $menuIds = array_values(array_unique(array_map(fn (array $item) => (int) $item['menu_id'], $items)));

        $menus = Menu::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('id', $menuIds)
            ->get()
            ->keyBy('id');

        $errors = [];
        foreach (array_values($items) as $index => $item) {
            $menu = $menus->get((int) $item['menu_id']);

            if ($menu === null) {
                $errors["items.$index.menu_id"] = 'Menu tidak ditemukan di tenant ini. Satu pesanan hanya boleh dari satu tenant.';
            } elseif (! $menu->is_available) {
                $errors["items.$index.menu_id"] = "Menu \"{$menu->name}\" sedang habis.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(function (array $item) use ($menus) {
            $menu = $menus->get((int) $item['menu_id']);
            $quantity = (int) $item['quantity'];
            $note = trim((string) ($item['note'] ?? ''));

            return [
                'menu_id' => $menu->getKey(),
                'menu_name' => $menu->name,
                'unit_price' => $menu->price,
                'quantity' => $quantity,
                'note' => $note === '' ? null : $note,
                'subtotal' => $menu->price * $quantity,
            ];
        }, array_values($items));
    }

    private function findByIdempotencyKey(string $key, string $customerSessionId): ?Order
    {
        $order = Order::query()->where('idempotency_key', $key)->first();

        if ($order !== null && ! hash_equals($order->customer_session_id, $customerSessionId)) {
            abort(409, 'Kode transaksi sudah dipakai. Muat ulang halaman lalu coba lagi.');
        }

        return $order;
    }

    private function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function assertTransition(Order $order, OrderStatus $target): void
    {
        if (! $order->status->canTransitionTo($target)) {
            throw InvalidOrderTransition::make($order, $target);
        }
    }
}
