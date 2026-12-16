<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan operasional. Pengelola: semua tenant (opsional filter tenant_id);
 * staf: otomatis hanya tenant sendiri.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        [$from, $to, $tenantId] = $this->filters($request);

        return response()->json(['data' => $this->reports->summary($request->user(), $from, $to, $tenantId)]);
    }

    /**
     * CSV untuk Excel (pemisah ";" dan koma desimal, sesuai Excel berbahasa Indonesia; UTF-8 dengan BOM).
     * type=tenant (bawaan) | daily (per tenant per hari) | hourly (per jam).
     */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to, $tenantId] = $this->filters($request);
        $type = $request->validate(['type' => ['nullable', Rule::in(['tenant', 'daily', 'hourly'])]])['type'] ?? 'tenant';
        $report = $this->reports->summary($request->user(), $from, $to, $tenantId);

        $minutes = fn (?int $s) => $s === null ? '' : number_format($s / 60, 1, ',', '');
        $metricHeaders = ['Total pesanan', 'Lunas', 'Selesai', 'Dibatalkan', 'Kedaluwarsa', 'Pendapatan (Rp)',
            'Rata-rata per pesanan (Rp)', 'Rata-rata proses (menit)', 'Median proses (menit)', 'Jam tersibuk'];
        $metrics = fn (array $r) => [$r['total_orders'], $r['paid_orders'], $r['completed_orders'], $r['cancelled_orders'],
            $r['expired_orders'], $r['total_revenue'], $r['average_order_value'], $minutes($r['avg_processing_seconds']),
            $minutes($r['median_processing_seconds']), $r['busiest_hour'] === null ? '' : sprintf('%02d.00', $r['busiest_hour'])];

        $rows = match ($type) {
            'daily' => array_merge(
                [array_merge(['Tanggal', 'Kode', 'Tenant'], $metricHeaders)],
                array_map(fn ($r) => array_merge([$r['date'], $r['tenant']['code'], $r['tenant']['name']], $metrics($r)), $report['tenant_daily']),
            ),
            'hourly' => array_merge(
                [array_merge(['Jam'], array_map(fn ($t) => $t['tenant']['code'], $report['tenants']), ['Semua tenant'])],
                array_map(fn (int $h) => array_merge(
                    [sprintf('%02d.00-%02d.59', $h, $h)],
                    array_map(fn ($t) => $t['hourly_orders'][$h], $report['tenants']),
                    [$report['totals']['hourly_orders'][$h]],
                ), range(0, 23)),
            ),
            default => array_merge(
                [array_merge(['Kode', 'Tenant'], $metricHeaders)],
                array_map(fn ($r) => array_merge([$r['tenant']['code'], $r['tenant']['name']], $metrics($r)), $report['tenants']),
                [array_merge(['', 'SEMUA TENANT'], $metrics($report['totals']))],
            ),
        };

        $filename = sprintf('laporan-kantin-%s-%s_%s.csv', $type, $from, $to);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: string, 1: string, 2: ?int}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
        ]);

        $days = Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) + 1;
        if ($days > ReportService::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Rentang laporan maksimal '.ReportService::MAX_DAYS.' hari.']);
        }

        $tenantId = isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
        $user = $request->user();
        if ($tenantId !== null && ! $user->canAccessTenant($tenantId)) {
            abort(404);
        }

        return [$data['from'], $data['to'], $tenantId];
    }
}
