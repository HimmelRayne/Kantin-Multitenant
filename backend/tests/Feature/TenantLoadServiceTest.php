<?php

namespace Tests\Feature;

use App\Enums\LoadStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\TenantLoadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantLoadServiceTest extends TestCase
{
    use RefreshDatabase;

    private function loadFor(Tenant $tenant): \App\Services\TenantLoad
    {
        return (new TenantLoadService(10))->forTenant($tenant);
    }

    private function makeActiveOrders(Tenant $tenant, int $count): void
    {
        Order::factory()->count($count)->status(OrderStatus::DIBAYAR)->create(['tenant_id' => $tenant->id]);
    }

    public function test_status_beban_mengikuti_ambang_bawaan(): void
    {
        $tenant = Tenant::factory()->create();

        $this->assertSame(LoadStatus::LANCAR, $this->loadFor($tenant)->status);

        $this->makeActiveOrders($tenant, 4);
        $this->assertSame(LoadStatus::LANCAR, $this->loadFor($tenant)->status);

        $this->makeActiveOrders($tenant, 1); // total 5
        $this->assertSame(LoadStatus::RAMAI, $this->loadFor($tenant)->status);

        $this->makeActiveOrders($tenant, 5); // total 10
        $load = $this->loadFor($tenant);
        $this->assertSame(LoadStatus::PENUH, $load->status);
        $this->assertSame(10, $load->activeOrders);
    }

    public function test_ambang_dapat_diubah_per_tenant(): void
    {
        $tenant = Tenant::factory()->create(['busy_threshold' => 2, 'full_threshold' => 3]);
        $this->makeActiveOrders($tenant, 3);

        $this->assertSame(LoadStatus::PENUH, $this->loadFor($tenant)->status);
    }

    public function test_hanya_dibayar_dan_dimasak_dihitung_aktif(): void
    {
        $tenant = Tenant::factory()->create();
        Order::factory()->status(OrderStatus::DIBAYAR)->create(['tenant_id' => $tenant->id]);
        Order::factory()->status(OrderStatus::DIMASAK)->create(['tenant_id' => $tenant->id]);
        Order::factory()->create(['tenant_id' => $tenant->id]); // MENUNGGU_BAYAR
        Order::factory()->readyAfter(300)->create(['tenant_id' => $tenant->id]); // SIAP_DIAMBIL

        $this->assertSame(2, $this->loadFor($tenant)->activeOrders);
    }

    public function test_beban_tenant_lain_tidak_tercampur(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $this->makeActiveOrders($b, 10);

        $service = new TenantLoadService(10);
        $service->prime(collect([$a, $b]));

        $this->assertSame(0, $service->forTenant($a)->activeOrders);
        $this->assertSame(LoadStatus::PENUH, $service->forTenant($b)->status);
    }

    public function test_estimasi_memakai_median_10_pesanan_terakhir(): void
    {
        $tenant = Tenant::factory()->create(['default_estimate_minutes' => 10]);

        // Tanpa riwayat: pakai nilai bawaan tenant.
        $this->assertSame(10, $this->loadFor($tenant)->estimatedMinutes);

        // 2 pesanan lama yang sangat lambat (tidak ikut 10 terakhir).
        Order::factory()->readyAfter(3600, now()->subDays(2))->create(['tenant_id' => $tenant->id]);
        Order::factory()->readyAfter(3600, now()->subDays(2))->create(['tenant_id' => $tenant->id]);

        // 10 pesanan terbaru: 5 x 4 menit dan 5 x 8 menit -> median 6 menit.
        foreach (range(1, 5) as $i) {
            Order::factory()->readyAfter(240, now()->subMinutes($i))->create(['tenant_id' => $tenant->id]);
            Order::factory()->readyAfter(480, now()->subMinutes($i + 10))->create(['tenant_id' => $tenant->id]);
        }

        $load = $this->loadFor($tenant);
        $this->assertSame(6, $load->estimatedMinutes);
        $this->assertSame(10, $load->sampleSize);
    }
}
