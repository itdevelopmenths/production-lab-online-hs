<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Models\StokLokasi;
use App\Models\User;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MasterLokasiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function gudangLain(): Gudang
    {
        return Gudang::where('kode', 'GD-OPS')->firstOrFail();
    }

    private function tambah(array $override = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('lokasi-rak.store'), array_merge([
            'gudang_id' => $this->pusat->id, 'rak' => 'rb05', 'level' => 'l02', 'bin' => 'b03', 'tipe' => 'simpan',
        ], $override));
    }

    private function import(string $csv, ?int $gudangId = null): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('lokasi-rak.import'), [
            'gudang_id' => $gudangId ?? $this->pusat->id,
            'file' => UploadedFile::fake()->createWithContent('lokasi.csv', $csv),
        ]);
    }

    public function test_halaman_dan_data_tampil(): void
    {
        $this->isi($this->binA, 5);

        $this->get(route('lokasi-rak.index'))->assertOk()->assertSee('Lokasi Rak')->assertSee('Import CSV');
        $data = $this->getJson(route('lokasi-rak.data', ['gudang_id' => $this->pusat->id]))->assertOk()->json('data');

        $perKode = collect($data)->keyBy('kode');
        $this->assertStringContainsString('Terisi', $perKode['RB01-L01-B01']['isi']);
        $this->assertStringContainsString('Kosong', $perKode['RB01-L01-B02']['isi']);
    }

    public function test_kode_dibentuk_dari_rak_level_bin_huruf_besar(): void
    {
        $this->tambah()->assertSessionHas('success');

        $this->assertDatabaseHas('lokasi_rak', ['kode' => 'RB05-L02-B03', 'rak' => 'RB05', 'level' => 'L02', 'bin' => 'B03', 'tipe' => 'simpan']);
    }

    public function test_spasi_di_bagian_kode_ditolak(): void
    {
        $this->tambah(['rak' => 'RB 05'])->assertSessionHas('error');

        $this->assertSame(0, LokasiRak::where('rak', 'RB 05')->count());
    }

    public function test_kode_ganda_ditolak_di_gudang_sama_tapi_boleh_di_gudang_lain(): void
    {
        $this->tambah(['rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01'])->assertSessionHas('error');
        $this->tambah(['rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'gudang_id' => $this->gudangLain()->id])->assertSessionHas('success');

        $this->assertSame(2, LokasiRak::where('kode', 'RB01-L01-B01')->count());
    }

    public function test_lokasi_pertama_di_gudang_membuat_area_penerimaan(): void
    {
        $gudang = $this->gudangLain();
        $this->tambah(['gudang_id' => $gudang->id])->assertSessionHas('success');

        $this->assertDatabaseHas('lokasi_rak', ['gudang_id' => $gudang->id, 'kode' => 'RCV', 'tipe' => 'penerimaan']);
    }

    public function test_import_membaca_titik_koma_dan_bom_lalu_melewati_kode_yang_ada(): void
    {
        $csv = "\u{FEFF}Kode Lokasi;Rak;Level;Bin;Status\nRB01-L01-B01;RB01;L01;B01;Terisi\nRB09-L01-B01;RB09;L01;B01;Kosong\n";

        $this->import($csv)->assertSessionHas('success');

        $this->assertTrue(LokasiRak::where('kode', 'RB09-L01-B01')->exists());
        $this->assertSame(1, LokasiRak::where('kode', 'RB01-L01-B01')->count());
    }

    public function test_import_dengan_kode_ganda_atau_tidak_cocok_ditolak_seluruhnya(): void
    {
        $awal = LokasiRak::count();

        $this->import("Kode Lokasi,Rak,Level,Bin\nRB09-L01-B01,RB09,L01,B01\nRB09-L01-B01,RB09,L01,B01\n")->assertSessionHas('error');
        $this->import("Kode Lokasi,Rak,Level,Bin\nRB09-L01-B01,RB09,L01,B01\nRB09-L01-B09,RB09,L01,B02\n")->assertSessionHas('error');
        $this->import("Kode,Rak\nRB09-L01-B01,RB09\n")->assertSessionHas('error');

        $this->assertSame($awal, LokasiRak::count());
    }

    public function test_bin_berisi_tidak_bisa_dinonaktifkan_atau_dihapus(): void
    {
        $this->isi($this->binA, 5);

        $this->put(route('lokasi-rak.update', $this->binA), [
            'rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => 0,
        ])->assertSessionHas('error');
        $this->deleteJson(route('lokasi-rak.destroy', $this->binA))->assertStatus(422);

        $this->assertTrue($this->binA->fresh()->is_active);
    }

    public function test_bin_berriwayat_hanya_bisa_dinonaktifkan(): void
    {
        $lot = $this->isi($this->binA, 5);
        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 5, 'mutasi_manual', lokasi: LokasiKonteks::dariLot([$lot->id => 5]));
        $this->assertEquals(0, StokLokasi::where('lokasi_id', $this->binA->id)->sum('qty_sisa'));

        $this->deleteJson(route('lokasi-rak.destroy', $this->binA))->assertStatus(422);
        $this->put(route('lokasi-rak.update', $this->binA), [
            'rak' => 'RB07', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => 1,
        ])->assertSessionHas('error');
        $this->put(route('lokasi-rak.update', $this->binA), [
            'rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => 0,
        ])->assertSessionHas('success');

        $this->assertFalse($this->binA->fresh()->is_active);
        $this->assertSame('RB01-L01-B01', $this->binA->fresh()->kode);
    }

    public function test_bin_kosong_tanpa_riwayat_bisa_dihapus(): void
    {
        $this->deleteJson(route('lokasi-rak.destroy', $this->binB))->assertOk();

        $this->assertNull(LokasiRak::find($this->binB->id));
    }

    public function test_area_penerimaan_tidak_bisa_diubah_atau_dihapus(): void
    {
        $this->put(route('lokasi-rak.update', $this->rcv), [
            'rak' => 'RB09', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => 0,
        ])->assertSessionHas('error');
        $this->deleteJson(route('lokasi-rak.destroy', $this->rcv))->assertStatus(422);

        $this->assertSame('RCV', $this->rcv->fresh()->kode);
        $this->assertTrue($this->rcv->fresh()->is_active);
    }

    public function test_tanpa_izin_lokasi_kelola_ditolak(): void
    {
        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail());

        $this->get(route('lokasi-rak.index'))->assertForbidden();
        $this->tambah()->assertForbidden();
    }

    public function test_user_yang_dibatasi_gudang_lain_ditolak(): void
    {
        $user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $user->forceFill(['warehouse_access_type' => 'restricted'])->save();
        $user->gudangs()->sync([$this->gudangLain()->id]);
        $this->actingAs($user);

        $this->tambah()->assertForbidden();
        $this->import("Kode Lokasi,Rak,Level,Bin\nRB09-L01-B01,RB09,L01,B01\n")->assertForbidden();
        $this->getJson(route('lokasi-rak.data', ['gudang_id' => $this->pusat->id]))->assertForbidden();
        $this->deleteJson(route('lokasi-rak.destroy', $this->binB))->assertForbidden();
        $this->put(route('lokasi-rak.update', $this->binB), ['rak' => 'RB01', 'level' => 'L01', 'bin' => 'B02', 'tipe' => 'simpan'])->assertForbidden();
    }
}
