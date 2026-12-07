<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MerekonsiliasiBatch;
use Tests\TestCase;

/** Validasi bahan di tahap Release & Issue: kekurangan harus direquest sebelum batch bisa diselesaikan. */
class BatchBahanTambahanTest extends TestCase
{
    use MerekonsiliasiBatch;
    use RefreshDatabase;

    private Gudang $gudangOp;

    private Gudang $gudangPusat;

    private Produk $alkohol;

    private Produk $oil;

    private BatchProduksi $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->gudangPusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $this->alkohol = Produk::create(['sku' => 'RAW-ALK', 'nama' => 'Alkohol 96%', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $this->oil = Produk::create(['sku' => 'RAW-OIL', 'nama' => 'Fragrance Oil', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $pj = Produk::create(['sku' => 'PJ-TBH', 'nama' => 'Parfum Tambahan 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $this->oil->id, 'qty_per_unit' => 10]);

        $this->batch = BatchProduksi::create([
            'no_batch' => 'B-TEST-0002',
            'produk_id' => $pj->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'rencana',
            'tanggal' => now()->toDateString(),
            'created_by' => User::where('email', 'operasional@heavenscent.id')->value('id'),
        ]);
        $this->batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 400, 'status' => 'aktif']);
        $this->batch->alokasi()->create(['bahan_id' => $this->oil->id, 'qty_dialokasikan' => 100, 'status' => 'aktif']);

        $stok = app(StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 400, 'mutasi_manual');
        $stok->masuk($this->oil->id, $this->gudangOp->id, 100, 'mutasi_manual');
        $stok->masuk($this->alkohol->id, $this->gudangPusat->id, 500, 'mutasi_manual');
    }

    private function sebagai(string $role): self
    {
        return $this->actingAs(User::where('email', "{$role}@heavenscent.id")->firstOrFail());
    }

    private function saldo(Produk $bahan): float
    {
        return app(StokService::class)->saldo($bahan->id, $this->gudangOp->id);
    }

    private function release()
    {
        return $this->sebagai('operasional')->post(route('batches.release', $this->batch));
    }

    private function opname(string $alkohol, ?string $alasan = 'penguapan', ?string $keterangan = 'Suhu ruang tinggi')
    {
        return $this->sebagai('operasional')->post(route('batches.opname', $this->batch), [
            'items' => [
                ['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => $alkohol, 'alasan' => $alasan, 'keterangan' => $keterangan],
                ['bahan_id' => $this->oil->id, 'pemakaian_aktual' => '100'],
            ],
        ]);
    }

    private function selesaikan()
    {
        return $this->sebagai('operasional')->post(route('batches.complete', $this->batch), ['qty_baik' => 10, 'qty_rusak' => 0]);
    }

    private function penuhi(StockRequest $request): void
    {
        $item = $request->items()->firstOrFail();
        $this->sebagai('manager')->post(route('requests.approve', $request))->assertSessionHas('success');
        $this->sebagai('gudang')->post(route('transfers.store'), [
            'request_id' => $request->id,
            'gudang_asal_id' => $this->gudangPusat->id,
            'gudang_tujuan_id' => $this->gudangOp->id,
            'action' => 'ship',
            'items' => [['produk_id' => $item->produk_id, 'request_item_id' => $item->id, 'qty_dikirim' => (float) $item->qty_diminta]],
        ])->assertSessionHas('success');
        $transfer = Transfer::with('items')->where('request_id', $request->id)->firstOrFail();
        $this->sebagai('operasional')->post(route('transfers.receive', $transfer), [
            'items' => [['id' => $transfer->items->first()->id, 'qty_baik' => (float) $item->qty_diminta, 'qty_rusak' => 0]],
        ])->assertSessionHas('success');
    }

    private function minta(int $bahanId, string $qty)
    {
        return $this->sebagai('operasional')->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'penguapan',
            'catatan' => 'Suhu ruang tinggi',
            'items' => [['bahan_id' => $bahanId, 'qty' => $qty]],
        ]);
    }

    // --- Tahap Release & Issue (tombol) ---

    public function test_release_ditolak_dengan_semua_bahan_yang_kurang_dan_tombol_terkunci(): void
    {
        $stok = app(StokService::class);
        $stok->setAbsolut($this->alkohol->id, $this->gudangOp->id, 390);
        $stok->setAbsolut($this->oil->id, $this->gudangOp->id, 95);

        $this->release()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol 96%', session('error'));
        $this->assertStringContainsString('Fragrance Oil', session('error'));
        $this->assertSame('rencana', $this->batch->fresh()->status);

        $this->sebagai('operasional')->get(route('batches.show', $this->batch))
            ->assertOk()
            ->assertDontSee(route('batches.release', $this->batch), false)
            ->assertSee('Release terkunci');
    }

    public function test_release_mencatat_stok_sebelum_dan_sesudah_per_bahan(): void
    {
        $this->release()->assertSessionHas('success');

        $audit = $this->batch->operationalAudits()->where('event', 'release')->whereNotNull('metadata')->firstOrFail();
        $this->assertSame('400 ml', $audit->old_values['Stok Alkohol 96% (RAW-ALK)']);
        $this->assertSame('0 ml', $audit->new_values['Stok Alkohol 96% (RAW-ALK)']);
        $this->assertSame('100 ml', $audit->old_values['Stok Fragrance Oil (RAW-OIL)']);
    }

    public function test_request_bahan_batch_rencana_terisi_sebesar_kekurangan(): void
    {
        app(StokService::class)->setAbsolut($this->alkohol->id, $this->gudangOp->id, 390);

        $items = $this->sebagai('operasional')
            ->get(route('requests.create', ['batch_id' => $this->batch->id]))
            ->assertOk()->viewData('prefilledItems');

        $this->assertCount(1, $items);
        $this->assertEqualsWithDelta(10, $items[0]['qty_diminta'], 0.0001);
    }

    // --- Setelah Release: opname pemakaian ---

    public function test_pemakaian_lebih_dari_resep_wajib_alasan_dan_keterangan(): void
    {
        $this->release();

        $this->opname('410', null)->assertSessionHasErrors('items.0.alasan');
        $this->opname('410', 'penguapan', '')->assertSessionHasErrors('items.0.keterangan');

        $this->assertSame(0, $this->batch->opname()->count());
        $this->assertSame(0, StockRequest::count());
    }

    public function test_simpan_pemakaian_lebih_tidak_membuat_request_tetapi_mengunci(): void
    {
        $this->release();
        $this->opname('410')->assertSessionHas('success');
        $this->assertStringContainsString('Penyesuaian Bahan', session('success'));
        $this->opname('415');
        $this->assertSame(0, StockRequest::count());

        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol 96%: 15 ml belum diminta', session('error'));

        $audit = $this->batch->operationalAudits()->where('event', 'opname')->get()
            ->first(fn ($a) => ($a->new_values['Pemakaian Aktual Alkohol 96% (RAW-ALK)'] ?? null) === '410 ml (Suhu ruang tinggi)');
        $this->assertSame('penguapan', $audit->metadata['alasan']);
    }

    public function test_request_lewat_penyesuaian_diajukan_dan_diaudit(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '10')->assertSessionHasNoErrors();

        $request = StockRequest::with('items')->firstOrFail();
        $this->assertSame('diajukan', $request->status);
        $this->assertTrue((bool) $request->is_bahan_tambahan);
        $this->assertEqualsWithDelta(10, (float) $request->items->first()->qty_diminta, 0.0001);

        $audit = $this->batch->operationalAudits()->where('event', 'adjust_bahan')->firstOrFail();
        $this->assertSame('10 ml', $audit->new_values['Tambahan Alkohol 96% (RAW-ALK)']);
        $this->assertSame('Penyesuaian bahan', $audit->metadata['sumber']);

        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('10 ml menunggu pemenuhan request', session('error'));
    }

    public function test_user_tanpa_izin_request_tetap_bisa_menyimpan_kekurangan(): void
    {
        $this->release();
        $staf = User::factory()->create();
        $staf->givePermissionTo(['batch.view', 'batch.opname', 'batch.complete']);

        $this->actingAs($staf)->post(route('batches.opname', $this->batch), ['items' => [
            ['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => '410', 'alasan' => 'penguapan', 'keterangan' => 'Panas'],
        ]])->assertSessionHas('success');
        $this->assertStringContainsString('minta rekan yang berizin', session('success'));
        $this->assertSame(1, $this->batch->opname()->count());

        $this->actingAs($staf)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSee('Minta rekan yang berizin membuat Request lewat Penyesuaian Bahan.')
            ->assertDontSee('Buat Request Bahan lewat tombol Penyesuaian Bahan.')
            ->assertDontSee('sampai Anda membuat')
            ->assertDontSee('batch-adjust-form', false);
    }

    public function test_permintaan_berlebih_harus_dikembalikan_sebelum_selesai(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '20');
        $this->penuhi(StockRequest::firstOrFail());
        $this->selesaikan()->assertSessionHas('error');

        $this->sebagai('operasional')->post(route('batches.opname', $this->batch), ['items' => [
            ['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => '410', 'qty_kembali' => '10'],
            ['bahan_id' => $this->oil->id, 'pemakaian_aktual' => '100'],
        ]]);
        $this->selesaikan()->assertSessionHas('success');
    }

    public function test_bahan_di_luar_resep_yang_sudah_diterima_bisa_diminta_lagi(): void
    {
        $fiksatif = Produk::create(['sku' => 'RAW-FIX', 'nama' => 'Fiksatif', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        app(StokService::class)->masuk($fiksatif->id, $this->gudangPusat->id, 50, 'mutasi_manual');
        $this->release();
        $this->minta($fiksatif->id, '5')->assertSessionHasErrors('items');

        $this->sebagai('operasional')->post(route('requests.store'), [
            'jenis' => 'request_bahan',
            'gudang_pemohon_id' => $this->gudangOp->id,
            'gudang_tujuan_id' => $this->gudangPusat->id,
            'batch_id' => $this->batch->id,
            'action' => 'submit',
            'items' => [['produk_id' => $fiksatif->id, 'qty_diminta' => 5]],
        ])->assertSessionHas('success');
        $this->penuhi(StockRequest::firstOrFail());

        $this->halamanBatch()->assertSee('aria-label="Tambahan Fiksatif"', false);
        $this->minta($fiksatif->id, '3')->assertSessionHasNoErrors();
        $this->assertSame(2, StockRequest::count());
    }

    public function test_batch_terkunci_sampai_bahan_tambahan_diterima_lalu_stok_dipotong(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '10');

        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol 96%', session('error'));
        $this->assertSame('release', $this->batch->fresh()->status);
        $this->sebagai('operasional')->get(route('batches.show', $this->batch))
            ->assertOk()->assertSee('Penyelesaian terkunci');

        $this->penuhi(StockRequest::firstOrFail());
        $this->assertEqualsWithDelta(10, $this->saldo($this->alkohol), 0.0001);

        $this->selesaikan()->assertSessionHas('success');

        $this->assertSame('selesai', $this->batch->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->saldo($this->alkohol), 0.0001);
        $this->assertSame(1, KartuStok::where('catatan', 'Bahan tambahan B-TEST-0002')->where('tipe', 'out')->count());

        $audit = $this->batch->operationalAudits()->where('event', 'complete')->firstOrFail();
        $this->assertSame('10 ml', $audit->old_values['Stok Alkohol 96% (RAW-ALK)']);
        $this->assertSame('0 ml', $audit->new_values['Stok Alkohol 96% (RAW-ALK)']);
        $this->assertStringContainsString('Penguapan', $audit->metadata['bahan_tambahan']);
        $this->assertStringContainsString(StockRequest::firstOrFail()->no_request, $audit->metadata['bahan_tambahan']);

        // Kolom "Di-Issue" tetap menunjukkan issue resep, bukan potongan bahan tambahan.
        $audits = $this->sebagai('operasional')->get(route('batches.show', $this->batch))->viewData('selesaiAudits');
        $this->assertContains(400.0, array_column($audits, 'qty_issued'));
    }

    public function test_stok_tambahan_yang_sudah_tidak_ada_tidak_menjebak_batch_dan_tercatat_di_audit(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '10');
        $this->penuhi(StockRequest::firstOrFail());
        app(StokService::class)->setAbsolut($this->alkohol->id, $this->gudangOp->id, 4);

        $this->selesaikan()->assertSessionHas('success');

        $this->assertEqualsWithDelta(0, $this->saldo($this->alkohol), 0.0001);
        $audit = $this->batch->operationalAudits()->where('event', 'complete')->firstOrFail();
        $this->assertSame('Alkohol 96% 6 ml', $audit->metadata['tidak_terpotong']);
    }

    public function test_tabel_alokasi_menampilkan_issue_dan_tambahan_tanpa_saling_menimpa(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '10');
        $halaman = fn () => $this->sebagai('operasional')->get(route('batches.show', $this->batch))->assertOk();

        $halaman()->assertSeeTextInOrder(['Di-Issue (BOM)', 'Tambahan', 'Total Bahan', 'Stok Fisik Ops', 'Alkohol 96%', '400', '10 ml menunggu', '400']);

        $this->penuhi(StockRequest::firstOrFail());
        $halaman()->assertSeeTextInOrder(['Alkohol 96%', '400', '+10', '410', '10']);

        $this->selesaikan();
        $halaman()->assertSeeTextInOrder(['Di-Issue (BOM)', 'Tambahan', 'Total Bahan', 'Alkohol 96%', '400', '+10', '410']);
    }

    private function halamanBatch()
    {
        return $this->sebagai('operasional')->get(route('batches.show', $this->batch))->assertOk();
    }

    private function prefill(): array
    {
        return $this->sebagai('operasional')
            ->get(route('requests.create', ['batch_id' => $this->batch->id]))
            ->assertOk()->viewData('prefilledItems');
    }

    public function test_progres_pemenuhan_setelah_release_hanya_membandingkan_bahan_tambahan(): void
    {
        $this->release();
        $this->assertFalse($this->halamanBatch()->viewData('showProgresPemenuhan'));

        $this->opname('410');
        $this->minta($this->alkohol->id, '10');
        $halaman = $this->halamanBatch();
        $rekap = $halaman->viewData('rekapBahan');
        $this->assertTrue($halaman->viewData('showProgresPemenuhan'));
        $this->assertCount(1, $rekap);
        $this->assertSame($this->alkohol->id, $rekap[0]['bahan_id']);
        $this->assertEqualsWithDelta(10, $rekap[0]['kebutuhan'], 0.0001);
        $this->assertEqualsWithDelta(10, $rekap[0]['diminta'], 0.0001);
        $this->assertEqualsWithDelta(0, $rekap[0]['diterima'], 0.0001);
        $halaman->assertSee('Kebutuhan Tambahan')->assertDontSee('Kebutuhan BOM')
            ->assertDontSee('Buat Request Bahan (Kekurangan Stok)');

        $this->penuhi(StockRequest::firstOrFail());
        $this->assertFalse($this->halamanBatch()->viewData('showProgresPemenuhan'));
    }

    public function test_form_request_batch_release_hanya_terisi_tambahan_yang_belum_diminta(): void
    {
        $this->release();
        $this->assertSame([], $this->prefill());

        $this->opname('410');
        $this->minta($this->alkohol->id, '10');
        $this->assertSame([], $this->prefill(), 'sudah diminta, jangan terisi lagi');

        $this->sebagai('manager')->post(route('requests.reject', StockRequest::firstOrFail()), ['alasan' => 'Salah gudang']);
        $items = $this->prefill();
        $this->assertCount(1, $items);
        $this->assertSame($this->alkohol->id, $items[0]['produk_id']);
        $this->assertEqualsWithDelta(10, $items[0]['qty_diminta'], 0.0001);
        $this->assertTrue($this->halamanBatch()->viewData('showProgresPemenuhan'));
        $this->halamanBatch()->assertDontSee('Buat Request Bahan (Kekurangan Stok)');
    }

    public function test_request_dari_form_untuk_batch_release_dihitung_tambahan_dan_diaudit(): void
    {
        $this->release();
        $this->opname('410');
        $this->minta($this->alkohol->id, '10');
        $ditolak = StockRequest::firstOrFail();
        $this->sebagai('manager')->post(route('requests.reject', $ditolak), ['alasan' => 'Salah gudang']);

        $this->sebagai('operasional')->post(route('requests.store'), [
            'jenis' => 'request_bahan',
            'gudang_pemohon_id' => $this->gudangOp->id,
            'gudang_tujuan_id' => $this->gudangPusat->id,
            'batch_id' => $this->batch->id,
            'catatan' => 'Ajukan ulang',
            'action' => 'submit',
            'items' => [['produk_id' => $this->alkohol->id, 'qty_diminta' => 10]],
        ])->assertSessionHas('success');

        $request = StockRequest::whereKeyNot($ditolak->id)->firstOrFail();
        $this->assertTrue((bool) $request->is_bahan_tambahan);

        $audit = $this->batch->operationalAudits()->where('event', 'adjust_bahan')->get()
            ->first(fn ($a) => $a->metadata['request_id'] === $request->id);
        $this->assertSame('Form Request Bahan', $audit->metadata['sumber']);
        $this->assertSame('penguapan', $audit->metadata['alasan']);
        $this->assertSame('Ajukan ulang', $audit->metadata['catatan']);
        $this->assertSame('10 ml', $audit->new_values['Tambahan Alkohol 96% (RAW-ALK)']);

        $this->penuhi($request);
        $this->selesaikan()->assertSessionHas('success');
    }

    public function test_tabel_opname_ikut_terupdate_setelah_tambahan_diterima(): void
    {
        $this->release();
        $this->opname('400', null, null);
        $this->travel(1)->minutes();
        $this->sebagai('operasional')->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'tumpah',
            'catatan' => 'Botol jatuh',
            'items' => [['bahan_id' => $this->alkohol->id, 'qty' => '10']],
        ]);
        $this->penuhi(StockRequest::firstOrFail());

        $this->halamanBatch()
            ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Resep', 'Tambahan', 'Total', 'Terpakai', '400', '+10', '410'])
            ->assertSee('name="items[0][pemakaian_aktual]" value="400"', false)
            ->assertDontSee('Tersimpan 400 ml');

        // Pemakaian yang sudah tercakup tambahan tidak minta alasan lagi dan tidak membuat request baru.
        $this->travel(1)->minutes();
        $this->opname('410', null, null)->assertSessionHas('success');
        $this->assertSame(1, StockRequest::count());

        // Angka yang disimpan setelah tambahan diterima tidak ditimpa.
        $this->travel(1)->minutes();
        $this->opname('405', null, null);
        $this->halamanBatch()
            ->assertSee('name="items[0][pemakaian_aktual]" value="405"', false);
    }

    public function test_form_penyesuaian_menunjukkan_sisa_kekurangan(): void
    {
        $this->release();
        $this->opname('410');
        $this->halamanBatch()
            ->assertSee('data-kurang="'.$this->alkohol->id.'"', false)
            ->assertDontSee('data-kurang="'.$this->oil->id.'"', false)
            ->assertSee('Kurang 10 ml')
            ->assertSee('Buat Request Bahan lewat tombol Penyesuaian Bahan.')
            ->assertDontSee('Buat Request Bahan (Kekurangan Stok)');

        $this->minta($this->alkohol->id, '4');
        $this->halamanBatch()->assertSee('Kurang 6 ml');

        $this->minta($this->alkohol->id, '6');
        $this->halamanBatch()
            ->assertDontSee('data-kurang="', false)
            ->assertDontSee('Buat Request Bahan lewat tombol Penyesuaian Bahan.');

        $this->sebagai('manager')->post(route('requests.reject', StockRequest::latest('no_request')->firstOrFail()), ['alasan' => 'Cek']);
        $this->halamanBatch()->assertSee('Kurang 6 ml');
    }

    public function test_penyesuaian_bahan_juga_mengunci_dan_terbuka_bila_request_ditolak(): void
    {
        $this->release();
        $this->sebagai('operasional')->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'tumpah',
            'catatan' => 'Botol jatuh',
            'items' => [['bahan_id' => $this->alkohol->id, 'qty' => '5']],
        ]);

        $this->selesaikan()->assertSessionHas('error');

        $this->sebagai('manager')->post(route('requests.reject', StockRequest::firstOrFail()), ['alasan' => 'Tidak perlu']);
        $this->rekonsiliasiPas($this->batch);
        $this->selesaikan()->assertSessionHas('success');
    }
}
