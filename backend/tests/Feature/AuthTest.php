<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengelola_dapat_login_dan_menerima_token(): void
    {
        User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'admin1',
            'password' => 'rahasia123',
            'device_name' => 'test',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'username', 'role']])
            ->assertJsonPath('user.role', 'PENGELOLA')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.login']);
    }

    public function test_username_tidak_peka_huruf_besar(): void
    {
        User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        $this->postJson('/api/v1/auth/login', ['username' => ' ADMIN1 ', 'password' => 'rahasia123'])
            ->assertOk();
    }

    public function test_kata_sandi_salah_ditolak(): void
    {
        User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->postJson('/api/v1/auth/login', ['username' => 'tidakada', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    public function test_validasi_input_login(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_akun_nonaktif_tidak_dapat_login(): void
    {
        User::factory()->pengelola()->inactive()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'rahasia123'])
            ->assertUnprocessable();
    }

    public function test_staf_dari_tenant_nonaktif_tidak_dapat_login(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        User::factory()->staf($tenant)->create(['username' => 'staf1', 'password' => 'rahasia123']);

        $this->postJson('/api/v1/auth/login', ['username' => 'staf1', 'password' => 'rahasia123'])
            ->assertUnprocessable();
    }

    public function test_endpoint_me_memerlukan_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_mencabut_token(): void
    {
        User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        $token = $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'rahasia123'])
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'admin1');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        // Reset guard yang di-cache antar-request di dalam satu test.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_token_akun_yang_dinonaktifkan_langsung_ditolak(): void
    {
        $user = User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);
        $token = $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'rahasia123'])
            ->json('token');

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_login_dibatasi_rate_limit(): void
    {
        User::factory()->pengelola()->create(['username' => 'admin1', 'password' => 'rahasia123']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'salah'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['username' => 'admin1', 'password' => 'salah'])
            ->assertTooManyRequests();
    }
}
