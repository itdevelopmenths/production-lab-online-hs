<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\Gudang;
use App\Models\MutasiLokasi;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LokasiStokTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    private StokService $stok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
        $this->stok = app(StokService::class);
    }

    private function assertDitolak(callable $aksi): void
    {
        try {
            $aksi();
            $this->fail('Seharusnya ditolak.');
        } catch (LokasiException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_barang_non_rak_dan_gudang_tanpa_rak_tidak_berubah(): void
    {
        $oil = Produk::create(['sku' => 'OIL-X', 'nama' => 'Oil X', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $this->stok->masuk($oil->id, $this->pusat->id, 10, 'mutasi_manual');
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->stok->masuk($this->botol->id, $ops->id, 10, 'mutasi_manual');

        $this->assertSame(0, StokLokasi::count());
    }

    public function test_barang_rak_tanpa_konteks_ditolak_dan_stok_tidak_berubah(): void
    {
        $this->isi($this->binA, 100);

        $this->assertDitolak(fn () => $this->stok->keluar($this->botol->id, $this->pusat->id, 10, 'transfer', 'x'));
        $this->assertDitolak(fn () => $this->stok->masuk($this->botol->id, $this->pusat->id, 10, 'mutasi_manual'));
        $this->assertDitolak(fn () => $this->stok->setAbsolut($this->botol->id, $this->pusat->id, 5));

        $this->assertEquals(100, $this->stok->saldo($this->botol->id, $this->pusat->id));
        $this->assertEquals(100, $this->saldoRak());
    }

    public function test_masuk_ke_lot_yang_sama_dijumlahkan(): void
    {
        $this->isi($this->binA, 10);
        $lot = $this->isi($this->binA, 5);

        $this->assertEquals(15, $lot->qty_sisa);
        $this->assertSame(1, StokLokasi::count());
        $this->assertSame(2, MutasiLokasi::where('jenis', 'masuk')->where('ke_lokasi_id', $this->binA->id)->count());
    }

    public function test_keluar_dari_lokasi_memakai_lot_tertua_dan_mencatat_mutasi(): void
    {
        $lama = $this->isi($this->binA, 40, '2026-10-01');
        $baru = $this->isi($this->binA, 50, '2026-11-01');

        $kartu = $this->stok->keluar($this->botol->id, $this->pusat->id, 60, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id));

        $this->assertEquals(0, $lama->fresh()->qty_sisa);
        $this->assertEquals(30, $baru->fresh()->qty_sisa);
        $this->assertSame(2, MutasiLokasi::where('kartu_stok_id', $kartu->id)->where('jenis', 'keluar')->count());
    }

    public function test_keluar_melebihi_lot_atau_jumlah_lot_tidak_pas_ditolak(): void
    {
        $a = $this->isi($this->binA, 40);
        $this->isi($this->binB, 40);

        foreach ([
            [60, LokasiKonteks::dariLokasi($this->binA->id)],
            [30, LokasiKonteks::dariLot([$a->id => 20])],
            [50, LokasiKonteks::dariLot([$a->id => 50])],
        ] as [$qty, $konteks]) {
            $this->assertDitolak(fn () => $this->stok->keluar($this->botol->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: $konteks));
        }

        $this->assertEquals(80, $this->saldoRak());
        $this->assertEquals(80, $this->stok->saldo($this->botol->id, $this->pusat->id));
    }

    public function test_arah_konteks_yang_salah_ditolak(): void
    {
        $this->isi($this->binA, 40);

        $this->assertDitolak(fn () => $this->stok->masuk($this->botol->id, $this->pusat->id, 1, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id)));
        $this->assertDitolak(fn () => $this->stok->keluar($this->botol->id, $this->pusat->id, 1, 'mutasi_manual', lokasi: LokasiKonteks::masuk($this->binA->id, '2026-11-01')));
    }

    public function test_batal_transfer_dengan_dua_baris_sku_sama_kembali_tepat_sekali(): void
    {
        $a = $this->isi($this->binA, 100, '2026-10-01');
        $b = $this->isi($this->binB, 100, '2026-11-01');
        $this->stok->keluar($this->botol->id, $this->pusat->id, 30, 'transfer', 'trf-1', lokasi: LokasiKonteks::dariLot([$a->id => 30]));
        $this->stok->keluar($this->botol->id, $this->pusat->id, 20, 'transfer', 'trf-1', lokasi: LokasiKonteks::dariLot([$b->id => 20]));

        $this->stok->masuk($this->botol->id, $this->pusat->id, 30, 'transfer', 'trf-1', lokasi: LokasiKonteks::batalTransfer('item-1'));
        $this->stok->masuk($this->botol->id, $this->pusat->id, 20, 'transfer', 'trf-1', lokasi: LokasiKonteks::batalTransfer('item-2'));

        $this->assertEquals(100, $a->fresh()->qty_sisa);
        $this->assertEquals(100, $b->fresh()->qty_sisa);
        $this->assertSame(2, StokLokasi::count());
    }

    public function test_batal_transfer_tanpa_riwayat_masuk_area_penerimaan(): void
    {
        $this->stok->masuk($this->botol->id, $this->pusat->id, 15, 'transfer', 'trf-lama', lokasi: LokasiKonteks::batalTransfer('item-9'));

        $this->assertEquals(15, StokLokasi::where('lokasi_id', $this->rcv->id)->sum('qty_sisa'));
    }

    public function test_batal_transfer_dari_lokasi_nonaktif_masuk_area_penerimaan(): void
    {
        $a = $this->isi($this->binA, 25);
        $this->stok->keluar($this->botol->id, $this->pusat->id, 25, 'transfer', 'trf-2', lokasi: LokasiKonteks::dariLot([$a->id => 25]));
        $this->binA->update(['is_active' => false]);

        $this->stok->masuk($this->botol->id, $this->pusat->id, 25, 'transfer', 'trf-2', lokasi: LokasiKonteks::batalTransfer('item-1'));

        $this->assertEquals(0, $a->fresh()->qty_sisa);
        $this->assertEquals(25, StokLokasi::where('lokasi_id', $this->rcv->id)->sum('qty_sisa'));
        $this->assertSame('2026-11-01', StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail()->tanggal_fifo->toDateString());
    }

    public function test_pesan_tanpa_lokasi_menyebut_gudang_dan_proses(): void
    {
        $this->isi($this->binA, 10);
        $this->expectException(LokasiException::class);
        $this->expectExceptionMessage("Barang B-RAK-1 dicatat per rak di {$this->pusat->nama}. Proses Batch Produksi belum bisa memilih lokasi rak, jadi stok tidak diubah. Hubungi admin.");

        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 1, 'batch_produksi');
    }
}
