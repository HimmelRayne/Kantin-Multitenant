<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Alur status pesanan oleh staf: DIBAYAR -> DIMASAK -> SIAP_DIAMBIL -> SELESAI ("Sudah Diambil").
 */
class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $stafA;

    private User $stafB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create(['code' => 'A01', 'default_estimate_minutes' => 10]);
        $this->tenantB = Tenant::factory()->create(['code' => 'B01']);
        $this->stafA = User::factory()->staf($this->tenantA)->create();
        $this->stafB = User::factory()->staf($this->tenantB)->create();
    }

    private function newOrder(Tenant $tenant, bool $paid = true): Order
    {
        $menu = Menu::factory()->create(['tenant_id' => $tenant->id, 'price' => 12000]);
        $service = app(OrderService::class);

        [$order] = $service->create(
            $tenant,
            OrderType::DINE_IN,
            [['menu_id' => $menu->id, 'quantity' => 2, 'note' => 'tanpa sambal']],
            'sesi-uji-0123456789abcdef',
            (string) Str::uuid(),
        );

        return $paid ? $service->markPaid($order) : $order;
    }

    private function setStatus(Order $order, string $status)
    {
        return $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => $status]);
    }

    public function test_pesanan_baru_masuk_antrean_setelah_dibayar(): void
    {
        $order = $this->newOrder($this->tenantA, paid: false);
        Sanctum::actingAs($this->stafA);

        $this->getJson('/api/v1/admin/orders')->assertOk()->assertJsonCount(0, 'data');

        app(OrderService::class)->markPaid($order);

        $this->getJson('/api/v1/admin/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'DIBAYAR')
            ->assertJsonPath('data.0.type', 'DINE_IN')
            ->assertJsonPath('data.0.table', null)
            ->assertJsonPath('data.0.items.0.note', 'tanpa sambal')
            ->assertJsonPath('data.0.estimated_minutes', 10)
            ->assertJsonPath('data.0.is_late', false);
    }

    public function test_alur_status_lengkap_sampai_sudah_diambil(): void
    {
        $order = $this->newOrder($this->tenantA);
        Sanctum::actingAs($this->stafA);

        $this->setStatus($order, 'DIMASAK')->assertOk()
            ->assertJsonPath('data.status', 'DIMASAK')
            ->assertJsonPath('data.cooking_started_at', fn ($v) => $v !== null);
        $this->setStatus($order, 'SIAP_DIAMBIL')->assertOk()
            ->assertJsonPath('data.ready_at', fn ($v) => $v !== null);
        $this->setStatus($order, 'SELESAI')->assertOk()
            ->assertJsonPath('data.completed_at', fn ($v) => $v !== null);

        $this->assertSame(3, \App\Models\ActivityLog::where('action', 'order.status_changed')->count());
        $this->getJson('/api/v1/admin/orders')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/orders?scope=today')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'SELESAI');
    }

    public function test_transisi_yang_melompat_ditolak(): void
    {
        $paid = $this->newOrder($this->tenantA);
        $unpaid = $this->newOrder($this->tenantA, paid: false);
        Sanctum::actingAs($this->stafA);

        $this->setStatus($paid, 'SELESAI')->assertStatus(409);
        $this->setStatus($unpaid, 'DIMASAK')->assertStatus(409);
        $this->setStatus($paid, 'DIBAYAR')->assertUnprocessable();
        $this->setStatus($paid, 'DIBATALKAN')->assertUnprocessable();

        $this->assertSame(OrderStatus::DIBAYAR, $paid->fresh()->status);
    }

    public function test_ketukan_ganda_tidak_menimbulkan_error(): void
    {
        $order = $this->newOrder($this->tenantA);
        Sanctum::actingAs($this->stafA);

        $this->setStatus($order, 'DIMASAK')->assertOk();
        $this->setStatus($order, 'DIMASAK')->assertOk();

        $this->assertSame(1, \App\Models\ActivityLog::where('action', 'order.status_changed')->count());
    }

    public function test_staf_tidak_bisa_melihat_atau_mengubah_pesanan_tenant_lain(): void
    {
        $order = $this->newOrder($this->tenantA);
        Sanctum::actingAs($this->stafB);

        $this->getJson('/api/v1/admin/orders')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/admin/orders/{$order->id}")->assertNotFound();
        $this->setStatus($order, 'DIMASAK')->assertNotFound();
        $this->assertSame(OrderStatus::DIBAYAR, $order->fresh()->status);
    }

    public function test_pengelola_memantau_tetapi_tidak_mengubah_status(): void
    {
        $orderA = $this->newOrder($this->tenantA);
        $this->newOrder($this->tenantB);
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $this->getJson('/api/v1/admin/orders')->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/admin/orders?tenant_id={$this->tenantA->id}")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tenant.code', 'A01');
        $this->setStatus($orderA, 'DIMASAK')->assertForbidden();
    }

    public function test_pengingat_saat_melewati_1_5_kali_estimasi(): void
    {
        $order = $this->newOrder($this->tenantA); // estimasi 10 menit -> pengingat setelah 15 menit
        Sanctum::actingAs($this->stafA);

        $this->travel(14)->minutes();
        $this->getJson('/api/v1/admin/orders')->assertJsonPath('data.0.is_late', false);

        $this->travel(2)->minutes();
        $this->getJson('/api/v1/admin/orders')->assertJsonPath('data.0.is_late', true);

        $this->setStatus($order, 'DIMASAK');
        $this->getJson('/api/v1/admin/orders')->assertJsonPath('data.0.is_late', true);

        $this->setStatus($order, 'SIAP_DIAMBIL');
        $this->getJson('/api/v1/admin/orders')->assertJsonPath('data.0.is_late', false);
    }

    public function test_perintah_simulasi_bayar(): void
    {
        $order = $this->newOrder($this->tenantA, paid: false);
        $other = $this->newOrder($this->tenantB, paid: false);

        $this->artisan('kantin:simulasi-bayar', ['nomor' => $order->order_number])->assertSuccessful();
        $this->assertSame(OrderStatus::DIBAYAR, $order->fresh()->status);
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $other->fresh()->status);

        $this->artisan('kantin:simulasi-bayar', ['--semua' => true])->assertSuccessful();
        $this->assertSame(OrderStatus::DIBAYAR, $other->fresh()->status);

        $this->artisan('kantin:simulasi-bayar', ['nomor' => 'X99-001'])->assertFailed();
    }

    public function test_simulasi_bayar_ditolak_di_production(): void
    {
        $order = $this->newOrder($this->tenantA, paid: false);
        $this->app['env'] = 'production';

        $this->artisan('kantin:simulasi-bayar', ['nomor' => $order->order_number])->assertFailed();
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->fresh()->status);
    }
}
