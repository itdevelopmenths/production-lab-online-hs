<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterRakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function dataGudang(Gudang $gudang, array $override = []): array
    {
        return array_merge([
            'kode' => $gudang->kode,
            'nama' => $gudang->nama,
            'tipe' => $gudang->tipe,
            'status' => 'aktif',
            'is_pusat' => $gudang->is_pusat ? 1 : 0,
        ], $override);
    }

    public function test_centang_kategori_tidak_bisa_diubah_saat_berstok(): void
    {
        $this->isi($this->binA, 5);
        $kategori = $this->botol->kategori()->firstOrFail();

        $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama])->assertSessionHas('error');
        $this->assertTrue($kategori->fresh()->dicatat_di_rak);
    }

    public function test_centang_kategori_bisa_diubah_saat_stok_nol(): void
    {
        $kategori = $this->botol->kategori()->firstOrFail();

        $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama])->assertSessionHas('success');
        $this->assertFalse($kategori->fresh()->dicatat_di_rak);

        $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama, 'dicatat_di_rak' => '1'])->assertSessionHas('success');
        $this->assertTrue($kategori->fresh()->dicatat_di_rak);
    }

    public function test_form_kategori_punya_centang_dicatat_di_rak(): void
    {
        $this->get(route('kategori.edit', $this->botol->kategori()->firstOrFail()))
            ->assertSee('name="dicatat_di_rak"', false)
            ->assertSee('Dicatat di rak');
    }

    public function test_pindah_kategori_produk_lewat_model_ditolak_saat_berstok(): void
    {
        $biasa = Kategori::create(['nama' => 'Tanpa Rak']);
        $this->isi($this->binA, 5);

        $this->expectException(LokasiException::class);
        $this->botol->update(['kategori_id' => $biasa->id]);
    }

    public function test_produk_berstok_tidak_bisa_dipindah_ke_kategori_rak(): void
    {
        $rak = $this->botol->kategori_id;
        $biasa = Kategori::create(['nama' => 'Tanpa Rak']);
        $this->botol->update(['kategori_id' => $biasa->id]);
        app(\App\Services\StokService::class)->masuk($this->botol->id, $this->pusat->id, 5, 'mutasi_manual', null);

        $this->expectException(LokasiException::class);
        $this->botol->update(['kategori_id' => $rak]);
    }

    public function test_gudang_rak_tidak_boleh_mengizinkan_stok_negatif(): void
    {
        $this->put(route('gudang.update', $this->pusat), $this->dataGudang($this->pusat, ['allow_negative_stock' => 1]))
            ->assertSessionHasErrors('allow_negative_stock');

        $this->assertFalse((bool) $this->pusat->fresh()->allow_negative_stock);
    }

    public function test_produk_dan_gudang_berriwayat_lokasi_tidak_bisa_dihapus(): void
    {
        $this->isi($this->binA, 5);

        $this->deleteJson(route('produk.destroy', $this->botol))->assertStatus(422)->assertSee('lokasi');
        $this->assertNotNull(Produk::find($this->botol->id));

        $this->deleteJson(route('gudang.destroy', $this->pusat))->assertStatus(422);
        $this->assertNotNull(Gudang::find($this->pusat->id));
    }

    public function test_gudang_yang_hanya_punya_master_lokasi_tetap_bisa_dihapus(): void
    {
        $gudang = Gudang::create(['kode' => 'GD-KOSONG', 'nama' => 'Gudang Kosong', 'tipe' => $this->pusat->tipe, 'status' => 'aktif']);
        LokasiRak::create(['gudang_id' => $gudang->id, 'kode' => 'RB09-L01-B01', 'tipe' => LokasiRak::TIPE_SIMPAN]);

        $this->deleteJson(route('gudang.destroy', $gudang))->assertOk();
        $this->assertNull(Gudang::find($gudang->id));
    }
}
