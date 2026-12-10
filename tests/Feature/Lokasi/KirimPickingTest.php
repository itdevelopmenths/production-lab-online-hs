<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Http\Controllers\TransferController;
use App\Models\Kategori;
use App\Models\MutasiLokasi;
use App\Models\PickingList;
use App\Models\PickingListItem;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Services\Lokasi\CadanganService;
use App\Services\Lokasi\SaldoAwalLokasiService;
use App\Services\Picking\PickingListService;
use App\Services\StokService;
use App\Services\TransferService;
use App\Services\Lokasi\LokasiRakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class KirimPickingTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function kirim(Transfer $t): void
    {
        app(TransferService::class)->ship($t->fresh(), auth()->user());
    }

    private function siapLaluKirim(Transfer $t): void
    {
        app(PickingListService::class)->siapAmbil($t->pickingList);
        $this->kirim($t);
    }

    private function saldo(Produk $produk): float
    {
        return app(StokService::class)->saldo($produk->id, $this->pusat->id);
    }

    public function test_kirim_memotong_lot_lalu_batal_mengembalikan(): void
    {
        [$a, $b, $c] = $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 6000]]);

        $this->assertThrows(fn () => $this->kirim($t), ValidationException::class);
        $this->assertEquals(9990, $this->saldo($this->botol));

        $this->siapLaluKirim($t);

        $this->assertSame([0.0, 3000.0, 990.0], [$a->fresh()->qty_sisa, $b->fresh()->qty_sisa, $c->fresh()->qty_sisa]);
        $this->assertEquals(3990, $this->saldo($this->botol));
        $this->assertSame('selesai', $t->pickingList->fresh()->status);
        $this->assertSame(2, MutasiLokasi::where('referensi_id', $t->id)->where('jenis', 'keluar')->count());

        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'Salah kirim');
        $this->assertSame([4000.0, 5000.0], [$a->fresh()->qty_sisa, $b->fresh()->qty_sisa]);
        $this->assertSame('selesai', $t->pickingList->fresh()->status);
    }

    public function test_batal_draft_membatalkan_picking_dan_melepas_cadangan(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);

        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'Tidak jadi');

        $this->assertSame(['dibatalkan', 'Tidak jadi'], [$t->pickingList->fresh()->status, $t->pickingList->fresh()->alasan_batal]);
        $this->assertSame([], app(CadanganService::class)->perLot([$lot->id]));
    }

    public function test_item_nol_dilewati_saat_kirim_terima_dan_surat_jalan(): void
    {
        $this->isi($this->binA, 100);
        $kosong = $this->produkRak('B-KOSONG');
        $t = $this->transfer([[$this->botol->id, 50], [$kosong->id, 30]]);

        $this->siapLaluKirim($t);

        $html = view('pdf.surat-jalan', ['transfer' => $t->fresh()->load(TransferController::RELASI_SURAT_JALAN)])->render();
        $this->assertStringContainsString('B-RAK-1', $html);
        $this->assertStringNotContainsString('B-KOSONG', $html);

        app(TransferService::class)->receive($t->fresh(), ['items' => $t->fresh('items')->items->map(fn ($i) => [
            'id' => $i->id, 'qty_baik' => $i->qty_dikirim, 'qty_rusak' => 0,
        ])->all()], auth()->user());
        $this->assertSame('selesai', $t->fresh()->status);
    }

    public function test_semua_item_nol_tidak_bisa_dikirim(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 50]]);
        app(PickingListService::class)->ubahQty($t->pickingList, [$t->pickingList->items[0]->id => 0], 'Fisik kosong');

        $this->assertThrows(fn () => $this->siapLaluKirim($t), ValidationException::class);
        $this->assertSame('draft', $t->fresh()->status);
        $this->assertSame('siap_ambil', $t->pickingList->fresh()->status);
    }

    public function test_transfer_campuran_memotong_barang_non_rak_seperti_biasa(): void
    {
        $this->isi($this->binA, 100);
        $kategori = Kategori::create(['nama' => 'Bibit Uji', 'dicatat_di_rak' => false]);
        $oil = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'OIL-UJI', 'nama' => 'Bibit', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        app(StokService::class)->masuk($oil->id, $this->pusat->id, 5000, 'mutasi_manual');

        $this->siapLaluKirim($this->transfer([[$this->botol->id, 40], [$oil->id, 2000]]));

        $this->assertEquals([60, 3000], [$this->saldo($this->botol), $this->saldo($oil)]);
        $this->assertEquals(60, $this->saldoRak());
    }

    public function test_kirim_langsung_dari_form_ditolak_tanpa_menyimpan_transfer(): void
    {
        $this->isi($this->binA, 100);

        $this->post(route('transfers.store'), [
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $this->ops()->id,
            'action' => 'ship',
            'items' => [['produk_id' => $this->botol->id, 'qty_dikirim' => 10]],
        ])->assertSessionHasErrors('status');

        $this->assertSame([0, 0], [Transfer::count(), PickingList::count()]);
        $this->assertEquals(100, $this->saldo($this->botol));
    }

    public function test_draft_lama_harus_dibuatkan_picking_dulu(): void
    {
        $this->isi($this->binA, 100);
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $t = $this->transfer([[$this->botol->id, 10]]);
        $this->pusat->forceFill(['pakai_lokasi_rak' => true])->save();

        $this->assertThrows(fn () => $this->kirim($t), ValidationException::class);

        $picking = app(PickingListService::class)->buat($t->fresh());
        app(PickingListService::class)->siapAmbil($picking);
        $this->kirim($t);

        $this->assertEquals(90, $this->saldoRak());
    }

    public function test_nonaktifkan_ditolak_selama_ada_picking_aktif(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 10]]);
        $saldoAwal = app(SaldoAwalLokasiService::class);

        $this->assertThrows(fn () => $saldoAwal->nonaktifkan($this->pusat->id), LokasiException::class);

        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'uji');
        $saldoAwal->nonaktifkan($this->pusat->id);

        $baris = PickingListItem::sole();
        $this->assertNull($baris->stok_lokasi_id);
        $this->assertSame($this->binA->id, $baris->lokasi_id);
    }

    public function test_dua_transfer_berbagi_lot_terkirim_dan_kirim_ulang_ditolak(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t1 = $this->transfer([[$this->botol->id, 60]]);
        $t2 = $this->transfer([[$this->botol->id, 60]]);

        $this->siapLaluKirim($t1);
        $this->siapLaluKirim($t2);

        $this->assertEquals(0, $lot->fresh()->qty_sisa);
        $this->assertEquals(0, $this->saldo($this->botol));
        $this->assertThrows(fn () => $this->kirim($t1), ValidationException::class);
    }

    public function test_batal_setelah_kirim_tetap_bisa_walau_ada_item_nol(): void
    {
        $this->isi($this->binA, 100);
        $kosong = $this->produkRak('B-KOSONG');
        $t = $this->transfer([[$this->botol->id, 50], [$kosong->id, 4]]);
        app(PickingListService::class)->siapAmbil($t->pickingList);
        app(TransferService::class)->ship($t->fresh(), auth()->user());

        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'Salah kirim');

        $this->assertSame('dibatalkan', $t->fresh()->status);
        $this->assertEquals(100, $this->saldoRak());
    }

    public function test_lokasi_yang_dicadangkan_tidak_bisa_dijadikan_karantina(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 50]]);
        $data = ['rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'karantina', 'is_active' => true];

        try {
            app(LokasiRakService::class)->simpan($this->pusat->id, $data, $this->binA);
            $this->fail('Seharusnya ditolak.');
        } catch (LokasiException $e) {
            $this->assertStringContainsString($t->pickingList->no_picking, $e->getMessage());
        }
        $this->assertSame('simpan', $this->binA->fresh()->tipe);

        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'uji');
        app(LokasiRakService::class)->simpan($this->pusat->id, $data, $this->binA);
        $this->assertSame('karantina', $this->binA->fresh()->tipe);
    }

    private function oilBelumRak(): Produk
    {
        $kategori = Kategori::create(['nama' => 'Bibit Uji', 'dicatat_di_rak' => false]);
        $oil = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'OIL-UJI', 'nama' => 'Bibit', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        app(StokService::class)->masuk($oil->id, $this->pusat->id, 20, 'mutasi_manual');

        return $oil;
    }

    private function jadikanRak(Produk $produk): void
    {
        $produk->kategori()->firstOrFail()->update(['dicatat_di_rak' => true]);
    }

    /** Draft yang dibuat sebelum kolom qty_diminta ada: nilainya kosong untuk barang non-rak. */
    private function jadikanDraftLama(TransferItem $item): void
    {
        $item->forceFill(['qty_diminta' => null])->save();
    }

    private function isiRcv(): void
    {
        app(SaldoAwalLokasiService::class)->isiSelisihKeRcv($this->pusat->id, '2026-11-05');
    }

    public function test_draft_berpicking_bisa_dikirim_setelah_hitung_ulang_fifo(): void
    {
        $this->isi($this->binA, 100);
        $oil = $this->oilBelumRak();
        $t = $this->transfer([[$this->botol->id, 40], [$oil->id, 10]]);
        $item = $t->items->firstWhere('produk_id', $oil->id);
        $this->jadikanDraftLama($item);
        $picking = app(PickingListService::class);
        $this->jadikanRak($oil);
        $picking->siapAmbil($t->pickingList);

        try {
            $this->kirim($t);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Barang OIL-UJI belum punya lot di Picking List. Tekan "Hitung ulang FIFO" pada barang itu.', $e->errors()['status'][0]);
        }

        // Ditekan sebelum stok masuk RCV: ditolak, supaya barang tidak diam-diam tertinggal saat dikirim.
        $this->assertThrows(fn () => $picking->kembaliFifo($t->pickingList, $item->fresh()), ValidationException::class);
        $this->assertEquals(10, $item->fresh()->qty_dikirim);
        $this->assertThrows(fn () => $this->kirim($t), ValidationException::class);

        $this->isiRcv();
        $picking->kembaliFifo($t->pickingList, $item->fresh());
        $this->kirim($t);

        $this->assertSame('dikirim', $t->fresh()->status);
        $this->assertEquals([10, 10], [$this->saldo($oil), $this->saldoRak($oil)]);
    }

    public function test_non_fifo_bisa_dipakai_pada_barang_yang_baru_jadi_barang_rak(): void
    {
        $this->isi($this->binA, 100);
        $oil = $this->oilBelumRak();
        $t = $this->transfer([[$this->botol->id, 40], [$oil->id, 10]]);
        $item = $t->items->firstWhere('produk_id', $oil->id);
        $this->jadikanDraftLama($item);
        $this->jadikanRak($oil);
        $this->isiRcv();
        $lot = StokLokasi::where('produk_id', $oil->id)->firstOrFail();

        app(PickingListService::class)->nonFifo($t->pickingList, $item, [$lot->id => 10], 'Uji');

        $this->assertEquals([10, 10], [$item->fresh()->qty_dikirim, $item->fresh()->qty_diminta]);
    }

    public function test_draft_tanpa_picking_bisa_dibuatkan_setelah_rcv_terisi(): void
    {
        $oil = $this->oilBelumRak();
        $t = $this->transfer([[$oil->id, 10]]);
        $this->jadikanRak($oil);
        $this->isiRcv();

        $picking = app(PickingListService::class)->buat($t->fresh());
        app(PickingListService::class)->siapAmbil($picking);
        $this->kirim($t);

        $this->assertEquals([10, 10], [$this->saldo($oil), $this->saldoRak($oil)]);
    }

    public function test_transfer_baru_sebelum_rcv_terisi_ditolak_bila_lot_tidak_cukup(): void
    {
        $this->isi($this->binA, 100);
        $oil = $this->oilBelumRak();
        $this->jadikanRak($oil);
        // Penerimaan sesudah centang: hanya 5 yang berlokasi, 20 stok lama belum.
        $this->isi($this->rcv, 5, '2026-11-05', $oil);

        try {
            $this->transfer([[$this->botol->id, 40], [$oil->id, 10]]);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Stok OIL-UJI di gudang ini belum semuanya punya lokasi. Tekan "Masukkan selisih ke RCV" di Lokasi Rak → Master Lokasi dulu.', $e->errors()['items'][0]);
        }
        $this->assertSame([0, 0], [Transfer::count(), PickingList::count()]);

        // Permintaan yang tercukupi lot yang ada tetap jalan.
        $this->assertEquals(5, $this->transfer([[$oil->id, 5]])->items[0]->qty_dikirim);
    }
}
