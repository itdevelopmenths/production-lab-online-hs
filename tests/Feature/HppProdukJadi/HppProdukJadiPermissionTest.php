<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\User;
use App\Services\Authorization\PermissionCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HppProdukJadiPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSION = 'stok.hpp_produk_jadi.view';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_permission_terdaftar_di_seeder_dan_katalog(): void
    {
        $this->assertTrue(Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->exists());

        $catalog = app(PermissionCatalogService::class);
        $this->assertContains(self::PERMISSION, $catalog->getAllPermissionKeys());
        $this->assertSame(
            'Lihat HPP Produk Jadi (Snapshot Batch & FIFO)',
            $catalog->getGroupedCatalog()['Inventori & Analisis']['stok']['actions'][self::PERMISSION]
        );
    }

    public function test_migrasi_memberi_akses_manager_pada_database_yang_sudah_berjalan(): void
    {
        // DB lama: role manager sudah ada sehingga seeder tidak menyinkronkan ulang izinnya.
        Role::findByName('manager')->revokePermissionTo(self::PERMISSION);
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->assertFalse($manager->can(self::PERMISSION));

        (require database_path('migrations/2026_12_03_000004_grant_stok_hpp_produk_jadi_view_to_manager.php'))->up();

        $this->assertTrue($manager->fresh()->can(self::PERMISSION));
        $this->actingAs($manager->fresh())->get(route('stok.hpp-produk-jadi.index'))->assertOk();
    }

    public function test_hanya_manager_punya_akses_default(): void
    {
        $this->assertTrue(User::where('email', 'manager@heavenscent.id')->firstOrFail()->can(self::PERMISSION));

        foreach (['purchasing', 'gudang', 'operasional', 'fulfillment'] as $name) {
            $user = User::where('email', $name.'@heavenscent.id')->firstOrFail();
            $this->assertFalse($user->can(self::PERMISSION), "$name tidak boleh punya akses default");
        }
    }
}
