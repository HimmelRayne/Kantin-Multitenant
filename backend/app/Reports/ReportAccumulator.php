<?php

namespace App\Reports;

use App\Enums\OrderStatus;
use App\Support\Median;
use Illuminate\Support\Carbon;

/**
 * Menjumlahkan metrik operasional dari baris pesanan satu per satu (hemat memori).
 *
 * Definisi metrik (dipakai laporan desktop, ekspor CSV, dan arsip operational_reports):
 * - total_orders      : semua pesanan yang dibuat (termasuk yang tidak dibayar)
 * - paid_orders       : pesanan yang lunas dan tidak ditutup (DIBAYAR, DIMASAK, SIAP_DIAMBIL, SELESAI)
 * - total_revenue     : jumlah total_amount paid_orders (pembayaran terlambat atas pesanan
 *                       KEDALUWARSA/DIBATALKAN tidak dihitung karena harus dikembalikan)
 * - processing        : detik dari dibayar (paid_at) sampai siap diambil (ready_at)
 * - hourly_orders     : paid_orders per jam dibayar (zona waktu kantin), indeks 0-23
 */
final class ReportAccumulator
{
    private const PAID = ['DIBAYAR', 'DIMASAK', 'SIAP_DIAMBIL', 'SELESAI'];

    public int $totalOrders = 0;

    public int $paidOrders = 0;

    public int $completedOrders = 0;

    public int $cancelledOrders = 0;

    public int $expiredOrders = 0;

    public int $totalRevenue = 0;

    /** @var list<int> */
    private array $durations = [];

    /** @var array<int, int> */
    private array $hourly;

    /** Zona waktu penyimpanan kolom timestamp (config app.timezone, bawaan UTC). */
    private readonly string $storageTimezone;

    public function __construct(private readonly string $timezone)
    {
        $this->hourly = array_fill(0, 24, 0);
        $this->storageTimezone = (string) config('app.timezone', 'UTC');
    }

    /**
     * @param  object{status: string, total_amount: int|string, paid_at: ?string, ready_at: ?string}  $row
     */
    public function add(object $row): void
    {
        $status = $row->status instanceof OrderStatus ? $row->status->value : (string) $row->status;
        $this->totalOrders++;

        match ($status) {
            'SELESAI' => $this->completedOrders++,
            'DIBATALKAN' => $this->cancelledOrders++,
            'KEDALUWARSA' => $this->expiredOrders++,
            default => null,
        };

        if ($row->paid_at === null || ! in_array($status, self::PAID, true)) {
            return;
        }

        $this->paidOrders++;
        $this->totalRevenue += (int) $row->total_amount;

        $paidAt = Carbon::parse($row->paid_at, $this->storageTimezone);
        $this->hourly[(int) $paidAt->copy()->setTimezone($this->timezone)->format('G')]++;

        if ($row->ready_at !== null) {
            $seconds = (int) $paidAt->diffInSeconds(Carbon::parse($row->ready_at, $this->storageTimezone), true);
            $this->durations[] = $seconds;
        }
    }

    public function busiestHour(): ?int
    {
        $max = max($this->hourly);

        return $max > 0 ? (int) array_search($max, $this->hourly, true) : null;
    }

    public function averageSeconds(): ?int
    {
        return $this->durations === [] ? null : (int) round(array_sum($this->durations) / count($this->durations));
    }

    public function medianSeconds(): ?int
    {
        $median = Median::of($this->durations);

        return $median === null ? null : (int) round($median);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'total_orders' => $this->totalOrders,
            'paid_orders' => $this->paidOrders,
            'completed_orders' => $this->completedOrders,
            'cancelled_orders' => $this->cancelledOrders,
            'expired_orders' => $this->expiredOrders,
            'total_revenue' => $this->totalRevenue,
            'average_order_value' => $this->paidOrders > 0 ? (int) round($this->totalRevenue / $this->paidOrders) : 0,
            'processed_orders' => count($this->durations),
            'avg_processing_seconds' => $this->averageSeconds(),
            'median_processing_seconds' => $this->medianSeconds(),
            'busiest_hour' => $this->busiestHour(),
            'hourly_orders' => array_values($this->hourly),
        ];
    }
}
