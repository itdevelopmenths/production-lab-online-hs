# Periode Impor Jumlah Hari Bergulir — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Periode OUT Analisa Impor = N hari terakhir sampai hari ini (default 122), N diatur dari tab Impor oleh pemegang permission `analisa.periode_impor`.

**Architecture:** Satu key global di `analisa_setting` (`impor_jumlah_hari`). `AnalisaService::imporWindow()` membangun jendela `today − (N−1) .. today` via `DemandAduService::windowBetween()`. Endpoint lama `analisa.impor-periode.update` dipakai ulang dengan payload `jumlah_hari`. Mekanisme tanggal Mulai/Akhir dihapus total.

**Tech Stack:** Laravel 13 / PHP 8.3, Spatie permission, Blade + Alpine.js, PHPUnit (SQLite in-memory).

**Spec:** `docs/superpowers/specs/2026-11-30-impor-jumlah-hari-periode-design.md`

## Global Constraints

- Default N = `122`; batas N = `30`–`365` (integer).
- Key setting: `impor_jumlah_hari`. Key lama dihapus: `impor_periode_mulai`, `impor_periode_akhir`.
- Permission: `analisa.periode_impor`, label catalog `Atur Jumlah Hari Periode Impor`, grup `analisa`. Tidak di-assign ke role non-manager.
- `custom` = N ≠ 122.
- Analisa Lokal (`DemandAduService::window()`, pembagi 120) tidak berubah.
- Route name & URL `analisa.impor-periode.update` / `POST analisa/impor-periode` tetap.
- Kerja langsung di `main`. Commit message tanpa trailer `Co-Authored-By` / atribusi Claude (preferensi user). Jangan push tanpa diminta (push ke `main` = deploy).
- Feature test memakai `$this->travelTo(Carbon::parse('2026-11-30 10:00'))` supaya tanggal deterministik.

## Review Focus

1. Setting berisi nilai rusak (`'abc'`, `'0'`, `'9999'`) → `imporWindow()` fallback ke 122, tidak error. Test di Task 1.
2. Payload `jumlah_hari` desimal/string (`90.5`, `"90"`) → `90.5` ditolak 422, `"90"` diterima. Test di Task 2.
3. Purchasing (punya `analisa.manage`, tidak punya `analisa.periode_impor`) → 403 dan setting tidak berubah. Test di Task 2.
4. Data lama: DB produksi masih punya key `impor_periode_mulai/akhir` → migration menghapusnya; `imporWindow()` tidak lagi membacanya. Test di Task 2 (migration path diuji lewat assert key tidak dibaca di Task 1).
5. Respons non-JSON (419 sesi habis) saat Terapkan → pesan error yang benar, bukan "Tidak dapat terhubung ke server". Cek manual di Task 3.

---

### Task 1: Jendela impor N hari bergulir

**Files:**
- Modify: `app/Services/AnalisaService.php` (konstanta ~L1953-1955, `imporWindow()` ~L1958-1979, fallback `122` di ~L636-638)
- Modify: `app/Http/Controllers/AnalisaController.php:841` (fallback `122`)
- Test: `tests/Feature/AnalisaImporPeriodeTest.php` (tulis ulang), `tests/Feature/AnalisaImporEngineTest.php:288`

**Interfaces:**
- Produces:
  - `AnalisaService::SETTING_IMPOR_JUMLAH_HARI = 'impor_jumlah_hari'`
  - `AnalisaService::DEFAULT_IMPOR_JUMLAH_HARI = 122`
  - `AnalisaService::MIN_IMPOR_JUMLAH_HARI = 30`, `MAX_IMPOR_JUMLAH_HARI = 365`
  - `AnalisaService::imporJumlahHari(): int` — N dari setting, fallback 122 bila kosong / bukan integer / di luar 30–365.
  - `AnalisaService::imporWindow(): array{start: Carbon, end: Carbon, days: int, custom: bool}` — `days === imporJumlahHari()`, `end` = hari ini, `custom` = N ≠ 122.
- Removed: `SETTING_IMPOR_PERIODE_MULAI`, `SETTING_IMPOR_PERIODE_AKHIR`.

- [ ] **Step 1: Tulis ulang test window di `AnalisaImporPeriodeTest`**

Hapus test berbasis tanggal (`setPeriode(mulai, akhir)` dan semua test yang memakainya — akan diganti di Task 2). `setUp` tambah `$this->travelTo(Carbon::parse('2026-11-30 10:00'));`. Test baru:

```php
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
    $this->assertTrue($w['custom']);
}

/** @dataProvider nilaiRusak */
public function test_setting_rusak_fallback_122(string $nilai): void
{
    AnalisaSetting::setValue(AnalisaService::SETTING_IMPOR_JUMLAH_HARI, $nilai);
    $this->assertSame(122, app(AnalisaService::class)->imporWindow()['days']);
}

public static function nilaiRusak(): array
{
    return [['abc'], ['0'], ['29'], ['366'], ['9999'], ['90.5']];
}

public function test_setting_tanggal_lama_diabaikan(): void
{
    AnalisaSetting::setValue('impor_periode_mulai', '2026-07-01');
    AnalisaSetting::setValue('impor_periode_akhir', '2026-09-28');
    $this->assertSame(122, app(AnalisaService::class)->imporWindow()['days']);
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/AnalisaImporPeriodeTest.php`
Expected: FAIL (`SETTING_IMPOR_JUMLAH_HARI` undefined; default days ≠ 122 / start salah).

- [ ] **Step 3: Implementasi di `AnalisaService`**

Ganti dua konstanta lama dengan empat konstanta di Interfaces. `imporJumlahHari()`: baca setting, terima hanya string digit murni (`ctype_digit`) dalam 30–365, selain itu 122. `imporWindow()`: `$end = now()`, `$start = now()->subDays($n - 1)`, return `$this->demand()->windowBetween($start, $end) + ['custom' => $n !== self::DEFAULT_IMPOR_JUMLAH_HARI]`. Update docblock & komentar "jendela 4 bulan" di ~L1165 dan ~L1357 jadi "periode impor (N hari)". Fallback `122` di ~L636-638 dan `AnalisaController:841` → `AnalisaService::DEFAULT_IMPOR_JUMLAH_HARI`.

- [ ] **Step 4: Perbaiki `AnalisaImporEngineTest.php:288`**

Ganti ekspektasi `DemandAduService::window()['days']` → `app(AnalisaService::class)->imporWindow()['days']`.

- [ ] **Step 5: Jalankan test impor**

Run: `php artisan test --filter=AnalisaImpor` dan `php artisan test tests/Feature/AnalisaMultiSupplierLeadTimeTest.php`
Expected: `AnalisaImporPeriodeTest` hijau. Test yang menghitung ADU impor dari `seedPusatDemand` (qty = ADU × hari jendela lokal 4 bulan) bisa meleset bila hari jendela lokal ≠ 122: perbaiki ekspektasinya pakai `imporWindow()['days']`, jangan ubah `SeedsDemandRequests` (dipakai test lokal). `AnalisaImporFinalReviewTest::test_bandingkan_supplier_impor_memakai_adu_eta_dan_periode_global` masih merah karena payload tanggal — diperbaiki di Task 2.

- [ ] **Step 6: Commit**

```bash
git add app/Services/AnalisaService.php app/Http/Controllers/AnalisaController.php tests/Feature/AnalisaImporPeriodeTest.php tests/Feature/AnalisaImporEngineTest.php
git commit -m "feat(analisa-impor): periode OUT = N hari bergulir (default 122)"
```

---

### Task 2: Endpoint jumlah hari + permission `analisa.periode_impor`

**Files:**
- Modify: `app/Http/Controllers/AnalisaController.php` (`updateImporPeriode` ~L740-767, `imporPeriodeMeta` ~L770-780)
- Modify: `routes/web.php:251-252`
- Modify: `app/Services/Authorization/PermissionCatalogService.php:~213` (grup `analisa`)
- Modify: `database/seeders/PermissionSeeder.php:41` (list `// Analisa Stok`)
- Create: `database/migrations/2026_11_30_000001_add_analisa_periode_impor_permission.php`
- Test: `tests/Feature/AnalisaImporPeriodeTest.php`, `tests/Feature/AnalisaImporFinalReviewTest.php:~107-127`

**Interfaces:**
- Consumes: konstanta & `imporWindow()` dari Task 1.
- Produces:
  - `POST route('analisa.impor-periode.update')` body `{ jumlah_hari: int|null }` (`null` = reset ke 122). Validasi `['nullable', 'integer', 'min:30', 'max:365']`, pesan Indonesia. Sukses: `{ success: true, message, periode }`.
  - `imporPeriodeMeta(): array{mulai: string, akhir: string, jumlah_hari: int, custom: bool, default_hari: int}` (`default_hari` = 122, untuk UI).

- [ ] **Step 1: Tambah test endpoint di `AnalisaImporPeriodeTest`**

Helper `setJumlahHari(User $u, mixed $n)` → `postJson(route('analisa.impor-periode.update'), ['jumlah_hari' => $n])`. Login `manager@heavenscent.id` sebagai default. Test:

- `test_manager_ubah_jumlah_hari_berlaku_semua_sku`: 2 produk + `seedPusatDemand`, set 90 → 200 `success: true`; tiap `AnalisaImpor` `jumlah_hari_periode === 90`, `periode_mulai === '2026-09-02'`, `periode_akhir === '2026-11-30'`; `meta.periode` dari `analisa.impor.data`: `jumlah_hari 90`, `custom true`, `default_hari 122`.
- `test_out_hanya_dihitung_dalam_n_hari`: demand `now()->subDays(10)` (dalam) + `now()->subDays(100)` (luar), set 90 → `out` = qty dalam, `adu_base` ≈ qty/90 (delta 0.01).
- `test_reset_null_kembali_122`: set 90 lalu `null` → `imporWindow()['days'] === 122`, `custom false`.
- `test_jumlah_hari_invalid_ditolak` (dataProvider `[29], [366], [90.5], ['abc']`): 422 `assertJsonValidationErrors('jumlah_hari')`, setting tetap null.
- `test_string_angka_diterima`: `'90'` → 200, days 90.
- `test_purchasing_tanpa_permission_ditolak`: `purchasing@` → 403, setting tetap null.
- `test_gudang_ditolak`: `gudang@` → 403.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/AnalisaImporPeriodeTest.php`
Expected: FAIL (validasi lama `periode_mulai`, purchasing masih 200).

- [ ] **Step 3: Permission**

Tambah `'analisa.periode_impor' => 'Atur Jumlah Hari Periode Impor'` di catalog (setelah `analisa.manage`) dan `'analisa.periode_impor'` di list `// Analisa Stok` seeder. Jangan tambahkan ke role purchasing/gudang/operasional/fulfillment. Migration ikuti pola `2026_11_26_000001_add_purchasing_edit_invoice_eta_permission.php`: `firstOrCreate` permission (guard `web`), assign ke role `manager` bila ada, lalu `DB::table('analisa_setting')->whereIn('key', ['impor_periode_mulai', 'impor_periode_akhir'])->delete()`. `down()`: hapus permission saja.

- [ ] **Step 4: Controller + route**

`routes/web.php:252` middleware → `can:analisa.periode_impor`. `updateImporPeriode`: `authorize('analisa.periode_impor')`, validasi sesuai Interfaces, simpan `(string) $n` atau `null` ke `SETTING_IMPOR_JUMLAH_HARI` + `generateImpor(null, auth()->id())` dalam `DB::transaction` (seperti sekarang). Message: `"Periode OUT impor diatur {$n} hari & analisa dihitung ulang."` / `'Periode OUT impor dikembalikan ke 122 hari.'`. `imporPeriodeMeta` tambah `default_hari`.

- [ ] **Step 5: Perbaiki `AnalisaImporFinalReviewTest`**

`test_bandingkan_supplier_impor_memakai_adu_eta_dan_periode_global`: `travelTo('2026-11-30 10:00')`, demand di `now()->subDays(10)`, POST `['jumlah_hari' => 90]` sebagai `manager@` (purchasing kini 403), ekspektasi tetap `qty / 90`.

- [ ] **Step 6: Jalankan test**

Run: `php artisan test --filter=Analisa` lalu `php artisan test --filter=Permission`
Expected: semua PASS. Bila ada test matriks role yang menghitung jumlah permission catalog vs seeder, harus tetap sinkron (permission ada di keduanya).

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/AnalisaController.php routes/web.php app/Services/Authorization/PermissionCatalogService.php database/seeders/PermissionSeeder.php database/migrations/2026_11_30_000001_add_analisa_periode_impor_permission.php tests/Feature/AnalisaImporPeriodeTest.php tests/Feature/AnalisaImporFinalReviewTest.php
git commit -m "feat(analisa-impor): endpoint jumlah hari periode + permission analisa.periode_impor"
```

---

### Task 3: Panel periode di tab Impor

**Files:**
- Modify: `resources/views/analisa/partials/table-impor.blade.php` (sisipkan panel sebelum `{{-- Sub-navigasi 3 Tabel Impor --}}`)
- Modify: `resources/views/analisa/index.blade.php` (state ~L191-194, fungsi ~L1393-1430, `simulasiImporJumlahHari` ~L1456-1458, `load()` ~L1846-1849)

**Interfaces:**
- Consumes: endpoint + `meta.periode` (`mulai, akhir, jumlah_hari, custom, default_hari`) dari Task 2.
- Produces (Alpine state): `imporPeriode` (meta), `imporJumlahHariForm: number|''`, `savingImporPeriode: bool`, `simpanImporPeriode(reset: bool)`.

- [ ] **Step 1: Markup panel**

Basis: markup panel yang dihapus di commit `3e151bf` (`git show 3e151bf -- resources/views/analisa/partials/table-impor.blade.php`), gaya kelas identik. Perubahan:
- Info (semua user): `Periode OUT (semua SKU impor)` · `Berlaku: {mulai} ~ {akhir} ({jumlah_hari} hari)` · `diatur manual` bila `custom`, selain itu `default {default_hari} hari`.
- Form di `@can('analisa.periode_impor')`: satu `<input type="number" min="30" max="365" step="1" required x-model.number="imporJumlahHariForm">` berlabel `Jumlah hari`, tombol `Terapkan`, tombol `Reset ke 122 hari` (`x-show="imporPeriode.custom"`). Hapus dua input tanggal dan teks `imporPeriodeHari()`.

- [ ] **Step 2: JS di `index.blade.php`**

- Ganti `imporPeriodeForm: { mulai, akhir }` → `imporJumlahHariForm: ''`; `imporPeriode` default tambah `default_hari: 122`.
- Hapus `imporPeriodeHari()`.
- `simpanImporPeriode(reset)`: bila bukan reset, validasi client integer 30–365 (Swal `Jumlah hari harus 30–365.`); kirim `{ jumlah_hari: reset ? null : Number(this.imporJumlahHariForm) }`. Cek `content-type` JSON sebelum `res.json()`; status 419 → Swal `Sesi habis, muat ulang halaman.`; sukses → Swal toast `j.message` lalu `load()`.
- `load()`: isi `imporJumlahHariForm = j.meta.periode.jumlah_hari`.
- `simulasiImporJumlahHari()`: fallback `this.imporPeriode.default_hari || 122`.

- [ ] **Step 3: Build & cek manual**

Run: `npm run build` → sukses tanpa error. Jalankan `composer dev`, login `manager@heavenscent.id`, buka Analisa → tab Impor:
- Panel tampil `… (122 hari) · default 122 hari`.
- Isi 90 → Terapkan → info jadi 90 hari, `diatur manual`, tombol Reset muncul; kolom periode tabel ikut 90.
- Isi 10 → muncul error, tidak terkirim.
- Reset → kembali 122.
- Login `purchasing@heavenscent.id`: panel info tampil, form tidak tampil.

- [ ] **Step 4: Full test + graph + commit**

Run: `composer test` → semua PASS. `vendor/bin/pint --dirty`. `graphify update .`

```bash
git add resources/views/analisa/partials/table-impor.blade.php resources/views/analisa/index.blade.php docs/superpowers/specs/2026-11-30-impor-jumlah-hari-periode-design.md docs/superpowers/plans/2026-11-30-impor-jumlah-hari-periode.md graphify-out
git commit -m "feat(analisa-impor): panel atur jumlah hari periode OUT di tab impor"
```
