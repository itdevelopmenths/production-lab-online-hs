<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\StokLapisanPemakaian;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Stok\LapisanBiayaService;
use App\Services\Stok\LapisanKonteks;
use App\Services\StokService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class LapisanFifoTest extends TestCase
{
    use RefreshDatabase;

    private StokService $stok;

    private Produk $goh;

    private Gudang $ops;

    private Gudang $ff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Model::preventLazyLoading(true);

        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->stok = app(StokService::class);
        $this->goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->ff = Gudang::where('kode', 'FF-PUSAT')->firstOrFail();
    }

    private function buatLapisan(Gudang $gudang, string $tanggal, float $qty, float $hpp): StokLapisan
    {
        return StokLapisan::create([
            'produk_id' => $this->goh->id,
            'gudang_id' => $gudang->id,
            'sumber' => 'saldo_awal',
            'tanggal_produksi' => $tanggal,
            'qty_awal' => $qty,
            'qty_sisa' => $qty,
            'hpp_satuan' => $hpp,
        ]);
    }

    private function aturSaldo(Gudang $gudang, float $qty): void
    {
        DB::table('stok')->insert([
            'produk_id' => $this->goh->id,
            'gudang_id' => $gudang->id,
            'qty_saat_ini' => $qty,
            'updated_at' => now(),
        ]);
    }

    private function totalSisa(Gudang $gudang): float
    {
        return (float) StokLapisan::where('produk_id', $this->goh->id)
            ->where('gudang_id', $gudang->id)
            ->sum('qty_sisa');
    }

    public function test_mutasi_manual_masuk_membuat_lapisan_penyesuaian_dengan_hpp_bom(): void
    {
        $hppBom = $this->stok->resolveHppMap([$this->goh->id])[$this->goh->id];

        $this->stok->masuk($this->goh->id, $this->ops->id, 10, 'mutasi_manual');

        $lapisan = StokLapisan::where('produk_id', $this->goh->id)->where('gudang_id', $this->ops->id)->get();
        $this->assertCount(1, $lapisan);
        $this->assertSame('penyesuaian', $lapisan[0]->sumber);
        $this->assertEqualsWithDelta(10, $lapisan[0]->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(10, $lapisan[0]->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta($hppBom, $lapisan[0]->hpp_satuan, 0.0001);
        $this->assertSame(now()->toDateString(), $lapisan[0]->tanggal_produksi->toDateString());
        $this->assertNull($lapisan[0]->batch_id);
    }

    public function test_keluar_menghabiskan_lapisan_tertua_dulu(): void
    {
        $b = $this->buatLapisan($this->ops, '2026-02-01', 5, 1200);
        $a = $this->buatLapisan($this->ops, '2026-01-01', 5, 1000);
        $this->aturSaldo($this->ops, 10);

        $kartu = $this->stok->keluar($this->goh->id, $this->ops->id, 7, 'mutasi_manual');

        $this->assertEqualsWithDelta(0, $a->fresh()->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(3, $b->fresh()->qty_sisa, 0.0001);

        $pemakaian = StokLapisanPemakaian::where('kartu_stok_id', $kartu->id)->orderBy('id')->get();
        $this->assertCount(2, $pemakaian);
        $this->assertSame($a->id, $pemakaian[0]->lapisan_id);
        $this->assertEqualsWithDelta(5, $pemakaian[0]->qty, 0.0001);
        $this->assertEqualsWithDelta(1000, $pemakaian[0]->hpp_satuan, 0.0001);
        $this->assertSame($b->id, $pemakaian[1]->lapisan_id);
        $this->assertEqualsWithDelta(2, $pemakaian[1]->qty, 0.0001);
        $this->assertEqualsWithDelta(1200, $pemakaian[1]->hpp_satuan, 0.0001);
        $this->assertNull($pemakaian[0]->transfer_item_id);
    }

    public function test_penyesuaian_masuk_memakai_rata_tertimbang_gudang(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 4, 1000);
        $this->buatLapisan($this->ops, '2026-02-01', 6, 2000);
        $this->aturSaldo($this->ops, 10);

        $kartu = $this->stok->masuk($this->goh->id, $this->ops->id, 10, 'mutasi_manual');

        $baru = StokLapisan::where('produk_id', $this->goh->id)->where('gudang_id', $this->ops->id)
            ->where('sumber', 'penyesuaian')->sole();
        $this->assertEqualsWithDelta(1600.0, $baru->hpp_satuan, 0.0001);
        $this->assertEqualsWithDelta(10, $baru->qty_sisa, 0.0001);
        $this->assertEqualsWithDelta(20, $this->totalSisa($this->ops), 0.0001);
        $this->assertNotNull($kartu->id);
    }

    public function test_invarian_total_sisa_sama_dengan_saldo_setelah_rangkaian_mutasi(): void
    {
        $gid = $this->ops->id;
        $pid = $this->goh->id;

        $this->stok->masuk($pid, $gid, 20, 'mutasi_manual');
        $this->stok->keluar($pid, $gid, 7, 'mutasi_manual');
        $this->stok->setAbsolut($pid, $gid, 30);
        $this->stok->keluar($pid, $gid, 12.5, 'mutasi_manual');
        $this->stok->setAbsolut($pid, $gid, 4);
        $this->stok->masuk($pid, $gid, 6, 'opname');
        $this->stok->pindah($pid, $gid, $this->ff->id, 3, 3, 'mutasi_manual');

        $this->assertEqualsWithDelta($this->stok->saldo($pid, $gid), $this->totalSisa($this->ops), 0.0001);
        $this->assertEqualsWithDelta(7, $this->totalSisa($this->ops), 0.0001);
        $this->assertEqualsWithDelta($this->stok->saldo($pid, $this->ff->id), $this->totalSisa($this->ff), 0.0001);
        $this->assertSame(0, StokLapisan::where('qty_sisa', '<', 0)->count());
    }

    public function test_gudang_negatif_tidak_melempar_dan_tidak_ada_qty_sisa_negatif(): void
    {
        $this->ops->update(['allow_negative_stock' => true]);
        $lama = $this->buatLapisan($this->ops, '2026-01-01', 3, 1000);
        $this->aturSaldo($this->ops, 3);

        $kartu = $this->stok->keluar($this->goh->id, $this->ops->id, 5, 'mutasi_manual');

        $this->assertEqualsWithDelta(-2, $this->stok->saldo($this->goh->id, $this->ops->id), 0.0001);
        $this->assertEqualsWithDelta(0, $lama->fresh()->qty_sisa, 0.0001);
        $tanpaLapisan = StokLapisanPemakaian::where('kartu_stok_id', $kartu->id)->whereNull('lapisan_id')->sole();
        $this->assertEqualsWithDelta(2, $tanpaLapisan->qty, 0.0001);
        $this->assertNull($tanpaLapisan->hpp_satuan);
        $this->assertSame(0, StokLapisan::where('qty_sisa', '<', 0)->count());

        $this->stok->masuk($this->goh->id, $this->ops->id, 10, 'mutasi_manual');

        $this->assertEqualsWithDelta(8, $this->stok->saldo($this->goh->id, $this->ops->id), 0.0001);
        $baru = StokLapisan::where('gudang_id', $this->ops->id)->where('sumber', 'penyesuaian')->sole();
        $this->assertEqualsWithDelta(8, $baru->qty_awal, 0.0001);
        $this->assertEqualsWithDelta(8, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_masuk_yang_hanya_menutup_defisit_tidak_membuat_lapisan(): void
    {
        $this->ops->update(['allow_negative_stock' => true]);
        $this->stok->keluar($this->goh->id, $this->ops->id, 5, 'mutasi_manual');

        $this->stok->masuk($this->goh->id, $this->ops->id, 5, 'mutasi_manual');

        $this->assertSame(0, StokLapisan::where('gudang_id', $this->ops->id)->count());
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->goh->id, $this->ops->id), 0.0001);
    }

    public function test_produk_bahan_tidak_membuat_lapisan(): void
    {
        $alk = Produk::where('sku', 'ALK-01')->firstOrFail();
        $sebelumLapisan = StokLapisan::count();
        $sebelumPemakaian = StokLapisanPemakaian::count();

        $this->stok->masuk($alk->id, $this->ops->id, 100, 'mutasi_manual');
        $this->stok->keluar($alk->id, $this->ops->id, 40, 'mutasi_manual');

        $this->assertSame($sebelumLapisan, StokLapisan::count());
        $this->assertSame($sebelumPemakaian, StokLapisanPemakaian::count());
    }

    public function test_keluar_dengan_konteks_transfer_kirim_menyimpan_item_transfer(): void
    {
        $a = $this->buatLapisan($this->ops, '2026-01-01', 4, 1000);
        $b = $this->buatLapisan($this->ops, '2026-02-01', 6, 1500);
        $this->aturSaldo($this->ops, 10);

        $transfer = Transfer::create([
            'no_transaksi' => 'TRF-LAPISAN-001',
            'jenis' => 'kirim_produk_jadi',
            'gudang_asal_id' => $this->ops->id,
            'gudang_tujuan_id' => $this->ff->id,
            'status' => 'in_transit',
            'created_by' => auth()->id(),
        ]);
        $item = $transfer->items()->create(['produk_id' => $this->goh->id, 'qty_dikirim' => 6, 'qty_rusak' => 0]);

        $kartu = $this->stok->keluar(
            $this->goh->id, $this->ops->id, 6, 'transfer', $transfer->id,
            lapisan: LapisanKonteks::transferKirim($item->id),
        );

        $pemakaian = StokLapisanPemakaian::where('kartu_stok_id', $kartu->id)->orderBy('id')->get();
        $this->assertCount(2, $pemakaian);
        $this->assertSame([$item->id, $item->id], $pemakaian->pluck('transfer_item_id')->all());
        $this->assertSame([$a->id, $b->id], $pemakaian->pluck('lapisan_id')->all());
        $this->assertEqualsWithDelta(4, $pemakaian[0]->qty, 0.0001);
        $this->assertEqualsWithDelta(2, $pemakaian[1]->qty, 0.0001);
        $this->assertEqualsWithDelta(4, $this->totalSisa($this->ops), 0.0001);
    }

    public function test_konteks_yang_belum_didukung_melempar_dan_membatalkan_mutasi(): void
    {
        $kasus = [
            fn () => $this->stok->masuk($this->goh->id, $this->ops->id, 5, 'transfer',
                lapisan: LapisanKonteks::transferKirim('00000000-0000-0000-0000-000000000001')),
            fn () => $this->stok->keluar($this->goh->id, $this->ops->id, 5, 'transfer',
                lapisan: LapisanKonteks::transferTerima('00000000-0000-0000-0000-000000000002', 5)),
            fn () => $this->stok->keluar($this->goh->id, $this->ops->id, 5, 'transfer',
                lapisan: LapisanKonteks::transferBatal('00000000-0000-0000-0000-000000000003')),
        ];

        $this->ops->update(['allow_negative_stock' => true]);
        foreach ($kasus as $jalankan) {
            try {
                $jalankan();
                $this->fail('LogicException diharapkan.');
            } catch (LogicException $e) {
                $this->assertStringContainsString('tidak didukung', $e->getMessage());
            }
        }

        // Galat di lapisan membatalkan mutasi stok di transaksi yang sama.
        $this->assertEqualsWithDelta(0, $this->stok->saldo($this->goh->id, $this->ops->id), 0.0001);
        $this->assertSame(0, StokLapisan::count());
    }

    public function test_hpp_acuan_dan_total_sisa_lintas_gudang(): void
    {
        $this->buatLapisan($this->ops, '2026-01-01', 4, 1000);
        $this->buatLapisan($this->ff, '2026-01-01', 6, 2000);
        $layanan = app(LapisanBiayaService::class);

        $this->assertEqualsWithDelta(10, $layanan->totalSisa($this->goh->id, null), 0.0001);
        $this->assertEqualsWithDelta(4, $layanan->totalSisa($this->goh->id, [$this->ops->id]), 0.0001);
        $this->assertEqualsWithDelta(1600, $layanan->hppAcuan($this->goh->id, null), 0.0001);
        $this->assertEqualsWithDelta(2000, $layanan->hppAcuan($this->goh->id, [$this->ff->id]), 0.0001);
        $this->assertEqualsWithDelta(1000, $layanan->rataTertimbangGudang($this->goh->id, $this->ops->id), 0.0001);
        $gudangKosong = Gudang::where('kode', 'FF-SBY')->firstOrFail();
        $this->assertNull($layanan->hppAcuan($this->goh->id, [$gudangKosong->id]));
        $this->assertNull($layanan->rataTertimbangGudang($this->goh->id, $gudangKosong->id));
    }
}
