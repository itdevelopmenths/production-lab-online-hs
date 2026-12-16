<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuLokasiRakTest extends TestCase
{
    use RefreshDatabase;

    private const NAV = "//nav[@id='app-sidebar-nav']";

    private const GRUP_AKTIF = self::NAV."//button[contains(@class,'sidebar-active-tab')]";

    private const ITEM_AKTIF = self::NAV."//a[@data-nav-active='true']";

    private const ITEM = self::NAV.'//a[@data-nav-item]';

    private const GRUP = self::NAV.'//button';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->actingAs($this->user);
    }

    private function halaman(string $url): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8">'.$this->get($url)->assertOk()->getContent());
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function teks(DOMXPath $halaman, string $query): array
    {
        return array_map(
            fn ($node) => trim(preg_replace('/\s+/', ' ', $node->textContent)),
            iterator_to_array($halaman->query($query), false),
        );
    }

    private function layarRak(): array
    {
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        return [
            [route('stok.lokasi.index'), 'Stok per Rak', ['Lokasi Rak', 'Stok per Rak']],
            [route('lokasi-rak.index'), 'Master Lokasi', ['Lokasi Rak', 'Master Lokasi']],
            [route('gudang.lokasi.show', $pusat), 'Master Lokasi', ['Lokasi Rak', 'Master Lokasi', $pusat->nama]],
        ];
    }

    public function test_layar_rak_menyorot_satu_grup_dan_satu_item(): void
    {
        foreach ($this->layarRak() as [$url, $item, $remah]) {
            $halaman = $this->halaman($url);

            $this->assertSame(['Lokasi Rak'], $this->teks($halaman, self::GRUP_AKTIF), $url);
            $this->assertSame([$item], $this->teks($halaman, self::ITEM_AKTIF), $url);
            $this->assertSame($remah, $this->teks($halaman, "//nav[@aria-label='Breadcrumb']//li/div/*[not(@aria-hidden)]"), $url);

            $semua = array_count_values($this->teks($halaman, self::ITEM));
            $this->assertSame(1, $semua['Stok per Rak'] ?? 0, $url);
            $this->assertSame(1, $semua['Master Lokasi'] ?? 0, $url);
            $this->assertArrayNotHasKey('Lokasi Rak', $semua, $url);
        }
    }

    public function test_layar_lain_tetap_menyorot_grup_lama(): void
    {
        $this->assertSame(['Master Data'], $this->teks($this->halaman(route('gudang.index')), self::GRUP_AKTIF));
        $this->assertSame(['Stok & Mutasi'], $this->teks($this->halaman(route('stok.index')), self::GRUP_AKTIF));
    }

    public function test_isi_grup_mengikuti_izin(): void
    {
        $this->user->syncRoles([]);

        $this->user->syncPermissions(['lokasi.view']);
        $this->actingAs($this->user->fresh());
        $item = $this->teks($this->halaman(route('stok.lokasi.index')), self::ITEM);
        $this->assertContains('Stok per Rak', $item);
        $this->assertNotContains('Master Lokasi', $item);

        $this->user->syncPermissions(['lokasi.master.view']);
        $this->actingAs($this->user->fresh());
        $halaman = $this->halaman(route('lokasi-rak.index'));
        $item = $this->teks($halaman, self::ITEM);
        $this->assertContains('Master Lokasi', $item);
        $this->assertNotContains('Stok per Rak', $item);
        $this->assertNotContains('Master Data', $this->teks($halaman, self::GRUP));

        $this->user->syncPermissions([]);
        $this->actingAs($this->user->fresh());
        $this->assertNotContains('Lokasi Rak', $this->teks($this->halaman(route('dashboard')), self::GRUP));
    }

    public function test_pencarian_menu_menemukan_grup_rak(): void
    {
        $halaman = $this->halaman(route('dashboard'));
        $kata = fn (string $query) => $halaman->query($query)->item(0)->getAttribute('x-show');
        $grup = $kata(self::GRUP."[normalize-space(.)='Lokasi Rak']/parent::div");

        foreach (['lokasi rak', 'bin', 'fifo', 'penempatan', 'saldo awal', 'stok per rak', 'master lokasi'] as $cari) {
            $this->assertStringContainsString($cari, $grup);
        }

        $this->assertStringContainsString('saldo awal', $kata(self::ITEM."[normalize-space(.)='Master Lokasi']/parent::div"));
        $this->assertStringContainsString('fifo', $kata(self::ITEM."[normalize-space(.)='Stok per Rak']/parent::div"));
        $this->assertStringNotContainsString('lokasi rak', $kata(self::GRUP."[normalize-space(.)='Master Data']/parent::div"));
    }

    public function test_teks_tanpa_gudang_aktif_menunjuk_master_lokasi(): void
    {
        $this->get(route('stok.lokasi.index'))->assertOk()->assertSee('diaktifkan di Master Lokasi.');
    }
}
