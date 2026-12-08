<?php

namespace Tests\Feature\Lokasi;

use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BuatPickingListTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function oil(float $stok = 5000): Produk
    {
        $kategori = Kategori::firstOrCreate(['nama' => 'Bibit Uji'], ['dicatat_di_rak' => false]);
        $oil = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'OIL-UJI', 'nama' => 'Bibit Uji', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        app(StokService::class)->masuk($oil->id, $this->pusat->id, $stok, 'mutasi_manual');

        return $oil;
    }

    public function test_rekomendasi_fifo_contoh_prd(): void
    {
        [$a, $b] = $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 6000]]);

        $this->assertSame('draft', $t->pickingList->status);
        $this->assertSame('PL-'.date('Ym').'-0001', $t->pickingList->no_picking);
        $this->assertEquals([$a->id => 4000, $b->id => 2000], $t->pickingList->items->pluck('qty_ambil', 'stok_lokasi_id')->all());
        $this->assertEquals(6000, $t->items[0]->qty_dikirim);
    }

    public function test_stok_kurang_menurunkan_qty_kirim(): void
    {
        $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 12000]]);

        $this->assertEquals(9990, $t->items[0]->qty_dikirim);
        $this->assertEquals(12000, $t->items[0]->qty_diminta);
    }

    public function test_baris_kedua_dan_transfer_kedua_tidak_memakai_cadangan(): void
    {
        $this->isi($this->binA, 600);
        $t1 = $this->transfer([[$this->botol->id, 400], [$this->botol->id, 150]]);
        $t2 = $this->transfer([[$this->botol->id, 200]]);

        $this->assertEquals(550, $t1->pickingList->items->sum('qty_ambil'));
        $this->assertEquals(50, $t2->items[0]->qty_dikirim);
        $this->assertSame('PL-'.date('Ym').'-0002', $t2->pickingList->no_picking);
    }

    public function test_barang_non_rak_ikut_transfer_tanpa_baris_picking(): void
    {
        $this->isi($this->binA, 100);
        $oil = $this->oil();
        $t = $this->transfer([[$this->botol->id, 80], [$oil->id, 2000]]);

        $this->assertSame([$this->botol->id], $t->pickingList->items->pluck('produk_id')->unique()->values()->all());
        $this->assertEquals(2000, $t->items->firstWhere('produk_id', $oil->id)->qty_dikirim);
    }

    public function test_transfer_tanpa_barang_rak_tanpa_picking_list(): void
    {
        $t = $this->transfer([[$this->oil()->id, 100]]);

        $this->assertNull($t->pickingList);
        $this->assertSame(0, PickingList::count());
    }

    public function test_karantina_dan_lokasi_nonaktif_dilewati(): void
    {
        $karantina = $this->bin('Q01');
        $this->isi($karantina, 500, '2026-01-01');
        $karantina->update(['tipe' => LokasiRak::TIPE_KARANTINA]);
        $this->isi($this->binB, 500, '2026-01-02');
        $this->binB->update(['is_active' => false]);
        $lot = $this->isi($this->binA, 100, '2026-11-01');

        $t = $this->transfer([[$this->botol->id, 300]]);

        $this->assertEquals([$lot->id => 100], $t->pickingList->items->pluck('qty_ambil', 'stok_lokasi_id')->all());
    }

    public function test_tanggal_sama_diurutkan_menurut_kode_lokasi(): void
    {
        $this->isi($this->binB, 50);
        $this->isi($this->binA, 50);

        $t = $this->transfer([[$this->botol->id, 60]]);

        $this->assertSame(['RB01-L01-B01', 'RB01-L01-B02'], $t->pickingList->items->sortBy('urutan')->pluck('lokasi.kode')->all());
    }

    public function test_pecahan_di_dalam_lot_tidak_diambil(): void
    {
        $this->isi($this->binA, 10.5);

        $t = $this->transfer([[$this->botol->id, 20]]);

        $this->assertEquals(10, $t->items[0]->qty_dikirim);
    }

    public function test_barang_tanpa_stok_tetap_ada_dengan_qty_nol(): void
    {
        $this->isi($this->binA, 100);
        $kosong = $this->produkRak('B-RAK-2');

        $t = $this->transfer([[$this->botol->id, 50], [$kosong->id, 30]]);

        $item = $t->items->firstWhere('produk_id', $kosong->id);
        $this->assertEquals(0, $item->qty_dikirim);
        $this->assertEquals(30, $item->qty_diminta);
    }

    public function test_semua_barang_kosong_ditolak_dan_request_tetap_disetujui(): void
    {
        $request = StockRequest::create([
            'no_request' => 'REQ-UJI-1', 'jenis' => 'request_bahan', 'status' => 'disetujui',
            'gudang_asal_id' => $this->ops()->id, 'gudang_pemohon_id' => $this->ops()->id,
            'gudang_tujuan_id' => $this->pusat->id, 'created_by' => auth()->id(),
        ]);

        $this->assertThrows(fn () => $this->transfer([[$this->botol->id, 30]], ['request_id' => $request->id]), ValidationException::class);

        $this->assertSame(0, Transfer::count());
        $this->assertSame('disetujui', $request->fresh()->status);
    }
}
