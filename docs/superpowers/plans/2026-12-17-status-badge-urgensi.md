# Badge Status Seragam menurut Urgensi: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Semua status di tabel tampil dengan satu badge yang warnanya menunjukkan urgensi.

**Architecture:** `StatusMap` memegang aturan `domain + nilai → label, tingkat`. `StatusBadge` hanya merender. `<x-status>` dan kolom DataTables memakai perender yang sama. Model, database, filter, dan nilai status tidak berubah.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Alpine.js, jQuery DataTables (yajra), Tailwind 4, PHPUnit.

**Spec:** [docs/superpowers/specs/2026-12-17-status-badge-urgensi-design.md](../specs/2026-12-17-status-badge-urgensi-design.md)

## Global Constraints

- Enam tingkat: `urgent` (merah penuh, teks putih), `bad` (merah lembut), `waiting` (amber lembut), `active` (biru lembut), `done` (hijau lembut), `idle` (abu).
- Pill, teks 11-12px, tanpa titik, ikon, atau emoji di dalam badge. Label selalu ada. Kontras minimal 4.5:1 di mode terang dan gelap.
- Label maksimal dua kata (pengecualian: hitungan seperti `Telat 3 hari`, `Kurang 5`, dan label antrean dashboard yang sudah ada).
- Status tidak dikenal: label apa adanya, tingkat `idle`.
- Kategori (jenis transfer/request, kategori produk, kelas ABC, jumlah supplier/produk/pengguna, akses gudang) menjadi tag abu.
- Tidak disentuh: PDF, flow stepper, progress stepper (kecuali badge `Dibatalkan`), tab status, riwayat audit, matriks izin, warna teks angka.
- Export CSV tetap memakai label teks yang sekarang.
- Sebelum pencarian kode, jalankan `graphify query "<pertanyaan>"`. Setelah mengubah kode, jalankan `graphify update .`.
- Commit tanpa trailer atribusi. Branch: `feat/status-badge-urgensi` (jangan commit di `main`).

## Review Focus

1. Status `null` atau string kosong dari data lama: badge tidak boleh error; tampil `—` tingkat `idle`. (Task 1)
2. Label atau status berisi `<script>`: harus ter-escape, karena kolom DataTables masuk `rawColumns`. (Task 1)
3. PO dibatalkan dengan `status_pembayaran` `overdue`: harus tampil `Batal` abu, bukan `Overdue` merah. (Task 3)
4. Pengurutan dan filter tabel PO setelah badge dipakai: kolom `status` tetap bisa diurutkan. (Task 3)
5. Mode gelap pada badge di dalam baris redup/dicoret (PO batal di laporan) tetap terbaca. (Task 6, periksa visual)

---

### Task 1: Peta status, perender, komponen, CSS

**Files:**
- Create: `app/Support/Status/StatusTone.php`, `app/Support/Status/StatusMap.php`, `app/Support/Status/StatusBadge.php`, `resources/views/components/status.blade.php`
- Modify: `resources/css/app.css` (tambah blok setelah `.tbl-status`)
- Test: `tests/Unit/StatusBadgeTest.php`

**Interfaces:**
- Produces:
  - `enum StatusTone: string { Urgent='urgent'; Bad='bad'; Waiting='waiting'; Active='active'; Done='done'; Idle='idle'; }`
  - `StatusTone::fromVariant(?string $varian): self` (`danger`→Urgent, `bad`→Bad, `warning`→Waiting, `primary`/`info`→Active, `success`→Done, lainnya Idle)
  - `StatusMap::get(string $domain, ?string $value): array{label: string, tone: StatusTone}`
  - `StatusMap::domain(string $domain): array<string, array{label: string, tone: string}>`
  - `StatusBadge::make(string $label, StatusTone|string $tone): string` menghasilkan `<span class="st st--{tone}">{label ter-escape}</span>`
  - `StatusBadge::html(string $domain, ?string $value, string $prefix = ''): string`
  - `<x-status domain="po" :value="$v" prefix="AP: " />` atau `<x-status tone="bad">Telat 3 hari</x-status>`; atribut tambahan digabung ke `<span>`

Domain dan isi `StatusMap` (salin dari tabel "Pemetaan" di spec):

| domain | kunci |
|---|---|
| `po` | draft, diajukan, disetujui, berjalan, dikirim_ke_gudang, diterima, selesai, dibatalkan, revisi |
| `bayar` | belum_lunas, belum_dibayar, parsial, overdue, lunas, batal |
| `revisi` | menunggu, disetujui, ditolak, dibatalkan |
| `request` | draft, diajukan, disetujui, diproses, selesai, ditolak, dibatalkan |
| `batch` | rencana, release, selesai, dibatalkan |
| `alokasi` | aktif, dilepas, dibatalkan |
| `transfer` | draft, dikirim, selesai, dibatalkan |
| `picking` | draft, siap_ambil, selesai, dibatalkan |
| `analisa` | order, po, tidak, aman |
| `stok` | perlu_order (`Order`, urgent), aman |
| `hpp` | estimasi (`Estimasi`, waiting), biaya_kurang (`Biaya kurang`, bad) |
| `master` | aktif, nonaktif, belum_aktif (`Belum aktif`), terisi, kosong, tanpa_supplier (`0 Supplier`, waiting) |

- [ ] **Step 1: Tulis test**

```php
public function test_urgensi_utama(): void
{
    $this->assertSame('<span class="st st--urgent">Overdue</span>', StatusBadge::html('bayar', 'overdue'));
    $this->assertSame('<span class="st st--urgent">Order</span>', StatusBadge::html('analisa', 'po'));
    $this->assertSame('<span class="st st--idle">Batal</span>', StatusBadge::html('po', 'dibatalkan'));
    $this->assertSame('<span class="st st--active">Dikirim</span>', StatusBadge::html('transfer', 'dikirim'));
}

public function test_nilai_kosong_dan_asing_tidak_error_dan_ter_escape(): void
{
    $this->assertSame('<span class="st st--idle">—</span>', StatusBadge::html('po', null));
    $this->assertSame('<span class="st st--idle">—</span>', StatusBadge::html('po', ''));
    $this->assertStringNotContainsString('<script>', StatusBadge::html('po', '<script>'));
    $this->assertStringNotContainsString('<b>', StatusBadge::make('<b>x</b>', 'bad'));
}

public function test_setiap_status_model_terpetakan(): void
{
    $sumber = [
        'po' => PurchaseOrder::STATUS,
        'bayar' => [...PurchaseOrder::STATUS_PEMBAYARAN, ...PurchaseOrderTermin::STATUS],
        'transfer' => Transfer::STATUS,
        'request' => StockRequest::STATUS,
        'batch' => BatchProduksi::STATUS,
        'alokasi' => AlokasiBahan::STATUS,
        'picking' => array_keys(PickingList::STATUS),
        'revisi' => [PoRevisi::STATUS_MENUNGGU, PoRevisi::STATUS_DISETUJUI, PoRevisi::STATUS_DITOLAK, PoRevisi::STATUS_DIBATALKAN],
    ];
    foreach ($sumber as $domain => $nilai) {
        foreach ($nilai as $status) {
            $this->assertArrayHasKey($status, StatusMap::domain($domain), "$domain.$status");
        }
    }
}
```

- [ ] **Step 2:** `php artisan test tests/Unit/StatusBadgeTest.php` → FAIL (class not found).
- [ ] **Step 3: Implementasi.** `StatusMap` memakai satu `private const PETA`. Label asing: `ucfirst(str_replace('_', ' ', $value))`. CSS:

```css
/* Status: warna = urgensi. Satu-satunya gaya badge status. */
.st { display: inline-flex; align-items: center; padding: 2px 10px; border-radius: 9999px; font-size: 11.5px; font-weight: 600; line-height: 1.5; white-space: nowrap; }
.st--urgent  { background: #d92d20; color: #fff; }
.st--bad     { background: #fef3f2; color: #b42318; }
.st--waiting { background: #fffaeb; color: #93370d; }
.st--active  { background: #eff8ff; color: #175cd3; }
.st--done    { background: #ecfdf3; color: #05603a; }
.st--idle    { background: #f2f4f7; color: #475467; }
.dark .st--bad     { background: rgba(240, 68, 56, 0.14); color: #fda29b; }
.dark .st--waiting { background: rgba(247, 144, 9, 0.14); color: #fec84b; }
.dark .st--active  { background: rgba(46, 144, 250, 0.14); color: #84caff; }
.dark .st--done    { background: rgba(18, 183, 106, 0.14); color: #6ce9a6; }
.dark .st--idle    { background: rgba(255, 255, 255, 0.08); color: #d0d5dd; }
```

- [ ] **Step 4:** test Step 1 → PASS.
- [ ] **Step 5:** Commit `feat(ui): peta status dan badge urgensi`.

---

### Task 2: Kolom DataTables master data, stok, HPP; tag netral

**Files:**
- Modify: `app/Support/UiTableHelper.php` (hapus `statusDot`; `tag(string $label): string` tanpa `$dotTone`; `statusPill` baru dihapus di Task 4)
- Modify controller di `app/Http/Controllers/`: `Gudang`, `Divisi`, `Supplier`, `KlasifikasiAbc`, `Uom`, `LokasiRak`, `Produk`, `Stok`, `HppProdukJadi`, `Role`, `User`
- Modify view: `resources/views/{gudang,supplier,uom}/index.blade.php` (hapus `render` kolom status; uom/supplier/gudang menampilkan HTML server), `resources/views/gudang/lokasi.blade.php` (`<x-status domain="master">`)
- Test: `tests/Unit/UiTableHelperTest.php`, `tests/Feature/StockAlertTest.php`, `tests/Feature/AnalisaStatusOrderProfilTest.php`, `tests/Feature/HppProdukJadi/HppProdukJadiDetailTest.php`

**Interfaces:**
- Consumes: `StatusBadge::html`, `UiTableHelper::tag`
- Produces: tidak ada

Aturan per controller: kolom status → `StatusBadge::html(domain, value)`; boolean aktif → `'aktif'`/`'nonaktif'`; pill jumlah/akses (`Supplier.produk_count`, `Role.permissions_summary`, `Role.users_count_badge`, `User.gudang_access_badge` "Semua Gudang" beserta ikon globenya) → `UiTableHelper::tag`; `Uom` menambah `is_active` ke `rawColumns`; `Produk.supplier_count` 0 → `html('master','tanpa_supplier')`, selain itu `tag`; `HppProdukJadi.peringatan` → `StatusBadge::make($label, 'bad')`.

- [ ] **Step 1: Ubah assertion test**
  - `StockAlertTest` baris 62, 85, 99 dan `AnalisaStatusOrderProfilTest` baris 106, 126: `'Perlu Order'` → `'st--urgent">Order<'`. Assertion "Aman" terkait → `'st--done">Aman<'`.
  - `HppProdukJadiDetailTest` baris 244-248, 387: `'biaya tidak lengkap'` → `'Biaya kurang'`. Baris 384, 386: `'estimasi'` → `'Estimasi'`.
- [ ] **Step 2:** `php artisan test --filter='StockAlertTest|AnalisaStatusOrderProfilTest|HppProdukJadiDetailTest'` → FAIL.
- [ ] **Step 3:** Implementasi sesuai aturan di atas.
- [ ] **Step 4:** perintah Step 2 → PASS; `php artisan test --filter='ProdukMultiSupplierTest|UiTableHelperTest'` → PASS (`statusPill` masih dipakai Batch/Transfer/Request: hapus method itu di Task 4, bukan di sini).
- [ ] **Step 5:** Commit `feat(ui): badge urgensi di tabel master, stok, HPP`.

---

### Task 3: Purchasing (tabel dan halaman detail)

**Files:**
- Modify: `app/Http/Controllers/PurchasingController.php` (`data()` sekitar baris 155-245, `dataAp()` sekitar 284-317)
- Modify: `resources/views/purchasing/index.blade.php` (hapus `tblStatus`, `renderStatusApPriorityBadge`, `renderStatusPoBadge`)
- Modify: `resources/views/purchasing/show.blade.php`, `resources/views/purchasing/partials/tabel-rincian.blade.php`
- Modify: `app/Models/BarangDatang.php` (`varianKondisi` mengembalikan `done` / `bad` / `waiting`)
- Test: `tests/Feature/StatusBadgePurchasingTest.php`, `tests/Feature/PurchasingCancelledPaymentStatusTest.php`

**Interfaces:**
- Consumes: `StatusBadge::html`, `StatusBadge::make`, `<x-status>`
- Produces: kolom JSON `status_badge`, `revisi_badge`, `stage_waiting_badge` (`data()`), `status_bayar_badge` (`data()` dan `dataAp()`); semua masuk `rawColumns`. Kolom `status` dan `status_pembayaran` tidak berubah.

Di JS, kolom tetap `data: 'status'` / `data: 'status_pembayaran'` (agar urutan server tidak rusak) dengan `render` yang mengembalikan kolom badge dari `row`.

Detail PO: header `po` dan `bayar` (`prefix="AP: "`); "Menunggu Approval Manager" → `tone="waiting"` berlabel `Approval`; termin → domain `bayar` (hapus `$tmBadge` dan teks khusus parsial); riwayat revisi → domain `revisi` (hapus `$revisionStatusMap`); "Menunggu Posting Stok" → `waiting`; "Stok Diposting" → `done` (teks tetap); penanda item berubah → `waiting`/`idle`; delta grand total dan skema bayar → `<x-badge>` netral. `tabel-rincian`: sesuai `done`, rugi `bad`, untung `waiting`.

- [ ] **Step 1: Tulis test** (pakai `$this->seed()`, user `manager@heavenscent.id`, PO dibuat seperti di `PurchasingCancelledPaymentStatusTest`)

```php
public function test_po_batal_tampil_abu_bukan_overdue(): void
{
    // PO status 'dibatalkan', status_pembayaran 'overdue'
    $row = $this->getJson(route('purchasing.data'))->json('data.0');
    $this->assertSame('<span class="st st--idle">Batal</span>', $row['status_badge']);
    $this->assertSame('<span class="st st--idle">Batal</span>', $row['status_bayar_badge']);
}

public function test_kolom_status_tetap_bisa_diurutkan(): void
{
    $this->getJson(route('purchasing.data', [
        'draw' => 1,
        'columns' => [['data' => 'status', 'name' => 'status', 'orderable' => 'true']],
        'order' => [['column' => 0, 'dir' => 'asc']],
    ]))->assertOk()->assertJsonMissingPath('error');
}
```

Di `PurchasingCancelledPaymentStatusTest` baris 179: `'AP: Belum Lunas'` → `'AP: Belum lunas'`.

- [ ] **Step 2:** `php artisan test --filter='StatusBadgePurchasingTest'` → FAIL (`status_badge` null).
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `php artisan test --filter='StatusBadgePurchasing|Purchasing'` → PASS.
- [ ] **Step 5:** Commit `feat(ui): badge urgensi di purchasing`.

---

### Task 4: Batch, request, transfer, picking list

**Files:**
- Modify: `app/Http/Controllers/{Batch,Request,Transfer,PickingList}Controller.php`
- Modify: `resources/views/batches/show.blade.php`, `batches/_jejak-bahan.blade.php`, `requests/show.blade.php`, `requests/edit.blade.php`, `transfers/show.blade.php`, `transfers/create.blade.php`, `transfers/_picking.blade.php`
- Modify: `app/Support/UiTableHelper.php` (hapus `statusPill`)
- Test: `tests/Feature/JejakBahanBatchTest.php`, `tests/Feature/ProductionFlowTest.php`, `tests/Feature/Lokasi/RiwayatPickingTest.php`

**Interfaces:**
- Consumes: `StatusBadge::html`, `<x-status>`, `UiTableHelper::tag`
- Produces: tidak ada

Aturan:
- Kolom `jenis` di Request dan Transfer → `UiTableHelper::tag(<label yang sekarang>)`.
- Picking: hanya JSON `data()` yang memakai badge (tambah `status` ke `rawColumns`); `nilai()` untuk export tidak berubah.
- `batches/show`: header → domain `batch` (hapus `$statusVariant` dan teks `Release (Berjalan)`); alokasi → domain `alokasi` (`Dilepas`); `Cukup`/`Lengkap` → `done`; `Kurang N` dan `Kurang diminta` → `urgent`; `Menunggu` → `waiting`; `Dikirim` → `active`.
- `_picking`: `Cukup` `done`, `Tidak Cukup` `urgent`.
- `requests/edit`: badge hanya label status, tanpa "Status Saat Ini:".
- `transfers/show` `keterangan_rusak` → `tone="bad"`; `$statusLabel` dihapus jika tidak dipakai lagi.

- [ ] **Step 1: Ubah assertion test**
  - `JejakBahanBatchTest` 216-218: `st--done">Selesai<` ada, `st--active">Dikirim<` ada, `st--waiting` tidak ada.
  - `ProductionFlowTest` 810, 846: `assertSee('st--done">Dilepas<', false)`.
  - `UiTableHelperTest` 28-30: hapus assertion `statusPill`.
  - `RequestAndTransferHttpTest` 523: `assertSee('In Transit (Dikirim)')` → `assertSee('st--active">Dikirim<', false)`.
  - `RiwayatPickingTest` 63-64: `status` menjadi `'<span class="st st--idle">Draft</span>'` dan `'<span class="st st--waiting">Siap ambil</span>'`.
- [ ] **Step 2:** `php artisan test --filter='JejakBahanBatchTest|ProductionFlowTest|RiwayatPickingTest|RequestAndTransferHttpTest'` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `php artisan test --filter='JejakBahan|ProductionFlow|RiwayatPicking|LayarPicking|RequestAndTransfer'` → PASS.
- [ ] **Step 5:** Commit `feat(ui): badge urgensi di batch, request, transfer, picking`.

---

### Task 5: Analisa dan form produk (Alpine)

**Files:**
- Modify: `resources/views/analisa/index.blade.php` (`badge(s)` sekitar baris 530), `analisa/partials/{table-lokal,table-impor,modal-compare-supplier}.blade.php` (pill `Aktif`), `produk/_form.blade.php` (tombol status sekitar baris 340-348)
- Test: `tests/Feature/StatusBadgeAnalisaTest.php`

**Interfaces:**
- Consumes: `StatusMap::domain('analisa')`, kelas CSS `.st--*`
- Produces: tidak ada

`badge(s)` membaca peta `@js(\App\Support\Status\StatusMap::domain('analisa'))`, kunci huruf kecil; nilai asing → `st--idle` dengan teks ter-escape. Pill `Aktif` → `<x-status domain="master" value="aktif" />`. Tombol status di form produk tetap tombol: `:class="item.status === 'aktif' ? 'st st--done' : 'st st--idle'"`, titik dihapus. Tag relasi (`riwayat_po`, `utama`, `terdaftar`, profil) tetap abu, titik dihapus.

- [ ] **Step 1: Tulis test**

```php
public function test_analisa_memakai_peta_status_bersama(): void
{
    // login manager, seed
    $html = $this->get(route('analisa.index'))->assertOk()->getContent();
    $this->assertStringContainsString('st st--', $html);
    $this->assertStringNotContainsString('>ORDER</span>', $html);
}
```

(Sesuaikan nama route dengan `routes/web.php` bila berbeda.)

- [ ] **Step 2:** `php artisan test tests/Feature/StatusBadgeAnalisaTest.php` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `php artisan test --filter=Analisa` → PASS.
- [ ] **Step 5:** Commit `feat(ui): badge urgensi di analisa`.

---

### Task 6: Laporan, dashboard, perampingan `<x-badge>`, verifikasi

**Files:**
- Modify: `resources/views/reports/{purchasing,fulfillment,otif-supplier,lead-time,production,defect}.blade.php`
- Modify: `resources/views/components/dashboard/{queue,stream}.blade.php`, `app/Support/Dashboard/DashboardRowPresenter.php`, `app/Http/Controllers/DashboardController.php` (baris ~685: `'warning'` → `'danger'` untuk "Kurang Bahan")
- Modify: `resources/views/components/badge.blade.php` (hanya netral; prop `pill`, `size`), `components/purchasing-progress-stepper.blade.php` (`Dibatalkan` → `<x-status domain="po" value="dibatalkan" />`), semua pemanggil `<x-badge>` yang tersisa (hapus `variant`/`dot`)
- Test: `tests/Unit/DashboardRowPresenterTest.php`, `tests/Feature/DesignSystemComponentsTest.php`

**Interfaces:**
- Consumes: `StatusTone::fromVariant`, `<x-status>`
- Produces: tidak ada

Aturan:
- Dashboard: `<x-status :tone="\App\Support\Status\StatusTone::fromVariant($row['varian'])">{{ $row['badge'] }}</x-status>`; "Terlambat" → `tone="urgent"`. Presenter: baris rusak (`transferItemRusak`, `defectLog`) varian `bad`; default PO bertahap `neutral` → `info`.
- `reports/purchasing`: status → domain `po` (hapus `$statusVariant`); stage → `<x-badge>` netral.
- `reports/fulfillment` MASUK/KELUAR dan `lead-time` kategori → `<x-badge>` netral. `VALID` `done`, `DIINVALIDASI` `idle`.
- `otif-supplier`: `Tanpa ETA` idle; `Tepat Waktu`/`In Full` done; `Telat N hari`/`Tidak In Full` bad; rincian rugi bad, lainnya waiting.
- `production`: `$yieldVariant` → tone `done` (≥98) / `waiting` (≥90) / `bad`. `defect`: `bad`.

- [ ] **Step 1: Ubah test.** `DashboardRowPresenterTest` 76: `'danger'` → `'bad'`. `DesignSystemComponentsTest` 34-37:

```php
$pill = Blade::render('<x-status tone="done">Selesai</x-status>');
$this->assertSame('<span class="st st--done">Selesai</span>', trim($pill));
```

- [ ] **Step 2:** `php artisan test --filter='DashboardRowPresenterTest|DesignSystemComponentsTest'` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4: Pastikan tidak ada sisa.**
  - `grep -rnE "statusPill|statusDot|tblStatus|tbl-status|tbl-dot" app resources --include=*.php --include=*.css --include=*.js` → kosong (hapus CSS `.tbl-status`/`.tbl-dot*`).
  - `grep -rnE "<x-badge[^>]*(variant|:dot)" resources/views` → kosong.
- [ ] **Step 5:** `composer test` → semua PASS. `vendor/bin/pint --dirty`, `npm run build`, `graphify update .`.
- [ ] **Step 6: Periksa visual** (`composer dev`, login manager): tabel PO dan AP, detail PO, transfer, batch, analisa, stok, laporan purchasing; mode terang dan gelap, lebar 1366px dan 390px. Pastikan `Overdue`/`Order` paling menonjol dan badge di baris PO batal terbaca.
- [ ] **Step 7:** Commit `feat(ui): badge urgensi di laporan dan dashboard`.
