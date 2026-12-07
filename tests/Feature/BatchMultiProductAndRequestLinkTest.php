<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\RequestTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MerekonsiliasiBatch;
use Tests\TestCase;

class BatchMultiProductAndRequestLinkTest extends TestCase
{
    use MerekonsiliasiBatch;
    use RefreshDatabase;

    protected User $manager;
    protected User $operasional;
    protected Gudang $gudangOp;
    protected Gudang $gudangPusat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->gudangPusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
    }

    /**
     * TC-40: Batch multi-produk dengan BOM yang berbagi bahan.
     * Kebutuhan digabung per bahan; qty_baik dan qty_rusak dicatat per produk.
     */
    public function test_tc40_multi_product_batch_production_aggregates_shared_bom_materials(): void
    {
        // 1. Buat bahan baku bersama
        $alkohol = Produk::create(['sku' => 'RAW-ALK', 'nama' => 'Alkohol 96%', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $oilA = Produk::create(['sku' => 'RAW-OILA', 'nama' => 'Fragrance Oil A', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $oilB = Produk::create(['sku' => 'RAW-OILB', 'nama' => 'Fragrance Oil B', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $botol = Produk::create(['sku' => 'PKG-BTL', 'nama' => 'Botol 50ml', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);

        // 2. Buat 4 produk jadi yang berbagi bahan
        $pj1 = Produk::create(['sku' => 'PJ-01', 'nama' => 'Parfum Lavender 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $pj2 = Produk::create(['sku' => 'PJ-02', 'nama' => 'Parfum Rose 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $pj3 = Produk::create(['sku' => 'PJ-03', 'nama' => 'Parfum Vanilla 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $pj4 = Produk::create(['sku' => 'PJ-04', 'nama' => 'Parfum Jasmine 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);

        // BOM PJ-01 (1 unit butuh 40 ml alkohol, 10 ml oilA, 1 botol)
        Bom::create(['produk_jadi_id' => $pj1->id, 'bahan_id' => $alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $pj1->id, 'bahan_id' => $oilA->id, 'qty_per_unit' => 10]);
        Bom::create(['produk_jadi_id' => $pj1->id, 'bahan_id' => $botol->id, 'qty_per_unit' => 1]);

        // BOM PJ-02 (1 unit butuh 40 ml alkohol, 10 ml oilB, 1 botol)
        Bom::create(['produk_jadi_id' => $pj2->id, 'bahan_id' => $alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $pj2->id, 'bahan_id' => $oilB->id, 'qty_per_unit' => 10]);
        Bom::create(['produk_jadi_id' => $pj2->id, 'bahan_id' => $botol->id, 'qty_per_unit' => 1]);

        // BOM PJ-03 (1 unit butuh 35 ml alkohol, 15 ml oilA, 1 botol)
        Bom::create(['produk_jadi_id' => $pj3->id, 'bahan_id' => $alkohol->id, 'qty_per_unit' => 35]);
        Bom::create(['produk_jadi_id' => $pj3->id, 'bahan_id' => $oilA->id, 'qty_per_unit' => 15]);
        Bom::create(['produk_jadi_id' => $pj3->id, 'bahan_id' => $botol->id, 'qty_per_unit' => 1]);

        // BOM PJ-04 (1 unit butuh 35 ml alkohol, 15 ml oilB, 1 botol)
        Bom::create(['produk_jadi_id' => $pj4->id, 'bahan_id' => $alkohol->id, 'qty_per_unit' => 35]);
        Bom::create(['produk_jadi_id' => $pj4->id, 'bahan_id' => $oilB->id, 'qty_per_unit' => 15]);
        Bom::create(['produk_jadi_id' => $pj4->id, 'bahan_id' => $botol->id, 'qty_per_unit' => 1]);

        // 3. Buat Batch Produksi berisi 4 produk jadi
        // Rencana: PJ-01: 100 pcs, PJ-02: 100 pcs, PJ-03: 50 pcs, PJ-04: 50 pcs
        $payload = [
            'tanggal' => now()->toDateString(),
            'gudang_operasional_id' => $this->gudangOp->id,
            'outputs' => [
                ['produk_id' => $pj1->id, 'qty_rencana' => 100],
                ['produk_id' => $pj2->id, 'qty_rencana' => 100],
                ['produk_id' => $pj3->id, 'qty_rencana' => 50],
                ['produk_id' => $pj4->id, 'qty_rencana' => 50],
            ],
        ];

        $response = $this->actingAs($this->operasional)->post(route('batches.store'), $payload);
        $response->assertRedirect();

        $batch = BatchProduksi::latest()->firstOrFail();
        $this->assertEquals(300, (float) $batch->qty_rencana);
        $this->assertCount(4, $batch->outputs);

        // 4. Verifikasi alokasi bahan diagregasi dengan tepat:
        // Alkohol: (100 * 40) + (100 * 40) + (50 * 35) + (50 * 35) = 4000 + 4000 + 1750 + 1750 = 11.500 ml
        // Botol: 100 + 100 + 50 + 50 = 300 pcs
        // Oil A: (100 * 10) + (50 * 15) = 1000 + 750 = 1.750 ml
        // Oil B: (100 * 10) + (50 * 15) = 1000 + 750 = 1.750 ml
        $alokasiMap = $batch->alokasi()->pluck('qty_dialokasikan', 'bahan_id');

        $this->assertEquals(11500, (float) $alokasiMap[$alkohol->id]);
        $this->assertEquals(300, (float) $alokasiMap[$botol->id]);
        $this->assertEquals(1750, (float) $alokasiMap[$oilA->id]);
        $this->assertEquals(1750, (float) $alokasiMap[$oilB->id]);

        // 5. Release batch
        $batch->update(['status' => 'release']);

        // 6. Complete batch dengan qty baik & rusak per produk
        $out1 = $batch->outputs()->where('produk_id', $pj1->id)->first();
        $out2 = $batch->outputs()->where('produk_id', $pj2->id)->first();
        $out3 = $batch->outputs()->where('produk_id', $pj3->id)->first();
        $out4 = $batch->outputs()->where('produk_id', $pj4->id)->first();

        $completePayload = [
            'outputs' => [
                ['id' => $out1->id, 'qty_baik' => 98, 'qty_rusak' => 2],
                ['id' => $out2->id, 'qty_baik' => 95, 'qty_rusak' => 5],
                ['id' => $out3->id, 'qty_baik' => 49, 'qty_rusak' => 1],
                ['id' => $out4->id, 'qty_baik' => 50, 'qty_rusak' => 0],
            ],
        ];

        $this->rekonsiliasiPas($batch);
        $completeResponse = $this->actingAs($this->operasional)->post(route('batches.complete', $batch), $completePayload);
        $completeResponse->assertRedirect();

        $batch->refresh();
        $this->assertEquals('selesai', $batch->status);
        $this->assertEquals(292, (float) $batch->qty_baik);
        $this->assertEquals(8, (float) $batch->qty_rusak);

        $out1->refresh();
        $this->assertEquals(98, (float) $out1->qty_baik);
        $this->assertEquals(2, (float) $out1->qty_rusak);
    }

    /**
     * TC-41: Batch dan Request: Hubungkan 2 Request ke 1 batch.
     * Detail batch menampilkan kebutuhan, diminta, dan diterima per bahan.
     */
    public function test_tc41_batch_and_request_integration_progress_tracking(): void
    {
        $bahan = Produk::create(['sku' => 'RAW-MAT-41', 'nama' => 'Bahan Baku TC41', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $pj = Produk::create(['sku' => 'PJ-41', 'nama' => 'Produk Jadi TC41', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $bahan->id, 'qty_per_unit' => 10]);

        // Buat batch butuh 50 unit PJ = butuh 500 ml bahan
        $batch = BatchProduksi::create([
            'no_batch' => 'BATCH-TC41',
            'produk_id' => $pj->id,
            'qty_rencana' => 50,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'rencana',
            'tanggal' => now()->toDateString(),
            'created_by' => $this->operasional->id,
        ]);
        $batch->outputs()->create(['produk_id' => $pj->id, 'qty_rencana' => 50]);
        $batch->alokasi()->create(['bahan_id' => $bahan->id, 'qty_dialokasikan' => 500, 'status' => 'aktif']);

        // Request 1: minta 300 ml, status dikirim / belum selesai
        $rt1 = RequestTransfer::create([
            'no_transaksi' => 'RT-001',
            'jenis' => 'req_bahan',
            'referensi_batch_id' => $batch->id,
            'gudang_asal_id' => $this->gudangPusat->id,
            'gudang_tujuan_id' => $this->gudangOp->id,
            'status' => 'dikirim',
            'created_by' => $this->operasional->id,
        ]);
        $rt1->items()->create(['produk_id' => $bahan->id, 'qty_diminta' => 300]);

        // Request 2: minta 200 ml, status selesai (sudah diterima)
        $rt2 = RequestTransfer::create([
            'no_transaksi' => 'RT-002',
            'jenis' => 'req_bahan',
            'referensi_batch_id' => $batch->id,
            'gudang_asal_id' => $this->gudangPusat->id,
            'gudang_tujuan_id' => $this->gudangOp->id,
            'status' => 'selesai',
            'created_by' => $this->operasional->id,
        ]);
        $rt2->items()->create(['produk_id' => $bahan->id, 'qty_diminta' => 200, 'qty_diterima' => 200, 'qty_baik' => 200]);

        // Panggil rekapBahan()
        $rekap = $batch->rekapBahan();
        $this->assertNotEmpty($rekap);

        $bahanRekap = collect($rekap)->firstWhere('bahan_id', $bahan->id);
        $this->assertNotNull($bahanRekap);
        $this->assertEquals(500, $bahanRekap['kebutuhan']); // Kebutuhan BOM
        $this->assertEquals(500, $bahanRekap['diminta']);   // 300 + 200 = 500 diminta
        $this->assertEquals(200, $bahanRekap['diterima']);  // 200 diterima dari RT2
    }

    public function test_batches_create_product_dropdown_is_unclipped_and_stacked_above_cards(): void
    {
        $response = $this->actingAs($this->operasional)->get(route('batches.create'));
        $response->assertOk();

        $html = $response->getContent();

        // Card 2 (Multi-Output) harus memakai overflow-visible + relative z-20 agar dropdown tidak terpotong & melayang di atas Card 3 / footer
        $this->assertMatchesRegularExpression(
            '/<div class="bg-card text-card-foreground rounded-lg border border-border shadow-2xs flex flex-col overflow-visible transition-all relative z-20">.*?Produk Jadi Luaran \(Multi-Output\)/s',
            $html
        );

        // Card 3 (Pratinjau BOM) harus berada di z-0 agar tidak menimpa dropdown dari Card 2
        $this->assertMatchesRegularExpression(
            '/<div class="bg-card text-card-foreground rounded-lg border border-border shadow-2xs flex flex-col overflow-hidden transition-all relative z-0">.*?Pratinjau Agregasi Kebutuhan BOM/s',
            $html
        );

        // Sel & panel dropdown produk jadi memakai z-[9999] dan cell level z-index 200
        $this->assertStringContainsString("activeRow === i ? 'position: relative; z-index: 200;' : ''", $html);
        $this->assertStringContainsString(":class=\"open ? 'z-[9999]' : 'z-10'\"", $html);
        $this->assertStringContainsString('class="absolute left-0 top-full z-[9999] mt-1.5 w-full min-w-64 sm:min-w-80 max-w-[calc(100vw-2rem)]', $html);
    }

    public function test_batch_creation_generates_unique_no_batch_without_collision(): void
    {
        $year = now()->year;
        $pj = Produk::where('tipe', 'produk_jadi')->whereHas('bom')->firstOrFail();

        // Simulasikan kondisi database seperti di server user di mana B-YYYY-0002 sudah ada
        BatchProduksi::create([
            'no_batch' => sprintf('B-%d-0002', $year),
            'produk_id' => $pj->id,
            'qty_rencana' => 50,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'rencana',
            'tanggal' => now(),
            'created_by' => $this->operasional->id,
        ]);

        // Request POST /batch untuk membuat batch baru
        $response = $this->actingAs($this->operasional)->post(route('batches.store'), [
            'tanggal' => now()->format('Y-m-d'),
            'gudang_operasional_id' => $this->gudangOp->id,
            'outputs' => [
                [
                    'produk_id' => $pj->id,
                    'qty_rencana' => 100,
                    'catatan' => null,
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $newBatch = BatchProduksi::where('qty_rencana', 100)->latest('id')->first();
        $this->assertNotNull($newBatch);
        // Harus bernilai B-YYYY-0003 karena 0002 sudah ada
        $this->assertEquals(sprintf('B-%d-0003', $year), $newBatch->no_batch);
        $response->assertRedirect(route('batches.show', $newBatch));
    }
}

