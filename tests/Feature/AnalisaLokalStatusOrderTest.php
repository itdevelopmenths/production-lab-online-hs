<?php

namespace Tests\Feature;

use App\Models\AnalisaLokalInput;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\RekomendasiOrderLokal;
use App\Models\User;
use App\Services\AnalisaService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Status Analisa Lokal: ORDER bila 1,2 x Batas Min > Stok Fisik. */
class AnalisaLokalStatusOrderTest extends TestCase
{
    use RefreshDatabase;

    private Produk $alk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->alk = Produk::where('sku', 'ALK-01')->firstOrFail();
        app(StokService::class)->setAbsolut($this->alk->id, Gudang::where('kode', 'GD-PUSAT')->value('id'), 8000, 'Fixture');
    }

    private function hitung(float $stok, float $akanDatang): array
    {
        $input = AnalisaLokalInput::with('produk')->where('produk_id', $this->alk->id)->firstOrFail();
        $input->stok_saat_ini = $stok;
        $input->akan_datang = $akanDatang;

        return app(AnalisaService::class)->lokal($input);
    }

    public function test_order_bila_stok_di_bawah_1_2_kali_batas_minimum(): void
    {
        // Batas Min 31.442,60 -> pemicu 37.731,12; Target 51.094,22; MOQ 5.000.
        $hasil = $this->hitung(37731, 0);

        $this->assertSame('order', $hasil['status']);
        $this->assertEquals(15000, $hasil['qty_order']);
    }

    public function test_tidak_order_bila_stok_di_atas_pemicu_walau_di_bawah_target(): void
    {
        $hasil = $this->hitung(37732, 0);

        $this->assertSame('tidak', $hasil['status']);
        $this->assertEquals(0, $hasil['qty_order']);
    }

    public function test_akan_datang_tidak_menahan_status_tetapi_menghapus_qty_bila_target_tercukupi(): void
    {
        $hasil = $this->hitung(8000, 100000);

        $this->assertSame('order', $hasil['status']);
        $this->assertEquals(0, $hasil['qty_order']);
        $this->assertEquals(0, $hasil['total_nominal_order']);
    }

    public function test_generate_menyimpan_status_dengan_rumus_yang_sama(): void
    {
        app(AnalisaService::class)->generateLokal($this->alk->id, null, [$this->alk->id => ['stok_saat_ini' => 8000, 'akan_datang' => 100000]]);

        $rek = RekomendasiOrderLokal::where('produk_id', $this->alk->id)->firstOrFail();
        $this->assertSame('order', $rek->status);
        $this->assertEquals(0, (float) $rek->rumus_moq);
        $this->assertGreaterThan(0, (float) $rek->selisih);
    }

    public function test_form_po_default_tidak_memuat_item_order_ber_qty_nol(): void
    {
        $service = app(AnalisaService::class);
        $service->generateLokal();
        $service->generateLokal($this->alk->id, null, [$this->alk->id => ['stok_saat_ini' => 8000, 'akan_datang' => 100000]]);

        $items = $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
            ->get(route('analisa.create-po', ['tipe' => 'lokal']))
            ->assertOk()
            ->viewData('prefilledItems');

        $this->assertNotContains($this->alk->id, $items->pluck('produk_id')->all());
    }
}
