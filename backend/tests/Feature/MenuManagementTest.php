<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Menu $menuA;

    private Menu $menuB;

    private User $stafA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::factory()->create(['slug' => 'tenant-a']);
        $this->tenantB = Tenant::factory()->create(['slug' => 'tenant-b']);
        $this->menuA = Menu::factory()->create(['tenant_id' => $this->tenantA->id, 'name' => 'Nasi Goreng', 'price' => 15000]);
        $this->menuB = Menu::factory()->create(['tenant_id' => $this->tenantB->id, 'name' => 'Soto', 'price' => 13000]);
        $this->stafA = User::factory()->staf($this->tenantA)->create();
    }

    public function test_staf_dapat_menambah_menu_di_tenant_sendiri(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->postJson("/api/v1/admin/tenants/{$this->tenantA->id}/menus", ['name' => 'Es Teh', 'price' => 4000])
            ->assertCreated()
            ->assertJsonPath('data.tenant_id', $this->tenantA->id)
            ->assertJsonPath('data.price', 4000)
            ->assertJsonPath('data.is_available', true);
    }

    public function test_staf_tidak_dapat_mengelola_menu_tenant_lain(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->postJson("/api/v1/admin/tenants/{$this->tenantB->id}/menus", ['name' => 'Es Teh', 'price' => 4000])
            ->assertNotFound();
        $this->patchJson("/api/v1/admin/menus/{$this->menuB->id}", ['price' => 1000])->assertNotFound();
        $this->patchJson("/api/v1/admin/menus/{$this->menuB->id}/availability", ['is_available' => false])->assertNotFound();
        $this->deleteJson("/api/v1/admin/menus/{$this->menuB->id}")->assertNotFound();

        $this->menuB->refresh();
        $this->assertSame(13000, $this->menuB->price);
        $this->assertTrue($this->menuB->is_available);
        $this->assertNotSoftDeleted($this->menuB);
    }

    public function test_staf_mengubah_harga_dan_ketersediaan_menu(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->patchJson("/api/v1/admin/menus/{$this->menuA->id}", ['price' => 16000])
            ->assertOk()
            ->assertJsonPath('data.price', 16000)
            ->assertJsonPath('data.name', 'Nasi Goreng');

        $this->patchJson("/api/v1/admin/menus/{$this->menuA->id}/availability", ['is_available' => false])
            ->assertOk()
            ->assertJsonPath('data.is_available', false);

        $this->getJson('/api/v1/public/tenants/tenant-a')
            ->assertJsonPath('data.menus.0.is_available', false)
            ->assertJsonPath('data.menus.0.price', 16000);
    }

    public function test_hapus_menu_adalah_soft_delete(): void
    {
        Sanctum::actingAs($this->stafA);

        $this->deleteJson("/api/v1/admin/menus/{$this->menuA->id}")->assertNoContent();

        $this->assertSoftDeleted($this->menuA);
        $this->getJson('/api/v1/public/tenants/tenant-a')->assertJsonCount(0, 'data.menus');
    }

    public function test_validasi_menu(): void
    {
        Sanctum::actingAs($this->stafA);
        $url = "/api/v1/admin/tenants/{$this->tenantA->id}/menus";

        $this->postJson($url, ['name' => 'Gratis', 'price' => 0])->assertJsonValidationErrors('price');
        $this->postJson($url, ['name' => 'Nasi Goreng', 'price' => 1000])->assertJsonValidationErrors('name');
        $this->postJson($url, ['price' => 1000])->assertJsonValidationErrors('name');
    }

    public function test_nama_menu_boleh_sama_di_tenant_berbeda_dan_pengelola_mengelola_semua(): void
    {
        Sanctum::actingAs(User::factory()->pengelola()->create());

        $this->postJson("/api/v1/admin/tenants/{$this->tenantB->id}/menus", ['name' => 'Nasi Goreng', 'price' => 14000])
            ->assertCreated();
        $this->patchJson("/api/v1/admin/menus/{$this->menuB->id}", ['price' => 12000])
            ->assertOk()
            ->assertJsonPath('data.price', 12000);
    }
}
