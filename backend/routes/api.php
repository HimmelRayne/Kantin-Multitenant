<?php

use App\Http\Controllers\Api\V1\Admin\MenuController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\TableController as AdminTableController;
use App\Http\Controllers\Api\V1\Admin\TenantController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Public\CatalogController;
use App\Http\Controllers\Api\V1\Public\ConfigController;
use App\Http\Controllers\Api\V1\Public\OrderController as PublicOrderController;
use App\Http\Controllers\Api\V1\Public\PaymentController as PublicPaymentController;
use App\Http\Controllers\Api\V1\Public\PushSubscriptionController;
use App\Http\Controllers\Api\V1\Public\QueueBoardController;
use App\Http\Controllers\Api\V1\Public\TableController as PublicTableController;
use App\Http\Controllers\Api\V1\Webhook\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API v1 — versi final (Tahap 1–4)
|--------------------------------------------------------------------------
| Semua URL diawali /api/v1. Dokumentasi: docs/API.md
|
| - /public/*    : web pelanggan & layar antrean, tanpa login, rate limit per sesi pelanggan
| - /auth/*      : login/logout aplikasi desktop (Sanctum Bearer token)
| - /admin/*     : aplikasi desktop, wajib login; data difilter per tenant
| - /webhooks/*  : notifikasi penyedia pembayaran (diverifikasi tanda tangan)
| Otorisasi kanal WebSocket privat: POST /api/broadcasting/auth (lihat bootstrap/app.php)
*/

Route::prefix('v1')->group(function () {
    Route::get('health', HealthController::class);

    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });

    Route::prefix('public')->middleware('throttle:public')->group(function () {
        Route::get('config', ConfigController::class);

        Route::get('tenants', [CatalogController::class, 'index']);
        Route::get('tenants/{tenant:slug}', [CatalogController::class, 'show']);

        Route::post('orders', [PublicOrderController::class, 'store'])->middleware('throttle:checkout');
        Route::get('orders/{order:public_token}', [PublicOrderController::class, 'show'])->whereUuid('order');

        Route::post('orders/{order:public_token}/payments', [PublicPaymentController::class, 'store'])
            ->middleware('throttle:checkout')->whereUuid('order');
        Route::post('orders/{order:public_token}/payments/check', [PublicPaymentController::class, 'check'])->whereUuid('order');
        Route::post('orders/{order:public_token}/cancel', [PublicPaymentController::class, 'cancel'])->whereUuid('order');
        Route::post('orders/{order:public_token}/table', [PublicTableController::class, 'link'])->whereUuid('order');

        Route::get('tables/{table:qr_token}', [PublicTableController::class, 'show']);
        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store']);
        Route::get('queue-board', QueueBoardController::class);

        // SIMULATOR SANDBOX LOKAL (bukan pembayaran nyata) — hanya APP_ENV=local
        Route::post('sandbox/payments/{reference}/pay', [PublicPaymentController::class, 'simulate']);
    });

    Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)
        ->middleware('throttle:webhook')
        ->whereIn('provider', ['sandbox', 'midtrans']);

    Route::prefix('admin')->middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        // Pengelola & staf (staf otomatis dibatasi ke tenant miliknya)
        Route::get('tenants', [TenantController::class, 'index']);
        Route::get('tenants/{tenant}', [TenantController::class, 'show']);
        Route::get('tenants/{tenant}/menus', [TenantController::class, 'menus']);

        Route::post('tenants/{tenant}/menus', [MenuController::class, 'store']);
        Route::patch('menus/{menu}', [MenuController::class, 'update']);
        Route::patch('menus/{menu}/availability', [MenuController::class, 'updateAvailability']);
        Route::delete('menus/{menu}', [MenuController::class, 'destroy']);

        Route::get('orders', [AdminOrderController::class, 'index']);
        Route::get('orders/{order}', [AdminOrderController::class, 'show']);
        Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus']);

        // Khusus pengelola (otorisasi tenant juga dicek ulang di FormRequest/policy)
        // Laporan: pengelola semua tenant, staf otomatis tenant sendiri.
        Route::get('reports', [ReportController::class, 'index']);
        Route::get('reports/export', [ReportController::class, 'export']);

        Route::middleware('role:PENGELOLA')->group(function () {
            Route::post('tenants', [TenantController::class, 'store']);
            Route::patch('tenants/{tenant}', [TenantController::class, 'update']);

            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}', [UserController::class, 'update']);

            Route::get('tables', [AdminTableController::class, 'index']);
            Route::post('tables', [AdminTableController::class, 'store']);
            Route::patch('tables/{table}', [AdminTableController::class, 'update']);
            Route::post('tables/{table}/regenerate-qr', [AdminTableController::class, 'regenerate']);

            Route::get('payments', [AdminPaymentController::class, 'index']);
            Route::post('payments/{payment}/check', [AdminPaymentController::class, 'check']);
        });
    });
});
