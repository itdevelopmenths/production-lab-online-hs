<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RekonsiliasiLapisanTest extends TestCase
{
    use RefreshDatabase;

    private StokService $stok;

    private Produk $goh;

    private Gudang $ops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Model::preventLazyLoading(true);

        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->stok = app(StokService::class);
        $this->goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
    }

    public function test_exit_0_saat_cocok(): void
    {
        $this->stok->masuk($this->goh->id, $this->ops->id, 10, 'mutasi_manual');
        $this->stok->keluar($this->goh->id, $this->ops->id, 3.5, 'mutasi_manual');

        $this->artisan('stok:rekonsiliasi-lapisan')
            ->expectsOutputToContain('Semua saldo cocok')
            ->assertExitCode(0);
    }

    public function test_jumlah_pemakaian_tanpa_lapisan_diberi_label_historis(): void
    {
        $this->artisan('stok:rekonsiliasi-lapisan')
            ->expectsOutputToContain('Riwayat (kumulatif, tidak berkurang): pemakaian tanpa lapisan yang tidak dipulihkan: 0')
            ->doesntExpectOutputToContain('belum terpulihkan')
            ->assertExitCode(0);
    }

    public function test_exit_1_dan_menampilkan_selisih_saat_lapisan_tidak_cocok(): void
    {
        $this->stok->masuk($this->goh->id, $this->ops->id, 10, 'mutasi_manual');
        StokLapisan::where('produk_id', $this->goh->id)->where('gudang_id', $this->ops->id)
            ->update(['qty_sisa' => 4]);

        $this->artisan('stok:rekonsiliasi-lapisan')
            ->expectsOutputToContain($this->goh->sku)
            ->assertExitCode(1);
    }

    public function test_gudang_negatif_dibandingkan_dengan_nol(): void
    {
        DB::table('stok')->insert([
            'produk_id' => $this->goh->id,
            'gudang_id' => $this->ops->id,
            'qty_saat_ini' => -2,
            'updated_at' => now(),
        ]);

        $this->artisan('stok:rekonsiliasi-lapisan')->assertExitCode(0);
    }
}
