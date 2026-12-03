<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Services\Stok\SaldoAwalLapisanService;
use App\Services\StokService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SaldoAwalLapisanTest extends TestCase
{
    use RefreshDatabase;

    private Produk $goh;

    private Gudang $ops;

    private Gudang $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Model::preventLazyLoading(true);

        $this->goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->lain = Gudang::where('id', '!=', $this->ops->id)->firstOrFail();
    }

    private function isiStok(int $produkId, int $gudangId, float $qty): void
    {
        DB::table('stok')->insert([
            'produk_id' => $produkId,
            'gudang_id' => $gudangId,
            'qty_saat_ini' => $qty,
            'updated_at' => now(),
        ]);
    }

    public function test_membuat_lapisan_saldo_awal_dari_stok_yang_ada(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 290);
        $this->isiStok($this->goh->id, $this->lain->id, 290);
        $hpp = round(app(StokService::class)->resolveHppMap([$this->goh->id])[$this->goh->id], 4);

        $kartuSebelum = DB::table('kartu_stok')->count();

        $dibuat = app(SaldoAwalLapisanService::class)->jalankan();

        $this->assertSame(2, $dibuat);
        $lapisan = StokLapisan::where('produk_id', $this->goh->id)->get();
        $this->assertCount(2, $lapisan);
        foreach ($lapisan as $l) {
            $this->assertSame('saldo_awal', $l->sumber);
            $this->assertEquals(290, $l->qty_awal);
            $this->assertEquals(290, $l->qty_sisa);
            $this->assertEqualsWithDelta($hpp, $l->hpp_satuan, 0.00005);
            $this->assertNull($l->batch_id);
            $this->assertSame(now()->toDateString(), $l->tanggal_produksi->toDateString());
        }
        $this->assertEquals(580, $lapisan->sum('qty_sisa'));
        $this->assertSame($kartuSebelum, DB::table('kartu_stok')->count());
        $this->assertEquals(290, DB::table('stok')->where('gudang_id', $this->ops->id)->value('qty_saat_ini'));
    }

    public function test_idempotent(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 50);
        $svc = app(SaldoAwalLapisanService::class);

        $this->assertSame(1, $svc->jalankan());
        $this->assertSame(0, $svc->jalankan());
        $this->assertSame(1, StokLapisan::count());
    }

    public function test_hanya_menambal_selisih(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 10);
        StokLapisan::create([
            'produk_id' => $this->goh->id,
            'gudang_id' => $this->ops->id,
            'sumber' => 'batch',
            'tanggal_produksi' => now()->subDays(3)->toDateString(),
            'qty_awal' => 6,
            'qty_sisa' => 6,
            'hpp_satuan' => 1000,
        ]);

        $this->assertSame(1, app(SaldoAwalLapisanService::class)->jalankan());

        $baru = StokLapisan::where('sumber', 'saldo_awal')->sole();
        $this->assertEquals(4, $baru->qty_awal);
        $this->assertEquals(4, $baru->qty_sisa);
        $this->assertEquals(10, StokLapisan::sum('qty_sisa'));
    }

    public function test_bahan_baku_dan_saldo_nol_diabaikan(): void
    {
        $bahan = Produk::where('tipe', '!=', 'produk_jadi')->firstOrFail();
        $this->isiStok($bahan->id, $this->ops->id, 100);
        $this->isiStok($this->goh->id, $this->ops->id, 0);
        $this->isiStok($this->goh->id, $this->lain->id, -3);

        $this->assertSame(0, app(SaldoAwalLapisanService::class)->jalankan());
        $this->assertSame(0, StokLapisan::count());
    }

    public function test_aman_tanpa_stok(): void
    {
        $this->assertSame(0, app(SaldoAwalLapisanService::class)->jalankan());
    }

    public function test_layer_hpp_nol_dicatat_di_log(): void
    {
        $tanpaHpp = Produk::create([
            'sku' => 'TST-NOL-1',
            'nama' => 'Produk Tanpa HPP',
            'tipe' => 'produk_jadi',
            'satuan' => 'pcs',
            'harga_hpp' => 0,
        ]);
        $this->assertEquals(0, app(StokService::class)->resolveHppMap([$tanpaHpp->id])[$tanpaHpp->id]);
        $this->isiStok($tanpaHpp->id, $this->ops->id, 12);

        Log::spy();

        $this->assertSame(1, app(SaldoAwalLapisanService::class)->jalankan());

        $l = StokLapisan::where('produk_id', $tanpaHpp->id)->sole();
        $this->assertSame('saldo_awal', $l->sumber);
        $this->assertEquals(12, $l->qty_sisa);
        $this->assertEquals(0, $l->hpp_satuan);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn ($pesan) => str_contains($pesan, "produk_id={$tanpaHpp->id}")
                && str_contains($pesan, "gudang_id={$this->ops->id}")
                && str_contains($pesan, 'qty=12')
        );
    }

    public function test_hpp_valid_tidak_memicu_log_warning(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 5);
        Log::spy();

        app(SaldoAwalLapisanService::class)->jalankan();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_lapisan_lebih_besar_dari_stok_tidak_dibuat_dan_tidak_dihapus(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 5);
        $lapisan = StokLapisan::create([
            'produk_id' => $this->goh->id,
            'gudang_id' => $this->ops->id,
            'sumber' => 'batch',
            'tanggal_produksi' => now()->subDay()->toDateString(),
            'qty_awal' => 8,
            'qty_sisa' => 8,
            'hpp_satuan' => 1000,
        ]);

        $this->assertSame(0, app(SaldoAwalLapisanService::class)->jalankan());

        $this->assertSame(1, StokLapisan::count());
        $lapisan->refresh();
        $this->assertEquals(8, $lapisan->qty_sisa);
        $this->assertEquals(8, $lapisan->qty_awal);
    }

    public function test_gudang_campuran_hanya_gudang_kurang_yang_dapat_lapisan(): void
    {
        $this->isiStok($this->goh->id, $this->ops->id, 7);
        $this->isiStok($this->goh->id, $this->lain->id, 9);
        StokLapisan::create([
            'produk_id' => $this->goh->id,
            'gudang_id' => $this->ops->id,
            'sumber' => 'batch',
            'tanggal_produksi' => now()->subDay()->toDateString(),
            'qty_awal' => 7,
            'qty_sisa' => 7,
            'hpp_satuan' => 1000,
        ]);

        $this->assertSame(1, app(SaldoAwalLapisanService::class)->jalankan());

        $this->assertSame(0, StokLapisan::where('gudang_id', $this->ops->id)->where('sumber', 'saldo_awal')->count());
        $baru = StokLapisan::where('gudang_id', $this->lain->id)->sole();
        $this->assertSame('saldo_awal', $baru->sumber);
        $this->assertEquals(9, $baru->qty_sisa);
    }
}
