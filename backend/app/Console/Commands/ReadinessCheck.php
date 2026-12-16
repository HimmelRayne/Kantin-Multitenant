<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pemeriksaan kesiapan sebelum operasional/deployment (Tahap 4).
 * Keluar dengan kode 1 bila ada pemeriksaan GAGAL; PERINGATAN tidak menggagalkan.
 */
class ReadinessCheck extends Command
{
    protected $signature = 'kantin:cek-kesiapan';

    protected $description = 'Periksa konfigurasi, database, WebSocket, Web Push, dan pembayaran sebelum dipakai';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    public function handle(): int
    {
        $production = app()->environment('production');

        $this->check('APP_KEY terisi', filled(config('app.key')), 'Jalankan php artisan key:generate');
        $this->check('APP_DEBUG mati di produksi', ! ($production && config('app.debug')), 'Set APP_DEBUG=false', ! $production);

        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
            $this->check('Koneksi database', true);
            $this->check('Migrasi lengkap', Schema::hasTable('operational_reports') && Schema::hasTable('jobs'),
                'Jalankan php artisan migrate');
            $this->check('Akun pengelola ada', User::query()->where('role', 'PENGELOLA')->where('is_active', true)->exists(),
                'Jalankan php artisan db:seed');
            $active = Tenant::query()->where('is_active', true)->count();
            $this->check("Tenant aktif ({$active})", $active > 0, 'Tambah tenant dari aplikasi desktop', true);
        } catch (Throwable $e) {
            $this->check('Koneksi database', false, $e->getMessage());
        }

        $this->check('WebSocket (BROADCAST_CONNECTION=reverb)', config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key')),
            'Jalankan php artisan reverb:install; tanpa ini klien memakai polling', true);
        $this->check('Kunci VAPID Web Push', filled(config('kantin.push.public_key')) && filled(config('kantin.push.private_key')),
            'Jalankan php artisan kantin:vapid', true);

        $customerUrl = (string) config('kantin.customer_url');
        $this->check('KANTIN_CUSTOMER_URL memakai HTTPS', str_starts_with($customerUrl, 'https://'),
            'Web Push & kamera QR di HP butuh HTTPS; isi alamat https web pelanggan', ! $production);

        $provider = (string) config('payment.default');
        $this->check("Penyedia pembayaran bawaan: {$provider}", ! ($production && $provider === 'sandbox'),
            'Simulator sandbox bukan pembayaran nyata; gunakan PAYMENT_PROVIDER=midtrans di produksi', ! $production);
        if (! $dbOk) {
            return $this->finish();
        }
        $sandboxTenants = Tenant::query()->where('payment_provider', 'sandbox')->pluck('code')->all();
        $this->check('Tidak ada tenant ber-penyedia sandbox', ! ($production && $sandboxTenants !== []),
            'Tenant memakai simulator: '.implode(', ', $sandboxTenants), ! $production);
        if ($provider === 'midtrans' || Tenant::query()->where('payment_provider', 'midtrans')->exists()) {
            $withoutKey = Tenant::query()->where('is_active', true)
                ->where(fn ($q) => $q->where('payment_provider', 'midtrans')
                    ->when($provider === 'midtrans', fn ($q) => $q->orWhereNull('payment_provider')))
                ->get()->filter(fn (Tenant $t) => blank($t->payment_credentials['server_key'] ?? null))
                ->pluck('code')->all();
            $this->check('Server key Midtrans tersedia', filled(config('payment.midtrans.server_key')) || $withoutKey === [],
                'Isi MIDTRANS_SERVER_KEY atau server key per tenant: '.implode(', ', $withoutKey));
            $this->check('Mode Midtrans: '.(config('payment.midtrans.production') ? 'PRODUCTION (uang nyata)' : 'sandbox'),
                ! ($production && ! config('payment.midtrans.production')), 'Set MIDTRANS_PRODUCTION=true saat siap menerima uang nyata', true);
        }

        return $this->finish();
    }

    private function finish(): int
    {
        $this->table(['Status', 'Pemeriksaan', 'Saran'], $this->rows);
        $failed = count(array_filter($this->rows, fn ($r) => $r[0] === 'GAGAL'));
        $failed === 0 ? $this->info('Siap dipakai.') : $this->error("{$failed} pemeriksaan gagal.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $label, bool $ok, string $hint = '', bool $warningOnly = false): void
    {
        $this->rows[] = [$ok ? 'OK' : ($warningOnly ? 'PERINGATAN' : 'GAGAL'), $label, $ok ? '' : $hint];
    }
}
