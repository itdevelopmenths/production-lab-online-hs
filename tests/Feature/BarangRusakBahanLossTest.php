<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\BahanTambahanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Seluruh bahan loss pada batch (penyesuaian dan opname, alasan apa pun) masuk ke menu Barang Rusak. */
class BarangRusakBahanLossTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $operasional;

    private Gudang $gudangOp;

    private Produk $alkohol;

    private BatchProduksi $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->alkohol = Produk::create(['sku' => 'RAW-UAP', 'nama' => 'Alkohol Uap', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $pj = Produk::create(['sku' => 'PJ-UAP', 'nama' => 'Parfum Uap', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);

        $this->batch = BatchProduksi::create([
            'no_batch' => 'B-UAP-0001',
            'produk_id' => $pj->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id,
            'status' => 'release',
            'tanggal' => now()->toDateString(),
            'created_by' => $this->operasional->id,
        ]);
        $this->batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 400, 'status' => 'dilepas']);
    }

    private function sesuaikan(string $alasan, float $qty, string $catatan): StockRequest
    {
        $this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => $alasan,
            'catatan' => $catatan,
            'items' => [['bahan_id' => $this->alkohol->id, 'qty' => $qty]],
        ])->assertSessionHasNoErrors();

        return StockRequest::latest('no_request')->firstOrFail();
    }

    private function halaman(array $query = [])
    {
        return $this->actingAs($this->manager)->get(route('barang-rusak.index', $query))->assertOk();
    }

    private function baris($response): ?object
    {
        return $response->viewData('items')->first(fn ($i) => $i->produk_id === $this->alkohol->id);
    }

    public function test_penguapan_tampil_sebagai_barang_rusak_di_gudang_operasional(): void
    {
        $request = $this->sesuaikan('penguapan', 20, 'Suhu ruang tinggi');

        $response = $this->halaman();
        $baris = $this->baris($response);

        $this->assertNotNull($baris);
        $this->assertSame($this->gudangOp->id, $baris->gudang_id);
        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(400, $baris->total_dikirim, 0.001);
        $this->assertEqualsWithDelta(5, $baris->loss_rate, 0.001);
        $response->assertSee('B-UAP-0001')
            ->assertSee('Penguapan (Batch)')
            ->assertSee('Suhu ruang tinggi')
            ->assertSee($request->no_request)
            ->assertSee(route('batches.show', $this->batch), false);
    }

    public function test_dua_penguapan_satu_batch_tidak_menggandakan_pembagi(): void
    {
        $this->sesuaikan('penguapan', 20, 'Pertama');
        $this->sesuaikan('penguapan', 12, 'Kedua');

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(32, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(400, $baris->total_dikirim, 0.001);
        $this->assertEqualsWithDelta(8, $baris->loss_rate, 0.001);
        $this->assertSame(1, $baris->jumlah_dokumen);
        $this->assertCount(2, $baris->details);
    }

    public function test_semua_alasan_penyesuaian_masuk_dengan_label_alasannya(): void
    {
        foreach (array_keys(BahanTambahanService::ALASAN) as $i => $alasan) {
            $this->sesuaikan($alasan, $i + 1, "Catatan {$alasan}");
        }

        $response = $this->halaman();
        $baris = $this->baris($response);

        $this->assertEqualsWithDelta(15, $baris->total_rusak, 0.001);
        $this->assertCount(5, $baris->details);
        foreach (BahanTambahanService::ALASAN as $label) {
            $this->assertContains("{$label} (Batch)", $baris->details->pluck('jenis_label')->all());
        }
    }

    public function test_request_ditolak_atau_dibatalkan_tidak_dihitung(): void
    {
        $request = $this->sesuaikan('penguapan', 20, 'Salah input');

        foreach (['ditolak', 'dibatalkan'] as $status) {
            StockRequest::whereKey($request->id)->update(['status' => $status]);
            $this->assertNull($this->baris($this->halaman()), $status);
        }
    }

    public function test_filter_gudang_dan_tanggal_berlaku(): void
    {
        $this->sesuaikan('penguapan', 20, 'Uji filter');
        $lain = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $this->assertNull($this->baris($this->halaman(['gudang_id' => $lain->id])));
        $this->assertNotNull($this->baris($this->halaman(['gudang_id' => $this->gudangOp->id])));
        $this->assertNull($this->baris($this->halaman([
            'tanggal_mulai' => now()->subMonths(2)->toDateString(),
            'tanggal_selesai' => now()->subMonth()->toDateString(),
        ])));
    }

    private function opname(float $aktual, ?string $alasan, ?string $keterangan = 'Suhu ruang tinggi', float $loss = 0)
    {
        return $this->actingAs($this->operasional)->post(route('batches.opname', $this->batch), [
            'items' => [['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => $aktual, 'qty_loss' => $loss, 'alasan' => $alasan, 'keterangan' => $keterangan]],
        ]);
    }

    /** Opname format lama (sebelum rekonsiliasi): loss masih di dalam pemakaian aktual. */
    private function opnameLama(float $aktual, ?string $alasan = null, ?string $keterangan = null): void
    {
        $this->batch->opname()->delete();
        $this->batch->opname()->create([
            'bahan_id' => $this->alkohol->id,
            'pemakaian_teoritis' => 400,
            'pemakaian_aktual' => $aktual,
            'alasan' => $alasan,
            'keterangan' => $keterangan,
            'ditemukan_pada' => now(),
        ]);
    }

    private function jadikanSelesai(): void
    {
        $this->batch->update(['status' => 'selesai']);
    }

    public function test_opname_release_beralasan_penguapan_masuk_tanpa_membuat_request(): void
    {
        $this->opname(400, 'penguapan', 'Ruang panas', loss: 20)->assertSessionHasNoErrors();

        $response = $this->halaman();
        $baris = $this->baris($response);

        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(400, $baris->total_dikirim, 0.001);
        $this->assertCount(1, $baris->details);
        $this->assertSame(0, StockRequest::count());
        $response->assertSee('Ruang panas')->assertSee('Penguapan (Rekonsiliasi Batch)');
    }

    public function test_opname_batch_selesai_beralasan_penguapan_mencatat_selisih(): void
    {
        $this->jadikanSelesai();
        $this->opnameLama(420, 'penguapan', 'Ruang panas');

        $response = $this->halaman();
        $baris = $this->baris($response);

        $this->assertNotNull($baris);
        $this->assertSame($this->gudangOp->id, $baris->gudang_id);
        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(5, $baris->loss_rate, 0.001);
        $this->assertSame(0, StockRequest::count());
        $response->assertSee('Penguapan (Opname Batch)')->assertSee('Ruang panas')->assertSee('B-UAP-0001');
    }

    public function test_opname_selesai_dengan_alasan_apa_pun_atau_tanpa_alasan_tetap_masuk(): void
    {
        $this->jadikanSelesai();
        $kasus = [[421, null, 'Tanpa alasan'], [422, 'tumpah', 'Tumpah'], [423, 'lainnya', 'Lainnya']];

        foreach ($kasus as [$aktual, $alasan, $label]) {
            $this->opnameLama($aktual, $alasan);
            $baris = $this->baris($this->halaman());
            $this->assertEqualsWithDelta($aktual - 400, $baris->total_rusak, 0.001, $label);
            $this->assertSame("{$label} (Opname Batch)", $baris->details->first()->jenis_label);
        }
    }

    public function test_opname_tanpa_kelebihan_tidak_masuk(): void
    {
        $this->jadikanSelesai();

        foreach ([400, 380] as $aktual) {
            $this->opnameLama($aktual, 'penguapan');
            $this->assertNull($this->baris($this->halaman()), (string) $aktual);
        }
    }

    public function test_opname_release_beralasan_selain_penguapan_juga_masuk(): void
    {
        $this->opname(400, 'tumpah', 'Botol jatuh', loss: 12)->assertSessionHasNoErrors();

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(12, $baris->total_rusak, 0.001);
        $this->assertSame('Tumpah (Rekonsiliasi Batch)', $baris->details->first()->jenis_label);
    }

    public function test_opname_lama_tanpa_alasan_dan_tanggal_temuan_tetap_masuk(): void
    {
        $this->batch->opname()->create(['bahan_id' => $this->alkohol->id, 'pemakaian_teoritis' => 400, 'pemakaian_aktual' => 415]);

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(15, $baris->total_rusak, 0.001);
        $this->assertSame('Tanpa alasan (Opname Batch)', $baris->details->first()->jenis_label);
    }

    public function test_penyesuaian_dan_opname_penguapan_tidak_dihitung_dua_kali(): void
    {
        $this->sesuaikan('penguapan', 20, 'Tambah bahan');
        $this->opname(400, 'penguapan', loss: 30)->assertSessionHasNoErrors();

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(30, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(400, $baris->total_dikirim, 0.001);
        $this->assertSame(1, $baris->jumlah_dokumen);
        $this->assertEqualsCanonicalizing([30.0], $baris->details->pluck('qty_rusak')->all());
    }

    public function test_request_opname_yang_ditolak_tetap_tercatat_sebagai_selisih_opname(): void
    {
        $this->opname(400, 'penguapan', loss: 20);
        $this->sesuaikan('penguapan', 20, 'Tambah bahan');
        StockRequest::query()->update(['status' => 'ditolak']);

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertSame('Penguapan (Rekonsiliasi Batch)', $baris->details->first()->jenis_label);
    }

    public function test_tambahan_beralasan_lain_dan_selisih_opname_dijumlah_tanpa_dobel(): void
    {
        $this->sesuaikan('tumpah', 10, 'Tumpah');
        $this->jadikanSelesai();
        $this->opnameLama(430, 'penguapan');

        $baris = $this->baris($this->halaman());

        $this->assertEqualsWithDelta(30, $baris->total_rusak, 0.001);
        $this->assertEqualsCanonicalizing(['Tumpah (Batch)', 'Penguapan (Opname Batch)'], $baris->details->pluck('jenis_label')->all());
    }

    public function test_simpan_ulang_opname_yang_sama_tidak_memindahkan_tanggal_temuan(): void
    {
        $this->opname(400, 'penguapan', loss: 20);
        $lama = now()->subDays(40)->startOfSecond();
        DB::table('stock_opname')->update(['ditemukan_pada' => $lama]);

        $this->opname(400, 'penguapan', 'Catatan diperbarui', loss: 20)->assertSessionHasNoErrors();
        $opname = $this->batch->opname()->firstOrFail();
        $this->assertSame('penguapan', $opname->alasan);
        $this->assertSame($lama->toDateTimeString(), $opname->ditemukan_pada->toDateTimeString());

        $this->opname(400, 'penguapan', loss: 25);
        $this->assertTrue($this->batch->opname()->firstOrFail()->ditemukan_pada->isToday());
    }
}
