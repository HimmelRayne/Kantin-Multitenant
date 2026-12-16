<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * - Selalu: membuat akun pengelola awal (jika belum ada).
     * - Hanya di APP_ENV=local: mengisi DATA CONTOH (8 tenant, menu, staf, meja).
     */
    public function run(): void
    {
        $password = config('kantin.seed_default_password');

        if (blank($password)) {
            if (! app()->environment('local', 'testing')) {
                throw new RuntimeException('Set SEED_DEFAULT_PASSWORD di .env sebelum seeding di luar lingkungan local.');
            }
            $password = 'kantin123';
        }

        $admin = User::query()->withTrashed()->firstOrNew(['username' => 'pengelola']);
        if (! $admin->exists) {
            $admin->fill([
                'name' => 'Pengelola Kantin',
                'password' => $password,
                'role' => UserRole::PENGELOLA,
                'tenant_id' => null,
                'is_active' => true,
            ])->save();

            $this->command?->info("Akun pengelola dibuat: username 'pengelola'.");
        }

        if (app()->environment('local')) {
            $this->call(SampleDataSeeder::class, false, ['password' => $password]);
        }
    }
}
