<?php

namespace App\Services;

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Support\Median;
use Illuminate\Support\Collection;

/**
 * Menghitung status beban (LANCAR/RAMAI/PENUH) dan estimasi waktu tunggu tenant.
 *
 * - Pesanan aktif  = pesanan berstatus DIBAYAR atau DIMASAK.
 * - Estimasi menit = median waktu proses (paid_at -> ready_at) dari N pesanan
 *                    terakhir yang sudah SIAP_DIAMBIL; N bawaan 10.
 *
 * Status beban hanya informasi/peringatan dan tidak membatasi pemesanan.
 * Service ini didaftarkan "scoped" sehingga hasil prime() dipakai ulang dalam satu request.
 */
class TenantLoadService
{
    /** @var array<int, TenantLoad> */
    private array $cache = [];

    public function __construct(private readonly int $sampleSize = 10) {}

    /**
     * Hitung beban beberapa tenant sekaligus (1 query hitung + 1 query per tenant).
     *
     * @param  Collection<int, Tenant>  $tenants
     */
    public function prime(Collection $tenants): void
    {
        if ($tenants->isEmpty()) {
            return;
        }

        $activeCounts = Order::query()
            ->whereIn('tenant_id', $tenants->map(fn (Tenant $tenant) => $tenant->getKey())->all())
            ->whereIn('status', OrderStatus::activeValues())
            ->selectRaw('tenant_id, COUNT(*) as aggregate')
            ->groupBy('tenant_id')
            ->pluck('aggregate', 'tenant_id');

        foreach ($tenants as $tenant) {
            $this->cache[$tenant->getKey()] = $this->build(
                $tenant,
                (int) ($activeCounts[$tenant->getKey()] ?? 0),
            );
        }
    }

    public function forTenant(Tenant $tenant): TenantLoad
    {
        return $this->cache[$tenant->getKey()] ??= $this->build(
            $tenant,
            Order::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('status', OrderStatus::activeValues())
                ->count(),
        );
    }

    public function forget(?Tenant $tenant = null): void
    {
        if ($tenant === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$tenant->getKey()]);
    }

    private function build(Tenant $tenant, int $activeOrders): TenantLoad
    {
        $durations = $this->recentProcessingSeconds($tenant);
        $median = Median::of($durations);

        $estimate = $median === null
            ? $tenant->default_estimate_minutes
            : max(1, (int) ceil($median / 60));

        return new TenantLoad(
            tenantId: $tenant->getKey(),
            activeOrders: $activeOrders,
            status: LoadStatus::fromActiveCount($activeOrders, $tenant->busy_threshold, $tenant->full_threshold),
            estimatedMinutes: $estimate,
            sampleSize: count($durations),
        );
    }

    /**
     * @return list<int>
     */
    private function recentProcessingSeconds(Tenant $tenant): array
    {
        return Order::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereNotNull('paid_at')
            ->whereNotNull('ready_at')
            ->orderByDesc('ready_at')
            ->limit($this->sampleSize)
            ->get(['id', 'paid_at', 'ready_at'])
            ->map(fn (Order $order) => $order->processingSeconds())
            ->filter(fn (?int $seconds) => $seconds !== null)
            ->values()
            ->all();
    }
}
