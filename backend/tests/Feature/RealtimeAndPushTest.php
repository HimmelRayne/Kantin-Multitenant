<?php

namespace Tests\Feature;

use App\Broadcasting\TenantChannel;
use App\Contracts\PushSender;
use App\Enums\NotificationStatus;
use App\Enums\OrderType;
use App\Events\OrderStatusChanged;
use App\Events\TenantLoadChanged;
use App\Models\Menu;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Push\PushResult;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class RealtimeAndPushTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'sesi-uji-0123456789abcdef';

    private Tenant $tenant;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['code' => 'T01']);
        $this->staf = User::factory()->staf($this->tenant)->create();
    }

    private function paidOrder(): Order
    {
        $menu = Menu::factory()->create(['tenant_id' => $this->tenant->id]);
        $service = app(OrderService::class);
        [$order] = $service->create($this->tenant, OrderType::TAKEAWAY, [['menu_id' => $menu->id, 'quantity' => 1]], self::SESSION, (string) Str::uuid());

        return $service->markPaid($order);
    }

    private function fakePush(PushResult $result): object
    {
        $fake = new class($result) implements PushSender
        {
            /** @var list<array{0: PushSubscription, 1: array<string, mixed>}> */
            public array $sent = [];

            public function __construct(private PushResult $result) {}

            public function send(PushSubscription $subscription, array $payload): PushResult
            {
                $this->sent[] = [$subscription, $payload];

                return $this->result;
            }
        };
        $this->app->instance(PushSender::class, $fake);

        return $fake;
    }

    private function subscribe(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('X-Customer-Session', self::SESSION)->postJson('/api/v1/public/push-subscriptions', [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'BKey-public', 'auth' => 'auth-secret'],
            'content_encoding' => 'aes128gcm',
        ]);
    }

    public function test_perubahan_status_dikirim_ke_tiga_kanal_tanpa_data_rahasia(): void
    {
        $order = $this->paidOrder();
        Event::fake([OrderStatusChanged::class, TenantLoadChanged::class]);
        Sanctum::actingAs($this->staf);

        $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'DIMASAK'])->assertOk();

        Event::assertDispatched(OrderStatusChanged::class, function (OrderStatusChanged $event) use ($order) {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());
            $payload = $event->broadcastWith();

            return $channels === ["private-tenant.{$this->tenant->id}", "order.{$order->public_token}", 'queue-board']
                && $payload['status'] === 'DIMASAK'
                && array_keys($payload) === ['order_id', 'order_number', 'tenant_id', 'status', 'table_number', 'updated_at'];
        });
        Event::assertDispatched(TenantLoadChanged::class, fn ($e) => $e->broadcastWith()['tenant_id'] === $this->tenant->id);
    }

    public function test_server_websocket_mati_tidak_menggagalkan_perubahan_status(): void
    {
        $order = $this->paidOrder();
        Event::listen(OrderStatusChanged::class, fn () => throw new RuntimeException('Reverb tidak berjalan'));
        Sanctum::actingAs($this->staf);

        $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'DIMASAK'])
            ->assertOk()
            ->assertJsonPath('data.status', 'DIMASAK');
    }

    public function test_otorisasi_kanal_privat_tenant(): void
    {
        $channel = new TenantChannel;
        $lain = Tenant::factory()->create();

        $this->assertTrue($channel->join($this->staf, $this->tenant->id));
        $this->assertFalse($channel->join($this->staf, $lain->id));
        $this->assertTrue($channel->join(User::factory()->pengelola()->create(), $lain->id));
        $this->assertFalse($channel->join(User::factory()->staf($this->tenant)->inactive()->create(), $this->tenant->id));
    }

    public function test_konfigurasi_publik_untuk_klien(): void
    {
        $this->getJson('/api/v1/public/config')
            ->assertOk()
            ->assertJsonPath('data.payment.provider', 'sandbox')
            ->assertJsonPath('data.payment.sandbox', true)
            ->assertJsonPath('data.realtime', null)
            ->assertJsonPath('data.push', null);

        config([
            'broadcasting.default' => 'reverb',
            'kantin.realtime.key' => 'kunci-publik',
            'kantin.push.public_key' => 'BPublicVapid',
        ]);

        $response = $this->getJson('/api/v1/public/config')
            ->assertJsonPath('data.realtime.key', 'kunci-publik')
            ->assertJsonPath('data.push.vapid_public_key', 'BPublicVapid');
        $this->assertStringNotContainsString('secret', strtolower($response->getContent()));
    }

    public function test_langganan_push_disimpan_dan_divalidasi(): void
    {
        $this->subscribe()->assertCreated();
        $this->subscribe()->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->subscribe('https://evil.example.com/collect')->assertJsonValidationErrors('endpoint');
        $this->subscribe('http://fcm.googleapis.com/fcm/send/x')->assertJsonValidationErrors('endpoint');

        $this->defaultHeaders = []; // kirim tanpa header sesi
        $this->postJson('/api/v1/public/push-subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
            'keys' => ['p256dh' => 'a', 'auth' => 'b'],
        ])->assertJsonValidationErrors('customer_session');
    }

    public function test_push_terkirim_saat_pesanan_siap_diambil(): void
    {
        $fake = $this->fakePush(PushResult::ok());
        $this->subscribe();
        $order = $this->paidOrder();
        Sanctum::actingAs($this->staf);

        $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'DIMASAK']);
        $this->assertCount(0, $fake->sent);

        $this->patchJson("/api/v1/admin/orders/{$order->id}/status", ['status' => 'SIAP_DIAMBIL']);

        $this->assertCount(1, $fake->sent);
        [, $payload] = $fake->sent[0];
        $this->assertStringContainsString($order->order_number, $payload['title']);
        $this->assertSame('/pesanan/'.$order->public_token, $payload['url']);
        $this->assertSame(1, OrderNotification::where('status', NotificationStatus::TERKIRIM->value)->count());
    }

    public function test_langganan_kedaluwarsa_dihapus(): void
    {
        $this->fakePush(PushResult::failed('410 Gone', expired: true));
        $this->subscribe();
        $order = $this->paidOrder();
        $service = app(OrderService::class);

        $order = $service->changeStatus($order, \App\Enums\OrderStatus::DIMASAK, $this->staf);
        $service->changeStatus($order, \App\Enums\OrderStatus::SIAP_DIAMBIL, $this->staf);

        $this->assertSame(0, PushSubscription::count());
        $this->assertSame(1, OrderNotification::where('status', NotificationStatus::GAGAL->value)->count());
    }

    public function test_tanpa_langganan_dicatat_gagal(): void
    {
        $this->fakePush(PushResult::ok());
        $order = $this->paidOrder();
        $service = app(OrderService::class);

        $order = $service->changeStatus($order, \App\Enums\OrderStatus::DIMASAK, $this->staf);
        $service->changeStatus($order, \App\Enums\OrderStatus::SIAP_DIAMBIL, $this->staf);

        $this->assertDatabaseHas('notifications', ['order_id' => $order->id, 'status' => 'GAGAL']);
    }
}
