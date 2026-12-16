<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  DATA CONTOH — bukan data tenant/menu/harga asli kantin.
 *  Ganti melalui aplikasi desktop (Tahap 2) atau ubah file ini sebelum demo.
 *  Aman dijalankan berulang (idempotent): data dicari berdasarkan kode/username/nomor.
 * ============================================================================
 */
class SampleDataSeeder extends Seeder
{
    /**
     * @var array<int, array{code:string,name:string,description:string,menus:array<int, array{0:string,1:int}>}>
     */
    private const TENANTS = [
        ['code' => 'T01', 'name' => 'Warung Nasi Bu Sri', 'description' => 'Nasi rames dan lauk harian (data contoh)', 'menus' => [
            ['Nasi Rames Ayam', 15000], ['Nasi Rames Telur', 12000], ['Nasi Sayur Lodeh', 10000], ['Tempe Mendoan (3 pcs)', 5000],
        ]],
        ['code' => 'T02', 'name' => 'Mie Ayam Pak Kumis', 'description' => 'Mie ayam dan bakso (data contoh)', 'menus' => [
            ['Mie Ayam', 13000], ['Mie Ayam Bakso', 16000], ['Bakso Urat', 15000], ['Pangsit Goreng', 6000],
        ]],
        ['code' => 'T03', 'name' => 'Soto Lamongan Cak Man', 'description' => 'Soto ayam dan soto daging (data contoh)', 'menus' => [
            ['Soto Ayam', 13000], ['Soto Daging', 17000], ['Nasi Putih', 4000], ['Sate Usus', 3000],
        ]],
        ['code' => 'T04', 'name' => 'Ayam Geprek Mantap', 'description' => 'Ayam geprek level pedas (data contoh)', 'menus' => [
            ['Ayam Geprek Original', 15000], ['Ayam Geprek Keju', 19000], ['Ayam Geprek Sambal Matah', 17000], ['Tahu Crispy', 5000],
        ]],
        ['code' => 'T05', 'name' => 'Nasi Goreng Gila', 'description' => 'Nasi goreng dan mie goreng (data contoh)', 'menus' => [
            ['Nasi Goreng Spesial', 16000], ['Nasi Goreng Seafood', 20000], ['Mie Goreng Jawa', 14000], ['Kwetiau Goreng', 16000],
        ]],
        ['code' => 'T06', 'name' => 'Gado-Gado Bu Tini', 'description' => 'Gado-gado, ketoprak, pecel (data contoh)', 'menus' => [
            ['Gado-Gado', 12000], ['Ketoprak', 12000], ['Pecel Sayur', 10000], ['Lontong Tambahan', 3000],
        ]],
        ['code' => 'T07', 'name' => 'Es dan Jus Segar', 'description' => 'Minuman dingin dan jus buah (data contoh)', 'menus' => [
            ['Es Teh Manis', 4000], ['Es Jeruk', 6000], ['Jus Alpukat', 12000], ['Jus Mangga', 10000],
        ]],
        ['code' => 'T08', 'name' => 'Kopi & Roti Bakar', 'description' => 'Kopi, roti bakar, camilan (data contoh)', 'menus' => [
            ['Kopi Susu', 10000], ['Kopi Hitam', 6000], ['Roti Bakar Cokelat Keju', 13000], ['Pisang Goreng (3 pcs)', 8000],
        ]],
    ];

    public function run(string $password = 'kantin123'): void
    {
        foreach (self::TENANTS as $index => $data) {
            $tenant = Tenant::query()->withTrashed()->updateOrCreate(
                ['code' => $data['code']],
                [
                    'name' => $data['name'],
                    'slug' => Str::slug($data['name']),
                    'description' => $data['description'],
                    'is_active' => true,
                    'busy_threshold' => config('kantin.default_busy_threshold'),
                    'full_threshold' => config('kantin.default_full_threshold'),
                    'default_estimate_minutes' => 10,
                ],
            );

            foreach ($data['menus'] as [$name, $price]) {
                Menu::query()->withTrashed()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $name],
                    ['price' => $price, 'is_available' => true],
                );
            }

            $username = 'staf.'.Str::lower($data['code']);
            $staff = User::query()->withTrashed()->firstOrNew(['username' => $username]);
            if (! $staff->exists) {
                $staff->fill([
                    'name' => 'Staf '.$data['name'],
                    'password' => $password,
                    'role' => UserRole::STAF_TENANT,
                    'tenant_id' => $tenant->id,
                    'is_active' => true,
                ])->save();
            }
        }

        for ($i = 1; $i <= 12; $i++) {
            $number = sprintf('M%02d', $i);
            DiningTable::query()->withTrashed()->firstOrCreate(
                ['number' => $number],
                ['qr_token' => DiningTable::generateQrToken(), 'is_active' => true],
            );
        }

        $this->command?->warn('DATA CONTOH dimuat: 8 tenant, 32 menu, 8 akun staf (staf.t01 … staf.t08), 12 meja.');
    }
}
