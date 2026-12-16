<?php

namespace Tests\Feature\Lokasi;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IzinLokasiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function sebagai(array $izin): void
    {
        $user = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $user->syncRoles([]);
        $user->syncPermissions($izin);
        $this->actingAs($user->fresh());
    }

    public function test_stok_per_rak_butuh_izin_lokasi_view(): void
    {
        $this->sebagai(['stok.view']);
        $this->get(route('stok.lokasi.index'))->assertForbidden();
        $this->get(route('stok.lokasi.data', 'lokasi'))->assertForbidden();
        $this->get(route('stok.lokasi.export', 'lokasi'))->assertForbidden();

        $this->sebagai(['lokasi.view']);
        $this->get(route('stok.lokasi.index'))->assertOk();
    }

    public function test_pindah_rak_tetap_butuh_lokasi_mutasi(): void
    {
        $this->sebagai(['lokasi.view']);
        $this->post(route('stok.lokasi.pindah'), [])->assertForbidden();
    }

    public function test_master_lokasi_dipisah_per_aksi(): void
    {
        $payload = ['gudang_id' => $this->pusat->id, 'rak' => 'rb09', 'level' => 'l01', 'bin' => 'b01', 'tipe' => 'simpan'];

        $this->sebagai(['lokasi.kelola']);
        $this->get(route('lokasi-rak.index'))->assertForbidden();

        $this->sebagai(['lokasi.master.view']);
        $this->get(route('lokasi-rak.index'))->assertOk();
        $this->get(route('lokasi-rak.data', ['gudang_id' => $this->pusat->id]))->assertOk();
        $this->post(route('lokasi-rak.store'), $payload)->assertForbidden();
        $this->post(route('lokasi-rak.import'), [])->assertForbidden();
        $this->put(route('lokasi-rak.update', $this->binA), $payload)->assertForbidden();
        $this->delete(route('lokasi-rak.destroy', $this->binB))->assertForbidden();

        $this->sebagai(['lokasi.master.view', 'lokasi.master.create']);
        $this->post(route('lokasi-rak.store'), $payload)->assertRedirect();
        $this->delete(route('lokasi-rak.destroy', $this->binB))->assertForbidden();

        $this->sebagai(['lokasi.master.view', 'lokasi.master.delete']);
        $this->delete(route('lokasi-rak.destroy', $this->binB))->assertOk();
    }

    public function test_migration_pecah_izin_mewariskan_ke_role_lama(): void
    {
        Permission::whereIn('name', ['lokasi.view', 'lokasi.master.view', 'lokasi.master.create', 'lokasi.master.edit', 'lokasi.master.delete'])->get()->each->delete();

        (require database_path('migrations/2026_12_16_000003_split_lokasi_permissions.php'))->up();

        $gudang = Role::findByName('gudang');
        foreach (['lokasi.view', 'lokasi.master.view', 'lokasi.master.create', 'lokasi.master.edit', 'lokasi.master.delete'] as $izin) {
            $this->assertTrue($gudang->hasPermissionTo($izin), $izin);
        }
        $this->assertTrue(Role::findByName('operasional')->hasPermissionTo('lokasi.view'));
        $this->assertFalse(Role::findByName('operasional')->hasPermissionTo('lokasi.master.view'));
    }
}
