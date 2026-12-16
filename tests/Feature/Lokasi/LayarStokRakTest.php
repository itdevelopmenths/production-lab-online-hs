<?php

namespace Tests\Feature\Lokasi;

use App\Models\BarangDatang;
use App\Models\BarangDatangItem;
use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\StokLokasi;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Lokasi\BacaCsv;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\LokasiRingkasanService;
use App\Services\Lokasi\LokasiService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayarStokRakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function baris(string $tab, array $filter = []): array
    {
        return $this->getJson(route('stok.lokasi.data', ['tab' => $tab] + $filter))->assertOk()->json('data');
    }

    private function masukRcv(float $qty, string $sumberTipe, string $sumberId): StokLokasi
    {
        app(StokService::class)->masuk($this->botol->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: LokasiKonteks::penerimaan('2026-11-05', $sumberTipe, $sumberId));

        return StokLokasi::where('lokasi_id', $this->rcv->id)->where('sumber_tipe', $sumberTipe)->firstOrFail();
    }

    private function dibatasiKeGudangLain(): User
    {
        $user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $user->forceFill(['warehouse_access_type' => 'restricted'])->save();
        $user->gudangs()->sync([Gudang::where('kode', 'GD-OPS')->value('id')]);
        $user->revokePermissionTo('stok.view.all');

        return $user;
    }

    public function test_halaman_render_untuk_keempat_tab(): void
    {
        $this->isi($this->binA, 5);

        foreach (['lokasi', 'fifo', 'mutasi', 'belum'] as $tab) {
            $this->get(route('stok.lokasi.index', ['tab' => $tab]))->assertOk()->assertSee('Stok per Rak')->assertSee('Export CSV');
        }
        $this->get(route('stok.index'))->assertOk()->assertSee('Belum Ditempatkan');
    }

    public function test_tujuan_pindah_mendahulukan_rak_kosong_dan_menandai_yang_terisi(): void
    {
        $this->isi($this->binA, 5);
        // Lot yang sudah habis dipindah tidak membuat raknya dianggap terisi.
        $lot = $this->isi($this->bin('B03'), 2);
        app(LokasiService::class)->pindah($lot->id, [['lokasi_id' => $this->binA->id, 'qty' => 2]], null, false);

        $this->get(route('stok.lokasi.index'))->assertOk()->assertViewHas(
            'lokasiTujuan',
            fn ($tujuan) => $tujuan->map(fn (LokasiRak $l) => [$l->kode, (bool) $l->terisi])->all() === [
                ['RB01-L01-B02', false],
                ['RB01-L01-B03', false],
                ['RB01-L01-B01', true],
                [$this->rcv->kode, false],
            ],
        );
    }

    public function test_tab_stok_per_lokasi_menjumlahkan_lot_dan_menandai_bin_kosong(): void
    {
        $this->isi($this->binA, 5, '2026-11-01');
        $this->isi($this->binA, 3, '2026-11-02');

        $per = collect($this->baris('lokasi'))->keyBy('kode_lokasi');

        $this->assertEquals(8, $per['RB01-L01-B01']['qty']);
        $this->assertSame('B-RAK-1', $per['RB01-L01-B01']['sku']);
        $this->assertEquals(0, $per['RB01-L01-B02']['qty']);

        $terisi = array_column($this->baris('lokasi', ['status_bin' => 'terisi']), 'kode_lokasi');
        $kosong = array_column($this->baris('lokasi', ['status_bin' => 'kosong']), 'kode_lokasi');
        $this->assertSame(['RB01-L01-B01'], $terisi);
        $this->assertSame(['RB01-L01-B02', 'RCV'], $kosong);
        $this->assertSame(['RB01-L01-B01'], array_column($this->baris('lokasi', ['produk_id' => $this->botol->id]), 'kode_lokasi'));
    }

    public function test_tab_fifo_urut_tanggal_dengan_nomor_po(): void
    {
        $po = PurchaseOrder::create([
            'no_po' => 'PO-RAK-1', 'supplier_id' => Supplier::active()->value('id'), 'gudang_id' => $this->pusat->id,
            'tanggal' => now()->toDateString(), 'skema_bayar' => 'tempo', 'status' => 'selesai',
            'subtotal_produk' => 100, 'grand_total' => 100, 'created_by' => auth()->id(),
        ]);
        $poItem = $po->items()->create(['produk_id' => $this->botol->id, 'qty' => 4, 'harga_total' => 100, 'hpp_per_satuan' => 25]);
        $bardat = BarangDatang::create(['po_id' => $po->id, 'tanggal_terima' => '2026-11-05', 'kondisi' => 'baik', 'created_by' => auth()->id()]);
        $item = BarangDatangItem::create(['bardat_id' => $bardat->id, 'po_item_id' => $poItem->id, 'qty_diterima' => 4, 'selisih' => 0]);

        $this->masukRcv(4, 'barang_datang_item', (string) $item->id);
        $this->isi($this->binA, 2, '2026-11-01');

        $baris = $this->baris('fifo');

        $this->assertSame(['2026-11-01', '2026-11-05'], array_column($baris, 'tanggal_fifo'));
        $this->assertSame(['-', 'PO-RAK-1'], array_column($baris, 'no_po'));
        $this->assertSame(['PO-RAK-1'], array_column($this->baris('belum'), 'no_po'));
    }

    public function test_tab_mutasi_mencatat_asal_tujuan_dan_pencatat(): void
    {
        $this->isi($this->binA, 5);

        $baris = $this->baris('mutasi')[0];

        $this->assertSame(['-', 'RB01-L01-B01', 'masuk'], [$baris['dari'], $baris['ke'], $baris['jenis']]);
        $this->assertSame(auth()->user()->name, $baris['pencatat']);
        $this->assertEquals(5, $baris['qty']);
    }

    public function test_tab_mutasi_menampilkan_gudang_asal_dan_tujuan(): void
    {
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $transfer = Transfer::create([
            'no_transaksi' => 'TRF-RAK-1', 'jenis' => 'pemenuhan_request_bahan', 'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $ops->id, 'status' => 'dikirim', 'created_by' => auth()->id(),
        ]);
        $stok = app(StokService::class);
        $arah = fn (): array => collect($this->baris('mutasi'))
            ->map(fn (array $b) => [$b['jenis'], $b['gudang_dari'], $b['gudang_ke']])->all();
        $pusat = $this->pusat->nama;

        $lot = $this->isi($this->binA, 5);
        $this->assertContains(['masuk', '-', $pusat], $arah());

        $this->post(route('stok.lokasi.pindah'), ['stok_lokasi_id' => $lot->id, 'tujuan' => [['lokasi_id' => $this->binB->id, 'qty' => 1]]]);
        $this->assertContains(['pindah', $pusat, $pusat], $arah());

        $stok->keluar($this->botol->id, $this->pusat->id, 2, 'transfer', $transfer->id, lokasi: LokasiKonteks::dariLokasi($this->binA->id));
        $this->assertContains(['keluar', $pusat, $ops->nama], $arah());

        // Pembatalan: barang kembali dari arah gudang tujuan ke gudang asal.
        $stok->masuk($this->botol->id, $this->pusat->id, 2, 'transfer', $transfer->id, lokasi: LokasiKonteks::batalTransfer('item-1'));
        $this->assertContains(['masuk', $ops->nama, $pusat], $arah());
    }

    public function test_gudang_belum_aktif_tidak_muncul(): void
    {
        $this->isi($this->binA, 5);
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();

        foreach (['lokasi', 'fifo', 'mutasi', 'belum'] as $tab) {
            $this->assertSame([], $this->baris($tab), $tab);
        }
    }

    public function test_user_gudang_lain_tidak_melihat_dan_tidak_bisa_memindah(): void
    {
        $lot = $this->isi($this->binA, 5);
        $this->actingAs($this->dibatasiKeGudangLain());

        $this->assertSame([], $this->baris('fifo'));
        $this->post(route('stok.lokasi.pindah'), ['stok_lokasi_id' => $lot->id, 'tujuan' => [['lokasi_id' => $this->binB->id, 'qty' => 1]]])
            ->assertForbidden();
        $this->assertEquals(5, $lot->fresh()->qty_sisa);
    }

    public function test_pindah_memecah_lot_ke_beberapa_tujuan(): void
    {
        $lot = $this->masukRcv(10, 'mutasi_manual', 'x');

        $this->post(route('stok.lokasi.pindah'), ['stok_lokasi_id' => $lot->id, 'tujuan' => [
            ['lokasi_id' => $this->binA->id, 'qty' => 6],
            ['lokasi_id' => $this->binB->id, 'qty' => 4],
        ]])->assertSessionHas('success');

        $this->assertEquals(0, $lot->fresh()->qty_sisa);
        $this->assertEquals(10, $this->saldoRak());
    }

    public function test_pindah_ke_rcv_hanya_untuk_pemegang_koreksi(): void
    {
        $lot = $this->isi($this->binA, 5);
        $data = ['stok_lokasi_id' => $lot->id, 'tujuan' => [['lokasi_id' => $this->rcv->id, 'qty' => 2]]];
        $manager = auth()->user();

        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());
        $this->post(route('stok.lokasi.pindah'), $data)->assertSessionHas('error');
        $this->assertEquals(5, $lot->fresh()->qty_sisa);

        $this->actingAs($manager);
        $this->post(route('stok.lokasi.pindah'), $data)->assertSessionHas('success');
        $this->assertEquals(3, $lot->fresh()->qty_sisa);
    }

    public function test_pindah_menolak_qty_pecahan(): void
    {
        $lot = $this->isi($this->binA, 5);

        $this->post(route('stok.lokasi.pindah'), ['stok_lokasi_id' => $lot->id, 'tujuan' => [['lokasi_id' => $this->binB->id, 'qty' => 1.5]]])
            ->assertSessionHasErrors('tujuan.0.qty');
    }

    public function test_export_csv_menetralkan_rumus(): void
    {
        $this->botol->update(['nama' => '=HYPERLINK("x")']);
        $this->isi($this->binA, 5);

        $isi = $this->get(route('stok.lokasi.export', 'lokasi'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $isi);
        $this->assertStringContainsString('RB01-L01-B01', $isi);
        $this->assertStringContainsString('Kode Lokasi', $isi);
        foreach (['fifo', 'mutasi'] as $tab) {
            $this->assertStringContainsString("'=HYPERLINK", $this->get(route('stok.lokasi.export', $tab))->assertOk()->streamedContent(), $tab);
        }
        $this->get(route('stok.lokasi.export', 'belum'))->assertOk();
        $this->assertSame(["'+1", "'-x", "'@a", 'biasa'], array_map([BacaCsv::class, 'amankan'], ['+1', '-x', '@a', 'biasa']));
    }

    public function test_buku_saldo_menampilkan_ringkasan_rak(): void
    {
        $this->isi($this->binA, 5, '2026-11-02');
        $this->masukRcv(3, 'mutasi_manual', 'x');
        $biasa = Produk::create(['kategori_id' => Kategori::create(['nama' => 'Tanpa Rak'])->id, 'sku' => 'NR-1', 'nama' => 'Bukan Rak', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
        app(StokService::class)->masuk($biasa->id, $this->pusat->id, 1, 'mutasi_manual');

        $data = collect($this->getJson(route('stok.data', ['gudang_id' => $this->pusat->id, 'length' => 200]))->assertOk()->json('data'))->keyBy('sku');

        $this->assertSame('3 pcs', $data['B-RAK-1']['belum_ditempatkan']);
        $this->assertSame('1', $data['B-RAK-1']['jumlah_lokasi']);
        $this->assertSame('02/11/2026', $data['B-RAK-1']['fifo_tertua']);
        $this->assertStringContainsString('Rincian Rak', $data['B-RAK-1']['action']);
        $this->assertSame(['-', '-', '-'], [$data['NR-1']['belum_ditempatkan'], $data['NR-1']['jumlah_lokasi'], $data['NR-1']['fifo_tertua']]);
    }

    public function test_umur_rcv_dihitung_dari_kedatangan_terakhir_setelah_lot_kosong(): void
    {
        $lot = $this->masukRcv(10, 'barang_datang_item', 'X');
        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 10, 'mutasi_manual', lokasi: LokasiKonteks::dariLot([$lot->id => 10]));
        $this->travel(3)->days();
        $this->masukRcv(10, 'barang_datang_item', 'X');

        $this->assertSame(0, app(LokasiRingkasanService::class)->untuk(null)['rcv_lebih_sehari']);
    }

    public function test_tab_belum_menampilkan_umur_isi_tertua(): void
    {
        $this->masukRcv(10, 'barang_datang_item', 'X');
        $this->travel(3)->days();
        $this->masukRcv(5, 'barang_datang_item', 'X');

        $this->assertEquals(3, $this->baris('belum')[0]['umur']);
    }

    public function test_ada_dropdown_filter_lokasi(): void
    {
        $this->get(route('stok.lokasi.index'))->assertOk()->assertSee('name="lokasi_id"', false)->assertSee('Semua Lokasi');
    }

    public function test_export_mengikuti_pencarian_dengan_titik_koma(): void
    {
        $this->isi($this->binA, 5);
        $this->isi($this->binB, 7, produk: $this->produkRak('B-RAK-2'));

        $isi = $this->get(route('stok.lokasi.export', ['tab' => 'fifo', 'cari' => 'rak-2']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Kode Barang";"Nama Barang"', $isi);
        $this->assertStringContainsString('B-RAK-2', $isi);
        $this->assertStringNotContainsString('B-RAK-1', $isi);

        $kosong = $this->get(route('stok.lokasi.export', ['tab' => 'fifo', 'cari' => 'tidak-ada']))->assertOk()->streamedContent();
        $this->assertSame(1, substr_count(trim($kosong), "\n") + 1);
    }

    /** Lokasi milik gudang lain tidak tampil di dropdown, jadi tidak boleh ikut menyaring diam-diam. */
    public function test_filter_lokasi_milik_gudang_lain_diabaikan(): void
    {
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $ops->forceFill(['pakai_lokasi_rak' => true, 'allow_negative_stock' => false])->save();
        $binOps = LokasiRak::create(['gudang_id' => $ops->id, 'kode' => 'RB09-L01-B01', 'rak' => 'RB09', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => true]);
        app(StokService::class)->masuk($this->botol->id, $ops->id, 4, 'mutasi_manual', lokasi: LokasiKonteks::masuk($binOps->id, '2026-11-01'));

        $baris = $this->baris('fifo', ['gudang_id' => $ops->id, 'lokasi_id' => $this->binA->id]);

        $this->assertSame(['RB09-L01-B01'], array_column($baris, 'kode_lokasi'));
    }
}
