<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SkemaLapisanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_tabel_dan_kolom_lapisan_ada(): void
    {
        $this->assertTrue(Schema::hasTable('stok_lapisan'));
        $this->assertTrue(Schema::hasTable('stok_lapisan_pemakaian'));
        $this->assertTrue(Schema::hasColumns('stok_lapisan', [
            'produk_id', 'gudang_id', 'batch_id', 'sumber', 'tanggal_produksi',
            'qty_awal', 'qty_sisa', 'hpp_satuan',
        ]));
        $this->assertTrue(Schema::hasColumns('stok_lapisan_pemakaian', [
            'lapisan_id', 'kartu_stok_id', 'qty', 'hpp_satuan', 'transfer_item_id', 'dipulihkan_pada',
        ]));
        $this->assertTrue(Schema::hasColumn('batch_produksi_outputs', 'hpp_snapshot'));
        $this->assertTrue(Schema::hasColumn('alokasi_bahan', 'hpp_satuan'));
        $this->assertTrue(Schema::hasColumns('batch_produksi', [
            'biaya_bahan_resep', 'biaya_bahan_tambahan', 'biaya_lengkap', 'biaya_estimasi',
        ]));
        $this->assertTrue(Schema::hasColumn('requests', 'is_bahan_tambahan'));
    }

    public function test_scope_fifo_mengurutkan_tanggal_produksi_lalu_urutan_buat(): void
    {
        $produk = Produk::firstOrFail();
        $gudang = Gudang::firstOrFail();

        $buat = fn (string $tanggal) => StokLapisan::create([
            'produk_id' => $produk->id,
            'gudang_id' => $gudang->id,
            'sumber' => 'saldo_awal',
            'tanggal_produksi' => $tanggal,
            'qty_awal' => 10,
            'qty_sisa' => 10,
            'hpp_satuan' => 1000,
        ]);

        $pertama = $buat('2026-01-05');
        $awal = $buat('2026-01-01');
        $kedua = $buat('2026-01-05');

        $urut = StokLapisan::query()->fifo()->pluck('id')->all();

        $this->assertSame([$awal->id, $pertama->id, $kedua->id], $urut);
    }
}
