<?php

namespace Tests\Feature;

use App\Models\AnalisaSetting;
use App\Models\Produk;
use App\Models\User;
use App\Services\AnalisaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsDemandRequests;
use Tests\TestCase;

/**
 * Periode OUT impor bersifat global (satu untuk semua SKU): N hari terakhir sampai hari ini,
 * default 122, diatur lewat permission analisa.periode_impor.
 */
class AnalisaImporPeriodeTest extends TestCase
{
    use RefreshDatabase;
    use SeedsDemandRequests;

    private User $purchasing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(Carbon::parse('2026-11-30 10:00'));
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
    }

    private function botol(string $sku = 'BTL-PRD'): Produk
    {
        return Produk::create([
            'sku' => $sku, 'nama' => 'Botol '.$sku, 'tipe' => 'kemas', 'satuan' => 'pcs',
            'satuan_order_moq' => 100, 'profil_analisa' => 'impor',
        ]);
    }

    public function test_default_122_hari_bergulir_sampai_hari_ini(): void
    {
        $w = app(AnalisaService::class)->imporWindow();

        $this->assertSame(122, $w['days']);
        $this->assertSame('2026-08-01', $w['start']->toDateString());
        $this->assertSame('2026-11-30', $w['end']->toDateString());
        $this->assertFalse($w['custom']);
    }

    public function test_setting_jumlah_hari_dipakai(): void
    {
        AnalisaSetting::setValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI, '90');

        $w = app(AnalisaService::class)->imporWindow();

        $this->assertSame(90, $w['days']);
        $this->assertSame('2026-09-02', $w['start']->toDateString());
        $this->assertSame('2026-11-30', $w['end']->toDateString());
        $this->assertTrue($w['custom']);
    }

    #[DataProvider('nilaiRusak')]
    public function test_setting_rusak_fallback_122(string $nilai): void
    {
        AnalisaSetting::setValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI, $nilai);

        $w = app(AnalisaService::class)->imporWindow();

        $this->assertSame(122, $w['days']);
        $this->assertFalse($w['custom']);
    }

    public static function nilaiRusak(): array
    {
        return [['abc'], ['0'], ['29'], ['366'], ['9999'], ['90.5'], ['-90']];
    }

    public function test_setting_tanggal_lama_diabaikan(): void
    {
        AnalisaSetting::setValue('impor_periode_mulai', '2026-07-01');
        AnalisaSetting::setValue('impor_periode_akhir', '2026-09-28');

        $w = app(AnalisaService::class)->imporWindow();

        $this->assertSame(122, $w['days']);
        $this->assertFalse($w['custom']);
    }
}
