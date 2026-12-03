<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\StokLapisanPemakaian;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Stok\LapisanKonteks;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TransferLapisanTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private StokService $stok;

    private TransferService $transfer;

    private Produk $pj;

    private Gudang $ops;

    private Gudang $ff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Model::preventLazyLoading(true);

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($this->manager);

        $this->stok = app(StokService::class);
        $this->transfer = app(TransferService::class);
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->ff = Gudang::where('kode', 'FF-PUSAT')->firstOrFail();

        // HPP BOM pj = 40 × 10 + 10 × 50 = 900.
        $alkohol = Produk::create(['sku' => 'RAW-TRF-ALK', 'nama' => 'Alkohol Trf', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 10]);
        $oil = Produk::create(['sku' => 'RAW-TRF-OIL', 'nama' => 'Oil Trf', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true, 'harga_hpp' => 50]);
        $this->pj = Produk::create(['sku' => 'PJ-TRF-1', 'nama' => 'Parfum Transfer', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $this->pj->id, 'bahan_id' => $alkohol->id, 'qty_per_unit' => 40]);
        Bom::create(['produk_jadi_id' => $this->pj->id, 'bahan_id' => $oil->id, 'qty_per_unit' => 10]);
    }

    private function buatBatch(string $tanggal): BatchProduksi
    {
        return BatchProduksi::create([
            'no_batch' => 'B-TRF-'.random_int(10000, 99999),
            'produk_id' => $this->pj->id,
            'qty_rencana' => 10,
            'gudang_operasional_id' => $this->ops->id,
            'status' => 'selesai',
            'tanggal' => $tanggal,
            'created_by' => $this->manager->id,
        ]);
    }

    private function buatLapisan(Gudang $gudang, string $tanggal, float $qty, float $hpp, ?BatchProduksi $batch = null): StokLapisan
    {
        return StokLapisan::create([
            'produk_id' => $this->pj->id,
            'gudang_id' => $gudang->id,
            'batch_id' => $batch?->id,
            'sumber' => $batch ? 'batch' : 'saldo_awal',
            'tanggal_produksi' => $tanggal,
            'qty_awal' => $qty,
            'qty_sisa' => $qty,
            'hpp_satuan' => $hpp,
        ]);
    }

    private function aturSaldo(Gudang $gudang, float $qty, ?Produk $produk = null): void
    {
        DB::table('stok')->updateOrInsert(
            ['produk_id' => ($produk ?? $this->pj)->id, 'gudang_id' => $gudang->id],
            ['qty_saat_ini' => $qty, 'updated_at' => now()],
        );
    }

    private function buatTransfer(float $qty, ?Gudang $asal = null, ?Produk $produk = null, string $jenis = 'kirim_produk_jadi'): Transfer
    {
        return $this->transfer->create([
            'jenis' => $jenis,
            'gudang_asal_id' => $asal?->id,
            'gudang_tujuan_id' => $this->ff->id,
            'items' => [['produk_id' => ($produk ?? $this->pj)->id, 'qty_dikirim' => $qty]],
        ], $this->manager);
    }

    private function terima(Transfer $transfer, float $baik, float $rusak): void
    {
        $transfer = Transfer::with('items.produk')->findOrFail($transfer->id);
        $item = $transfer->items->first();

        $this->transfer->receive($transfer, ['items' => [[
            'id' => $item->id,
            'qty_baik' => $baik,
            'qty_rusak' => $rusak,
            'keterangan_rusak' => $rusak > 0 ? 'Pecah' : null,
        ]]], $this->manager);
    }

    private function kirim(Transfer $transfer): void
    {
        $this->transfer->ship(Transfer::findOrFail($transfer->id), $this->manager);
    }

    /** @return Collection<int, StokLapisan> */
    private function lapisanDi(Gudang $gudang)
    {
        return StokLapisan::where('produk_id', $this->pj->id)->where('gudang_id', $gudang->id)->fifo()->get();
    }

    private function totalSisa(Gudang $gudang): float
    {
        return round((float) StokLapisan::where('produk_id', $this->pj->id)
            ->where('gudang_id', $gudang->id)->sum('qty_sisa'), 4);
    }

    public function test_kirim_mengonsumsi_fifo_dan_terima_membawa_batch_hpp_dan_tanggal_asli(): void
    {
        $batchA = $this->buatBatch('2026-01-01');
        $batchB = $this->buatBatch('2026-02-01');
        $a = $this->buatLapisan($this->ops, '2026-01-01', 5, 1000, $batchA);
        $b = $this->buatLapisan($this->ops, '2026-02-01', 5, 1200, $batchB);
        $this->aturSaldo($this->ops, 10);

        $transfer = $this->buatTransfer(7, $this->ops);
        $this->kirim($transfer);

        $this->assertEqualsWithDelta(0, $a->fresh()->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(3, $b->fresh()->qty_sisa, 0.0001);
        $itemId = $transfer->items()->value('id');
        $this->assertSame(2, StokLapisanPemakaian::where('transfer_item_id', $itemId)->count());
        // Barang In Transit tidak berada di lapisan gudang mana pun.
        $this->assertCount(0, $this->lapisanDi($this->ff));

        $this->terima($transfer, 7, 0);

        $tujuan = $this->lapisanDi($this->ff);
        $this->assertCount(2, $tujuan);
        $this->assertSame(['transfer', 'transfer'], $tujuan->pluck('sumber')->all());
        $this->assertEqualsWithDelta(5, $tujuan[0]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(5, $tujuan[0]->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(1000, $tujuan[0]->hpp_satuan, 0.0001);
        $this->assertSame('2026-01-01', $tujuan[0]->tanggal_produksi->toDateString());
        $this->assertSame($batchA->id, $tujuan[0]->batch_id);
        $this->assertEqualsWithDelta(2, $tujuan[1]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(1200, $tujuan[1]->hpp_satuan, 0.0001);
        $this->assertSame('2026-02-01', $tujuan[1]->tanggal_produksi->toDateString());
        $this->assertSame($batchB->id, $tujuan[1]->batch_id);

        $this->assertEqualsWithDelta(3, $b->fresh()->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta($this->stok->saldo($this->pj->id, $this->ops->id), $this->totalSisa($this->ops), 0.0001);
        $this->assertEqualsWithDelta($this->stok->saldo($this->pj->id, $this->ff->id), $this->totalSisa($this->ff), 0.0001);
    }

    public function test_terima_sebagian_rusak_menskalakan_lapisan(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 6, 1000);
        $this->buatLapisan($this->ops, '2026-02-01', 4, 1200);
        $this->aturSaldo($this->ops, 10);

        $transfer = $this->buatTransfer(10, $this->ops);
        $this->kirim($transfer);
        $this->terima($transfer, 5, 5);

        $tujuan = $this->lapisanDi($this->ff);
        $this->assertCount(2, $tujuan);
        $this->assertEqualsWithDelta(3, $tujuan[0]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(1000, $tujuan[0]->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(2, $tujuan[1]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(1200, $tujuan[1]->hpp_satuan, 0.0001);

        $this->assertEqualsWithDelta(5, $this->totalSisa($this->ff), 0.0001);
        $nilai = $tujuan->sum(fn (StokLapisan $l) => $l->qty_sisa * $l->hpp_satuan);
        $this->assertEqualsWithDelta(3 * 1000 + 2 * 1200, $nilai, 0.01);
        $this->assertEqualsWithDelta($this->stok->saldo($this->pj->id, $this->ff->id), $this->totalSisa($this->ff), 0.0001);
        $this->assertEqualsWithDelta(0, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_terima_semua_rusak_tidak_membuat_lapisan(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 6, 1000);
        $this->aturSaldo($this->ops, 6);

        $transfer = $this->buatTransfer(6, $this->ops);
        $this->kirim($transfer);
        $this->terima($transfer, 0, 6);

        $this->assertCount(0, $this->lapisanDi($this->ff));
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->pj->id, $this->ff->id), 0.0001);
        $this->assertEqualsWithDelta(0, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_terima_pecahan_menjumlah_tepat_qty_baik(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 2, 1000);
        $this->buatLapisan($this->ops, '2026-02-01', 3, 1100);
        $this->buatLapisan($this->ops, '2026-03-01', 5, 1200);
        $this->aturSaldo($this->ops, 10);

        $transfer = $this->buatTransfer(10, $this->ops);
        $this->kirim($transfer);
        $this->terima($transfer, 3.3333, 6.6667);

        // Qty baik produk jadi mengikuti ledger 2 desimal (3,33); pembagian antar lapisan tetap 4 desimal.
        $tujuan = $this->lapisanDi($this->ff);
        $this->assertCount(3, $tujuan);
        $this->assertEqualsWithDelta(0.666, $tujuan[0]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(0.999, $tujuan[1]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(1.665, $tujuan[2]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(3.33, $this->totalSisa($this->ff), 0.00001);
        $this->assertEqualsWithDelta(3.33, $this->stok->saldo($this->pj->id, $this->ff->id), 0.00001);
        $this->assertSame(0, StokLapisan::where('qty_sisa', '<', 0)->count());
    }

    public function test_terima_pecahan_4_desimal_dari_banyak_lapisan_menjumlah_tepat(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 1, 1000);
        $this->buatLapisan($this->ops, '2026-02-01', 1, 1100);
        $this->buatLapisan($this->ops, '2026-03-01', 1, 1200);
        $this->aturSaldo($this->ops, 3);

        $transfer = $this->buatTransfer(3, $this->ops);
        $this->kirim($transfer);
        $this->terima($transfer, 1, 2);

        // 1/3 per lapisan => 0,3333 + 0,3333 + 0,3334 = 1.
        $tujuan = $this->lapisanDi($this->ff);
        $this->assertCount(3, $tujuan);
        $this->assertEqualsWithDelta(0.3333, $tujuan[0]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(0.3333, $tujuan[1]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(0.3334, $tujuan[2]->qty_awal, 0.00001);
        $this->assertEqualsWithDelta(1, $this->totalSisa($this->ff), 0.00001);
    }

    /** Σ qty_sisa lapisan gudang harus sama persis dengan saldo stok 2 desimal. */
    private function assertLapisanSamaDenganStok(Gudang $gudang): void
    {
        $saldo = round($this->stok->saldo($this->pj->id, $gudang->id), 2);
        $this->assertEqualsWithDelta($saldo, $this->totalSisa($gudang), 0.000001, "Gudang {$gudang->kode}");
    }

    public function test_qty_pecahan_lapisan_mengikuti_ledger_2_desimal(): void
    {
        // Masuk 3,333 => ledger 3,33; masuk 1,117 => 1,12.
        $this->stok->masuk($this->pj->id, $this->ops->id, 3.333, 'mutasi_manual');
        $this->stok->masuk($this->pj->id, $this->ops->id, 1.117, 'mutasi_manual');
        $this->assertEqualsWithDelta(4.45, $this->stok->saldo($this->pj->id, $this->ops->id), 0.000001);
        $this->assertEqualsWithDelta([1.12, 3.33], DB::table('kartu_stok')->where('produk_id', $this->pj->id)
            ->pluck('qty')->map(fn ($q) => (float) $q)->sort()->values()->all(), 0.000001);
        $this->assertLapisanSamaDenganStok($this->ops);

        // Keluar 0,111 => 0,11.
        $this->stok->keluar($this->pj->id, $this->ops->id, 0.111, 'mutasi_manual');
        $this->assertLapisanSamaDenganStok($this->ops);

        // Kirim 3,257 => 3,26 (habiskan lapisan 1 = 3,22, ambil 0,04 dari lapisan 2).
        $transfer = $this->buatTransfer(3.257, $this->ops);
        $this->kirim($transfer);
        $this->assertEqualsWithDelta(3.26, (float) StokLapisanPemakaian::where('transfer_item_id', $transfer->items()->value('id'))->sum('qty'), 0.000001);
        $this->assertLapisanSamaDenganStok($this->ops);

        // Terima sebagian: baik 2,171 => 2,17 (rusak 1,089; total = qty dikirim 3,26).
        $this->terima($transfer, 2.171, 1.089);
        $this->assertLapisanSamaDenganStok($this->ff);
        $this->assertEqualsWithDelta(2.17, $this->totalSisa($this->ff), 0.000001);
        $this->assertCount(2, $this->lapisanDi($this->ff));

        // Kirim 0,504 => 0,50 lalu batal: lapisan asal pulih.
        $batal = $this->buatTransfer(0.504, $this->ops);
        $this->kirim($batal);
        $this->assertLapisanSamaDenganStok($this->ops);
        $this->transfer->cancel(Transfer::findOrFail($batal->id), $this->manager, 'Salah kirim');
        $this->assertLapisanSamaDenganStok($this->ops);
        $this->assertEqualsWithDelta(1.08, $this->totalSisa($this->ops), 0.000001);

        // Qty yang dibulatkan menjadi 0 tidak menyentuh lapisan dan tidak error.
        $pemakaianSebelum = StokLapisanPemakaian::count();
        $lapisanSebelum = StokLapisan::count();
        $this->stok->keluar($this->pj->id, $this->ops->id, 0.004, 'mutasi_manual');
        $this->stok->masuk($this->pj->id, $this->ops->id, 0.004, 'mutasi_manual');
        $this->assertSame($pemakaianSebelum, StokLapisanPemakaian::count());
        $this->assertSame($lapisanSebelum, StokLapisan::count());
        $this->assertLapisanSamaDenganStok($this->ops);

        // Habiskan stok: tidak tersisa lapisan "debu".
        $this->stok->keluar($this->pj->id, $this->ops->id, 1.0849, 'mutasi_manual');
        $this->stok->keluar($this->pj->id, $this->ff->id, 2.17, 'mutasi_manual');
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->pj->id, $this->ops->id), 0.000001);
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->pj->id, $this->ff->id), 0.000001);
        $this->assertSame(0, StokLapisan::where('produk_id', $this->pj->id)->where('qty_sisa', '>', 0)->count());
        $this->assertSame(0, StokLapisanPemakaian::whereNull('lapisan_id')->count());
    }

    public function test_qty_pecahan_bahan_baku_tidak_dibulatkan(): void
    {
        $bahan = Produk::create(['sku' => 'RAW-TRF-PCH', 'nama' => 'Bahan Pecahan', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);

        $kartu = $this->stok->masuk($bahan->id, $this->ops->id, 0.333, 'mutasi_manual');

        $this->assertEqualsWithDelta(0.333, (float) $kartu->getAttributes()['qty'], 0.000001);
        // Nilai mentah kolom: saldo() membaca lewat cast model decimal:2.
        $this->assertEqualsWithDelta(0.333, (float) DB::table('stok')->where('produk_id', $bahan->id)->value('qty_saat_ini'), 0.000001);
    }

    public function test_batal_saat_in_transit_memulihkan_lapisan_asal(): void
    {
        $a = $this->buatLapisan($this->ops, '2026-01-01', 5, 1000);
        $b = $this->buatLapisan($this->ops, '2026-02-01', 5, 1200);
        $this->aturSaldo($this->ops, 10);

        $transfer = $this->buatTransfer(7, $this->ops);
        $this->kirim($transfer);
        $itemId = $transfer->items()->value('id');

        $this->transfer->cancel(Transfer::findOrFail($transfer->id), $this->manager, 'Salah kirim');

        $this->assertEqualsWithDelta(5, $a->fresh()->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(5, $b->fresh()->qty_sisa, 0.0001);
        $this->assertCount(2, $this->lapisanDi($this->ops));
        $this->assertEqualsWithDelta($this->stok->saldo($this->pj->id, $this->ops->id), $this->totalSisa($this->ops), 0.0001);

        // Pemakaian tetap tersimpan, ditandai dipulihkan (tidak muncul di riwayat keluar).
        $this->assertSame(2, StokLapisanPemakaian::where('transfer_item_id', $itemId)->count());
        $this->assertSame(0, StokLapisanPemakaian::where('transfer_item_id', $itemId)->whereNull('dipulihkan_pada')->count());

        // Pemakaian yang sudah dipulihkan tidak boleh dipakai ulang oleh penerimaan berikutnya.
        $this->stok->masuk($this->pj->id, $this->ff->id, 7, 'transfer',
            lapisan: LapisanKonteks::transferTerima($itemId, 7));
        $this->assertSame(['saldo_awal'], $this->lapisanDi($this->ff)->pluck('sumber')->all());
        $this->assertEqualsWithDelta(5, $a->fresh()->qty_sisa, 0.0001);
    }

    public function test_transfer_in_transit_sebelum_rilis_membuat_lapisan_saldo_awal_saat_terima(): void
    {
        $hppBom = $this->stok->resolveHppMap([$this->pj->id])[$this->pj->id];
        $this->assertEqualsWithDelta(900, $hppBom, 0.0001);

        // Kirim sebelum rilis: stok asal sudah dipotong langsung, tanpa pemakaian lapisan.
        $transfer = $this->buatTransfer(7, $this->ops);
        $this->aturSaldo($this->ops, 3);
        $this->buatLapisan($this->ops, '2026-01-01', 3, 1000);
        Transfer::whereKey($transfer->id)->update(['status' => 'dikirim', 'waktu_dikirim' => now()]);

        $this->terima($transfer, 7, 0);

        $tujuan = $this->lapisanDi($this->ff);
        $this->assertCount(1, $tujuan);
        $this->assertSame('saldo_awal', $tujuan[0]->sumber);
        $this->assertEqualsWithDelta(7, $tujuan[0]->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta($hppBom, $tujuan[0]->hpp_satuan, 0.0001);
        $this->assertNull($tujuan[0]->batch_id);
        $this->assertEqualsWithDelta(3, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_transfer_in_transit_sebelum_rilis_dibatalkan_membuat_saldo_awal_di_asal(): void
    {
        $transfer = $this->buatTransfer(7, $this->ops);
        $this->aturSaldo($this->ops, 3);
        $lama = $this->buatLapisan($this->ops, '2026-01-01', 3, 1000);
        Transfer::whereKey($transfer->id)->update(['status' => 'dikirim', 'waktu_dikirim' => now()]);

        $this->transfer->cancel(Transfer::findOrFail($transfer->id), $this->manager, 'Batal');

        $this->assertEqualsWithDelta(10, $this->stok->saldo($this->pj->id, $this->ops->id), 0.0001);
        $this->assertEqualsWithDelta(3, $lama->fresh()->qty_sisa, 0.0001);
        $baru = StokLapisan::where('gudang_id', $this->ops->id)->where('produk_id', $this->pj->id)
            ->whereKeyNot($lama->id)->sole();
        $this->assertSame('saldo_awal', $baru->sumber);
        $this->assertEqualsWithDelta(7, $baru->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(900, $baru->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(10, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_transfer_tanpa_gudang_asal_terima_membuat_saldo_awal(): void
    {
        $transfer = $this->buatTransfer(4);
        $this->kirim($transfer);

        $this->assertSame(0, StokLapisanPemakaian::count());

        $this->terima($transfer, 4, 0);

        $tujuan = $this->lapisanDi($this->ff)->sole();
        $this->assertSame('saldo_awal', $tujuan->sumber);
        $this->assertEqualsWithDelta(4, $tujuan->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(900, $tujuan->hpp_satuan, 0.0001);
    }

    /** @return array{0: Transfer, 1: array<string, mixed>} */
    private function salinanBasiDanPayload(Transfer $transfer, float $baik): array
    {
        // Salinan model yang dimuat sebelum aksi lain (meniru double-submit / balapan request).
        $basi = Transfer::with('items.produk')->findOrFail($transfer->id);

        return [$basi, ['items' => [['id' => $basi->items->first()->id, 'qty_baik' => $baik, 'qty_rusak' => 0]]]];
    }

    public function test_terima_dua_kali_ditolak_dan_tidak_menggandakan_lapisan(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 5, 1000);
        $this->aturSaldo($this->ops, 5);
        $transfer = $this->buatTransfer(5, $this->ops);
        $this->kirim($transfer);

        [$basi, $payload] = $this->salinanBasiDanPayload($transfer, 5);
        [$basiKedua] = $this->salinanBasiDanPayload($transfer, 5);

        $this->transfer->receive($basi, $payload, $this->manager);

        try {
            $this->transfer->receive($basiKedua, $payload, $this->manager);
            $this->fail('ValidationException diharapkan pada penerimaan kedua.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertCount(1, $this->lapisanDi($this->ff));
        $this->assertEqualsWithDelta(5, $this->totalSisa($this->ff), 0.0001);
        $this->assertEqualsWithDelta(5, $this->stok->saldo($this->pj->id, $this->ff->id), 0.0001);
    }

    public function test_terima_setelah_batal_ditolak(): void
    {
        $a = $this->buatLapisan($this->ops, '2026-01-01', 5, 1000);
        $this->aturSaldo($this->ops, 5);
        $transfer = $this->buatTransfer(5, $this->ops);
        $this->kirim($transfer);

        [$basi, $payload] = $this->salinanBasiDanPayload($transfer, 5);

        $this->transfer->cancel(Transfer::findOrFail($transfer->id), $this->manager, 'Batal');

        try {
            $this->transfer->receive($basi, $payload, $this->manager);
            $this->fail('ValidationException diharapkan saat menerima transfer yang sudah dibatalkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertCount(0, $this->lapisanDi($this->ff));
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->pj->id, $this->ff->id), 0.0001);
        $this->assertEqualsWithDelta(5, $a->fresh()->qty_sisa, 0.0001);
        $this->assertSame('dibatalkan', Transfer::findOrFail($transfer->id)->status);
    }

    public function test_transfer_bahan_baku_tidak_menyentuh_lapisan(): void
    {
        $bahan = Produk::where('sku', 'RAW-TRF-ALK')->firstOrFail();
        $this->aturSaldo($this->ops, 100, $bahan);

        $kirimTerima = $this->buatTransfer(30, $this->ops, $bahan, 'retur_bahan');
        $this->kirim($kirimTerima);
        $this->terima($kirimTerima, 30, 0);

        $batal = $this->buatTransfer(20, $this->ops, $bahan, 'retur_bahan');
        $this->kirim($batal);
        $this->transfer->cancel(Transfer::findOrFail($batal->id), $this->manager, 'Batal');

        $this->assertEqualsWithDelta(70, $this->stok->saldo($bahan->id, $this->ops->id), 0.0001);
        $this->assertEqualsWithDelta(30, $this->stok->saldo($bahan->id, $this->ff->id), 0.0001);
        $this->assertSame(0, StokLapisan::count());
        $this->assertSame(0, StokLapisanPemakaian::count());
    }
}
