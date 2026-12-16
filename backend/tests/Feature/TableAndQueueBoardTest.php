<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TableAndQueueBoardTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'sesi-uji-0123456789abcdef';

    private Tenant $tenant;

    private Menu $menu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['code' => 'T01']);
        $this->menu = Menu::factory()->create(['tenant_id' => $this->tenant->id, 'price' => 10000]);
    }

    private function newOrder(string $session = self::SESSION): Order
    {
        return app(OrderService::class)->create(
            $this->tenant, OrderType::TAKEAWAY, [['menu_id' => $this->menu->id, 'quantity' => 1]], $session, (string) Str::uuid(),
        )[0];
    }

    private function orderWithStatus(OrderStatus $status): Order
    {
        $order = app(OrderService::class)->markPaid($this->newOrder());
        $staf = User::factory()->staf($this->tenant)->create();
        foreach ([OrderStatus::DIMASAK, OrderStatus::SIAP_DIAMBIL, OrderStatus::SELESAI] as $next) {
            if ($order->status === $status) {
                break;
            }
            $order = app(OrderService::class)->changeStatus($order, $next, $staf);
        }

        return $order;
    }

    public function test_pengelola_mengelola_meja_dan_qr(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $created = $this->postJson('/api/v1/admin/tables', ['number' => 'm13'])
            ->assertCreated()
            ->assertJsonPath('data.number', 'M13')
            ->assertJsonPath('data.is_active', true)
            ->json('data');
        $this->assertStringEndsWith('/meja/'.$created['qr_token'], $created['qr_url']);

        $this->postJson('/api/v1/admin/tables', ['number' => 'M13'])->assertJsonValidationErrors('number');

        $regenerated = $this->postJson("/api/v1/admin/tables/{$created['id']}/regenerate-qr")->assertOk()->json('data.qr_token');
        $this->assertNotSame($created['qr_token'], $regenerated);
        $this->getJson("/api/v1/public/tables/{$created['qr_token']}")->assertNotFound();
        $this->getJson("/api/v1/public/tables/{$regenerated}")->assertOk()->assertJsonPath('data.number', 'M13');

        $this->patchJson("/api/v1/admin/tables/{$created['id']}", ['is_active' => false])->assertOk();
        $this->getJson("/api/v1/public/tables/{$regenerated}")->assertNotFound();

        $this->getJson('/api/v1/admin/tables')->assertOk()->assertJsonPath('meta.catalog_url', config('kantin.customer_url'));
    }

    public function test_staf_tidak_dapat_mengelola_meja(): void
    {
        Sanctum::actingAs(User::factory()->staf($this->tenant)->create());

        $this->getJson('/api/v1/admin/tables')->assertForbidden();
        $this->postJson('/api/v1/admin/tables', ['number' => 'M99'])->assertForbidden();
    }

    public function test_pelanggan_menautkan_pesanan_ke_meja(): void
    {
        $table = DiningTable::factory()->create(['number' => 'M01']);
        $order = $this->newOrder();
        $url = "/api/v1/public/orders/{$order->public_token}/table";

        $this->withHeader('X-Customer-Session', 'sesi-lain-0123456789abcdef')
            ->postJson($url, ['qr_token' => $table->qr_token])->assertForbidden();

        $this->withHeader('X-Customer-Session', self::SESSION)
            ->postJson($url, ['qr_token' => 'token-salah'])->assertNotFound();

        $this->withHeader('X-Customer-Session', self::SESSION)
            ->postJson($url, ['qr_token' => $table->qr_token])
            ->assertOk()
            ->assertJsonPath('data.table_number', 'M01')
            ->assertJsonPath('data.type', 'DINE_IN')
            ->assertJsonPath('data.effective_type', 'DINE_IN');
    }

    public function test_pesanan_selesai_tidak_bisa_ditautkan(): void
    {
        $table = DiningTable::factory()->create();
        $order = $this->orderWithStatus(OrderStatus::SELESAI);

        $this->withHeader('X-Customer-Session', self::SESSION)
            ->postJson("/api/v1/public/orders/{$order->public_token}/table", ['qr_token' => $table->qr_token])
            ->assertStatus(409);
    }

    public function test_checkout_setelah_memindai_qr_meja_langsung_tertaut(): void
    {
        $table = DiningTable::factory()->create(['number' => 'M07']);
        $payload = [
            'tenant_id' => $this->tenant->id,
            'type' => 'TAKEAWAY',
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['menu_id' => $this->menu->id, 'quantity' => 1]],
            'table_token' => $table->qr_token,
        ];

        $this->withHeader('X-Customer-Session', self::SESSION)->postJson('/api/v1/public/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.table_number', 'M07')
            ->assertJsonPath('data.type', 'DINE_IN');

        $payload['idempotency_key'] = (string) Str::uuid();
        $payload['table_token'] = 'tidak-ada';
        $this->withHeader('X-Customer-Session', self::SESSION)->postJson('/api/v1/public/orders', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('table_token');
    }

    public function test_layar_antrean_menampilkan_nomor_dimasak_dan_siap(): void
    {
        $cooking = $this->orderWithStatus(OrderStatus::DIMASAK);
        $ready = $this->orderWithStatus(OrderStatus::SIAP_DIAMBIL);
        $this->orderWithStatus(OrderStatus::SELESAI);
        app(OrderService::class)->markPaid($this->newOrder());
        Tenant::factory()->inactive()->create();

        $response = $this->getJson('/api/v1/public/queue-board')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tenant.code', 'T01')
            ->assertJsonCount(1, 'data.0.cooking')
            ->assertJsonPath('data.0.cooking.0.order_number', $cooking->order_number)
            ->assertJsonCount(1, 'data.0.ready')
            ->assertJsonPath('data.0.ready.0.order_number', $ready->order_number);

        $this->assertStringNotContainsString($cooking->public_token, $response->getContent());
    }
}
