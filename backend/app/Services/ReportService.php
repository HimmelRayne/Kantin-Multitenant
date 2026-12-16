<?php

namespace App\Services;

use App\Models\OperationalReport;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Reports\ReportAccumulator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Laporan operasional (Tahap 4): per tenant, per hari, per jam; rata-rata & median
 * waktu proses; jam tersibuk.
 *
 * Laporan rentang tanggal dihitung langsung dari tabel orders (akurat, termasuk median
 * gabungan). Tabel operational_reports adalah ARSIP rekap harian per tenant yang diisi
 * perintah `kantin:rekap-harian` setiap malam.
 */
class ReportService
{
    public const MAX_DAYS = 92;

    private string $timezone;

    public function __construct()
    {
        $this->timezone = (string) config('kantin.timezone');
    }

    /**
     * @return array{period: array<string, mixed>, totals: array<string, mixed>, tenants: list<array<string, mixed>>, daily: list<array<string, mixed>>, tenant_daily: list<array<string, mixed>>}
     */
    public function summary(User $user, string $from, string $to, ?int $tenantId = null): array
    {
        $tenants = Tenant::query()
            ->when(! $user->isPengelola(), fn ($q) => $q->whereKey($user->tenant_id ?? 0))
            ->when($tenantId !== null, fn ($q) => $q->whereKey($tenantId))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);

        $total = $this->accumulator();
        $perTenant = [];
        $perDay = [];
        $perTenantDay = [];

        foreach ($this->dates($from, $to) as $date) {
            $perDay[$date] = $this->accumulator();
        }
        foreach ($tenants as $tenant) {
            $perTenant[$tenant->id] = $this->accumulator();
        }

        $rows = Order::query()
            ->visibleTo($user)
            ->whereIn('tenant_id', $tenants->modelKeys())
            ->whereBetween('order_date', [$from, $to])
            ->select(['id', 'tenant_id', 'order_date', 'status', 'total_amount', 'paid_at', 'ready_at'])
            ->toBase()
            ->lazyById(1000, 'id');

        foreach ($rows as $row) {
            $date = substr((string) $row->order_date, 0, 10);
            $tenant = (int) $row->tenant_id;
            $total->add($row);
            $perTenant[$tenant]->add($row);
            ($perDay[$date] ??= $this->accumulator())->add($row);
            ($perTenantDay[$tenant.'|'.$date] ??= $this->accumulator())->add($row);
        }

        $tenantInfo = fn (Tenant $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'is_active' => $t->is_active];
        $byId = $tenants->keyBy('id');

        $tenantDaily = [];
        ksort($perTenantDay);
        foreach ($perTenantDay as $key => $acc) {
            [$id, $date] = explode('|', $key);
            $tenantDaily[] = ['date' => $date, 'tenant' => $tenantInfo($byId[(int) $id])] + $acc->toArray();
        }
        usort($tenantDaily, fn ($a, $b) => [$a['date'], $a['tenant']['code']] <=> [$b['date'], $b['tenant']['code']]);

        return [
            'period' => ['from' => $from, 'to' => $to, 'days' => count($perDay), 'timezone' => $this->timezone],
            'totals' => $total->toArray(),
            'tenants' => $tenants->map(fn (Tenant $t) => ['tenant' => $tenantInfo($t)] + $perTenant[$t->id]->toArray())->values()->all(),
            'daily' => collect($perDay)->map(fn (ReportAccumulator $acc, string $date) => ['date' => $date] + $acc->toArray())->values()->all(),
            'tenant_daily' => $tenantDaily,
        ];
    }

    /**
     * Simpan rekap harian semua tenant untuk satu tanggal lokal (idempoten).
     *
     * @return Collection<int, OperationalReport>
     */
    public function archiveDay(string $date): Collection
    {
        $accumulators = [];
        foreach (Tenant::query()->pluck('id') as $id) {
            $accumulators[$id] = $this->accumulator();
        }

        $rows = Order::query()
            ->where('order_date', $date)
            ->select(['id', 'tenant_id', 'status', 'total_amount', 'paid_at', 'ready_at'])
            ->toBase()
            ->lazyById(1000, 'id');
        foreach ($rows as $row) {
            ($accumulators[(int) $row->tenant_id] ??= $this->accumulator())->add($row);
        }

        return collect($accumulators)->map(function (ReportAccumulator $acc, int $tenantId) use ($date) {
            $data = $acc->toArray();

            return OperationalReport::query()->updateOrCreate(
                ['tenant_id' => $tenantId, 'report_date' => $date],
                [
                    'total_orders' => $data['total_orders'],
                    'completed_orders' => $data['completed_orders'],
                    'cancelled_orders' => $data['cancelled_orders'],
                    'expired_orders' => $data['expired_orders'],
                    'total_revenue' => $data['total_revenue'],
                    'avg_processing_seconds' => $data['avg_processing_seconds'],
                    'median_processing_seconds' => $data['median_processing_seconds'],
                    'busiest_hour' => $data['busiest_hour'],
                    'hourly_orders' => $data['hourly_orders'],
                    'generated_at' => now(),
                ],
            );
        })->values();
    }

    /**
     * @return list<string>
     */
    public function dates(string $from, string $to): array
    {
        $dates = [];
        for ($day = Carbon::parse($from); $day->lte(Carbon::parse($to)); $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }

    private function accumulator(): ReportAccumulator
    {
        return new ReportAccumulator($this->timezone);
    }
}
