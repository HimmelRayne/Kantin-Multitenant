<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_katalog_dapat_dibuka_tanpa_login_dan_hanya_tenant_aktif(): void
    {
        Tenant::factory()->create(['code' => 'T01']);
        Tenant::factory()->create(['code' => 'T02']);
        Tenant::factory()->inactive()->create(['code' => 'T03']);

        $this->getJson('/api/v1/public/tenants')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'T01')
            ->assertJsonPath('data.0.load.status', 'LANCAR')
            ->assertJsonPath('data.0.load.estimated_minutes', 10)
            ->assertJsonMissingPath('data.0.busy_threshold')
            ->assertJsonMissingPath('data.0.payment');
    }

    public function test_detail_tenant_menampilkan_menu_beserta_ketersediaan(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'warung-uji']);
        Menu::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Nasi Goreng', 'price' => 15000]);
        Menu::factory()->unavailable()->create(['tenant_id' => $tenant->id, 'name' => 'Mie Rebus']);

        $this->getJson('/api/v1/public/tenants/warung-uji')
            ->assertOk()
            ->assertJsonCount(2, 'data.menus')
            ->assertJsonPath('data.menus.0.name', 'Nasi Goreng')
            ->assertJsonPath('data.menus.0.price', 15000)
            ->assertJsonPath('data.menus.1.is_available', false);
    }

    public function test_tenant_nonaktif_atau_tidak_ada_mengembalikan_404(): void
    {
        Tenant::factory()->inactive()->create(['slug' => 'tutup']);

        $this->getJson('/api/v1/public/tenants/tutup')->assertNotFound();
        $this->getJson('/api/v1/public/tenants/tidak-ada')->assertNotFound();
    }

    public function test_health_check(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('database', 'ok');
    }
}
