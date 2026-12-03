<?php

namespace Tests\Feature;

use App\Models\AnalisaFulfillmentInput;
use App\Models\AnalisaImpor;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\User;
use App\Services\AnalisaService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Aturan "1,2 x Batas Min > Stok Fisik" untuk Fulfillment dan halaman Stok; Impor tetap memakai aturan lama. */
class AnalisaStatusOrderProfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** ADU 10, LT 8 + buffer 2 -> Batas Min 100 (pemicu 120); review 15 -> Target 250. */
    private function fulfillment(float $stok, float $akanDatang): array
    {
        $input = new AnalisaFulfillmentInput([
            'produk_id' => 1,
            'gudang_id' => 3,
            'terjual_rata_rata_4bulan' => 300,
            'lead_time_distribusi' => 8,
            'buffer_distribusi' => 2,
            'review_period' => 15,
        ]);
        $input->setRelation('gudang', null);

        return app(AnalisaService::class)->fulfillment(
            collect([$input]),
            10,
            ['stok' => ['1_3' => $stok], 'akan_datang' => ['1_3' => $akanDatang]],
            []
        );
    }

    public function test_fulfillment_memicu_order_dari_stok_fisik(): void
    {
        $order = $this->fulfillment(119, 0);
        $this->assertSame('order', $order['status']);
        $this->assertEquals(140, $order['qty_order']); // 250 - 119 = 131 -> MOQ 10

        $aman = $this->fulfillment(120, 0);
        $this->assertSame('tidak', $aman['status']);
        $this->assertEquals(0, $aman['qty_order']);

        $tertutup = $this->fulfillment(50, 500);
        $this->assertSame('order', $tertutup['status']);
        $this->assertEquals(0, $tertutup['qty_order']);
    }

    private function impor(float $stok, float $inbound): AnalisaImpor
    {
        $botol = Produk::where('sku', 'BTL-P50')->firstOrFail();
        app(AnalisaService::class)->generateImpor($botol->id, null, [$botol->id => ['stok_saat_ini' => $stok, 'inbound_before_eta' => $inbound]]);

        return AnalisaImpor::where('produk_id', $botol->id)->firstOrFail();
    }

    public function test_impor_tetap_memakai_proyeksi_terhadap_target(): void
    {
        $awal = $this->impor(0, 0);
        $min = (float) $awal->minimum_stock;
        $target = (float) $awal->target_stock;
        $this->assertGreaterThan(0, $min);

        // Stok di atas 1,2 x Min Stock tetapi Proyeksi masih di bawah Target -> tetap PO.
        $po = $this->impor(ceil(1.2 * $min) + 1, 0);
        $this->assertSame('po', $po->status);
        $this->assertGreaterThan(0, (float) $po->po);

        // Inbound menutup Target -> tidak PO walau stok fisik 0.
        $tertutup = $this->impor(0, $min + $target + 1);
        $this->assertSame('tidak', $tertutup->status);
        $this->assertEquals(0, (float) $tertutup->po);
    }

    public function test_label_halaman_stok_bahan_impor_tetap_menghitung_stok_berjalan(): void
    {
        $botol = Produk::where('sku', 'BTL-P50')->firstOrFail();
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $min = (float) $this->impor(0, 0)->minimum_stock;
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();

        $label = function (float $stok) use ($botol, $pusat, $manager): string {
            app(StokService::class)->setAbsolut($botol->id, $pusat->id, $stok, 'Fixture');
            $row = collect($this->actingAs($manager)
                ->getJson(route('stok.data', ['gudang_id' => $pusat->id, 'length' => 500]))
                ->assertOk()->json('data'))->firstWhere('sku', 'BTL-P50');

            return strip_tags($row['status_stok']);
        };

        // Sedikit di atas Batas Min (masih di bawah 1,2 x) -> Aman pada aturan impor.
        $this->assertStringContainsString('Aman', $label($min + 1));
        $this->assertStringContainsString('Perlu Order', $label($min - 1));
    }

    public function test_label_halaman_stok_memakai_aturan_yang_sama(): void
    {
        $alk = Produk::where('sku', 'ALK-01')->firstOrFail();
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        app(AnalisaService::class)->generateLokal($alk->id);
        $min = app(AnalisaService::class)->getBatasMinimumForStok($alk->id, $pusat->id);
        $this->assertGreaterThan(0, $min);

        $label = function (float $stok) use ($alk, $pusat): string {
            app(StokService::class)->setAbsolut($alk->id, $pusat->id, $stok, 'Fixture');
            $row = collect($this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
                ->getJson(route('stok.data', ['gudang_id' => $pusat->id, 'length' => 500]))
                ->assertOk()->json('data'))->firstWhere('sku', 'ALK-01');

            return strip_tags($row['status_stok']);
        };

        $this->assertStringContainsString('Perlu Order', $label(floor(1.2 * $min) - 1));
        $this->assertStringContainsString('Aman', $label(ceil(1.2 * $min) + 1));
    }
}
