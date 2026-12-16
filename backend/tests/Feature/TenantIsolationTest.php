<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Memastikan isolasi data antar-tenant diterapkan di backend.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $stafA;

    private User $pengelola;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create(['code' => 'A01']);
        $this->tenantB = Tenant::factory()->create(['code' => 'B01']);
        Menu::factory()->count(2)->create(['tenant_id' => $this->tenantA->id]);
        Menu::factory()->count(3)->create(['tenant_id' => $this->tenantB->id]);

        $this->stafA = User::factory()->staf($this->tenantA)->create();
        $this->pengelola = User::factory()->pengelola()->create();
    }

    public function test_pengelola_melihat_semua_tenant(): void
    {
        Sanctum::actingAs($this->pengelola);

        $this->getJson('/api/v1/admin/tenants')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.payment.has_credentials', false);
    }

    public function test_staf_hanya_melihat_tenant_miliknya(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->getJson('/api/v1/admin/tenants')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->tenantA->id)
            ->assertJsonPath('data.0.menus_count', 2)
            ->assertJsonMissingPath('data.0.payment');
    }

    public function test_staf_tidak_dapat_membuka_tenant_lain(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->getJson("/api/v1/admin/tenants/{$this->tenantB->id}")->assertNotFound();
        $this->getJson("/api/v1/admin/tenants/{$this->tenantB->id}/menus")->assertNotFound();
    }

    public function test_staf_dapat_membuka_menu_tenant_sendiri(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->getJson("/api/v1/admin/tenants/{$this->tenantA->id}")->assertOk();
        $this->getJson("/api/v1/admin/tenants/{$this->tenantA->id}/menus")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_hanya_pengelola_yang_dapat_melihat_daftar_akun(): void
    {
        Sanctum::actingAs($this->stafA);
        $this->getJson('/api/v1/admin/users')->assertForbidden();

        Sanctum::actingAs($this->pengelola);
        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.password');
    }

    public function test_staf_tanpa_tenant_tidak_melihat_apa_pun(): void
    {
        // Kondisi data rusak: staf tanpa tenant. Harus ditolak, bukan melihat semua tenant.
        $orphan = User::factory()->staf($this->tenantA)->create();
        $orphan->forceFill(['tenant_id' => null])->save();

        Sanctum::actingAs($orphan);
        $this->getJson('/api/v1/admin/tenants')->assertForbidden();
    }

    public function test_endpoint_admin_memerlukan_login(): void
    {
        $this->getJson('/api/v1/admin/tenants')->assertUnauthorized();
    }
}
