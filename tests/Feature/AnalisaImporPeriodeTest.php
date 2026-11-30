<?php

namespace Tests\Feature;

use App\Models\AnalisaImpor;
use App\Models\AnalisaSetting;
use App\Models\Produk;
use App\Models\User;
use App\Services\AnalisaService;
use App\Services\Authorization\PermissionCatalogService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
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

    private function setJumlahHari(mixed $n, ?User $user = null)
    {
        $user ??= User::where('email', 'manager@heavenscent.id')->firstOrFail();

        return $this->actingAs($user)->postJson(route('analisa.impor-periode.update'), ['jumlah_hari' => $n]);
    }

    public function test_manager_ubah_jumlah_hari_berlaku_semua_sku(): void
    {
        $a = $this->botol('BTL-A');
        $b = $this->botol('BTL-B');
        $this->seedPusatDemand($a, 5);
        $this->seedPusatDemand($b, 6);

        $this->setJumlahHari(90)->assertOk()->assertJson(['success' => true]);

        foreach ([$a, $b] as $p) {
            $ai = AnalisaImpor::where('produk_id', $p->id)->firstOrFail();
            $this->assertSame(90, (int) $ai->jumlah_hari_periode);
            $this->assertSame('2026-09-02', $ai->periode_mulai->toDateString());
            $this->assertSame('2026-11-30', $ai->periode_akhir->toDateString());
        }

        $meta = $this->getJson(route('analisa.impor.data'))->assertOk()->json('meta.periode');
        $this->assertSame(90, $meta['jumlah_hari']);
        $this->assertTrue($meta['custom']);
        $this->assertSame(122, $meta['default_hari']);
        $this->assertSame('2026-09-02', $meta['mulai']);
        $this->assertSame('2026-11-30', $meta['akhir']);
    }

    public function test_out_hanya_dihitung_dalam_n_hari(): void
    {
        $p = $this->botol();
        $dalam = $this->seedPusatDemand($p, 10, now()->subDays(10));
        $this->seedPusatDemand($p, 7, now()->subDays(100));

        $this->setJumlahHari(90)->assertOk();

        $ai = AnalisaImpor::where('produk_id', $p->id)->firstOrFail();
        $this->assertEquals(round((float) $dalam->qty), (float) $ai->out);
        $this->assertEqualsWithDelta((float) $dalam->qty / 90, (float) $ai->adu_base, 0.01);
    }

    private function postPeriode(array $payload)
    {
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();

        return $this->actingAs($manager)->postJson(route('analisa.impor-periode.update'), $payload);
    }

    public function test_reset_eksplisit_kembali_122(): void
    {
        $this->botol();
        $this->setJumlahHari(90)->assertOk();
        $this->assertTrue(app(AnalisaService::class)->imporWindow()['custom']);

        $this->postPeriode(['reset' => true])->assertOk();

        $w = app(AnalisaService::class)->imporWindow();
        $this->assertSame(122, $w['days']);
        $this->assertFalse($w['custom']);
    }

    #[DataProvider('jumlahHariInvalid')]
    public function test_jumlah_hari_invalid_ditolak(mixed $n): void
    {
        $this->setJumlahHari($n)->assertStatus(422)->assertJsonValidationErrors('jumlah_hari');

        $this->assertNull(AnalisaSetting::getValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI));
    }

    public static function jumlahHariInvalid(): array
    {
        return [[29], [366], [90.5], ['abc'], [0], [-90]];
    }

    public function test_payload_tanpa_jumlah_hari_ditolak(): void
    {
        $this->setJumlahHari(90)->assertOk();

        $this->postPeriode([])->assertStatus(422)->assertJsonValidationErrors('jumlah_hari');

        $this->assertSame(90, app(AnalisaService::class)->imporWindow()['days']);
    }

    #[DataProvider('jumlahHariKosong')]
    public function test_jumlah_hari_kosong_tanpa_reset_ditolak_dan_tidak_mereset(mixed $kosong): void
    {
        $this->setJumlahHari(90)->assertOk();

        $this->setJumlahHari($kosong)->assertStatus(422)->assertJsonValidationErrors('jumlah_hari');

        $this->assertSame(90, app(AnalisaService::class)->imporWindow()['days']);
    }

    public static function jumlahHariKosong(): array
    {
        return [[''], [null]];
    }

    public function test_meta_memuat_batas_min_max(): void
    {
        $meta = $this->actingAs($this->purchasing)->getJson(route('analisa.impor.data'))->assertOk()->json('meta.periode');

        $this->assertSame(30, $meta['min_hari']);
        $this->assertSame(365, $meta['max_hari']);
    }

    public function test_generate_impor_membaca_setting_periode_sekali_per_run(): void
    {
        foreach (['BTL-1', 'BTL-2', 'BTL-3'] as $sku) {
            $this->seedPusatDemand($this->botol($sku), 5);
        }
        AnalisaSetting::setValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI, '90');

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(AnalisaService::class)->generateImpor();
        $bacaSetting = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'analisa_setting') && str_starts_with(strtolower(ltrim($q['query'])), 'select'))
            ->count();
        DB::disableQueryLog();

        $this->assertSame(1, $bacaSetting);
        $this->assertSame([90], AnalisaImpor::pluck('jumlah_hari_periode')->unique()->values()->all());
    }

    public function test_string_angka_diterima(): void
    {
        $this->setJumlahHari('90')->assertOk();

        $this->assertSame(90, app(AnalisaService::class)->imporWindow()['days']);
    }

    public function test_purchasing_tanpa_permission_ditolak(): void
    {
        $this->setJumlahHari(90, $this->purchasing)->assertForbidden();

        $this->assertNull(AnalisaSetting::getValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI));
    }

    public function test_gudang_ditolak(): void
    {
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();

        $this->setJumlahHari(90, $gudang)->assertForbidden();
    }

    public function test_permission_periode_impor_ada_di_catalog_dan_hanya_manager(): void
    {
        $this->assertNotNull(Permission::where('name', 'analisa.periode_impor')->first());
        $this->assertTrue(User::where('email', 'manager@heavenscent.id')->firstOrFail()->can('analisa.periode_impor'));
        $this->assertFalse($this->purchasing->can('analisa.periode_impor'));

        $this->assertContains('analisa.periode_impor', app(PermissionCatalogService::class)->getAllPermissionKeys());
    }

    public function test_halaman_manager_tampil_form_jumlah_hari(): void
    {
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();

        $this->actingAs($manager)->get(route('analisa.index'))->assertOk()
            ->assertSee('Periode OUT (semua SKU impor)')
            ->assertSee('x-model.number="imporJumlahHariForm"', false)
            ->assertSee(':min="imporPeriode.min_hari"', false)
            ->assertSee(':max="imporPeriode.max_hari"', false);
    }

    public function test_halaman_purchasing_hanya_info_periode_tanpa_form(): void
    {
        $this->actingAs($this->purchasing)->get(route('analisa.index'))->assertOk()
            ->assertSee('Periode OUT (semua SKU impor)')
            ->assertDontSee('x-model.number="imporJumlahHariForm"', false);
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
