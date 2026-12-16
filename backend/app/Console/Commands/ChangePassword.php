<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;

/**
 * Mengganti kata sandi akun dari server (terutama akun "pengelola" setelah deployment,
 * atau bila pengelola lupa kata sandi). Semua sesi login akun tersebut dicabut.
 */
class ChangePassword extends Command
{
    protected $signature = 'kantin:ganti-sandi {username : Username akun, mis. pengelola}';

    protected $description = 'Ganti kata sandi akun dan keluarkan akun itu dari semua perangkat';

    public function handle(ActivityLogger $logger): int
    {
        $user = User::query()->where('username', $this->argument('username'))->first();
        if ($user === null) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Kata sandi baru (min. 8 karakter)');
        if (mb_strlen($password) < 8) {
            $this->error('Kata sandi minimal 8 karakter.');

            return self::INVALID;
        }
        if ($password !== (string) $this->secret('Ulangi kata sandi baru')) {
            $this->error('Kata sandi tidak sama.');

            return self::INVALID;
        }

        $user->forceFill(['password' => $password])->save();
        $revoked = $user->tokens()->delete();
        $logger->log('auth.password_reset_cli', null, $user, ['revoked_tokens' => $revoked]);

        $this->info("Kata sandi {$user->username} diganti; {$revoked} sesi login dicabut.");

        return self::SUCCESS;
    }
}
