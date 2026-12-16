<?php

namespace App\Providers;

use App\Contracts\PushSender;
use App\Payments\PaymentGatewayManager;
use App\Push\WebPushSender;
use App\Services\TenantLoadService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // "scoped": satu instance per request, sehingga hasil hitung beban dipakai ulang.
        $this->app->scoped(TenantLoadService::class, fn () => new TenantLoadService(
            (int) config('kantin.estimate_sample_size', 10),
        ));

        $this->app->singleton(PaymentGatewayManager::class);
        $this->app->bind(PushSender::class, WebPushSender::class);
    }

    public function boot(): void
    {
        // Di lokal/testing: tangkap lazy loading & atribut yang hilang lebih awal.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Pastikan cache beban tidak terbawa ke request berikutnya dalam proses yang sama
        // (mis. beberapa request di dalam satu feature test).
        Event::listen(RequestHandled::class, function () {
            if ($this->app->resolved(TenantLoadService::class)) {
                $this->app->make(TenantLoadService::class)->forget();
            }
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Login: maksimal 5 percobaan per menit per kombinasi username + IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::lower((string) $request->input('username')).'|'.$request->ip()
        ));

        // Publik: banyak pelanggan bisa berbagi satu IP (Wi-Fi kampus/NAT), jadi batas
        // utama per sesi pelanggan, ditambah batas longgar per IP.
        RateLimiter::for('public', function (Request $request) {
            $session = Str::limit((string) $request->header('X-Customer-Session'), 64, '');

            return [
                Limit::perMinute(60)->by('session:'.($session !== '' ? $session : $request->ip())),
                Limit::perMinute(1200)->by('ip:'.$request->ip()),
            ];
        });

        // Checkout: membatasi spam pesanan per sesi; batas per IP longgar karena NAT kampus.
        RateLimiter::for('checkout', function (Request $request) {
            $session = Str::limit((string) $request->header('X-Customer-Session'), 64, '');

            return [
                Limit::perMinute(10)->by('checkout-session:'.($session !== '' ? $session : $request->ip())),
                Limit::perMinute(300)->by('checkout-ip:'.$request->ip()),
            ];
        });

        // Webhook penyedia pembayaran: longgar, per IP.
        RateLimiter::for('webhook', fn (Request $request) => Limit::perMinute(300)->by('webhook:'.$request->ip()));

        // API admin: per pengguna yang login.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by(
            (string) ($request->user()?->getAuthIdentifier() ?? $request->ip())
        ));
    }
}
