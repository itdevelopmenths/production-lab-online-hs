<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\AlokasiBahan;
use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\StokLapisan;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\Stok\BatchBiayaService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MerekonsiliasiBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BatchBiayaSnapshotTest extends TestCase
{
    use MerekonsiliasiBatch;
    use RefreshDatabase;

    private User $operasional;

    private Gudang $gudangOp;

    private Gudang $gudangPusat;

    private Produk $alkohol;

    private Produk $oil;

    private Produk $pj1;

    private Produk $pj2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');

        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->gudangPusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $this->alkohol = Produk::create(['sku' => 'RAW-ALK', 'nama' => 'Alkohol 96%', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 10]);
        $this->oil = Produk::create(['sku' => 'RAW-OIL', 'nama' => 'Fragrance Oil', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 50]);
        $this->pj1 = Produk::create(['sku' => 'PJ-BIAYA-1', 'nama' => 'Parfum Biaya 1', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $this->pj2 = Produk::create(['sku' => 'PJ-BIAYA-2', 'nama' => 'Parfum Biaya 2', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $this->pj1->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $this->pj1->id, 'bahan_id' => $this->oil->id, 'qty_per_unit' => 10]);
        Bom::create(['produk_jadi_id' => $this->pj2->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 24]);
        Bom::create(['produk_jadi_id' => $this->pj2->id, 'bahan_id' => $this->oil->id, 'qty_per_unit' => 5]);
    }

    /**
     * Batch 10 pcs pj1 (alkohol 400, oil 100). Status release dengan alokasi dilepas
     * dan hpp_satuan terisi (alkohol 10, oil 50) => biaya resep 9000.
     */
    private function buatBatchRelease(string $status = 'release', bool $denganHpp = true): BatchProduksi
    {
        $batch = BatchProduksi::create([
            'no_batch' => 'B-BIAYA-'.random_int(1000, 9999),
            'produk_id' => $this->pj1->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => $status,
            'tanggal' => now()->toDateString(),
            'created_by' => $this->operasional->id,
        ]);
        $batch->outputs()->create(['produk_id' => $this->pj1->id, 'qty_rencana' => 10]);
        $alokStatus = $status === 'rencana' ? 'aktif' : 'dilepas';
        $batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 400, 'status' => $alokStatus, 'hpp_satuan' => $denganHpp ? 10 : null]);
        $batch->alokasi()->create(['bahan_id' => $this->oil->id, 'qty_dialokasikan' => 100, 'status' => $alokStatus, 'hpp_satuan' => $denganHpp ? 50 : null]);

        return $batch;
    }

    /** Batch 2 output: pj1 x10 dan pj2 x20, alokasi gabungan (alkohol 880, oil 200). */
    private function buatBatchMultiOutput(): BatchProduksi
    {
        $batch = BatchProduksi::create([
            'no_batch' => 'B-BIAYA-M'.random_int(1000, 9999),
            'produk_id' => $this->pj1->id,
            'qty_rencana' => 30,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'release',
            'tanggal' => now()->toDateString(),
            'created_by' => $this->operasional->id,
        ]);
        $batch->outputs()->create(['produk_id' => $this->pj1->id, 'qty_rencana' => 10]);
        $batch->outputs()->create(['produk_id' => $this->pj2->id, 'qty_rencana' => 20]);
        $batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 880, 'status' => 'dilepas', 'hpp_satuan' => 10]);
        $batch->alokasi()->create(['bahan_id' => $this->oil->id, 'qty_dialokasikan' => 200, 'status' => 'dilepas', 'hpp_satuan' => 50]);

        return $batch;
    }

    private function selesaikanSingle(BatchProduksi $batch, int $baik, int $rusak)
    {
        $this->rekonsiliasiPas($batch);
        return $this->actingAs($this->operasional)->post(route('batches.complete', $batch), [
            'qty_baik' => $baik,
            'qty_rusak' => $rusak,
        ]);
    }

    private function setHargaBahan(Produk $bahan, float $harga): void
    {
        DB::table('produk')->where('id', $bahan->id)->update(['harga_hpp' => $harga]);
    }

    /** Request bahan + transfer pemenuhan selesai dengan satu item. */
    private function buatTransferSelesai(BatchProduksi $batch, StockRequest $req, Produk $bahan, float $qtyBaik): Transfer
    {
        $trf = Transfer::create([
            'no_transaksi' => 'TRF-BIAYA-'.random_int(10000, 99999),
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->gudangPusat->id,
            'gudang_tujuan_id' => $this->gudangOp->id,
            'request_id' => $req->id,
            'referensi_batch_id' => $batch->id,
            'status' => 'selesai',
            'created_by' => $this->operasional->id,
        ]);
        TransferItem::create([
            'transfer_id' => $trf->id,
            'produk_id' => $bahan->id,
            'qty_dikirim' => $qtyBaik,
            'qty_diterima' => $qtyBaik,
            'qty_baik' => $qtyBaik,
            'qty_rusak' => 0,
        ]);

        return $trf;
    }

    private function buatRequestBahan(BatchProduksi $batch, bool $tambahan): StockRequest
    {
        return StockRequest::create([
            'no_request' => 'REQ-BIAYA-'.random_int(10000, 99999),
            'jenis' => 'request_bahan',
            'referensi_batch_id' => $batch->id,
            'gudang_asal_id' => $this->gudangOp->id,
            'gudang_tujuan_id' => $this->gudangPusat->id,
            'status' => 'selesai',
            'is_bahan_tambahan' => $tambahan,
            'created_by' => $this->operasional->id,
        ]);
    }

    public function test_release_menyimpan_hpp_bahan_di_alokasi(): void
    {
        $batch = BatchProduksi::create([
            'no_batch' => 'B-BIAYA-REL',
            'produk_id' => $this->pj1->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'rencana',
            'tanggal' => now()->toDateString(),
            'created_by' => $this->operasional->id,
        ]);
        $batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 400, 'status' => 'aktif']);
        $batch->alokasi()->create(['bahan_id' => $this->oil->id, 'qty_dialokasikan' => 100, 'status' => 'aktif']);

        $stok = app(StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 1000, 'mutasi_manual', null, 'seed');
        $stok->masuk($this->oil->id, $this->gudangOp->id, 1000, 'mutasi_manual', null, 'seed');

        $this->actingAs($this->operasional)->post(route('batches.release', $batch))->assertSessionHas('success');

        $alokAlk = AlokasiBahan::where('batch_id', $batch->id)->where('bahan_id', $this->alkohol->id)->firstOrFail();
        $alokOil = AlokasiBahan::where('batch_id', $batch->id)->where('bahan_id', $this->oil->id)->firstOrFail();
        $this->assertEqualsWithDelta(10, (float) $alokAlk->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(50, (float) $alokOil->hpp_satuan, 0.0001);

        $this->setHargaBahan($this->alkohol, 99);
        $this->assertEqualsWithDelta(10, (float) $alokAlk->fresh()->hpp_satuan, 0.0001);
    }

    public function test_selesai_menyimpan_snapshot_dan_lapisan_batch(): void
    {
        $batch = $this->buatBatchRelease();

        $this->selesaikanSingle($batch, 8, 2)->assertSessionHas('success');

        $batch->refresh();
        $output = $batch->outputs()->firstOrFail();
        $this->assertEqualsWithDelta(9000, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta(0, (float) $batch->biaya_bahan_tambahan, 0.01);
        $this->assertTrue((bool) $batch->biaya_lengkap);
        $this->assertFalse((bool) $batch->biaya_estimasi);
        $this->assertEqualsWithDelta(9000 / 8, (float) $output->hpp_snapshot, 0.0001);

        $lapisan = StokLapisan::where('batch_id', $batch->id)->get();
        $this->assertCount(1, $lapisan);
        $this->assertSame('batch', $lapisan[0]->sumber);
        $this->assertSame($this->pj1->id, (int) $lapisan[0]->produk_id);
        $this->assertSame($this->gudangOp->id, (int) $lapisan[0]->gudang_id);
        $this->assertEqualsWithDelta(8, $lapisan[0]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(8, $lapisan[0]->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta((float) $output->hpp_snapshot, $lapisan[0]->hpp_satuan, 0.0001);
        $this->assertSame(now()->toDateString(), $lapisan[0]->tanggal_produksi->toDateString());
    }

    public function test_snapshot_tidak_berubah_saat_harga_bahan_berubah_setelah_selesai(): void
    {
        $batch = $this->buatBatchRelease();
        $this->selesaikanSingle($batch, 8, 2);

        $snapshot = (float) $batch->outputs()->firstOrFail()->hpp_snapshot;

        $this->setHargaBahan($this->alkohol, 500);
        $this->setHargaBahan($this->oil, 900);

        $this->assertEqualsWithDelta($snapshot, (float) $batch->outputs()->firstOrFail()->hpp_snapshot, 0.0001);
        $this->assertEqualsWithDelta($snapshot, StokLapisan::where('batch_id', $batch->id)->firstOrFail()->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(9000, (float) $batch->fresh()->biaya_bahan_resep, 0.01);
    }

    public function test_multi_output_membagi_biaya_proporsional_bom(): void
    {
        $batch = $this->buatBatchMultiOutput();
        $out1 = $batch->outputs()->where('produk_id', $this->pj1->id)->firstOrFail();
        $out2 = $batch->outputs()->where('produk_id', $this->pj2->id)->firstOrFail();

        $this->rekonsiliasiPas($batch);
        $this->actingAs($this->operasional)->post(route('batches.complete', $batch), [
            'outputs' => [
                ['id' => $out1->id, 'qty_baik' => 9, 'qty_rusak' => 1],
                ['id' => $out2->id, 'qty_baik' => 18, 'qty_rusak' => 2],
            ],
        ])->assertSessionHas('success');

        $batch->refresh();
        $out1->refresh();
        $out2->refresh();

        // Resep: 880*10 + 200*50 = 18800. Bobot pj1 = 10*(40*10+10*50)=9000, pj2 = 20*(24*10+5*50)=9800.
        $this->assertEqualsWithDelta(18800, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta(9000 / 9, (float) $out1->hpp_snapshot, 0.0001);
        $this->assertEqualsWithDelta(9800 / 18, (float) $out2->hpp_snapshot, 0.0001);

        $totalSnapshot = (float) $out1->hpp_snapshot * 9 + (float) $out2->hpp_snapshot * 18;
        $this->assertEqualsWithDelta((float) $batch->biaya_bahan_resep + (float) $batch->biaya_bahan_tambahan, $totalSnapshot, 0.01);

        $this->assertEqualsWithDelta((float) $out1->hpp_snapshot, StokLapisan::where('batch_id', $batch->id)->where('produk_id', $this->pj1->id)->firstOrFail()->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta((float) $out2->hpp_snapshot, StokLapisan::where('batch_id', $batch->id)->where('produk_id', $this->pj2->id)->firstOrFail()->hpp_satuan, 0.0001);
    }

    public function test_multi_output_dengan_output_qty_baik_nol_membagi_ulang_biaya(): void
    {
        $batch = $this->buatBatchMultiOutput();
        $out1 = $batch->outputs()->where('produk_id', $this->pj1->id)->firstOrFail();
        $out2 = $batch->outputs()->where('produk_id', $this->pj2->id)->firstOrFail();

        $this->rekonsiliasiPas($batch);
        $this->actingAs($this->operasional)->post(route('batches.complete', $batch), [
            'outputs' => [
                ['id' => $out1->id, 'qty_baik' => 0, 'qty_rusak' => 10],
                ['id' => $out2->id, 'qty_baik' => 20, 'qty_rusak' => 0],
            ],
        ])->assertSessionHas('success');

        $out1->refresh();
        $out2->refresh();
        $this->assertNull($out1->hpp_snapshot);
        $this->assertEqualsWithDelta(18800 / 20, (float) $out2->hpp_snapshot, 0.0001);
        $this->assertSame(1, StokLapisan::where('batch_id', $batch->id)->count());
    }

    public function test_bahan_tambahan_dari_request_adjust_bahan_dihitung_sekali(): void
    {
        $batch = $this->buatBatchRelease();

        $this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $batch), [
            'alasan' => 'penguapan',
            'catatan' => 'Suhu tinggi',
            'items' => [['bahan_id' => $this->alkohol->id, 'qty' => '25']],
        ]);

        $tambahan = StockRequest::where('referensi_batch_id', $batch->id)->firstOrFail();
        $this->assertTrue((bool) $tambahan->is_bahan_tambahan);
        $this->buatTransferSelesai($batch, $tambahan, $this->alkohol, 25);

        // Request bahan biasa (bukan tambahan) tidak ikut dihitung.
        $biasa = $this->buatRequestBahan($batch, false);
        $this->buatTransferSelesai($batch, $biasa, $this->oil, 7);

        $this->selesaikanSingle($batch, 10, 0)->assertSessionHas('success');

        $batch->refresh();
        $this->assertEqualsWithDelta(25 * 10, (float) $batch->biaya_bahan_tambahan, 0.01);
        $this->assertEqualsWithDelta(9000, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta((9000 + 250) / 10, (float) $batch->outputs()->firstOrFail()->hpp_snapshot, 0.0001);
    }

    public function test_bahan_tambahan_lama_terdeteksi_dari_audit_adjust_bahan(): void
    {
        $batch = $this->buatBatchRelease();
        $lama = $this->buatRequestBahan($batch, false);
        $this->buatTransferSelesai($batch, $lama, $this->oil, 4);

        $this->actingAs($this->operasional);
        $batch->recordAudit(
            event: 'adjust_bahan',
            actionTitle: 'Penyesuaian bahan lama',
            metadata: ['request_id' => $lama->id, 'no_request' => $lama->no_request]
        );

        $this->selesaikanSingle($batch, 10, 0)->assertSessionHas('success');

        $this->assertEqualsWithDelta(4 * 50, (float) $batch->fresh()->biaya_bahan_tambahan, 0.01);
    }

    public function test_semua_output_rusak_tidak_membuat_snapshot_atau_lapisan(): void
    {
        $batch = $this->buatBatchRelease();
        $sebelum = StokLapisan::count();

        $this->selesaikanSingle($batch, 0, 10)->assertSessionHas('success');

        $batch->refresh();
        $this->assertSame('selesai', $batch->status);
        $this->assertNull($batch->outputs()->firstOrFail()->hpp_snapshot);
        $this->assertSame($sebelum, StokLapisan::count());
        $this->assertEqualsWithDelta(9000, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertNotNull($batch->biaya_lengkap);
    }

    public function test_bahan_tanpa_hpp_menandai_biaya_tidak_lengkap(): void
    {
        $batch = $this->buatBatchRelease();
        AlokasiBahan::where('batch_id', $batch->id)->where('bahan_id', $this->alkohol->id)->update(['hpp_satuan' => 0]);

        $this->selesaikanSingle($batch, 8, 2)->assertSessionHas('success');

        $batch->refresh();
        $this->assertSame('selesai', $batch->status);
        $this->assertFalse((bool) $batch->biaya_lengkap);
        $this->assertEqualsWithDelta(5000, (float) $batch->biaya_bahan_resep, 0.01);
    }

    public function test_batch_tanpa_alokasi_berbiaya_nol_ditandai_tidak_lengkap(): void
    {
        $batch = $this->buatBatchRelease();
        AlokasiBahan::where('batch_id', $batch->id)->delete();

        $this->selesaikanSingle($batch, 8, 2)->assertSessionHas('success');

        $batch->refresh();
        $this->assertSame('selesai', $batch->status);
        $this->assertFalse((bool) $batch->biaya_lengkap);
        $this->assertEqualsWithDelta(0, (float) $batch->outputs()->firstOrFail()->hpp_snapshot, 0.0001);
    }

    public function test_biaya_nol_tanpa_qty_baik_tetap_lengkap(): void
    {
        $batch = $this->buatBatchRelease();
        AlokasiBahan::where('batch_id', $batch->id)->delete();
        $output = $batch->outputs()->firstOrFail();

        $hasil = app(BatchBiayaService::class)->hitung($batch, [$output->id => 0]);

        $this->assertTrue($hasil->lengkap);

        $hasil = app(BatchBiayaService::class)->hitung($batch, [$output->id => 5]);
        $this->assertFalse($hasil->lengkap);
    }

    public function test_request_id_audit_yang_bukan_uuid_diabaikan(): void
    {
        $batch = $this->buatBatchRelease();
        $lama = $this->buatRequestBahan($batch, false);
        $this->buatTransferSelesai($batch, $lama, $this->oil, 4);

        $this->actingAs($this->operasional);
        $batch->recordAudit(event: 'adjust_bahan', actionTitle: 'Rusak', metadata: ['request_id' => 'bukan-uuid']);
        $batch->recordAudit(event: 'adjust_bahan', actionTitle: 'Lama', metadata: ['request_id' => $lama->id]);

        $bindings = [];
        DB::listen(function ($q) use (&$bindings) {
            $bindings = array_merge($bindings, $q->bindings);
        });

        $hasil = app(BatchBiayaService::class)->hitung($batch, [$batch->outputs()->firstOrFail()->id => 10]);

        $this->assertNotContains('bukan-uuid', $bindings);
        $this->assertEqualsWithDelta(4 * 50, $hasil->biayaBahanTambahan, 0.01);
    }

    public function test_id_output_ganda_ditolak(): void
    {
        $batch = $this->buatBatchMultiOutput();
        $out1 = $batch->outputs()->where('produk_id', $this->pj1->id)->firstOrFail();

        $this->rekonsiliasiPas($batch);
        $this->actingAs($this->operasional)->post(route('batches.complete', $batch), [
            'outputs' => [
                ['id' => $out1->id, 'qty_baik' => 9, 'qty_rusak' => 1],
                ['id' => $out1->id, 'qty_baik' => 9, 'qty_rusak' => 1],
            ],
        ])->assertSessionHasErrors('outputs.0.id');

        $this->assertSame('release', $batch->fresh()->status);
        $this->assertSame(0, StokLapisan::where('batch_id', $batch->id)->count());
    }

    public function test_alokasi_tanpa_hpp_satuan_memakai_hpp_saat_selesai_dan_ditandai_estimasi(): void
    {
        $batch = $this->buatBatchRelease('release', denganHpp: false);

        $this->selesaikanSingle($batch, 8, 2)->assertSessionHas('success');

        $batch->refresh();
        $this->assertSame('selesai', $batch->status);
        $this->assertTrue((bool) $batch->biaya_estimasi);
        $this->assertTrue((bool) $batch->biaya_lengkap);
        $this->assertEqualsWithDelta(9000, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta(9000 / 8, (float) $batch->outputs()->firstOrFail()->hpp_snapshot, 0.0001);
    }

    public function test_backfill_batch_release_mengisi_hpp_dan_menandai_estimasi(): void
    {
        $batch = $this->buatBatchRelease('release', denganHpp: false);
        $service = app(BatchBiayaService::class);

        $this->assertSame(1, $service->backfillBatchRelease());

        $alok = AlokasiBahan::where('batch_id', $batch->id)->get()->keyBy('bahan_id');
        $this->assertEqualsWithDelta(10, (float) $alok[$this->alkohol->id]->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(50, (float) $alok[$this->oil->id]->hpp_satuan, 0.0001);
        $this->assertTrue((bool) $batch->fresh()->biaya_estimasi);

        $this->assertSame(0, $service->backfillBatchRelease());
    }
}
