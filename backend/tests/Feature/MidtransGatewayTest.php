<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Adapter Midtrans diuji dengan respons tiruan (Http::fake); tidak ada request ke Midtrans sungguhan.
 */
class MidtransGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT_KEY = 'SB-Mid-server-TENANT';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payment.midtrans.server_key' => 'SB-Mid-server-GLOBAL', 'payment.midtrans.production' => false]);
        $this->tenant = Tenant::factory()->create([
            'code' => 'T05',
            'payment_provider' => 'midtrans',
            'payment_credentials' => ['server_key' => self::TENANT_KEY],
        ]);
    }

    private function newOrder(): Order
    {
        $menu = Menu::factory()->create(['tenant_id' => $this->tenant->id, 'price' => 15000]);

        return app(OrderService::class)->create(
            $this->tenant, OrderType::TAKEAWAY, [['menu_id' => $menu->id, 'quantity' => 2]], 'sesi-uji-0123456789abcdef', (string) Str::uuid(),
        )[0];
    }

    /**
     * @param  list<string>  $transactionIds  satu ID per charge berurutan (unik, seperti Midtrans asli)
     */
    private function fakeCharge(array $transactionIds = ['trx-123']): void
    {
        $sequence = Http::sequence();

        foreach ($transactionIds as $id) {
            $sequence->push([
                'status_code' => '201',
                'status_message' => 'QRIS transaction is created',
                'transaction_id' => $id,
                'gross_amount' => '30000.00',
                'payment_type' => 'qris',
                'transaction_status' => 'pending',
                'qr_string' => '00020101021226620014COM.GO-JEK.WWW0118TESTQRISSTRING',
                'actions' => [['name' => 'generate-qr-code', 'method' => 'GET', 'url' => "https://api.sandbox.midtrans.com/v2/qris/{$id}/qr-code"]],
                'expiry_time' => '2026-12-07 10:45:00',
            ]);
        }

        Http::fake(['api.sandbox.midtrans.com/v2/charge' => $sequence]);
    }

    /**
     * @return array<string, string>
     */
    private function notification(Payment $payment, string $status, string $serverKey = self::TENANT_KEY): array
    {
        $statusCode = $status === 'settlement' ? '200' : '202';

        return [
            'order_id' => $payment->merchant_reference,
            'status_code' => $statusCode,
            'gross_amount' => '30000.00',
            'transaction_status' => $status,
            'transaction_id' => 'trx-123',
            'payment_type' => 'qris',
            'settlement_time' => '2026-12-07 10:40:00',
            'signature_key' => hash('sha512', $payment->merchant_reference.$statusCode.'30000.00'.$serverKey),
        ];
    }

    public function test_charge_qris_memakai_server_key_tenant(): void
    {
        $this->fakeCharge();
        $order = $this->newOrder();

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")
            ->assertSuccessful()
            ->assertJsonPath('data.provider', 'midtrans')
            ->assertJsonPath('data.sandbox', true)
            ->assertJsonPath('data.qr_string', '00020101021226620014COM.GO-JEK.WWW0118TESTQRISSTRING')
            ->assertJsonPath('data.qr_image_url', 'https://api.sandbox.midtrans.com/v2/qris/trx-123/qr-code');

        $payment = Payment::first();
        $this->assertSame('trx-123', $payment->provider_reference);
        $this->assertSame('2026-12-07 03:45:00', $payment->expires_at->utc()->format('Y-m-d H:i:s'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode(self::TENANT_KEY.':'))
            && $r['payment_type'] === 'qris'
            && $r['transaction_details']['order_id'] === $payment->merchant_reference
            && $r['transaction_details']['gross_amount'] === 30000
            && $r['custom_expiry']['unit'] === 'minute');
    }

    public function test_webhook_settlement_bertanda_tangan_sah_menandai_dibayar(): void
    {
        $this->fakeCharge();
        $order = $this->newOrder();
        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments");
        $payload = $this->notification(Payment::first(), 'settlement');

        $this->postJson('/api/v1/webhooks/payments/midtrans', $payload)->assertOk()->assertJsonPath('status', 'processed');
        $this->assertSame(OrderStatus::DIBAYAR, $order->fresh()->status);

        $this->postJson('/api/v1/webhooks/payments/midtrans', $payload)->assertOk()->assertJsonPath('status', 'duplicate');
    }

    public function test_tanda_tangan_dengan_server_key_lain_ditolak(): void
    {
        $this->fakeCharge();
        $order = $this->newOrder();
        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments");

        $this->postJson('/api/v1/webhooks/payments/midtrans', $this->notification(Payment::first(), 'settlement', 'SB-Mid-server-GLOBAL'))
            ->assertForbidden();
        $this->assertSame(OrderStatus::MENUNGGU_BAYAR, $order->fresh()->status);
    }

    public function test_cek_status_ke_api_midtrans(): void
    {
        $this->fakeCharge();
        $order = $this->newOrder();
        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments");
        $reference = Payment::first()->merchant_reference;

        Http::fake([
            "api.sandbox.midtrans.com/v2/{$reference}/status" => Http::response([
                'status_code' => '407', 'transaction_status' => 'expire', 'transaction_id' => 'trx-123',
                'order_id' => $reference, 'gross_amount' => '30000.00', 'status_message' => 'Transaction is expired',
            ]),
        ]);

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments/check")
            ->assertOk()
            ->assertJsonPath('data.payment.status', 'KEDALUWARSA');
        $this->assertSame(PaymentStatus::KEDALUWARSA, Payment::first()->status);
    }

    public function test_qr_baru_tidak_dibuat_bila_qr_lama_ternyata_sudah_dibayar(): void
    {
        $this->fakeCharge();
        $order = $this->newOrder();
        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")->assertCreated();
        $payment = Payment::first();
        $payment->forceFill(['expires_at' => now()->addSeconds(10)])->save();

        // Pelanggan membayar di detik terakhir; webhook belum tiba saat ia meminta QR baru.
        Http::fake([
            "api.sandbox.midtrans.com/v2/{$payment->merchant_reference}/status" => Http::response([
                'status_code' => '200', 'transaction_status' => 'settlement', 'transaction_id' => 'trx-123',
                'order_id' => $payment->merchant_reference, 'gross_amount' => '30000.00',
                'settlement_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            ]),
        ]);

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")
            ->assertOk()
            ->assertJsonPath('data.status', 'BERHASIL');

        $this->assertSame(1, Payment::count());
        $this->assertSame(OrderStatus::DIBAYAR, $order->refresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/cancel'));
    }

    public function test_qr_lama_yang_masih_menunggu_dibatalkan_di_penyedia_sebelum_qr_baru(): void
    {
        $this->fakeCharge(['trx-123', 'trx-456']);
        $order = $this->newOrder();
        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")->assertCreated();
        $old = Payment::first();
        $old->forceFill(['expires_at' => now()->addSeconds(10)])->save();

        Http::fake([
            "api.sandbox.midtrans.com/v2/{$old->merchant_reference}/status" => Http::response([
                'status_code' => '201', 'transaction_status' => 'pending', 'transaction_id' => 'trx-123',
                'order_id' => $old->merchant_reference, 'gross_amount' => '30000.00',
            ]),
            "api.sandbox.midtrans.com/v2/{$old->merchant_reference}/cancel" => Http::response([
                'status_code' => '200', 'transaction_status' => 'cancel', 'transaction_id' => 'trx-123',
                'order_id' => $old->merchant_reference, 'gross_amount' => '30000.00',
            ]),
        ]);

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING');

        $this->assertSame(PaymentStatus::DIBATALKAN, $old->refresh()->status);
        $this->assertSame(2, Payment::count());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), "/v2/{$old->merchant_reference}/cancel"));
    }

    public function test_midtrans_error_menjadi_502_dan_percobaan_ditandai_gagal(): void
    {
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_message' => 'Internal error'], 500)]);
        $order = $this->newOrder();

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")->assertStatus(502);
        $this->assertSame(PaymentStatus::GAGAL, Payment::first()->status);
    }

    public function test_server_key_belum_diatur(): void
    {
        config(['payment.midtrans.server_key' => null]);
        $this->tenant->update(['payment_credentials' => null]);
        Http::fake();
        $order = $this->newOrder();

        $this->postJson("/api/v1/public/orders/{$order->public_token}/payments")->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_pengelola_mengatur_merchant_tenant_tanpa_membocorkan_server_key(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $response = $this->patchJson("/api/v1/admin/tenants/{$this->tenant->id}", [
            'payment_provider' => 'midtrans',
            'payment_merchant_id' => 'G123456',
            'payment_server_key' => 'SB-Mid-server-BARU',
        ])->assertOk()
            ->assertJsonPath('data.payment.provider', 'midtrans')
            ->assertJsonPath('data.payment.merchant_id', 'G123456')
            ->assertJsonPath('data.payment.has_credentials', true);

        $this->assertStringNotContainsString('SB-Mid-server-BARU', $response->getContent());
        $this->assertSame('SB-Mid-server-BARU', $this->tenant->fresh()->payment_credentials['server_key']);

        $this->patchJson("/api/v1/admin/tenants/{$this->tenant->id}", ['payment_provider' => 'paypal'])
            ->assertJsonValidationErrors('payment_provider');
    }
}