<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\OperationalReport;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Laporan operasional Tahap 4: per tenant, per hari, per jam, waktu proses, jam tersibuk, ekspor, arsip.
 * Semua waktu di bawah dalam UTC; zona kantin Asia/Jakarta (UTC+7).
 */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['kantin.timezone' => 'Asia/Jakarta']);
        $this->travelTo(Carbon::parse('2026-12-10 05:00:00', 'UTC'));

        $this->tenantA = Tenant::factory()->create(['code' => 'A01', 'name' => 'Tenant A']);
        $this->tenantB = Tenant::factory()->create(['code' => 'B01', 'name' => 'Tenant B']);

        // Tenant A, 10 Desember
        $this->order($this->tenantA, '2026-12-10', OrderStatus::SELESAI, 20000, '2026-12-10 03:00:00', 600);       // 10.00 WIB
        $this->order($this->tenantA, '2026-12-10', OrderStatus::SIAP_DIAMBIL, 15000, '2026-12-10 03:30:00', 1200); // 10.30 WIB
        $this->order($this->tenantA, '2026-12-10', OrderStatus::DIBAYAR, 10000, '2026-12-10 04:00:00');            // 11.00 WIB
        $this->order($this->tenantA, '2026-12-10', OrderStatus::KEDALUWARSA, 5000);                                // tidak dibayar
        $this->order($this->tenantA, '2026-12-10', OrderStatus::KEDALUWARSA, 7000, '2026-12-10 04:30:00');         // bayar terlambat: bukan pendapatan
        // Tenant A, 9 Desember
        $this->order($this->tenantA, '2026-12-09', OrderStatus::SELESAI, 12000, '2026-12-09 05:00:00', 300);       // 12.00 WIB
        // Tenant B, 10 Desember
        $this->order($this->tenantB, '2026-12-10', OrderStatus::SELESAI, 30000, '2026-12-10 06:00:00', 900);       // 13.00 WIB
        // Di luar rentang
        $this->order($this->tenantB, '2026-12-01', OrderStatus::SELESAI, 99000, '2026-12-01 06:00:00', 60);
    }

    private function order(Tenant $tenant, string $date, OrderStatus $status, int $total, ?string $paidAt = null, ?int $processSeconds = null): Order
    {
        $paid = $paidAt ? Carbon::parse($paidAt, 'UTC') : null;

        return Order::factory()->for($tenant)->create([
            'order_date' => $date,
            'status' => $status,
            'total_amount' => $total,
            'paid_at' => $paid,
            'ready_at' => $paid && $processSeconds ? $paid->copy()->addSeconds($processSeconds) : null,
        ]);
    }

    public function test_pengelola_mendapat_laporan_semua_tenant(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $data = $this->getJson('/api/v1/admin/reports?from=2026-12-09&to=2026-12-10')->assertOk()->json('data');

        $this->assertSame(['from' => '2026-12-09', 'to' => '2026-12-10', 'days' => 2, 'timezone' => 'Asia/Jakarta'], $data['period']);

        $totals = $data['totals'];
        $this->assertSame(7, $totals['total_orders']);
        $this->assertSame(5, $totals['paid_orders']);
        $this->assertSame(3, $totals['completed_orders']);
        $this->assertSame(2, $totals['expired_orders']);
        $this->assertSame(87000, $totals['total_revenue']);
        $this->assertSame(17400, $totals['average_order_value']);
        $this->assertSame(4, $totals['processed_orders']);
        $this->assertSame(750, $totals['avg_processing_seconds']);      // (600+1200+300+900)/4
        $this->assertSame(750, $totals['median_processing_seconds']);   // (600+900)/2
        $this->assertSame(10, $totals['busiest_hour']);
        $this->assertSame(2, $totals['hourly_orders'][10]);
        $this->assertSame(1, $totals['hourly_orders'][13]);
        $this->assertSame(5, array_sum($totals['hourly_orders']));

        $this->assertSame(['A01', 'B01'], array_column(array_column($data['tenants'], 'tenant'), 'code'));
        $a = $data['tenants'][0];
        $this->assertSame([6, 57000, 700, 600], [$a['total_orders'], $a['total_revenue'], $a['avg_processing_seconds'], $a['median_processing_seconds']]);

        $this->assertSame(['2026-12-09', '2026-12-10'], array_column($data['daily'], 'date'));
        $this->assertSame([1, 6], array_column($data['daily'], 'total_orders'));
        $this->assertCount(3, $data['tenant_daily']);
    }

    public function test_filter_tenant_dan_hari_tanpa_pesanan(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $data = $this->getJson("/api/v1/admin/reports?from=2026-12-08&to=2026-12-10&tenant_id={$this->tenantB->id}")
            ->assertOk()->json('data');

        $this->assertCount(1, $data['tenants']);
        $this->assertSame(30000, $data['totals']['total_revenue']);
        $this->assertSame([0, 0, 1], array_column($data['daily'], 'total_orders'));
        $this->assertNull($data['daily'][0]['avg_processing_seconds']);
        $this->assertNull($data['daily'][0]['busiest_hour']);
    }

    public function test_staf_hanya_melihat_tenant_sendiri(): void
    {
        Sanctum::actingAs(User::factory()->staf($this->tenantA)->create());

        $data = $this->getJson('/api/v1/admin/reports?from=2026-12-09&to=2026-12-10')->assertOk()->json('data');
        $this->assertSame(['A01'], array_column(array_column($data['tenants'], 'tenant'), 'code'));
        $this->assertSame(57000, $data['totals']['total_revenue']);

        $this->getJson("/api/v1/admin/reports?from=2026-12-09&to=2026-12-10&tenant_id={$this->tenantB->id}")->assertNotFound();
        $this->get("/api/v1/admin/reports/export?from=2026-12-09&to=2026-12-10&tenant_id={$this->tenantB->id}")->assertNotFound();
    }

    public function test_validasi_rentang_tanggal(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $this->getJson('/api/v1/admin/reports?from=2026-12-10&to=2026-12-09')->assertStatus(422)->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/admin/reports?from=2026-01-01&to=2026-12-31')->assertStatus(422)->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/admin/reports?from=10-12-2026&to=2026-12-10')->assertStatus(422)->assertJsonValidationErrors('from');
        $this->getJson('/api/v1/admin/reports?from=2026-12-09&to=2026-12-10&tenant_id=999')->assertStatus(422);
    }

    public function test_laporan_wajib_login(): void
    {
        $this->getJson('/api/v1/admin/reports?from=2026-12-09&to=2026-12-10')->assertUnauthorized();
    }

    public function test_ekspor_csv_untuk_excel(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $response = $this->get('/api/v1/admin/reports/export?from=2026-12-09&to=2026-12-10');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-kantin-tenant-2026-12-09_2026-12-10.csv', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertStringStartsWith('Kode;Tenant;"Total pesanan"', $lines[0]);
        $this->assertStringStartsWith('A01;"Tenant A";6;4;2;0;2;57000;14250;11,7;10,0;10.00', $lines[1]);
        $this->assertStringStartsWith(';"SEMUA TENANT";7;5;3;0;2;87000', $lines[3]);

        $daily = $this->get('/api/v1/admin/reports/export?from=2026-12-09&to=2026-12-10&type=daily')->streamedContent();
        $this->assertSame(4, count(array_filter(explode("\n", trim($daily)))));   // header + 3 baris tenant-hari

        $hourly = $this->get('/api/v1/admin/reports/export?from=2026-12-09&to=2026-12-10&type=hourly')->streamedContent();
        $hourlyLines = array_values(array_filter(explode("\n", trim($hourly))));
        $this->assertCount(25, $hourlyLines);
        $this->assertSame('10.00-10.59;2;0;2', $hourlyLines[11]);
    }

    public function test_arsip_rekap_harian_idempoten(): void
    {
        $this->artisan('kantin:rekap-harian', ['--tanggal' => '2026-12-10'])->assertSuccessful();
        $this->artisan('kantin:rekap-harian', ['--tanggal' => '2026-12-10'])->assertSuccessful();

        $this->assertSame(2, OperationalReport::count());
        $a = OperationalReport::where('tenant_id', $this->tenantA->id)->first();
        $this->assertSame(5, $a->total_orders);
        $this->assertSame(1, $a->completed_orders);
        $this->assertSame(2, $a->expired_orders);
        $this->assertSame(45000, $a->total_revenue);
        $this->assertSame(900, $a->avg_processing_seconds);
        $this->assertSame(900, $a->median_processing_seconds);
        $this->assertSame(10, $a->busiest_hour);
        $this->assertCount(24, $a->hourly_orders);

        $this->artisan('kantin:rekap-harian', ['--tanggal' => 'kemarin'])->assertExitCode(2);
    }
}
