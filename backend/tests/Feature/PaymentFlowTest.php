<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Events\OrderStatusChanged;
use App\Events\TenantLoadChanged;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Payments\PaymentGatewayManager;
use App\Payments\SandboxGateway;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Alur pembayaran memakai SIMULATOR SANDBOX LOKAL (bukan pembayaran nyata).
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'sesi-uji-0123456789abcdef';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['code' => 'T01']);
    }

    private function newOrder(): Order
    {
        $menu = Menu::factory()->create(['tenant_id' => $this->tenant->id, 'price' => 15000]);

        return app(OrderService::class)->create(
            $this->tenant, OrderType::TAKEAWAY, [['menu_id' => $menu->id, 'quantity' => 2]], self::SESSION, (string) Str::uuid(),
        )[0];
    }

    private function payUrl(Order $order, string $suffix = ''): string
    {
        return "/api/v1/public/orders/{$order->public_token}/payments{$suffix}";
    }

    private function sandbox(): SandboxGateway
    {
        return app(PaymentGatewayManager::class)->driver('sandbox');
    }

    public function test_membuat_qr_sandbox_dan_memakai_ulang_qr_yang_masih_berlaku(): void
    {
        $order = $this->newOrder();

        $first = $this->postJson($this->payUrl($order))
            ->assertSuccessful()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.provider', 'sandbox')
            ->assertJsonPath('data.sandbox', true)
            ->assertJsonPath('data.amount', 30000)
            ->json('data');

        $this->assertStringStartsWith('SANDBOX-KANTIN|', $first['qr_string']);
        $this->assertNotNull($first['expires_at']);

        $this->postJson($this->payUrl($order))->assertSuccessful()->assertJsonPath('data.reference', $first['reference']);
        $this->assertSame(1, Payment::count());
    }

    public function test_simulasi_sandbox_menandai_pesanan_dibayar_dan_mengirim_event(): void
    {
        Event::fake([OrderStatusChanged::class, TenantLoadChanged::class]);
        $order = $this->newOrder();
        $reference = $this->postJson($this->payUrl($order))->json('data.reference');

        $this->postJson("/api/v1/public/sandbox/payments/{$reference}/pay")
            ->assertOk()
            ->assertJsonPath('result', 'processed');

        $this->assertSame(OrderStatus::DIBAYAR, $order->fresh()->status);
        $payment = Payment::first();
        $this->assertSame(PaymentStatus::BERHASIL, $payment->status);
        $this->assertNotNull($payment->paid_at);

        Event::assertDispatched(OrderStatusChanged::class, fn ($e) => $e->order->id === $order->id && $e->broadcastWith()['status'] === 'DIBAYAR');
        Event::assertDispatched(TenantLoadChanged::class);

        // Webhook dikirim ulang -> tidak diproses dua kali.
        $this->postJson("/api/v1/public/sandbox/payments/{$reference}/pay")->assertJsonPath('result', 'duplicate');
        $this->assertSame(1, PaymentWebhookEvent::where('signature_valid', true)->count());
    }

    public function test_webhook_bertanda_tangan_palsu_ditolak_tanpa_menghalangi_webhook_asli(): void
    {
        $order = $this->newOrder();
        $this->postJson($this->payUrl($order));
        $payload = $this->sandbox()->buildNotification(Payment::first());

        $this->postJson('/api/v1/webhooks/payments/sandbox', [...$payload, 'signature' => str_repeat('0', 64)])
            ->assertForbidden();
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->fresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', ['signature_valid' => false]);

        $this->postJson('/api/v1/webhooks/payments/sandbox', $payload)->assertOk()->assertJsonPath('status', 'processed');
        $this->assertSame(OrderStatus::DIBAYAR, $order->fresh()->status);
    }

    public function test_nominal_webhook_yang_tidak_cocok_diabaikan(): void
    {
        $order = $this->newOrder();
        $this->postJson($this->payUrl($order));
        $payment = Payment::first();
        $payment->amount = 1000; // tidak disimpan; hanya untuk membuat payload bernominal lain
        $payload = $this->sandbox()->buildNotification($payment);

        $this->postJson('/api/v1/webhooks/payments/sandbox', $payload)->assertOk()->assertJsonPath('status', 'ignored');
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_webhook_untuk_transaksi_tidak_dikenal(): void
    {
        $this->postJson('/api/v1/webhooks/payments/sandbox', ['order_id' => 'KNT-TIDAK-ADA'])->assertNotFound();
        $this->postJson('/api/v1/webhooks/payments/paypal', ['order_id' => 'x'])->assertNotFound();
    }

    public function test_pesanan_yang_sudah_dibayar_tidak_bisa_membuat_qr_lagi(): void
    {
        $order = $this->newOrder();
        $reference = $this->postJson($this->payUrl($order))->json('data.reference');
        $this->postJson("/api/v1/public/sandbox/payments/{$reference}/pay");

        $this->postJson($this->payUrl($order))->assertStatus(409);
    }

    public function test_qr_kedaluwarsa_diganti_qr_baru(): void
    {
        $order = $this->newOrder();
        $old = $this->postJson($this->payUrl($order))->json('data.reference');

        $this->travel(16)->minutes();
        $new = $this->postJson($this->payUrl($order))->assertSuccessful()->json('data.reference');

        $this->assertNotSame($old, $new);
        $this->assertSame(PaymentStatus::KEDALUWARSA, Payment::where('merchant_reference', $old)->first()->status);
    }

    public function test_batas_waktu_pembayaran_pesanan_habis(): void
    {
        $order = $this->newOrder();
        $this->travel(31)->minutes();

        $this->postJson($this->payUrl($order))->assertStatus(409);
        $this->assertSame(OrderStatus::KEDALUWARSA, $order->fresh()->status);
    }

    public function test_pelanggan_membatalkan_pesanan_yang_belum_dibayar(): void
    {
        $order = $this->newOrder();
        $this->postJson($this->payUrl($order));

        $url = "/api/v1/public/orders/{$order->public_token}/cancel";

        // Sesi lain (atau tanpa sesi) tidak boleh membatalkan pesanan orang lain.
        $this->postJson($url, [], ['X-Customer-Session' => 'sesi-lain-0000000000'])->assertForbidden();
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->refresh()->status);

        $this->postJson($url, [], ['X-Customer-Session' => self::SESSION])
            ->assertOk()
            ->assertJsonPath('data.status', 'DIBATALKAN');
        $this->assertSame(PaymentStatus::DIBATALKAN, Payment::first()->status);

        $this->postJson($url, [], ['X-Customer-Session' => self::SESSION])->assertStatus(409);
    }

    public function test_cek_status_oleh_pelanggan(): void
    {
        $order = $this->newOrder();
        $this->postJson($this->payUrl($order));

        $this->postJson($this->payUrl($order, '/check'))
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'PENDING')
            ->assertJsonPath('data.order.status', 'MENUNGGU_BAYAR');
    }

    public function test_sinkronisasi_terjadwal_mengedaluwarsakan_qr_dan_pesanan(): void
    {
        $withQr = $this->newOrder();
        $this->postJson($this->payUrl($withQr));
        $withoutQr = $this->newOrder();

        $this->travel(17)->minutes();
        $this->artisan('kantin:sinkron-pembayaran')->assertSuccessful();
        $this->assertSame(PaymentStatus::KEDALUWARSA, Payment::first()->status);
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $withQr->fresh()->status);

        $this->travel(15)->minutes();
        $this->artisan('kantin:sinkron-pembayaran')->assertSuccessful();
        $this->assertSame(OrderStatus::KEDALUWARSA, $withQr->fresh()->status);
        $this->assertSame(OrderStatus::KEDALUWARSA, $withoutQr->fresh()->status);
    }

    public function test_pembayaran_yang_terlambat_ditandai_perlu_pengembalian_dana(): void
    {
        $order = $this->newOrder();
        $reference = $this->postJson($this->payUrl($order))->json('data.reference');
        app(OrderService::class)->markExpired($order);

        $this->postJson("/api/v1/public/sandbox/payments/{$reference}/pay")->assertOk();

        $this->assertSame(OrderStatus::KEDALUWARSA, $order->fresh()->status);
        $this->assertSame(PaymentStatus::BERHASIL, Payment::first()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.late_success']);

        Sanctum::actingAs(User::factory()->pengelola()->create());
        $this->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonPath('data.0.needs_refund', true)
            ->assertJsonPath('data.0.order.order_number', $order->order_number);
    }

    public function test_simulator_sandbox_ditolak_di_luar_lokal(): void
    {
        $order = $this->newOrder();
        $reference = $this->postJson($this->payUrl($order))->json('data.reference');
        $this->app['env'] = 'production';

        $this->postJson("/api/v1/public/sandbox/payments/{$reference}/pay")->assertNotFound();
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->fresh()->status);
    }

    public function test_status_pembayaran_hanya_untuk_pengelola(): void
    {
        $order = $this->newOrder();
        $this->postJson($this->payUrl($order));

        Sanctum::actingAs(User::factory()->staf($this->tenant)->create());
        $this->getJson('/api/v1/admin/payments')->assertForbidden();

        Sanctum::actingAs(User::factory()->pengelola()->create());
        $this->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'PENDING')
            ->assertJsonPath('data.0.tenant.code', 'T01');
    }
}
