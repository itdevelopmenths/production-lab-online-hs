<?php

namespace Tests\Feature\Lokasi;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MutasiManualRakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function mutasi(string $tipe, float $qty, array $extra = []): TestResponse
    {
        return $this->post(route('stok.mutasi'), array_merge([
            'produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id, 'tipe' => $tipe, 'qty' => $qty,
        ], $extra));
    }

    private function saldo(?Produk $produk = null): float
    {
        return app(StokService::class)->saldo(($produk ?? $this->botol)->id, $this->pusat->id);
    }

    public function test_stok_awal_barang_rak_masuk_rcv(): void
    {
        $this->mutasi('stok_awal', 7, ['hpp_satuan' => 1000])->assertSessionHas('success');

        $this->assertSame($this->rcv->id, StokLokasi::firstOrFail()->lokasi_id);
    }

    public function test_mutasi_masuk_tanpa_lokasi_pakai_rcv_dan_tanggal_hari_ini(): void
    {
        $this->mutasi('in', 7)->assertSessionHas('success');

        $lot = StokLokasi::firstOrFail();
        $this->assertSame([$this->rcv->id, now()->toDateString()], [$lot->lokasi_id, $lot->tanggal_fifo->toDateString()]);
    }

    public function test_mutasi_masuk_ke_bin_dengan_tanggal_fifo_pilihan(): void
    {
        $this->mutasi('in', 7, ['lokasi_id' => $this->binA->id, 'tanggal_fifo' => '2026-10-01'])->assertSessionHas('success');

        $lot = StokLokasi::firstOrFail();
        $this->assertSame([$this->binA->id, '2026-10-01'], [$lot->lokasi_id, $lot->tanggal_fifo->toDateString()]);
    }

    public function test_keluar_tanpa_lokasi_ditolak(): void
    {
        $this->isi($this->binA, 10);

        $this->mutasi('out', 3)->assertSessionHas('error');

        $this->assertEquals(10, $this->saldo());
        $this->assertEquals(10, $this->saldoRak());
    }

    public function test_keluar_dari_lokasi_memakai_lot_tertua(): void
    {
        $baru = $this->isi($this->binA, 5, '2026-11-10');
        $lama = $this->isi($this->binA, 5, '2026-11-01');

        $this->mutasi('out', 6, ['lokasi_id' => $this->binA->id])->assertSessionHas('success');

        $this->assertEquals(0, $lama->fresh()->qty_sisa);
        $this->assertEquals(4, $baru->fresh()->qty_sisa);
    }

    public function test_pilih_lot_wajib_beralasan(): void
    {
        $this->isi($this->binA, 5, '2026-11-01');
        $baru = $this->isi($this->binA, 5, '2026-11-10');

        $this->mutasi('out', 2, ['lot_id' => $baru->id])->assertSessionHasErrors('catatan');
        $this->mutasi('out', 2, ['lot_id' => $baru->id, 'catatan' => 'botol cacat'])->assertSessionHas('success');

        $this->assertEquals(3, $baru->fresh()->qty_sisa);
    }

    public function test_lot_milik_produk_lain_ditolak(): void
    {
        $lain = $this->produkRak('B-RAK-2');
        $this->isi($this->binA, 10);
        $lotLain = $this->isi($this->binA, 10, produk: $lain);

        $this->mutasi('out', 2, ['lot_id' => $lotLain->id, 'catatan' => 'x'])->assertSessionHas('error');

        $this->assertEquals(10, $lotLain->fresh()->qty_sisa);
        $this->assertEquals(10, $this->saldo());
    }

    public function test_barang_non_rak_mengabaikan_field_lokasi(): void
    {
        $kategori = Kategori::create(['nama' => 'Tanpa Rak']);
        $produk = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'NR-1', 'nama' => 'Bukan Rak', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);

        $this->mutasi('in', 5, ['produk_id' => $produk->id, 'lokasi_id' => $this->binA->id, 'lot_id' => 999999])->assertSessionHas('success');

        $this->assertEquals(5, $this->saldo($produk));
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_stock_opname_barang_rak_ditolak(): void
    {
        $this->isi($this->binA, 10);

        $this->post(route('stok.opname.store'), ['produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id, 'qty_fisik' => 8])
            ->assertSessionHas('error', "Barang B-RAK-1 dicatat per rak di {$this->pusat->nama}, jadi tidak bisa lewat Stock Opname. Pakai Mutasi Manual dan pilih lokasinya.");

        $this->assertEquals(10, $this->saldo());
    }

    public function test_lokasi_info(): void
    {
        $this->isi($this->binA, 5);

        $info = $this->getJson(route('stok.lokasi-info', ['produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id]))->assertOk()->json();

        $this->assertTrue($info['berlaku']);
        $this->assertSame(['RB01-L01-B01', 'RB01-L01-B02', 'RCV'], array_column($info['lokasi'], 'kode'));
        $this->assertSame(['RB01-L01-B01', '2026-11-01'], [$info['lot'][0]['kode'], $info['lot'][0]['tanggal_fifo']]);
        $this->assertEquals(5, $info['lot'][0]['qty']);
    }

    public function test_pilihan_produk_di_dropdown_sampai_ke_form_mutasi(): void
    {
        // Dropdown dipindah ke <body>; tanpa penerusan event, form tidak pernah tahu barang mana yang dipilih.
        $this->get(route('stok.index'))->assertSee('<template x-teleport="body" @product-selected', false);
    }

    public function test_form_mutasi_dikirim_dengan_pengecekan_isian_wajib(): void
    {
        $html = $this->get(route('stok.index'))->assertOk()->getContent();

        // form.submit() melewati validasi browser, sehingga halaman termuat ulang dan isian hilang.
        $this->assertStringNotContainsString("getElementById('form-mutasi-manual').submit()", $html);
        $this->assertStringContainsString('form="form-mutasi-manual"', $html);
    }
}
