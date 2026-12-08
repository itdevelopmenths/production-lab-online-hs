<?php

namespace Tests\Feature\Lokasi;

use App\Models\BarangDatang;
use App\Models\BarangDatangItem;
use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Picking\PickingListService;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CetakPickingTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function siap(Transfer $t): void
    {
        app(PickingListService::class)->siapAmbil($t->pickingList);
    }

    private function produkBiasa(): Produk
    {
        $kategori = Kategori::create(['nama' => 'Tanpa Rak']);
        $produk = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'NR-1', 'nama' => 'Label NR', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
        app(StokService::class)->masuk($produk->id, $this->pusat->id, 50, 'mutasi_manual');

        return $produk;
    }

    private function request(): StockRequest
    {
        return StockRequest::create([
            'no_request' => 'REQ-CETAK-1', 'jenis' => 'request_bahan', 'status' => 'disetujui',
            'gudang_pemohon_id' => $this->ops()->id, 'gudang_tujuan_id' => $this->pusat->id,
            'tanggal_request' => now()->toDateString(), 'created_by' => auth()->id(),
        ]);
    }

    private function nomorPo(): string
    {
        $po = PurchaseOrder::create([
            'no_po' => 'PO-CETAK-1', 'supplier_id' => Supplier::active()->value('id'), 'gudang_id' => $this->pusat->id,
            'tanggal' => now()->toDateString(), 'skema_bayar' => 'tempo', 'status' => 'selesai',
            'subtotal_produk' => 100, 'grand_total' => 100, 'created_by' => auth()->id(),
        ]);
        $poItem = $po->items()->create(['produk_id' => $this->botol->id, 'qty' => 5, 'harga_total' => 100, 'hpp_per_satuan' => 20]);
        $bardat = BarangDatang::create(['po_id' => $po->id, 'tanggal_terima' => '2026-11-05', 'kondisi' => 'baik', 'created_by' => auth()->id()]);
        $item = BarangDatangItem::create(['bardat_id' => $bardat->id, 'po_item_id' => $poItem->id, 'qty_diterima' => 5, 'selisih' => 0]);

        app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 5, 'mutasi_manual',
            lokasi: LokasiKonteks::masuk($this->binA->id, '2026-11-05', 'barang_datang_item', (string) $item->id));

        return $po->no_po;
    }

    public function test_data_cetak_urut_lokasi_dengan_po_nonrak_dan_tidak_tersedia(): void
    {
        $noPo = $this->nomorPo();
        $this->isi($this->binB, 10, '2026-11-01');
        $biasa = $this->produkBiasa();
        $kosong = $this->produkRak('B-KOSONG');
        $t = $this->transfer([[$this->botol->id, 15], [$biasa->id, 3], [$kosong->id, 4]]);

        $data = app(PickingListService::class)->dataCetak($t->pickingList);

        // FIFO mengambil B02 dulu, cetakan tetap urut kode lokasi.
        $this->assertSame(['RB01-L01-B01', 'RB01-L01-B02'], $data['baris']->pluck('kode_lokasi')->all());
        $this->assertSame([$noPo, null], $data['baris']->pluck('no_po')->all());
        $this->assertEquals([5, 10], $data['baris']->pluck('qty')->all());
        $this->assertSame(['NR-1'], $data['nonRak']->pluck('sku')->all());
        $this->assertEquals(3, $data['nonRak'][0]['qty']);
        $this->assertSame(['B-KOSONG'], $data['tidakTersedia']->pluck('sku')->all());
    }

    public function test_cetak_mengembalikan_pdf_dan_menghitung_cetakan(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $this->siap($t);

        $response = $this->get(route('transfers.picking.cetak', $t));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('inline', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame(1, $t->pickingList->fresh()->jumlah_cetak);
    }

    public function test_draft_tidak_bisa_dicetak(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);

        $this->get(route('transfers.picking.cetak', $t))->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, (int) $t->pickingList->fresh()->jumlah_cetak);
    }

    public function test_cetak_ditolak_tanpa_izin_atau_akses_gudang_asal(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $this->siap($t);

        $this->actingAs(User::where('email', 'operasional@heavenscent.id')->firstOrFail());
        $this->get(route('transfers.picking.cetak', $t))->assertForbidden();

        $orang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $orang->gudangs()->sync([Gudang::where('id', '<>', $this->pusat->id)->firstOrFail()->id]);
        $this->actingAs($orang);
        $this->get(route('transfers.picking.cetak', $t))->assertForbidden();
    }

    public function test_tombol_cetak_di_transfer_dan_request_hanya_saat_bisa_dicetak(): void
    {
        $this->isi($this->binA, 100);
        $request = $this->request();
        $t = $this->transfer([[$this->botol->id, 80]], ['request_id' => $request->id]);
        $url = route('transfers.picking.cetak', $t);
        $daftar = fn () => implode(' ', array_column($this->getJson(route('requests.data'))->json('data'), 'action'));

        $this->get(route('transfers.show', $t))->assertDontSee($url);
        $this->get(route('requests.show', $request))->assertDontSee($url);
        $this->assertStringNotContainsString($url, $daftar());

        $this->siap($t);

        $this->get(route('transfers.show', $t))->assertSee($url)->assertSee('Cetak Picking List');
        $this->get(route('requests.show', $request))->assertSee($url)->assertSee('Cetak Picking List');
        $this->assertStringContainsString($url, $daftar());
    }

    public function test_isi_cetakan(): void
    {
        $this->isi($this->binA, 100);
        $request = $this->request();
        $kosong = $this->produkRak('B-KOSONG');
        $t = $this->transfer([[$this->botol->id, 80], [$kosong->id, 4]], ['request_id' => $request->id]);
        $this->siap($t);
        $pl = $t->pickingList->fresh(['transfer', 'stockRequest', 'pic']);

        $html = view('pdf.picking-list', ['picking' => $pl] + app(PickingListService::class)->dataCetak($pl))->render();

        foreach (['PICKING LIST', $pl->no_picking, 'REQ-CETAK-1', $t->no_transfer, 'B-RAK-1', 'RB01-L01-B01', '01/11/2026', 'PARAF', 'Tidak tersedia', 'B-KOSONG'] as $teks) {
            $this->assertStringContainsString(e($teks), $html);
        }
    }

    public function test_transfer_batal_tidak_bisa_dicetak_lagi(): void
    {
        $this->isi($this->binA, 100);
        $request = $this->request();
        $t = $this->transfer([[$this->botol->id, 80]], ['request_id' => $request->id]);
        $this->siap($t);
        app(TransferService::class)->ship($t->fresh(), auth()->user());
        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'Salah kirim');
        $url = route('transfers.picking.cetak', $t);

        $this->get(route('transfers.show', $t))->assertDontSee($url);
        $this->get(route('requests.show', $request))->assertDontSee($url);
        $this->assertStringNotContainsString($url, implode(' ', array_column($this->getJson(route('requests.data'))->json('data'), 'action')));
        $this->get($url)->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, (int) $t->pickingList->fresh()->jumlah_cetak);
    }
}
