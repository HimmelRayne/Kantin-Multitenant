<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Otorisasi kanal WebSocket privat untuk klien ber-token (desktop): POST /api/broadcasting/auth
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api',
        'middleware' => ['api', 'auth:sanctum', 'active'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'active' => EnsureAccountIsActive::class,
        ]);

        // API tidak punya halaman login: jangan redirect, biarkan menjadi 401 JSON.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Jalankan "php artisan schedule:work" (pengembangan) atau cron "schedule:run" (server).
        $schedule->command('kantin:sinkron-pembayaran')->everyMinute()->withoutOverlapping();
        // Arsip rekap harian (kemarin & kemarin lusa) setiap pukul 00.15 waktu kantin.
        $schedule->command('kantin:rekap-harian', ['--dari' => now(config('kantin.timezone'))->subDays(2)->toDateString(), '--sampai' => now(config('kantin.timezone'))->subDay()->toDateString()])
            ->dailyAt('00:15')->timezone(config('kantin.timezone'))->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua error di /api/* dikembalikan sebagai JSON (pesan detail disembunyikan bila APP_DEBUG=false).
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
