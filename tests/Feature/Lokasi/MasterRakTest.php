<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\StampsBomImporter;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    private function barangBelumRak(float $qty, ?Gudang $gudang = null): Produk
    {
        $kategori = Kategori::create(['nama' => 'Bahan Uji', 'dicatat_di_rak' => false]);
        $produk = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'BHN-UJI', 'nama' => 'Bahan Uji', 'tipe' => 'bahan', 'satuan' => 'pcs', 'is_active' => true]);
        app(StokService::class)->masuk($produk->id, ($gudang ?? $this->pusat)->id, $qty, 'mutasi_manual');

        return $produk;
    }

    private function centang(Kategori $kategori): TestResponse
    {
        return $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama, 'dicatat_di_rak' => '1']);
    }

    public function test_centang_kategori_berstok_langsung_masuk_rcv(): void
    {
        $produk = $this->barangBelumRak(12.5);

        $this->centang($produk->kategori()->firstOrFail())
            ->assertSessionHas('success', "Kategori produk berhasil diperbarui. 1 barang masuk RCV di {$this->pusat->nama}.");

        $this->assertTrue($produk->kategori()->firstOrFail()->dicatat_di_rak);
        $this->assertSame(12.5, $this->saldoRak($produk));
        $this->assertEquals(12.5, app(StokService::class)->saldo($produk->id, $this->pusat->id));
    }

    public function test_ganti_nama_kategori_rak_tidak_mengisi_rcv(): void
    {
        $produk = $this->barangBelumRak(10);
        $kategori = $produk->kategori()->firstOrFail();
        $kategori->update(['dicatat_di_rak' => true]);

        $this->put(route('kategori.update', $kategori), ['nama' => 'Bahan Uji Baru', 'dicatat_di_rak' => '1'])
            ->assertSessionHas('success', 'Kategori produk berhasil diperbarui.');

        $this->assertSame(0.0, $this->saldoRak($produk));
    }

    public function test_centang_kategori_mengisi_rcv_di_semua_gudang_aktif(): void
    {
        $lain = Gudang::where('tipe', 'operasional')->firstOrFail();
        $lain->forceFill(['pakai_lokasi_rak' => true, 'allow_negative_stock' => false])->save();
        $produk = $this->barangBelumRak(10);
        app(StokService::class)->masuk($produk->id, $lain->id, 4, 'mutasi_manual');

        $this->centang($produk->kategori()->firstOrFail())->assertSessionHas('success');

        $this->assertSame(4.0, (float) StokLokasi::where('gudang_id', $lain->id)->sum('qty_sisa'));
        $this->assertSame(10.0, $this->saldoRak($produk));
    }

    public function test_halaman_edit_meminta_konfirmasi_hanya_bila_barang_berstok_di_gudang_rak(): void
    {
        $produk = $this->barangBelumRak(10);

        $this->get(route('kategori.edit', $produk->kategori_id))->assertOk()->assertSee('tidak bisa dibatalkan', false);
        $this->get(route('produk.edit', $produk))->assertOk()->assertSee('tidak bisa dibatalkan', false);

        app(StokService::class)->setAbsolut($produk->id, $this->pusat->id, 0);

        $this->get(route('kategori.edit', $produk->kategori_id))->assertDontSee('tidak bisa dibatalkan', false);
        $this->get(route('produk.edit', $produk))->assertDontSee('tidak bisa dibatalkan', false);
    }

    public function test_barang_yang_belum_masuk_rcv_tidak_bisa_dikeluarkan(): void
    {
        $produk = $this->barangBelumRak(10);
        $produk->kategori()->firstOrFail()->update(['dicatat_di_rak' => true]);

        $this->assertThrows(fn () => app(StokService::class)->keluar($produk->id, $this->pusat->id, 1, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->rcv->id)), LokasiException::class);
        $this->assertEquals(10, app(StokService::class)->saldo($produk->id, $this->pusat->id));
    }

    public function test_salah_centang_bisa_dibatalkan_selama_belum_ada_stok_di_rak(): void
    {
        $gudang = Gudang::where('tipe', 'operasional')->firstOrFail();
        $produk = $this->barangBelumRak(10, $gudang);
        $kategori = $produk->kategori()->firstOrFail();
        $this->centang($kategori);

        $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama])->assertSessionHas('success');

        $this->assertFalse($kategori->fresh()->dicatat_di_rak);
        $this->assertEquals(10, app(StokService::class)->saldo($produk->id, $gudang->id));
    }

    public function test_salah_pindah_ke_kategori_rak_bisa_dikembalikan_selama_belum_ada_stok_di_rak(): void
    {
        $produk = $this->barangBelumRak(10);
        $asal = $produk->kategori_id;
        $produk->update(['kategori_id' => $this->botol->kategori_id]);

        $produk->update(['kategori_id' => $asal]);

        $this->assertSame($asal, $produk->fresh()->kategori_id);
    }

    public function test_stok_di_gudang_tanpa_rak_tidak_memberi_petunjuk(): void
    {
        $produk = $this->barangBelumRak(10, Gudang::where('tipe', 'operasional')->firstOrFail());

        $this->centang($produk->kategori()->firstOrFail())
            ->assertSessionHas('success', 'Kategori produk berhasil diperbarui.');
    }

    public function test_produk_berstok_boleh_dipindah_ke_kategori_rak(): void
    {
        $produk = $this->barangBelumRak(5);

        $this->put(route('produk.update', $produk), [
            'sku' => $produk->sku, 'kategori_id' => $this->botol->kategori_id, 'nama_produk' => 'Bahan Uji',
            'tipe' => 'bahan', 'satuan' => 'pcs', 'satuan_order_moq' => 0, 'is_active' => 1,
        ])->assertSessionHas('success', "Produk berhasil diperbarui. 1 barang masuk RCV di {$this->pusat->nama}.");

        $this->assertSame($this->botol->kategori_id, $produk->fresh()->kategori_id);
        $this->assertSame(5.0, $this->saldoRak($produk));
    }

    public function test_import_bom_yang_memberi_kategori_rak_mengisi_rcv(): void
    {
        Kategori::firstOrCreate(['nama' => 'Kemasan'])->update(['dicatat_di_rak' => true]);
        $produk = Produk::create(['sku' => 'KEM-TANPA', 'nama' => 'Botol Tanpa Kategori', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
        app(StokService::class)->masuk($produk->id, $this->pusat->id, 5, 'mutasi_manual');

        $csv = tmpfile();
        fwrite($csv, "Item;Variant;Ingredient;Qty;Unit\nParfum Uji;;Botol Tanpa Kategori;1;pcs\n");
        rewind($csv);
        app(StampsBomImporter::class)->importFromHandle($csv);

        $this->assertSame(5.0, $this->saldoRak($produk));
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
