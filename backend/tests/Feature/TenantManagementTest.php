<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsPengelola(): User
    {
        $user = User::factory()->pengelola()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_pengelola_dapat_menambah_tenant(): void
    {
        $this->actingAsPengelola();

        $this->postJson('/api/v1/admin/tenants', ['code' => 't09', 'name' => 'Warung Baru', 'description' => 'Uji'])
            ->assertCreated()
            ->assertJsonPath('data.code', 'T09')
            ->assertJsonPath('data.slug', 'warung-baru')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.busy_threshold', 5)
            ->assertJsonPath('data.full_threshold', 10)
            ->assertJsonPath('data.load.status', 'LANCAR');

        // Nama sama -> slug tetap unik
        $this->postJson('/api/v1/admin/tenants', ['code' => 'T10', 'name' => 'Warung Baru'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'warung-baru-2');

        $this->assertDatabaseHas('activity_logs', ['action' => 'tenant.created']);
    }

    public function test_kode_tenant_harus_unik_dan_berformat(): void
    {
        Tenant::factory()->create(['code' => 'T01']);
        $this->actingAsPengelola();

        $this->postJson('/api/v1/admin/tenants', ['code' => 'T01', 'name' => 'A'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/tenants', ['code' => 'T 1!', 'name' => 'A'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/tenants', ['code' => 'T02'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_ambang_penuh_harus_lebih_besar_dari_ramai(): void
    {
        $tenant = Tenant::factory()->create(['busy_threshold' => 5, 'full_threshold' => 10]);
        $this->actingAsPengelola();

        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", ['full_threshold' => 5])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('full_threshold');

        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", ['busy_threshold' => 3, 'full_threshold' => 6])
            ->assertOk()
            ->assertJsonPath('data.busy_threshold', 3)
            ->assertJsonPath('data.full_threshold', 6);
    }

    public function test_perubahan_ambang_langsung_mengubah_status_beban(): void
    {
        $tenant = Tenant::factory()->create();
        Order::factory()->count(3)->status(OrderStatus::DIBAYAR)->create(['tenant_id' => $tenant->id]);
        $this->actingAsPengelola();

        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", ['busy_threshold' => 2, 'full_threshold' => 3])
            ->assertOk()
            ->assertJsonPath('data.load.status', 'PENUH');
    }

    public function test_menonaktifkan_tenant_menyembunyikan_katalog_dan_mencabut_token_staf(): void
    {
        $tenant = Tenant::factory()->create();
        $staf = User::factory()->staf($tenant)->create();
        $staf->createToken('desktop');
        $this->actingAsPengelola();

        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $staf->tokens()->count());
        $this->getJson('/api/v1/public/tenants')->assertJsonCount(0, 'data');
    }

    public function test_staf_tidak_dapat_menambah_atau_mengubah_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs(User::factory()->staf($tenant)->create());

        $this->postJson('/api/v1/admin/tenants', ['code' => 'T99', 'name' => 'X'])->assertForbidden();
        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", ['busy_threshold' => 1, 'full_threshold' => 2])
            ->assertForbidden();
        $this->assertSame(5, $tenant->fresh()->busy_threshold);
    }
}
