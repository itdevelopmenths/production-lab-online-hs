<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SkemaLokasiTest extends TestCase
{
    use RefreshDatabase;

    private const IZIN = ['lokasi.view', 'lokasi.master.view', 'lokasi.master.create', 'lokasi.master.edit', 'lokasi.master.delete', 'lokasi.kelola', 'lokasi.mutasi', 'lokasi.koreksi'];

    public function test_hak_akses_lokasi_dibagi_sesuai_peran(): void
    {
        $this->seed();
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();

        foreach (self::IZIN as $izin) {
            $this->assertContains($izin, app(PermissionCatalogService::class)->getAllPermissionKeys());
            $this->assertTrue($manager->can($izin), $izin);
            // lokasi.view diwariskan ke semua role pemegang stok.view
            $this->assertSame($izin === 'lokasi.view', $purchasing->can($izin), $izin);
        }
        $this->assertTrue($gudang->can('lokasi.kelola') && $gudang->can('lokasi.mutasi'));
        $this->assertFalse($gudang->can('lokasi.koreksi'));
    }

    public function test_migration_memberi_izin_ke_peran_yang_sudah_ada(): void
    {
        $this->seed();
        Permission::whereIn('name', self::IZIN)->get()->each->delete();

        (require database_path('migrations/2026_12_08_000002_add_lokasi_permissions.php'))->up();

        $this->assertTrue(Role::findByName('gudang')->hasPermissionTo('lokasi.mutasi'));
        $this->assertTrue(Role::findByName('manager')->hasPermissionTo('lokasi.koreksi'));
        $this->assertFalse(Role::findByName('gudang')->hasPermissionTo('lokasi.koreksi'));
    }

    public function test_fitur_mati_secara_default(): void
    {
        $this->seed();
        $this->assertSame(0, (int) Gudang::where('kode', 'GD-PUSAT')->value('pakai_lokasi_rak'));
        $this->assertTrue(config('lokasi.aktivasi_dibuka'));
    }
}
