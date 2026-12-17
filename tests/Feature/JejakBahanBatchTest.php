<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\BarangDatangItem;
use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\PickingListItem;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\JejakBahanService;
use App\Services\RekonsiliasiBahanService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Jejak bahan per batch: resep 460, pusat mengirim 500, sisanya tetap di GD Operasional. */
class JejakBahanBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Gudang $gudangOp;

    private Gudang $pusat;

    private Produk $alkohol;

    private BatchProduksi $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->user = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $supplier = Supplier::create(['nama' => 'PT Master Jejak', 'kategori' => 'lokal', 'is_active' => true]);
        $this->alkohol = Produk::create(['sku' => 'RAW-JJK', 'nama' => 'Alkohol Jejak', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'supplier_id' => $supplier->id]);
        $pj = Produk::create(['sku' => 'PJ-JJK', 'nama' => 'Parfum Jejak', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 46]);

        $this->batch = BatchProduksi::create([
            'no_batch' => 'B-JJK-0001', 'produk_id' => $pj->id, 'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id, 'status' => 'release',
            'tanggal' => now()->toDateString(), 'created_by' => $this->user->id,
        ]);
        $this->batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 460, 'status' => 'dilepas', 'hpp_satuan' => 10]);
    }

    private function kirim(string $no, float $qty, string $status = 'selesai', bool $tambahan = false, float $rusak = 0): TransferItem
    {
        $req = StockRequest::create([
            'no_request' => 'REQ-'.$no, 'jenis' => 'request_bahan', 'referensi_batch_id' => $this->batch->id,
            'gudang_asal_id' => $this->gudangOp->id, 'gudang_tujuan_id' => $this->pusat->id,
            'status' => 'selesai', 'is_bahan_tambahan' => $tambahan, 'created_by' => $this->user->id,
        ]);
        $trf = Transfer::create([
            'no_transaksi' => $no, 'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id, 'gudang_tujuan_id' => $this->gudangOp->id,
            'request_id' => $req->id, 'referensi_batch_id' => $this->batch->id, 'status' => $status,
            'created_by' => $this->user->id,
        ]);
        $diterima = $status === 'selesai' ? $qty : null;

        return TransferItem::create([
            'transfer_id' => $trf->id, 'produk_id' => $this->alkohol->id,
            'qty_dikirim' => $qty, 'qty_diterima' => $diterima,
            'qty_baik' => $diterima === null ? null : $qty - $rusak, 'qty_rusak' => $rusak,
            'keterangan_rusak' => $rusak > 0 ? 'Jerigen bocor' : null,
        ]);
    }

    private function lotDariPo(TransferItem $item, string $noPo, string $namaSupplier): void
    {
        $supplier = Supplier::create(['nama' => $namaSupplier, 'kategori' => 'lokal', 'is_active' => true]);
        $po = PurchaseOrder::create(['no_po' => $noPo, 'supplier_id' => $supplier->id, 'tanggal' => now()->toDateString(), 'status' => 'selesai', 'created_by' => $this->user->id]);
        $poItem = PurchaseOrderItem::create(['po_id' => $po->id, 'produk_id' => $this->alkohol->id, 'qty' => 1000, 'harga_total' => 1000]);
        $datang = BarangDatang::create(['po_id' => $po->id, 'tanggal_terima' => now()->toDateString(), 'created_by' => $this->user->id]);
        $datangItem = BarangDatangItem::create(['bardat_id' => $datang->id, 'po_item_id' => $poItem->id, 'qty_diterima' => 1000]);
        $rak = LokasiRak::create(['gudang_id' => $this->pusat->id, 'kode' => 'A-01', 'tipe' => 'rak', 'is_active' => true]);
        $picking = PickingList::create(['no_picking' => 'PL-'.$noPo, 'transfer_id' => $item->transfer_id, 'gudang_id' => $this->pusat->id, 'status' => 'selesai']);
        PickingListItem::create([
            'picking_list_id' => $picking->id, 'transfer_item_id' => $item->id, 'produk_id' => $this->alkohol->id,
            'lokasi_id' => $rak->id, 'tanggal_fifo' => now()->toDateString(),
            'sumber_tipe' => 'barang_datang_item', 'sumber_id' => $datangItem->id,
            'urutan' => 1, 'metode' => 'fifo', 'qty_rekomendasi' => $item->qty_dikirim, 'qty_ambil' => $item->qty_dikirim,
        ]);
    }

    private function jejak(): object
    {
        return app(JejakBahanService::class)
            ->perBahan($this->batch, app(RekonsiliasiBahanService::class)->baris($this->batch))
            ->get($this->alkohol->id);
    }

    public function test_diterima_dihitung_dari_transfer_selesai(): void
    {
        $this->kirim('TRF-JJK-AWAL', 500);

        $jejak = $this->jejak();

        $this->assertSame(500.0, $jejak->diterima);
        $this->assertSame(
            ['TRF-JJK-AWAL', 'REQ-TRF-JJK-AWAL', null, 500.0, false],
            [$jejak->transfers[0]->no_transaksi, $jejak->transfers[0]->no_request, $jejak->transfers[0]->qty_diminta, $jejak->transfers[0]->qty_dikirim, $jejak->transfers[0]->tambahan],
        );
    }

    public function test_tambahan_ikut_diterima_sedangkan_perjalanan_dan_batal_tidak(): void
    {
        $this->kirim('TRF-JJK-AWAL', 300, rusak: 5);
        $this->kirim('TRF-JJK-TMB', 50, tambahan: true);
        $this->kirim('TRF-JJK-OTW', 100, 'dikirim');
        $this->kirim('TRF-JJK-BTL', 100, 'dibatalkan');

        $jejak = $this->jejak();

        $this->assertSame(345.0, $jejak->diterima);
        $this->assertEqualsCanonicalizing(['TRF-JJK-AWAL', 'TRF-JJK-TMB', 'TRF-JJK-OTW'], $jejak->transfers->pluck('no_transaksi')->all());
        $awal = $jejak->transfers->firstWhere('no_transaksi', 'TRF-JJK-AWAL');
        $this->assertSame([5.0, 'Jerigen bocor'], [$awal->qty_rusak, $awal->keterangan_rusak]);
    }

    public function test_supplier_asli_dari_lot_picking_dan_supplier_master_sebagai_cadangan(): void
    {
        $this->lotDariPo($this->kirim('TRF-JJK-RAK', 500), 'PO-JJK-001', 'PT Lot Asli');
        $this->kirim('TRF-JJK-NONRAK', 10);

        $jejak = $this->jejak();
        $rak = $jejak->transfers->firstWhere('no_transaksi', 'TRF-JJK-RAK');

        $this->assertSame(['PO-JJK-001', 'PT Lot Asli', 500.0], [$rak->asal[0]->no_po, $rak->asal[0]->supplier, $rak->asal[0]->qty]);
        $this->assertCount(0, $jejak->transfers->firstWhere('no_transaksi', 'TRF-JJK-NONRAK')->asal);
        $this->assertSame('PT Master Jejak', $jejak->supplier_master);
    }

    public function test_mutasi_kartu_stok_batch_tercatat_per_bahan(): void
    {
        $stok = app(StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 500, 'mutasi_manual', '', 'Saldo uji');
        $stok->keluar($this->alkohol->id, $this->gudangOp->id, 460, 'batch_produksi', $this->batch->id, 'Issue B-JJK-0001');

        $mutasi = $this->jejak()->mutasi;

        $this->assertCount(1, $mutasi);
        $this->assertSame(['Issue B-JJK-0001', 460.0, 40.0], [$mutasi[0]->catatan, abs((float) $mutasi[0]->qty), (float) $mutasi[0]->saldo_setelah]);
    }

    public function test_halaman_batch_menampilkan_kembali_dan_bukti(): void
    {
        $this->lotDariPo($this->kirim('TRF-JJK-RAK', 500, rusak: 3), 'PO-JJK-001', 'PT Lot Asli');

        $this->actingAs($this->user)->get(route('batches.show', $this->batch))
            ->assertOk()
            ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Diterima', 'Kembali', '497', '37'])
            ->assertSee('TRF-JJK-RAK')
            ->assertSee('REQ-TRF-JJK-RAK')
            ->assertSee('PO-JJK-001')
            ->assertSee('PT Lot Asli')
            ->assertSee('Jerigen bocor');
    }

    public function test_halaman_batch_menampilkan_qty_keluar_dan_masuk_kartu_stok(): void
    {
        $stok = app(StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 600, 'mutasi_manual', '', 'Saldo uji');
        $stok->keluar($this->alkohol->id, $this->gudangOp->id, 463, 'batch_produksi', $this->batch->id, 'Issue B-JJK-0001');
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 17, 'batch_produksi', $this->batch->id, 'Sisa dikembalikan B-JJK-0001');

        $this->actingAs($this->user)->get(route('batches.show', $this->batch))
            ->assertOk()
            ->assertSeeInOrder(['data-keluar="463"', 'data-masuk="17"'], false);
    }

    /** TransferService mengisi transfer_items.qty_diminta dengan qty kirim; angka diminta ada di Request. */
    public function test_diminta_diambil_dari_request_bukan_dari_item_transfer(): void
    {
        $item = $this->kirim('TRF-JJK-GNP', 500);
        $item->update(['qty_diminta' => 500]);
        $item->transfer->stockRequest->items()->create(['produk_id' => $this->alkohol->id, 'qty_diminta' => 460]);

        $this->assertSame(460.0, $this->jejak()->transfers[0]->qty_diminta);
    }

    public function test_baris_transfer_menandai_qty_kirim_di_atas_yang_diminta(): void
    {
        $item = $this->kirim('TRF-JJK-GNP', 500);
        $item->transfer->stockRequest->items()->create(['produk_id' => $this->alkohol->id, 'qty_diminta' => 460]);

        $this->actingAs($this->user)->get(route('batches.show', $this->batch))
            ->assertOk()
            ->assertSee('+40 lebih');
    }

    public function test_warna_status_dokumen_terkait_mengikuti_status_bukan_jenis_dokumen(): void
    {
        $this->kirim('TRF-JJK-OTW', 100, 'dikirim');

        $html = $this->actingAs($this->user)->get(route('batches.show', $this->batch))->assertOk()->getContent();
        $tabel = str($html)->after('aria-label="Dokumen Request dan Transfer"')->before('</table>')->toString();

        $this->assertStringContainsString('st--done">Selesai<', $tabel);    // request selesai
        $this->assertStringContainsString('st--active">Dikirim<', $tabel);  // transfer dikirim
        $this->assertStringNotContainsString('st--waiting', $tabel);
    }
}
