<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StokFilterTanggalTest extends TestCase
{
    use RefreshDatabase;

    private Produk $produk;

    private Gudang $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->produk = Produk::where('sku', 'ALK-01')->firstOrFail()->replicate();
        $this->produk->sku = 'TGL-01';
        $this->produk->save();
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $stok = app(StokService::class);
        $stok->masuk($this->produk->id, $this->gudang->id, 100, 'mutasi_manual', tanggal: Carbon::parse('2026-12-01'));
        $stok->masuk($this->produk->id, $this->gudang->id, 20, 'mutasi_manual', tanggal: Carbon::parse('2026-12-05'), isFree: true);
        $stok->keluar($this->produk->id, $this->gudang->id, 30, 'mutasi_manual', tanggal: Carbon::parse('2026-12-08'));
    }

    private function baris(array $param): ?array
    {
        return collect($this->getJson(route('stok.data', ['gudang_id' => $this->gudang->id] + $param))->assertOk()->json('data'))
            ->firstWhere('sku', 'TGL-01');
    }

    public function test_filter_rentang_menjumlahkan_pergerakan(): void
    {
        $u = $this->produk->satuan;
        $row = $this->baris(['dari' => '2026-12-05', 'sampai' => '2026-12-08']);

        $this->assertSame(["0 {$u}", "20 {$u}", "30 {$u}"], [$row['masuk'], $row['masuk_free'], $row['keluar']]);
        $this->assertSame("90 {$u}", $row['stok_aktual']);
        $this->assertStringContainsString('dari=2026-12-05', $row['action']);

        $this->assertSame("100 {$u}", $this->baris(['dari' => '2026-12-01', 'sampai' => '2026-12-01'])['masuk']);
        $this->assertSame("30 {$u}", $this->baris(['dari' => '2026-12-06'])['keluar']);
    }

    public function test_filter_kosong_terbalik_dan_tidak_valid(): void
    {
        $this->assertSame('-', $this->baris([])['masuk']);
        $this->assertSame('-', $this->baris(['dari' => 'abc'])['masuk']);
        $this->assertNull($this->baris(['dari' => '2026-12-09', 'sampai' => '2026-12-01']));
        $this->assertNull($this->baris(['sampai' => '2026-11-30']));
    }

    public function test_kartu_stok_memakai_rentang_yang_sama(): void
    {
        $param = ['produk' => $this->produk->id, 'dari' => '2026-12-05', 'sampai' => '2026-12-05'];

        $this->assertCount(1, $this->getJson(route('stok.ledger.data', $param))->json('data'));
        $this->get(route('stok.ledger', $param))->assertSee('value="2026-12-05"', false);
        $this->get(route('stok.index'))->assertSee('id="filter-dari"', false)->assertSee('Masuk Free');
    }
}
