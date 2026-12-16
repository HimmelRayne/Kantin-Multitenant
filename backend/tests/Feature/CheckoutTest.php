<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'sesi-uji-0123456789abcdef';

    private Tenant $tenant;

    private Menu $nasi;

    private Menu $teh;

    private Menu $habis;

    private Menu $menuTenantLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'T01']);
        $this->nasi = Menu::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Nasi Rames', 'price' => 15000]);
        $this->teh = Menu::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Es Teh', 'price' => 4000]);
        $this->habis = Menu::factory()->unavailable()->create(['tenant_id' => $this->tenant->id, 'price' => 5000]);

        $lain = Tenant::factory()->create(['code' => 'T02']);
        $this->menuTenantLain = Menu::factory()->create(['tenant_id' => $lain->id, 'price' => 10000]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'tenant_id' => $this->tenant->id,
            'type' => 'TAKEAWAY',
            'idempotency_key' => (string) Str::uuid(),
            'items' => [
                ['menu_id' => $this->nasi->id, 'quantity' => 2, 'note' => 'pedas, tanpa timun'],
                ['menu_id' => $this->teh->id, 'quantity' => 1],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function checkout(array $payload, string $session = self::SESSION): TestResponse
    {
        return $this->withHeader('X-Customer-Session', $session)->postJson('/api/v1/public/orders', $payload);
    }

    public function test_checkout_memakai_harga_dari_server(): void
    {
        $payload = $this->payload(['total_amount' => 1]);
        $payload['items'][0]['unit_price'] = 1; // upaya manipulasi harga, harus diabaikan

        $this->checkout($payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'MENUNGGU_BAYAR')
            ->assertJsonPath('data.order_number', 'T01-001')
            ->assertJsonPath('data.total_amount', 34000)
            ->assertJsonPath('data.items.0.unit_price', 15000)
            ->assertJsonPath('data.items.0.note', 'pedas, tanpa timun')
            ->assertJsonPath('data.type', 'TAKEAWAY')
            ->assertJsonMissingPath('data.customer_session_id')
            ->assertJsonMissingPath('data.idempotency_key');

        $this->assertDatabaseHas('order_items', ['menu_id' => $this->nasi->id, 'unit_price' => 15000, 'subtotal' => 30000]);
    }

    public function test_nomor_pesanan_berurutan_per_tenant(): void
    {
        $this->checkout($this->payload())->assertJsonPath('data.order_number', 'T01-001');
        $this->checkout($this->payload())->assertJsonPath('data.order_number', 'T01-002');
        $this->checkout($this->payload([
            'tenant_id' => $this->menuTenantLain->tenant_id,
            'items' => [['menu_id' => $this->menuTenantLain->id, 'quantity' => 1]],
        ]))->assertJsonPath('data.order_number', 'T02-001');
    }

    public function test_checkout_ganda_dengan_kunci_sama_tidak_membuat_pesanan_baru(): void
    {
        $payload = $this->payload();

        $first = $this->checkout($payload)->assertCreated()->json('data.public_token');
        $second = $this->checkout($payload)->assertOk()->json('data.public_token');

        $this->assertSame($first, $second);
        $this->assertSame(1, Order::count());
    }

    public function test_kunci_transaksi_milik_sesi_lain_ditolak(): void
    {
        $payload = $this->payload();
        $this->checkout($payload)->assertCreated();

        $this->checkout($payload, 'sesi-lain-0123456789abcdef')->assertStatus(409);
        $this->assertSame(1, Order::count());
    }

    public function test_menu_tenant_lain_dan_menu_habis_ditolak(): void
    {
        $this->checkout($this->payload(['items' => [
            ['menu_id' => $this->nasi->id, 'quantity' => 1],
            ['menu_id' => $this->menuTenantLain->id, 'quantity' => 1],
        ]]))->assertUnprocessable()->assertJsonValidationErrors('items.1.menu_id');

        $this->checkout($this->payload(['items' => [['menu_id' => $this->habis->id, 'quantity' => 1]]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.menu_id');

        $this->assertSame(0, Order::count());
    }

    public function test_tenant_nonaktif_tidak_menerima_pesanan(): void
    {
        $this->tenant->update(['is_active' => false]);

        $this->checkout($this->payload())->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    }

    public function test_validasi_input_checkout(): void
    {
        $this->postJson('/api/v1/public/orders', $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('customer_session');

        $this->checkout($this->payload(['type' => 'DELIVERY']))->assertJsonValidationErrors('type');
        $this->checkout($this->payload(['items' => []]))->assertJsonValidationErrors('items');
        $this->checkout($this->payload(['idempotency_key' => 'bukan-uuid']))->assertJsonValidationErrors('idempotency_key');
        $this->checkout($this->payload(['items' => [['menu_id' => $this->nasi->id, 'quantity' => 0]]]))
            ->assertJsonValidationErrors('items.0.quantity');
        $this->checkout($this->payload(['items' => [['menu_id' => $this->nasi->id, 'quantity' => 21]]]))
            ->assertJsonValidationErrors('items.0.quantity');
        $this->checkout($this->payload(['items' => [['menu_id' => $this->nasi->id, 'quantity' => 1, 'note' => str_repeat('a', 201)]]]))
            ->assertJsonValidationErrors('items.0.note');
        $this->checkout($this->payload(['items' => [
            ['menu_id' => $this->nasi->id, 'quantity' => 1],
            ['menu_id' => $this->nasi->id, 'quantity' => 2],
        ]]))->assertJsonValidationErrors('items.0.menu_id');

        $this->assertSame(0, Order::count());
    }

    public function test_halaman_status_publik(): void
    {
        $token = $this->checkout($this->payload())->json('data.public_token');

        $this->getJson("/api/v1/public/orders/{$token}")
            ->assertOk()
            ->assertJsonPath('data.order_number', 'T01-001')
            ->assertJsonPath('data.tenant.slug', $this->tenant->slug)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonMissingPath('data.customer_session_id');

        $this->getJson('/api/v1/public/orders/'.Str::uuid())->assertNotFound();
        $this->getJson('/api/v1/public/orders/123')->assertNotFound();
    }

    public function test_checkout_dibatasi_rate_limit_per_sesi(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->checkout($this->payload())->assertCreated();
        }

        $this->checkout($this->payload())->assertTooManyRequests();
    }
}
