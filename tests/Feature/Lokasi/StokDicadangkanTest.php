<?php

namespace Tests\Feature\Lokasi;

use App\Models\User;
use App\Services\Lokasi\LokasiRingkasanService;
use App\Services\Picking\PickingListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokDicadangkanTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    public function test_tab_fifo_dan_export_memuat_dicadangkan_dan_tersedia(): void
    {
        $this->isi($this->binA, 100);
        $this->transfer([[$this->botol->id, 70]]);

        $baris = $this->getJson(route('stok.lokasi.data', ['tab' => 'fifo']))->assertOk()->json('data.0');
        $csv = $this->get(route('stok.lokasi.export', ['tab' => 'fifo']))->streamedContent();

        $this->assertEquals([100, 70, 30], [$baris['qty'], $baris['dicadangkan'], $baris['tersedia']]);
        $this->assertStringContainsString('Dicadangkan', $csv);
        $this->assertStringContainsString('Tersedia', $csv);
        $this->assertStringContainsString(';100;70;30;', $csv);
    }

    public function test_lot_tanpa_cadangan_tersedia_penuh(): void
    {
        $this->isi($this->binA, 100);

        $baris = $this->getJson(route('stok.lokasi.data', ['tab' => 'fifo']))->json('data.0');

        $this->assertEquals([0, 100], [$baris['dicadangkan'], $baris['tersedia']]);
    }

    public function test_lokasi_info_memuat_tersedia(): void
    {
        $this->isi($this->binA, 100);
        $this->transfer([[$this->botol->id, 70]]);

        $lot = $this->getJson(route('stok.lokasi-info', ['produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id]))->json('lot.0');

        $this->assertEquals([100, 30], [$lot['qty'], $lot['tersedia']]);
    }

    public function test_ringkasan_menghitung_picking_siap_ambil(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 70]]);
        $ringkasan = app(LokasiRingkasanService::class);

        $this->assertSame(0, $ringkasan->untuk(null)['picking_siap_ambil']);
        app(PickingListService::class)->siapAmbil($t->pickingList);
        $this->assertSame(1, $ringkasan->untuk(null)['picking_siap_ambil']);

        $this->get(route('stok.lokasi.index'))->assertOk()
            ->assertSee('Picking List Siap Ambil')
            ->assertSee(route('picking-list.index', ['status' => 'siap_ambil']));
    }

    public function test_form_request_bahan_memilih_pusat_dan_menampilkan_tersedia(): void
    {
        $this->isi($this->binA, 100);
        $this->transfer([[$this->botol->id, 70]]);

        $response = $this->get(route('requests.create'))->assertOk();

        $this->assertSame($this->pusat->id, $response->viewData('defaultGudangTujuanId'));
        $this->assertEquals(30, $response->viewData('stokTersedia')[$this->botol->id]);
    }

    public function test_form_request_produk_jadi_tidak_berubah(): void
    {
        $this->actingAs(User::where('email', 'fulfillment@heavenscent.id')->firstOrFail());

        $response = $this->get(route('requests.create'))->assertOk();

        $this->assertNull($response->viewData('defaultGudangTujuanId'));
        $this->assertSame([], $response->viewData('stokTersedia'));
    }
}
