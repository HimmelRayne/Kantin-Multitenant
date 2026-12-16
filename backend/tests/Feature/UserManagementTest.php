<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->pengelola()->create());
    }

    public function test_pengelola_membuat_akun_staf_yang_bisa_login(): void
    {
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Staf Baru',
            'username' => 'Staf.Baru',
            'tenant_id' => $this->tenant->id,
            'password' => 'rahasia123',
        ])
            ->assertCreated()
            ->assertJsonPath('data.username', 'staf.baru')
            ->assertJsonPath('data.role', 'STAF_TENANT')
            ->assertJsonPath('data.tenant.id', $this->tenant->id)
            ->assertJsonMissingPath('data.password');

        $this->postJson('/api/v1/auth/login', ['username' => 'staf.baru', 'password' => 'rahasia123'])->assertOk();
    }

    public function test_validasi_akun_staf(): void
    {
        User::factory()->staf($this->tenant)->create(['username' => 'staf.lama']);

        $this->postJson('/api/v1/admin/users', [
            'name' => 'X', 'username' => 'staf.lama', 'tenant_id' => $this->tenant->id, 'password' => 'rahasia123',
        ])->assertJsonValidationErrors('username');

        $this->postJson('/api/v1/admin/users', [
            'name' => 'X', 'username' => 'staf.x', 'tenant_id' => $this->tenant->id, 'password' => 'pendek',
        ])->assertJsonValidationErrors('password');

        $this->postJson('/api/v1/admin/users', [
            'name' => 'X', 'username' => 'staf x!', 'tenant_id' => 9999, 'password' => 'rahasia123',
        ])->assertJsonValidationErrors(['username', 'tenant_id']);
    }

    public function test_staf_tidak_dapat_mengelola_akun(): void
    {
        Sanctum::actingAs(User::factory()->staf($this->tenant)->create());

        $this->postJson('/api/v1/admin/users', [
            'name' => 'X', 'username' => 'staf.x', 'tenant_id' => $this->tenant->id, 'password' => 'rahasia123',
        ])->assertForbidden();
    }

    public function test_menonaktifkan_akun_mencabut_token(): void
    {
        $staf = User::factory()->staf($this->tenant)->create();
        $staf->createToken('desktop');

        $this->patchJson("/api/v1/admin/users/{$staf->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $staf->tokens()->count());
    }

    public function test_reset_kata_sandi(): void
    {
        $staf = User::factory()->staf($this->tenant)->create(['username' => 'staf.reset', 'password' => 'lama12345']);

        $this->patchJson("/api/v1/admin/users/{$staf->id}", ['password' => 'baru12345'])->assertOk();

        $this->postJson('/api/v1/auth/login', ['username' => 'staf.reset', 'password' => 'lama12345'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['username' => 'staf.reset', 'password' => 'baru12345'])->assertOk();
    }

    public function test_akun_pengelola_tidak_bisa_diubah_lewat_endpoint_staf(): void
    {
        $lain = User::factory()->pengelola()->create();

        $this->patchJson("/api/v1/admin/users/{$lain->id}", ['is_active' => false])->assertNotFound();
        $this->assertTrue($lain->fresh()->is_active);
    }

    public function test_memindahkan_staf_ke_tenant_lain(): void
    {
        $tenantLain = Tenant::factory()->create();
        $staf = User::factory()->staf($this->tenant)->create();

        $this->patchJson("/api/v1/admin/users/{$staf->id}", ['tenant_id' => $tenantLain->id])
            ->assertOk()
            ->assertJsonPath('data.tenant.id', $tenantLain->id);

        Sanctum::actingAs($staf->fresh());
        $this->getJson('/api/v1/admin/tenants')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $tenantLain->id);
    }
}
