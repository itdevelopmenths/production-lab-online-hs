<?php

namespace Tests\Feature;

use App\Models\AnalisaFulfillmentInput;
use App\Models\AnalisaLokal;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\RekomendasiOrderLokal;
use App\Models\User;
use App\Services\AnalisaService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sisa hari stok di Analisa, dan izin untuk menampilkan LT Rata-rata & Safety Stock. */
class AnalisaSisaHariTest extends TestCase
{
    use RefreshDatabase;

    private const IZIN = 'analisa.lt_safety.view';

    /** Penanda kolom LT / Safety di tabel Produksi, Analisa Lokal, dan Analisa Impor. */
    private const KOLOM_TERSEMBUNYI = [
        "'LT Rata-rata (hari)'",
        "'Safety (hari)'",
        '>Avg LT (Hari)</th>',
        '>Safety Stock (Hari)</th>',
        '>Avg LT</th>',
        '>Safety Stock <span',
        'formatLt(r.total_avg_lead_time)',
        'formatLt(r.safety_stock)',
        'formatLt(r.lead_time_average)',
        'formatLt(s.average_lt_days)',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** ADU 10, LT 8 + buffer 2 -> Batas Min 100. */
    private function fulfillment(float $terjual, float $stok, float $akanDatang): array
    {
        $input = new AnalisaFulfillmentInput([
            'produk_id' => 1,
            'gudang_id' => 3,
            'terjual_rata_rata_4bulan' => $terjual,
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

    public function test_sisa_hari_fulfillment_memakai_stok_fisik_tanpa_akan_datang(): void
    {
        $hasil = $this->fulfillment(300, 50, 500);

        $this->assertEqualsWithDelta(5.0, $hasil['sisa_hari_habis'], 0.001);
        $this->assertEqualsWithDelta(-5.0, $hasil['sisa_hari_batas_min'], 0.001);
    }

    public function test_sisa_hari_kosong_bila_adu_nol(): void
    {
        $hasil = $this->fulfillment(0, 50, 0);

        $this->assertNull($hasil['sisa_hari_habis']);
        $this->assertNull($hasil['sisa_hari_batas_min']);
    }

    public function test_data_lokal_memuat_sisa_hari(): void
    {
        $alk = Produk::where('sku', 'ALK-01')->firstOrFail();
        app(StokService::class)->setAbsolut($alk->id, Gudang::where('kode', 'GD-PUSAT')->value('id'), 8000, 'Fixture');
        app(AnalisaService::class)->generateLokal();

        $response = $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
            ->getJson(route('analisa.lokal.data'))
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('produk_id', $alk->id);
        $adu = (float) AnalisaLokal::where('produk_id', $alk->id)->value('adu');
        $batasMin = (float) RekomendasiOrderLokal::where('produk_id', $alk->id)->value('batas_minimum');

        $this->assertGreaterThan(0, $adu);
        $this->assertEqualsWithDelta(8000 / $adu, $row['sisa_hari_habis'], 0.01);
        $this->assertEqualsWithDelta((8000 - $batasMin) / $adu, $row['sisa_hari_batas_min'], 0.01);
    }

    public function test_tanpa_izin_kolom_lt_dan_safety_disembunyikan(): void
    {
        $response = $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
            ->get(route('analisa.index'))
            ->assertOk();

        foreach (self::KOLOM_TERSEMBUNYI as $penanda) {
            $response->assertDontSee($penanda, false);
        }
    }

    public function test_dengan_izin_kolom_lt_dan_safety_tampil(): void
    {
        $user = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $user->givePermissionTo(self::IZIN);

        $response = $this->actingAs($user)->get(route('analisa.index'))->assertOk();

        foreach (self::KOLOM_TERSEMBUNYI as $penanda) {
            $response->assertSee($penanda, false);
        }
    }

    public function test_kolom_sisa_hari_tampil_tanpa_izin_khusus(): void
    {
        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
            ->get(route('analisa.index'))
            ->assertOk()
            ->assertSee('formatSisaHari(r.sisa_hari_habis)', false)
            ->assertSee('formatSisaHari(r.sisa_hari_batas_min)', false)
            ->assertSee("['sisa_hari_habis',", false)
            ->assertSee("['sisa_hari_batas_min',", false);
    }
}
