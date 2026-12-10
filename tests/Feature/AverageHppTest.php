<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\BarangDatangItem;
use App\Models\BarangDatangRincian;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\MasterDataAudit;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AverageHppTest extends TestCase
{
    use RefreshDatabase;

    protected User $purchasing;

    protected Produk $alkohol;

    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->alkohol = Produk::where('sku', 'ALK-01')->firstOrFail();
        $this->supplier = Supplier::where('kategori', 'lokal')->firstOrFail();
    }

    private function makePo(string $noPo, Gudang $gudang, string $status, float $qty, float $hpp): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'no_po' => $noPo, 'supplier_id' => $this->supplier->id, 'gudang_id' => $gudang->id,
            'tanggal' => now()->toDateString(), 'status' => $status, 'stage_aktif' => 'perencanaan',
            'status_pembayaran' => 'belum_lunas', 'skema_bayar' => 'cash',
            'subtotal_produk' => $qty * $hpp, 'grand_total' => $qty * $hpp, 'created_by' => $this->purchasing->id,
        ]);
        PurchaseOrderItem::create([
            'po_id' => $po->id, 'produk_id' => $this->alkohol->id,
            'qty' => $qty, 'harga_total' => $qty * $hpp, 'hpp_per_satuan' => $hpp,
        ]);

        return $po;
    }

    /** Dokumen penerimaan berstatus diposting dengan qty_diterima tertentu untuk item pertama PO. */
    private function postReceipt(PurchaseOrder $po, float $qtyDiterima, string $statusPosting = 'diposting'): void
    {
        $bd = BarangDatang::create([
            'po_id' => $po->id, 'tanggal_terima' => now()->toDateString(),
            'kondisi' => 'baik', 'status_posting' => $statusPosting, 'created_by' => $this->purchasing->id,
        ]);
        BarangDatangItem::create([
            'bardat_id' => $bd->id, 'po_item_id' => $po->items()->firstOrFail()->id,
            'qty_fisik' => $qtyDiterima, 'qty_diterima' => $qtyDiterima,
        ]);
    }

    public function test_hpp_memakai_qty_diterima_bukan_qty_pesanan(): void
    {
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $po1 = $this->makePo('PO-RCV-1', $gudang, 'berjalan', 100, 400);
        $po2 = $this->makePo('PO-RCV-2', $gudang, 'berjalan', 100, 600);
        $this->postReceipt($po1, 100);
        $this->postReceipt($po2, 50); // kurang kirim: hanya 50 dari 100 yang diterima

        // (400 × 100 + 600 × 50) / 150 = 466,6667 (bukan 500 seperti bila qty pesanan dipakai)
        $avg = app(StokService::class)->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id];
        $this->assertEquals(466.6667, $avg);
    }

    public function test_dokumen_penerimaan_belum_diposting_dan_po_batal_tidak_dihitung(): void
    {
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $po1 = $this->makePo('PO-UNP-1', $gudang, 'berjalan', 100, 400);
        $this->postReceipt($po1, 100);

        $po2 = $this->makePo('PO-UNP-2', $gudang, 'berjalan', 100, 9000);
        $this->postReceipt($po2, 100, 'belum');

        $po3 = $this->makePo('PO-UNP-3', $gudang, 'dibatalkan', 100, 9000);
        $this->postReceipt($po3, 100);

        $this->assertEquals(400.0, app(StokService::class)->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
    }

    private function bersihkanKartu(): void
    {
        KartuStok::where('produk_id', $this->alkohol->id)->delete();
    }

    private function porsi(): float
    {
        return app(StokService::class)->porsiBayarMap([$this->alkohol->id])[$this->alkohol->id] ?? 1.0;
    }

    public function test_item_gratis_tidak_menurunkan_hpp(): void
    {
        $this->bersihkanKartu();
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $this->makePo('PO-FREE-1', $gudang, 'selesai', 100, 500);

        // Bonus gratis: 100 unit, harga 0
        $poGratis = $this->makePo('PO-FREE-2', $gudang, 'selesai', 100, 0);
        $this->assertEquals(0.0, (float) $poGratis->items()->first()->hpp_per_satuan);

        $stok = app(StokService::class);
        $this->assertEquals(500.0, $stok->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
        $this->assertEquals(0.5, $this->porsi());

        // Baris lama: hpp belum terhitung tetapi ada harganya. Bukan free, dan tidak menurunkan maupun menaikkan HPP.
        $poAnomali = $this->makePo('PO-FREE-3', $gudang, 'selesai', 100, 0);
        $poAnomali->items()->update(['harga_total' => 99999]);
        $this->assertEquals(500.0, $stok->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
        $this->assertEqualsWithDelta(2 / 3, $this->porsi(), 0.0001);

        // Diskon 100% = benar-benar free.
        $poAnomali->items()->update(['diskon' => 99999]);
        $this->assertEqualsWithDelta(1 / 3, $this->porsi(), 0.0001);
    }

    public function test_free_di_rincian_penerimaan_tidak_menurunkan_hpp_dan_nilai_stok_proporsional(): void
    {
        $this->bersihkanKartu();
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $po = $this->makePo('PO-FR-1', $gudang, 'berjalan', 100, 500);
        $this->postReceipt($po, 200);
        BarangDatangRincian::create([
            'bardat_item_id' => BarangDatangItem::where('po_item_id', $po->items()->value('id'))->value('id'),
            'jenis' => 'free', 'qty' => 100, 'catatan' => 'bonus',
        ]);

        $this->assertEquals(500.0, app(StokService::class)->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
        $this->assertEquals(0.5, $this->porsi());

        app(StokService::class)->setAbsolut($this->alkohol->id, $gudang->id, 150, 'fixture');
        $this->bersihkanKartu();

        $row = collect($this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
            ->getJson(route('stok.data', ['gudang_id' => $gudang->id]))->json('data'))->firstWhere('sku', 'ALK-01');
        $this->assertSame('Rp 500', $row['hpp']);
        $this->assertSame('Rp 37.500,00', $row['nilai_stok']);
    }

    public function test_porsi_bayar_dari_mutasi_manual_dan_opname(): void
    {
        $this->bersihkanKartu();
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $stok = app(StokService::class);

        $stok->masuk($this->alkohol->id, $gudang->id, 100, 'mutasi_manual', isFree: true);
        $this->assertEquals(0.0, $this->porsi());

        $stok->masuk($this->alkohol->id, $gudang->id, 100, 'mutasi_manual');
        $this->assertEquals(0.5, $this->porsi());

        $stok->setAbsolut($this->alkohol->id, $gudang->id, $stok->saldo($this->alkohol->id, $gudang->id) + 100, 'opname');
        $this->assertEqualsWithDelta(2 / 3, $this->porsi(), 0.0001);

        // Sisa produksi bahan dan transfer tidak dihitung.
        $stok->masuk($this->alkohol->id, $gudang->id, 500, 'batch_produksi');
        $stok->masuk($this->alkohol->id, $gudang->id, 500, 'transfer');
        $this->assertEqualsWithDelta(2 / 3, $this->porsi(), 0.0001);
    }

    public function test_hasil_batch_produk_jadi_dihitung_sebagai_barang_bayar(): void
    {
        $produk = Produk::where('tipe', 'produk_jadi')->firstOrFail();
        $gudang = Gudang::where('tipe', 'fulfillment')->firstOrFail();
        KartuStok::where('produk_id', $produk->id)->delete();
        $stok = app(StokService::class);

        $stok->masuk($produk->id, $gudang->id, 90, 'batch_produksi');
        $stok->masuk($produk->id, $gudang->id, 10, 'mutasi_manual', isFree: true);

        $this->assertEquals(0.9, $stok->porsiBayarMap([$produk->id])[$produk->id]);
    }

    public function test_sync_harga_hpp_tercatat_di_audit_master_data(): void
    {
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $this->makePo('PO-AUD-1', $gudang, 'selesai', 100, 777);

        $this->actingAs($this->purchasing);
        app(StokService::class)->syncHargaHppAverage([$this->alkohol->id]);

        $audit = MasterDataAudit::where('auditable_type', Produk::class)
            ->where('auditable_id', $this->alkohol->id)
            ->where('event', 'updated')
            ->latest('id')->first();

        $this->assertNotNull($audit);
        $this->assertContains('harga_hpp', $audit->changed_fields);
        $this->assertEquals($this->purchasing->id, $audit->user_id);
    }

    public function test_hpp_adalah_rata_rata_tertimbang_semua_po_diterima_dan_sama_di_semua_gudang(): void
    {
        $gudangA = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $gudangB = Gudang::where('id', '!=', $gudangA->id)->firstOrFail();

        // 1.000 × 500 (Gudang A) + 3.000 × 600 (Gudang B) → (500.000 + 1.800.000) / 4.000 = 575
        $this->makePo('PO-AVG-1', $gudangA, 'selesai', 1000, 500);
        $poB = $this->makePo('PO-AVG-2', $gudangB, 'berjalan', 3000, 600);
        $this->postReceipt($poB, 3000);

        // PO yang belum diterima tidak ikut dirata-rata
        $this->makePo('PO-AVG-DRAFT', $gudangA, 'draft', 10000, 9999);

        $stok = app(StokService::class);
        $stok->setAbsolut($this->alkohol->id, $gudangA->id, 100, 'fixture');
        $stok->setAbsolut($this->alkohol->id, $gudangB->id, 200, 'fixture');

        $this->assertEquals(575.0, $stok->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
        $this->assertEquals(575.0, $stok->resolveHppMap([$this->alkohol->id])[$this->alkohol->id]);
        $this->assertEquals(575.0, $stok->resolveHppMap()[$this->alkohol->id]);

        $stok->syncHargaHppAverage([$this->alkohol->id]);
        $this->assertEquals(575.0, (float) DB::table('produk')->where('id', $this->alkohol->id)->value('harga_hpp'));
    }

    public function test_hpp_produk_jadi_dari_bom_memakai_average_bahan_walau_hanya_produk_jadi_diminta(): void
    {
        $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $this->makePo('PO-AVG-BOM-1', $gudang, 'selesai', 100, 400);
        $this->makePo('PO-AVG-BOM-2', $gudang, 'selesai', 100, 600);

        $produkJadi = Produk::create([
            'sku' => 'PJ-AVG-01', 'nama' => 'Produk Jadi Avg', 'tipe' => 'produk_jadi',
            'satuan' => 'pcs', 'harga_hpp' => 0,
        ]);
        DB::table('bom')->insert([
            'produk_jadi_id' => $produkJadi->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // 2 × average(400, 600) = 2 × 500 = 1.000
        $map = app(StokService::class)->resolveHppMap([$produkJadi->id]);
        $this->assertEquals(1000.0, $map[$produkJadi->id]);
    }
}
