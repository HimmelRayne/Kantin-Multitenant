<?php

namespace App\Jobs;

use App\Contracts\PushSender;
use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\PushSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;

/**
 * Web Push "Pesanan siap diambil" ke semua browser milik sesi pelanggan pemesan.
 * Halaman status pesanan & layar antrean tetap menjadi cadangan bila push gagal.
 */
class SendOrderReadyPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $orderId) {}

    public function handle(PushSender $sender): void
    {
        $order = Order::query()->with('tenant')->find($this->orderId);
        if ($order === null || $order->status !== OrderStatus::SIAP_DIAMBIL) {
            return;
        }

        $subscriptions = PushSubscription::query()
            ->where('customer_session_id', $order->customer_session_id)
            ->get();

        $payload = [
            'title' => "Pesanan {$order->order_number} siap diambil",
            'body' => 'Silakan ambil di '.$order->tenant->name.'.',
            'url' => '/pesanan/'.$order->public_token,
            'tag' => 'order-'.$order->id,
        ];

        if ($subscriptions->isEmpty()) {
            $this->record($order, NotificationStatus::GAGAL, $payload, 'Pelanggan belum mengaktifkan notifikasi.');

            return;
        }

        foreach ($subscriptions as $subscription) {
            $result = $sender->send($subscription, $payload);

            if ($result->success) {
                $subscription->forceFill(['last_used_at' => now()])->save();
                $this->record($order, NotificationStatus::TERKIRIM, $payload);
            } else {
                $this->record($order, NotificationStatus::GAGAL, $payload, $result->reason);
                if ($result->subscriptionExpired) {
                    $subscription->delete();
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(Order $order, NotificationStatus $status, array $payload, ?string $error = null): void
    {
        OrderNotification::create([
            'order_id' => $order->id,
            'type' => NotificationType::SIAP_DIAMBIL,
            'channel' => NotificationChannel::WEB_PUSH,
            'status' => $status,
            'payload' => $payload,
            'error_message' => $error === null ? null : Str::limit($error, 250, ''),
            'sent_at' => $status === NotificationStatus::TERKIRIM ? now() : null,
        ]);
    }
}
