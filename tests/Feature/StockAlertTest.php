<?php

namespace Tests\Feature;

use App\Models\AnalisaLokal;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Stok;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(true);
    }

    public function test_stok_aktual_berjalan_and_status_badge_evaluation(): void
    {
        $user = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($user);

        // Pastikan view stok.index merender header baru dan tidak merender label lama
        $indexRes = $this->get(route('stok.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('Stok Aktual');
        $indexRes->assertSee('Stok Berjalan');
        $indexRes->assertSee('Status');
        $indexRes->assertDontSee('Kolom Stok');
        $indexRes->assertDontSee('Kolom Rencana');

        // Ambil produk bahan ALK-01 dan Gudang Bahan Baku Pusat (Batas Min MasterDataSeeder: 31.442,6)
        $alk = Produk::where('sku', 'ALK-01')->firstOrFail();
        $gBahan = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $response = $this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]));
        $response->assertOk();

        $row = collect($response->json('data'))->firstWhere('sku', 'ALK-01');
        $this->assertNotNull($row);
        $this->assertStringContainsString('31.443', $row['batas_minimum']);
        $this->assertStringContainsString('500.000 ml', $row['stok_aktual']);
        $this->assertStringContainsString('0 ml', $row['stok_berjalan']);
        $this->assertStringContainsString('st--done">Aman<', $row['status_stok']);

        // 1. Stok aktual di bawah 1,2 x Batas Min (10.000 < 37.731) -> ORDER
        app(StokService::class)->setAbsolut($alk->id, $gBahan->id, 10000, 'Simulasi stok menipis');

        $rowLow = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'ALK-01');
        $this->assertStringContainsString('10.000 ml', $rowLow['stok_aktual']);
        $this->assertStringContainsString('0 ml', $rowLow['stok_berjalan']);
        $this->assertStringContainsString('st--urgent">Order<', $rowLow['status_stok']);

        // 2. PO berjalan 100.000 ml tampil di Stok Berjalan tetapi tidak mengubah status
        $supplier = Supplier::firstOrFail();
        $po = PurchaseOrder::create([
            'no_po' => 'PO-ALERT-TEST-01',
            'supplier_id' => $supplier->id,
            'gudang_id' => $gBahan->id,
            'tanggal' => now()->toDateString(),
            'status' => 'berjalan',
            'created_by' => $user->id,
        ]);
        $po->items()->create([
            'produk_id' => $alk->id,
            'qty' => 100000,
            'harga_total' => 100000 * 500,
            'hpp_per_satuan' => 500,
        ]);

        $rowCovered = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'ALK-01');
        $this->assertStringContainsString('10.000 ml', $rowCovered['stok_aktual']);
        $this->assertStringContainsString('100.000 ml', $rowCovered['stok_berjalan']);
        $this->assertStringContainsString('st--urgent">Order<', $rowCovered['status_stok']);

        // 3. Tepat di pemicu: 1,2 x 10.000 == 12.000 -> AMAN; sedikit di bawahnya -> ORDER
        AnalisaLokal::where('produk_id', $alk->id)->update(['batas_minimum' => 10000]);
        app(StokService::class)->setAbsolut($alk->id, $gBahan->id, 12000, 'Tepat di pemicu');

        $rowBoundary = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'ALK-01');
        $this->assertStringContainsString('st--done">Aman<', $rowBoundary['status_stok']);

        app(StokService::class)->setAbsolut($alk->id, $gBahan->id, 11999, 'Di bawah pemicu');

        $rowBelow = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'ALK-01');
        $this->assertStringContainsString('st--urgent">Order<', $rowBelow['status_stok']);

        // 5. Item dengan Batas Min Analisa = 0 dan stok 0 + berjalan 0 -> tetap AMAN (bukan ORDER palsu)
        $noMinProduk = Produk::create([
            'sku' => 'NO-MIN-01',
            'nama' => 'Kemasan Tanpa Batas Min',
            'tipe' => 'kemas',
            'satuan' => 'pcs',
            'is_active' => true,
        ]);
        Stok::create([
            'produk_id' => $noMinProduk->id,
            'gudang_id' => $gBahan->id,
            'qty_saat_ini' => 0,
            'updated_at' => now(),
        ]);

        $rowNoMin = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'NO-MIN-01');
        $this->assertNotNull($rowNoMin);
        $this->assertEquals('-', $rowNoMin['batas_minimum']);
        $this->assertStringContainsString('0 pcs', $rowNoMin['stok_aktual']);
        $this->assertStringContainsString('0 pcs', $rowNoMin['stok_berjalan']);
        $this->assertStringContainsString('st--done">Aman<', $rowNoMin['status_stok']);

        // 6. Toleransi presisi floating-point: 1,2 x 0,1 == 0,12 -> tetap AMAN (bukan ORDER palsu)
        app(StokService::class)->setAbsolut($alk->id, $gBahan->id, 0.12, 'Simulasi stok desimal');
        AnalisaLokal::where('produk_id', $alk->id)->update(['batas_minimum' => 0.1]);

        $rowFloatBoundary = collect($this->getJson(route('stok.data', ['gudang_id' => $gBahan->id]))->json('data'))
            ->firstWhere('sku', 'ALK-01');
        $this->assertNotNull($rowFloatBoundary);
        $this->assertStringContainsString('st--done">Aman<', $rowFloatBoundary['status_stok']);
    }
}
