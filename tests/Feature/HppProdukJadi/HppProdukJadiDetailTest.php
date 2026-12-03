<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\Transfer;
use App\Models\User;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HppProdukJadiDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $operasional;

    private Gudang $ops;

    private Gudang $ff;

    private Produk $alkohol;

    private Produk $oil;

    private Produk $pj;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->seed();
        Storage::fake('public');

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->ff = Gudang::where('kode', 'FF-PUSAT')->firstOrFail();

        $this->alkohol = Produk::create(['sku' => 'RAW-DTL-ALK', 'nama' => 'Alkohol', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 10]);
        $this->oil = Produk::create(['sku' => 'RAW-DTL-OIL', 'nama' => 'Oil', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 50]);
        $this->pj = Produk::create(['sku' => 'PJ-DTL-1', 'nama' => 'Parfum <b>Detail</b>', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $this->pj->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $this->pj->id, 'bahan_id' => $this->oil->id, 'qty_per_unit' => 10]);
    }

    /**
     * Batch 10 pcs release lalu diselesaikan lewat flow nyata (5 baik, 5 rusak).
     * Biaya = 400 × hppAlkohol + 100 × 50; snapshot = biaya / 5.
     */
    private function batchSelesai(float $hppAlkohol, string $tanggalProduksi, bool $denganHpp = true): BatchProduksi
    {
        $batch = BatchProduksi::create([
            'no_batch' => 'B-DTL-'.random_int(10000, 99999),
            'produk_id' => $this->pj->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->ops->id,
            'status' => 'release',
            'tanggal' => $tanggalProduksi,
            'created_by' => $this->operasional->id,
        ]);
        $batch->outputs()->create(['produk_id' => $this->pj->id, 'qty_rencana' => 10]);
        $batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 400, 'status' => 'dilepas', 'hpp_satuan' => $denganHpp ? $hppAlkohol : null]);
        $batch->alokasi()->create(['bahan_id' => $this->oil->id, 'qty_dialokasikan' => 100, 'status' => 'dilepas', 'hpp_satuan' => $denganHpp ? 50 : null]);

        $this->actingAs($this->operasional)->post(route('batches.complete', $batch), [
            'qty_baik' => 5,
            'qty_rusak' => 5,
        ])->assertSessionHas('success');

        StokLapisan::where('batch_id', $batch->id)->update(['tanggal_produksi' => $tanggalProduksi]);

        return $batch->fresh();
    }

    private function kirim(float $qty, ?Gudang $asal = null): Transfer
    {
        $service = app(TransferService::class);
        $transfer = $service->create([
            'jenis' => 'kirim_produk_jadi',
            'gudang_asal_id' => ($asal ?? $this->ops)->id,
            'gudang_tujuan_id' => $this->ff->id,
            'items' => [['produk_id' => $this->pj->id, 'qty_dikirim' => $qty]],
        ], $this->manager);
        $service->ship(Transfer::findOrFail($transfer->id), $this->manager);

        return Transfer::findOrFail($transfer->id);
    }

    /** @return list<array<string, mixed>> */
    private function masuk(?User $user = null): array
    {
        return $this->actingAs($user ?? $this->manager)
            ->getJson(route('stok.hpp-produk-jadi.masuk-data', [$this->pj->id, 'length' => 100]))
            ->assertOk()->json('data');
    }

    /** @return list<array<string, mixed>> */
    private function keluar(?User $user = null): array
    {
        return $this->actingAs($user ?? $this->manager)
            ->getJson(route('stok.hpp-produk-jadi.keluar-data', [$this->pj->id, 'length' => 100]))
            ->assertOk()->json('data');
    }

    public function test_riwayat_produksi_menampilkan_batch_hpp_snapshot_dan_sisa(): void
    {
        $a = $this->batchSelesai(10, '2026-01-01');
        $b = $this->batchSelesai(12, '2026-02-01');

        $this->kirim(7);

        $baris = $this->masuk();

        $this->assertCount(2, $baris);
        $this->assertSame('01/01/2026', $baris[0]['tanggal_produksi']);
        $this->assertStringContainsString($a->no_batch, $baris[0]['kode_batch']);
        $this->assertSame('5', $baris[0]['stok_hasil']);
        $this->assertSame('Rp 1.800,00', $baris[0]['hpp_snapshot']);
        // FIFO: batch tertua habis lebih dulu (5 dari A, 2 dari B).
        $this->assertSame('0', $baris[0]['sisa']);

        $this->assertStringContainsString($b->no_batch, $baris[1]['kode_batch']);
        $this->assertSame('Rp 1.960,00', $baris[1]['hpp_snapshot']);
        $this->assertSame('3', $baris[1]['sisa']);
        $this->assertStringContainsString($this->ops->nama, $baris[1]['gudang']);

        $this->actingAs($this->manager)->get(route('stok.hpp-produk-jadi.show', $this->pj->id))
            ->assertOk()
            ->assertSee('Riwayat Produksi')
            ->assertSee('Riwayat Keluar')
            ->assertSee('Rp 1.960,00')
            ->assertDontSee('Parfum <b>Detail</b>', false)
            ->assertSee(route('stok.hpp-produk-jadi.index'), false);
    }

    public function test_riwayat_produksi_menyertakan_saldo_awal_dan_penyesuaian(): void
    {
        $this->batchSelesai(10, '2026-01-01');
        StokLapisan::create(['produk_id' => $this->pj->id, 'gudang_id' => $this->ops->id, 'sumber' => 'saldo_awal', 'tanggal_produksi' => '2025-12-01', 'qty_awal' => 4, 'qty_sisa' => 4, 'hpp_satuan' => 1234.5678]);
        StokLapisan::create(['produk_id' => $this->pj->id, 'gudang_id' => $this->ff->id, 'sumber' => 'penyesuaian', 'tanggal_produksi' => '2026-03-01', 'qty_awal' => 2, 'qty_sisa' => 1, 'hpp_satuan' => 900]);
        // Lapisan transfer tidak menjadi baris sendiri.
        StokLapisan::create(['produk_id' => $this->pj->id, 'gudang_id' => $this->ff->id, 'sumber' => 'transfer', 'tanggal_produksi' => '2026-01-01', 'qty_awal' => 1, 'qty_sisa' => 1, 'hpp_satuan' => 1800]);

        $baris = $this->masuk();

        $this->assertCount(3, $baris);
        $this->assertSame('Saldo awal', $baris[0]['kode_batch']);
        $this->assertSame('4', $baris[0]['stok_hasil']);
        $this->assertSame('Rp 1.234,57', $baris[0]['hpp_snapshot']);
        $this->assertStringContainsString($this->ops->nama, $baris[0]['gudang']);
        $this->assertSame('Penyesuaian', $baris[2]['kode_batch']);
        $this->assertSame('1', $baris[2]['sisa']);
    }

    public function test_riwayat_keluar_mengikuti_fifo_dan_menampilkan_batch_dan_hpp_terpakai(): void
    {
        $a = $this->batchSelesai(10, '2026-01-01');
        $b = $this->batchSelesai(12, '2026-02-01');

        $transfer = $this->kirim(7);

        $baris = $this->keluar();

        $this->assertCount(2, $baris);
        $byBatch = collect($baris)->keyBy(fn ($r) => str_contains($r['batch'], $a->no_batch) ? 'A' : 'B');
        $this->assertCount(2, $byBatch);

        $this->assertSame('5', $byBatch['A']['qty']);
        $this->assertSame('Rp 1.800,00', $byBatch['A']['hpp_satuan']);
        $this->assertSame('Rp 9.000,00', $byBatch['A']['nilai']);
        $this->assertSame('2', $byBatch['B']['qty']);
        $this->assertSame('Rp 1.960,00', $byBatch['B']['hpp_satuan']);
        $this->assertSame('Rp 3.920,00', $byBatch['B']['nilai']);
        $this->assertStringContainsString($b->no_batch, $byBatch['B']['batch']);
        $this->assertStringContainsString(route('batches.show', $b->id), $byBatch['B']['batch']);
        $this->assertStringContainsString(route('transfers.show', $transfer->id), $byBatch['A']['referensi']);
    }

    public function test_nilai_dibulatkan_sekali_di_akhir(): void
    {
        $this->batchSelesai(10, '2026-01-01');
        StokLapisan::query()->update(['hpp_satuan' => 0.3333]);
        $this->kirim(3);

        // 3 × 0,3333 = 0,9999 => Rp 1,00 (bukan 3 × round(0,33) = 0,99).
        $baris = $this->keluar();
        $this->assertCount(1, $baris);
        $this->assertSame('Rp 0,33', $baris[0]['hpp_satuan']);
        $this->assertSame('Rp 1,00', $baris[0]['nilai']);
    }

    public function test_transfer_batal_tidak_muncul_di_riwayat_keluar(): void
    {
        $this->batchSelesai(10, '2026-01-01');
        $transfer = $this->kirim(3);
        $this->assertCount(1, $this->keluar());

        app(TransferService::class)->cancel(Transfer::findOrFail($transfer->id), $this->manager, 'Salah kirim');

        $this->assertSame([], $this->keluar());
        $this->assertSame('5', $this->masuk()[0]['sisa']);
    }

    public function test_pemakaian_tanpa_lapisan_tidak_muncul_di_riwayat_keluar(): void
    {
        $this->batchSelesai(10, '2026-01-01');
        $kartuId = (string) Str::uuid();
        DB::table('kartu_stok')->insert([
            'id' => $kartuId, 'tanggal' => '2026-03-01', 'produk_id' => $this->pj->id, 'gudang_id' => $this->ops->id,
            'tipe' => 'out', 'qty' => 2, 'saldo_setelah' => 0, 'referensi_tipe' => 'mutasi_manual',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stok_lapisan_pemakaian')->insert([
            'lapisan_id' => null, 'kartu_stok_id' => $kartuId, 'qty' => 2, 'hpp_satuan' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame([], $this->keluar());
    }

    public function test_lencana_estimasi_dan_tidak_lengkap_tampil(): void
    {
        $normal = $this->batchSelesai(10, '2026-01-01');
        $estimasi = $this->batchSelesai(10, '2026-02-01', denganHpp: false);
        $tidakLengkap = $this->batchSelesai(10, '2026-03-01');
        BatchProduksi::whereKey($tidakLengkap->id)->update(['biaya_lengkap' => false]);

        $this->assertTrue((bool) $estimasi->biaya_estimasi);

        $baris = collect($this->masuk())->keyBy(fn ($r) => collect([$normal, $estimasi, $tidakLengkap])
            ->first(fn ($b) => str_contains($r['kode_batch'], $b->no_batch))->id);

        $this->assertStringNotContainsString('estimasi', $baris[$normal->id]['kode_batch']);
        $this->assertStringNotContainsString('tidak lengkap', $baris[$normal->id]['kode_batch']);
        $this->assertStringContainsString('estimasi', $baris[$estimasi->id]['kode_batch']);
        $this->assertStringContainsString('biaya tidak lengkap', $baris[$tidakLengkap->id]['kode_batch']);

        $this->actingAs($this->manager)->get(route('stok.hpp-produk-jadi.show', $this->pj->id))
            ->assertOk()->assertSee('2 batch perlu dicek');
    }

    public function test_produk_non_produk_jadi_404(): void
    {
        foreach (['show', 'masuk-data', 'keluar-data'] as $nama) {
            $this->actingAs($this->manager)
                ->getJson(route('stok.hpp-produk-jadi.'.$nama, $this->alkohol->id))
                ->assertNotFound();
        }
    }

    public function test_detail_produk_tanpa_riwayat_tidak_error(): void
    {
        $this->actingAs($this->manager)->get(route('stok.hpp-produk-jadi.show', $this->pj->id))
            ->assertOk()->assertSee('Total Stok');

        $this->assertSame([], $this->masuk());
        $this->assertSame([], $this->keluar());
    }

    public function test_role_tanpa_permission_ditolak(): void
    {
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();

        $this->actingAs($gudang)->get(route('stok.hpp-produk-jadi.show', $this->pj->id))->assertForbidden();
        $this->actingAs($gudang)->getJson(route('stok.hpp-produk-jadi.masuk-data', $this->pj->id))->assertForbidden();
        $this->actingAs($gudang)->getJson(route('stok.hpp-produk-jadi.keluar-data', $this->pj->id))->assertForbidden();
    }

    public function test_scope_gudang_membatasi_riwayat(): void
    {
        $this->batchSelesai(10, '2026-01-01');
        // 3 pcs sisa di ops; 2 pcs dikirim lalu diterima di ff.
        $transfer = $this->kirim(2);
        $item = $transfer->items()->first();
        app(TransferService::class)->receive(Transfer::with('items.produk')->findOrFail($transfer->id), ['items' => [[
            'id' => $item->id, 'qty_baik' => 2, 'qty_rusak' => 0, 'keterangan_rusak' => null,
        ]]], $this->manager);

        $global = $this->masuk();
        $this->assertSame('5', $global[0]['sisa']);
        $this->assertStringContainsString($this->ops->nama, $global[0]['gudang']);
        $this->assertStringContainsString($this->ff->nama, $global[0]['gudang']);

        $user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $user->givePermissionTo('stok.hpp_produk_jadi.view');
        $user->update(['warehouse_access_type' => 'restricted']);
        $user->gudangs()->sync([$this->ff->id]);
        $user = $user->fresh();

        $terbatas = $this->masuk($user);
        $this->assertCount(1, $terbatas);
        $this->assertSame('2', $terbatas[0]['sisa']);
        $this->assertStringContainsString($this->ff->nama, $terbatas[0]['gudang']);
        $this->assertStringNotContainsString($this->ops->nama, $terbatas[0]['gudang']);

        // Pemakaian lapisan terjadi di ops (di luar akses), jadi tidak terlihat.
        $this->assertCount(1, $this->keluar());
        $this->assertSame([], $this->keluar($user));

        // Pengguna yang hanya boleh ops tidak melihat sisa di ff.
        $user->gudangs()->sync([$this->ops->id]);
        $opsSaja = $this->masuk($user->fresh());
        $this->assertSame('3', $opsSaja[0]['sisa']);
        $this->assertStringNotContainsString($this->ff->nama, $opsSaja[0]['gudang']);
        $this->assertCount(1, $this->keluar($user->fresh()));

        // Tanpa gudang yang boleh diakses: tidak ada sisa/gudang.
        $user->gudangs()->sync([]);
        $kosong = $this->masuk($user->fresh());
        $this->assertSame('0', $kosong[0]['sisa']);
        $this->assertSame('—', $kosong[0]['gudang']);
        $this->assertSame([], $this->keluar($user->fresh()));
    }

    public function test_nama_batch_di_escape(): void
    {
        $batch = $this->batchSelesai(10, '2026-01-01');
        BatchProduksi::whereKey($batch->id)->update(['no_batch' => '<script>x</script>']);
        $this->kirim(1);

        $this->assertStringNotContainsString('<script>', $this->masuk()[0]['kode_batch']);
        $this->assertStringNotContainsString('<script>', $this->keluar()[0]['batch']);
    }
}
