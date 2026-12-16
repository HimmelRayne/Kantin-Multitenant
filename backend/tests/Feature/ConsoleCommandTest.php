<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ConsoleCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_ganti_sandi_mencabut_semua_token(): void
    {
        $user = User::factory()->pengelola()->create(['username' => 'pengelola']);
        $user->createToken('desktop');
        $user->createToken('desktop-2');

        $this->artisan('kantin:ganti-sandi', ['username' => 'pengelola'])
            ->expectsQuestion('Kata sandi baru (min. 8 karakter)', 'SandiBaru#2026')
            ->expectsQuestion('Ulangi kata sandi baru', 'SandiBaru#2026')
            ->expectsOutputToContain('2 sesi login dicabut')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('SandiBaru#2026', $user->refresh()->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_ganti_sandi_menolak_sandi_pendek_atau_tidak_sama(): void
    {
        User::factory()->pengelola()->create(['username' => 'pengelola']);

        $this->artisan('kantin:ganti-sandi', ['username' => 'pengelola'])
            ->expectsQuestion('Kata sandi baru (min. 8 karakter)', 'pendek')
            ->assertExitCode(2);

        $this->artisan('kantin:ganti-sandi', ['username' => 'pengelola'])
            ->expectsQuestion('Kata sandi baru (min. 8 karakter)', 'SandiBaru#2026')
            ->expectsQuestion('Ulangi kata sandi baru', 'Beda#2026xx')
            ->assertExitCode(2);

        $this->artisan('kantin:ganti-sandi', ['username' => 'tidak-ada'])->assertFailed();
    }

    public function test_cek_kesiapan_lokal_hanya_peringatan(): void
    {
        User::factory()->pengelola()->create();

        $this->artisan('kantin:cek-kesiapan')
            ->expectsOutputToContain('Siap dipakai.')
            ->assertSuccessful();
    }

    public function test_cek_kesiapan_produksi_menolak_debug_dan_simulator(): void
    {
        User::factory()->pengelola()->create();
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'payment.default' => 'sandbox']);

        $this->artisan('kantin:cek-kesiapan')
            ->expectsOutputToContain('pemeriksaan gagal')
            ->assertFailed();
    }
}
