# Menu Lokasi Rak Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Semua layar rak berada di satu grup menu "Lokasi Rak".

**Architecture:** Hanya sidebar di `app-layout.blade.php`, breadcrumb tiga view, satu teks empty state, dan dokumentasi. Route, controller, izin, dan letak file view tidak berubah.

**Tech Stack:** Laravel 13 Blade, Alpine.js, PHPUnit (SQLite in-memory).

**Spec:** `docs/superpowers/specs/2026-12-10-menu-lokasi-rak-design.md`

## Global Constraints

- Nama teks persis: grup `Lokasi Rak`, item `Stok per Rak` dan `Master Lokasi`.
- Jangan ubah URL, nama route, controller, izin, atau letak file view.
- Picking List tetap di Permintaan Barang.
- `resources/views/gudang/lokasi.blade.php` punya perubahan orang lain yang belum di-commit. Ubah baris breadcrumb saja dan commit baris itu saja.
- Commit di branch yang sedang aktif (`feat/stok-barang-free`), tanpa trailer atribusi, tanpa push.

## Review Focus

- Pengguna dengan `lokasi.kelola` saja: melihat grup berisi `Master Lokasi`, dan grup Master Data yang kosong tidak muncul.
- Pengguna tanpa `stok.view` dan `lokasi.kelola`: tidak melihat grup `Lokasi Rak` kosong.
- Halaman Master Gudang biasa dan Stok & Mutasi: sorotan tetap di grup lama.
- Pencarian menu "lokasi rak" atau "saldo awal": menemukan grup baru, bukan Master Data.
- Layar Stok per Rak tanpa gudang aktif: teksnya menunjuk ke menu yang benar.

---

### Task 1: Grup menu Lokasi Rak

**Files:**
- Create: `tests/Feature/Lokasi/MenuLokasiRakTest.php`
- Modify: `resources/views/components/app-layout.blade.php` (blok Stok & Mutasi dan Master Data, sekitar baris 295-400, dan item Gudang)
- Modify: `resources/views/stok/lokasi/index.blade.php:23` dan `:31`
- Modify: `resources/views/lokasi-rak/index.blade.php:28`
- Modify: `resources/views/gudang/lokasi.blade.php:5`
- Modify: `DOKUMENTASI_FLOW_BISNIS.md:770`

**Interfaces:**
- Consumes: route `stok.lokasi.index`, `lokasi-rak.index`, `gudang.lokasi.show`; komponen `x-nav-group` dan `x-nav-item` (`:isChild="true"`).
- Produces: tidak ada.

- [ ] **Step 1: Tulis test yang gagal**

```php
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

        $this->user->syncPermissions(['stok.view']);
        $this->actingAs($this->user->fresh());
        $item = $this->teks($this->halaman(route('stok.lokasi.index')), self::ITEM);
        $this->assertContains('Stok per Rak', $item);
        $this->assertNotContains('Master Lokasi', $item);

        $this->user->syncPermissions(['lokasi.kelola']);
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
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=MenuLokasiRakTest`
Expected: FAIL, antara lain grup aktif `Stok & Mutasi` padahal diharapkan `Lokasi Rak`. `test_layar_lain_tetap_menyorot_grup_lama` boleh sudah lulus.

- [ ] **Step 3: Ubah sidebar di `app-layout.blade.php`**

1. Tambah `x-nav-group title="Lokasi Rak"` tepat setelah `@endcanany` grup Stok & Mutasi, dibungkus `@canany(['stok.view', 'lokasi.kelola'])`.
   - `:active="request()->routeIs('stok.lokasi.*', 'lokasi-rak.*', 'gudang.lokasi.*')"`
   - `keywords="lokasi rak bin stok per rak fifo penempatan master lokasi saldo awal aktivasi"`
   - Ikon rak (garis datar bertingkat dengan dua tiang), berbeda dari ikon kubus Stok & Mutasi dan ikon kotak arsip Master Data, supaya terbedakan saat sidebar diciutkan. Ukuran dan `stroke-width` sama dengan ikon grup lain.
2. Item pertama: `@can('stok.view')`, route `stok.lokasi.index`, aktif `stok.lokasi.*`, teks pencarian `lokasi rak stok per rak bin fifo penempatan`.
3. Item kedua: `@can('lokasi.kelola')`, route `lokasi-rak.index`, aktif `lokasi-rak.*` atau `gudang.lokasi.*`, teks pencarian `lokasi rak master lokasi bin saldo awal aktivasi`.
4. Hapus item Stok per Rak dari grup Stok & Mutasi. `:active` grup itu menjadi `request()->routeIs('stok.*') && ! request()->routeIs('stok.lokasi.*')`.
5. Di grup Master Data: hapus item Lokasi Rak, `'lokasi.kelola'` dari `@canany`, `routeIs('lokasi-rak.*')` dari `:active`, dan kata `lokasi rak bin` dari `keywords`.
6. Setiap `routeIs('gudang.*')` di sidebar (grup Master Data dan item Gudang) mendapat pengecualian `&& ! request()->routeIs('gudang.lokasi.*')`.

- [ ] **Step 4: Ubah breadcrumb dan teks**

- `stok/lokasi/index.blade.php:23`: `:breadcrumbs="['Lokasi Rak' => null, 'Stok per Rak' => null]"`
- `stok/lokasi/index.blade.php:31`: akhir subtitle `diaktifkan di Master Data.` menjadi `diaktifkan di Master Lokasi.`
- `lokasi-rak/index.blade.php:28`: `:breadcrumbs="['Lokasi Rak' => null, 'Master Lokasi' => null]"`
- `gudang/lokasi.blade.php:5`: `:breadcrumbs="['Lokasi Rak' => null, 'Master Lokasi' => route('lokasi-rak.index', ['gudang_id' => $gudang->id]), $gudang->nama => null]"`
- `DOKUMENTASI_FLOW_BISNIS.md:770`: `7. **Layar:** Lokasi Rak → **Stok per Rak** (Stok per Lokasi, Stok FIFO, Belum Ditempatkan, Log Mutasi Lokasi), masing-masing bisa di-export CSV. Master bin, saldo awal, dan aktivasi ada di Lokasi Rak → **Master Lokasi**. Ringkasan bin tampil di layar Stok per Rak dan di Beranda.`

- [ ] **Step 5: Jalankan test**

Run: `php artisan test --filter=MenuLokasiRakTest`
Expected: PASS, 5 test.

Run: `composer test`
Expected: PASS semua.

- [ ] **Step 6: Lihat hasilnya**

Buka aplikasi sebagai `gudang@heavenscent.id`. Periksa grup Lokasi Rak saat sidebar terbuka dan diciutkan, mode terang dan gelap.

- [ ] **Step 7: Commit**

```bash
graphify update .
git add tests/Feature/Lokasi/MenuLokasiRakTest.php resources/views/components/app-layout.blade.php resources/views/stok/lokasi/index.blade.php resources/views/lokasi-rak/index.blade.php DOKUMENTASI_FLOW_BISNIS.md docs/superpowers/plans/2026-12-10-menu-lokasi-rak.md
f=resources/views/gudang/lokasi.blade.php
blob=$(git show HEAD:$f | sed "s/'Master Data' => null, 'Lokasi Rak' =>/'Lokasi Rak' => null, 'Master Lokasi' =>/" | git hash-object -w --stdin)
git update-index --cacheinfo 100644,$blob,$f
git diff --cached --stat   # gudang/lokasi.blade.php harus 1 baris
git commit -m "feat: move rack screens into their own menu"
```

Perintah `hash-object` menaruh hanya perubahan breadcrumb ke commit. Perubahan lain di file itu tetap di working tree.
