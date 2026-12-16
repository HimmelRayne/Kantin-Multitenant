<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

/**
 * Membuat pasangan kunci VAPID untuk Web Push dan menuliskannya ke .env bila belum ada.
 */
class GenerateVapidKeys extends Command
{
    protected $signature = 'kantin:vapid {--show : Hanya tampilkan kunci, jangan ubah .env}';

    protected $description = 'Buat kunci VAPID untuk Web Push (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY)';

    public function handle(): int
    {
        if (filled(config('kantin.push.public_key')) && ! $this->option('show')) {
            $this->info('Kunci VAPID sudah ada di .env. Tidak diubah.');

            return self::SUCCESS;
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (Throwable $e) {
            $this->error('Gagal membuat kunci VAPID: '.$e->getMessage());
            $this->line('Alternatif: jalankan "npx web-push generate-vapid-keys" lalu salin hasilnya ke .env.');

            return self::FAILURE;
        }

        if ($this->option('show')) {
            $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
            $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

            return self::SUCCESS;
        }

        $path = base_path('.env');
        $env = is_file($path) ? file_get_contents($path) : '';
        foreach (['VAPID_PUBLIC_KEY' => $keys['publicKey'], 'VAPID_PRIVATE_KEY' => $keys['privateKey']] as $name => $value) {
            $line = "{$name}={$value}";
            $env = preg_match("/^{$name}=.*$/m", $env)
                ? preg_replace("/^{$name}=.*$/m", $line, $env)
                : rtrim($env).PHP_EOL.$line.PHP_EOL;
        }
        file_put_contents($path, $env);

        $this->info('Kunci VAPID ditulis ke .env. Jalankan "php artisan config:clear" bila config di-cache.');

        return self::SUCCESS;
    }
}
