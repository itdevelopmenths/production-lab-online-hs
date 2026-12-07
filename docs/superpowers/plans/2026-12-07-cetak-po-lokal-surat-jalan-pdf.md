# Cetak PO Lokal dan Surat Jalan PDF Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** PO supplier lokal yang sudah disetujui dan Surat Jalan transfer dapat dicetak sebagai PDF berkop PT. Wangi Surganusa Kreasi, mengikuti `Template.xlsx`.

**Architecture:** dompdf (`barryvdh/laravel-dompdf`) merender Blade di `resources/views/pdf/` dengan layout dan kop bersama. Data perusahaan tetap di `config/dokumen.php`. Master gudang mendapat empat kolom alamat pengiriman. Syarat cetak PO ada di satu method model yang dipakai controller dan tombol.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, barryvdh/laravel-dompdf, PHPUnit (SQLite in-memory).

**Spec:** `docs/superpowers/specs/2026-12-07-cetak-po-lokal-surat-jalan-pdf-design.md`

## Global Constraints

- Nomor PO di cetakan = `no_po` apa adanya. Jangan membuat format nomor baru.
- Kode pos perusahaan 60219 di kop dan di blok perusahaan.
- Nama penandatangan dari aplikasi: pembuat PO (`creator.name`) dan PIC baris approval (`PoStage::STAGE_2`, status `selesai`, putaran terbesar).
- Kop dan Syarat & Ketentuan hanya dari `config/dokumen.php`, tidak dari UI.
- Migration portabel PostgreSQL dan SQLite.
- `Model::preventLazyLoading` aktif di test: eager-load semua relasi yang disentuh view PDF.
- PDF dikirim inline (`stream`), nama file tanpa `/` atau `\`.
- Kerja di branch `feat/cetak-po-lokal-surat-jalan-pdf`. Jangan push ke `main`: push ke `main` memicu deploy produksi.
- Pesan commit tanpa trailer `Co-Authored-By` atau atribusi Claude (preferensi user).
- Test dijalankan dengan `php -d memory_limit=1G vendor/bin/phpunit ...`; `memory_limit` 128M lokal membuat suite mati di tengah.
- 3 test sudah gagal di `main` sebelum pekerjaan ini dan bukan tanggung jawab plan ini: `DesignSystemComponentsTest::test_core_primitives_match_blueprint_markup_and_dark_mode_parity`, `RequestAndTransferHttpTest::test_transfer_lifecycle_and_strict_anti_fraud_receiving_http`, `TransferMonthlyWarehouseDefectDashboardTest::test_tc42_monthly_warehouse_defect_analytics_calculation`.

## Review Focus

- Baris PO dengan `qty_satuan_beli` null atau 0: harga satuan dihitung dari `qty`, tanpa division by zero (Task 3).
- Supplier tanpa `kontak`/`alamat` dan gudang tanpa kolom alamat pengiriman: baris label kosong ("UP:", "Alamat:") tidak tercetak (Task 4).
- Nama supplier, barang, atau catatan berisi `&`, `<`, atau `"`: tercetak apa adanya dan ter-escape, bukan merusak HTML dompdf (Task 4).
- PO dengan banyak baris (30 item): PDF tetap terbentuk, tabel berlanjut ke halaman berikut dengan header berulang (Task 4).
- PO skema `tempo` tanpa `tanggal_tempo`: Term of Payment "Tempo", bukan error atau "TOP 0 Hari" (Task 3).

---

### Task 1: Kolom alamat pengiriman di master gudang

**Files:**
- Create: `database/migrations/2026_12_07_000003_add_alamat_pengiriman_to_gudang_table.php`
- Modify: `app/Models/Gudang.php` (`$fillable`)
- Modify: `app/Http/Controllers/GudangController.php:169-190` (`validated()`)
- Modify: `resources/views/gudang/_form.blade.php` (section baru setelah "Identitas & Klasifikasi Gudang")
- Test: `tests/Feature/GudangAlamatPengirimanTest.php`

**Interfaces:**
- Produces: kolom `gudang.alamat` (text, nullable), `gudang.pic_nama` (string 100, nullable), `gudang.pic_telepon` (string 30, nullable), `gudang.jam_bongkar` (string 100, nullable), semuanya di `Gudang::$fillable`.

- [ ] **Step 1: Buat branch kerja**

Run: `git checkout -b feat/cetak-po-lokal-surat-jalan-pdf`
Expected: `Switched to a new branch 'feat/cetak-po-lokal-surat-jalan-pdf'`

- [ ] **Step 2: Tulis test yang gagal**

`tests/Feature/GudangAlamatPengirimanTest.php`, `RefreshDatabase`, `setUp` memanggil `$this->seed()` dan login `manager@heavenscent.id`.

- `test_manager_can_save_shipping_address_fields`: `PUT route('gudang.update', $gudang)` untuk `GD-PUSAT` dengan field wajib yang ada (`kode`, `nama`, `tipe` = `bahan_baku`, `status` = `aktif`, `is_pusat` = 1) ditambah `alamat` = `'Komplek Sinar Buduran III, Blok A-45, Sidoarjo 61252'`, `pic_nama` = `'Yumna'`, `pic_telepon` = `'+62 822-2932-6357'`, `jam_bongkar` = `'Senin–Sabtu (08.00–14.00 WIB)'`. Assert `assertSessionHasNoErrors()` dan keempat nilai tersimpan di `$gudang->fresh()`.
- `test_shipping_address_fields_are_optional`: update yang sama tanpa keempat field. Assert tanpa error dan keempat kolom `null`.
- `test_shipping_address_fields_respect_max_length`: `pic_nama` 101 karakter, `pic_telepon` 31 karakter, `jam_bongkar` 101 karakter, `alamat` 501 karakter. Assert `assertSessionHasErrors(['pic_nama', 'pic_telepon', 'jam_bongkar', 'alamat'])`.
- `test_edit_form_shows_shipping_address_fields`: `GET route('gudang.edit', $gudang)` setelah gudang diisi `pic_nama = 'Yumna'`. Assert `assertSee('name="pic_nama"', false)` dan `assertSee('Yumna')`.

- [ ] **Step 3: Jalankan test, pastikan gagal**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=GudangAlamatPengirimanTest`
Expected: FAIL (kolom `alamat` tidak ada / field tidak tersimpan).

- [ ] **Step 4: Implementasi**

- Migration: `Schema::table('gudang', ...)` menambah empat kolom di atas; `down()` menghapusnya dengan `dropColumn([...])`.
- `Gudang::$fillable`: tambah `alamat`, `pic_nama`, `pic_telepon`, `jam_bongkar`.
- `GudangController::validated()`: rules `'alamat' => ['nullable', 'string', 'max:500']`, `'pic_nama' => ['nullable', 'string', 'max:100']`, `'pic_telepon' => ['nullable', 'string', 'max:30']`, `'jam_bongkar' => ['nullable', 'string', 'max:100']`; attribute label `Alamat`, `Nama PIC`, `Telepon PIC`, `Jam Bongkar`.
- `_form.blade.php`: `<x-form-section card title="Alamat Pengiriman" subtitle="Dicetak di blok Ship To pada PO">` berisi `x-form-field` + `x-textarea name="alamat"` (`rows="2"`), `x-input name="pic_nama"`, `x-input name="pic_telepon"`, `x-input name="jam_bongkar"`, nilai `old('<field>', $g?-><field>)`, pola sama dengan field `kode`/`nama`.

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter='GudangAlamatPengirimanTest|WarehouseArchitectureTest'`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add database/migrations/2026_12_07_000003_add_alamat_pengiriman_to_gudang_table.php app/Models/Gudang.php app/Http/Controllers/GudangController.php resources/views/gudang/_form.blade.php tests/Feature/GudangAlamatPengirimanTest.php
git commit -m "feat(gudang): kolom alamat pengiriman, PIC, dan jam bongkar"
```

---

### Task 2: Fondasi PDF dan Surat Jalan PDF

**Files:**
- Modify: `composer.json`, `composer.lock` (via `composer require`)
- Create: `config/dokumen.php`
- Create: `public/images/kop/logo-wsk.png`
- Create: `resources/views/pdf/layout.blade.php`
- Create: `resources/views/pdf/partials/kop.blade.php`
- Create: `resources/views/pdf/surat-jalan.blade.php`
- Delete: `resources/views/transfers/surat-jalan.blade.php`
- Modify: `app/Http/Controllers/TransferController.php:538-553` (`suratJalan`)
- Modify: `tests/Feature/ViewRenderingSafetyTest.php:275-277` dan `:518-520`
- Test: `tests/Feature/SuratJalanPdfTest.php`

**Interfaces:**
- Produces: `config('dokumen.perusahaan')` dengan kunci `nama`, `alamat_kop`, `kode_pos`, `email`, `telepon_kop`, `alamat`, `telepon`, `logo`; `config('dokumen.po_syarat')` (array 3 string).
- Produces: `@extends('pdf.layout')` dengan `@section('judul')` (teks `<title>`) dan `@section('isi')`; layout sudah meng-`@include('pdf.partials.kop')`.
- Produces: kelas CSS di layout yang dipakai Task 4: `.judul-dokumen` (judul tengah tebal), `.blok-judul` (latar `#1F3864`, teks putih, tebal), `.tabel` (border 1px `#9CA3AF`, `thead` latar `#1F3864` teks putih, `thead { display: table-header-group }`), `.kanan`, `.tengah`, `.angka` (rata kanan), `.ttd` (kolom tanda tangan, tinggi ruang 60px).

- [ ] **Step 1: Pasang dompdf**

Run: `composer require barryvdh/laravel-dompdf`
Expected: package terpasang, `composer.json` memuat `barryvdh/laravel-dompdf`. Catat versi yang terpasang di pesan commit.

- [ ] **Step 2: Salin logo dari template**

Run: `mkdir -p public/images/kop && unzip -p /home/admin/Downloads/Template.xlsx xl/media/image1.png > public/images/kop/logo-wsk.png && file public/images/kop/logo-wsk.png`
Expected: `PNG image data, 168 x 162`

- [ ] **Step 3: Tulis test yang gagal**

`tests/Feature/SuratJalanPdfTest.php`, `RefreshDatabase`, seed, login `manager@heavenscent.id`. Fixture transfer seperti `ViewRenderingSafetyTest:503-516` (`no_transaksi` `'TRF-PDF-001'`, `GD-PUSAT` ke `GD-OPS`, status `dikirim`, satu item bahan qty 10). Set `GD-OPS->alamat = 'Jl. Operasional No. 5'`.

- `test_surat_jalan_returns_inline_pdf`: `GET route('transfers.surat-jalan', $transfer)`; `assertOk()`, `assertHeader('Content-Type', 'application/pdf')`, header `Content-Disposition` memuat `inline` dan `Surat-Jalan-TRF-PDF-001.pdf`.
- `test_surat_jalan_view_contains_document_data`: `view('pdf.surat-jalan', ['transfer' => $transfer->load(TransferController::RELASI_SURAT_JALAN)])->render()` memuat `'SURAT JALAN'`, `'TRF-PDF-001'`, `'Gudang Bahan Baku Pusat'`, `'Gudang Operasional'`, `'Jl. Operasional No. 5'`, SKU bahan, `'PT. WANGI SURGANUSA KREASI'`, `'60219'`.
- `test_surat_jalan_requires_transfer_view`: user dengan role tanpa `transfer.view` mendapat 403 (buat role via `Role::create` + `syncPermissions(['purchasing.view'])`).

- [ ] **Step 4: Jalankan test, pastikan gagal**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=SuratJalanPdfTest`
Expected: FAIL (respons masih HTML, view `pdf.surat-jalan` tidak ada).

- [ ] **Step 5: Tulis `config/dokumen.php` dengan teks persis ini**

```php
<?php

return [
    'perusahaan' => [
        'nama' => 'PT. WANGI SURGANUSA KREASI',
        'alamat_kop' => 'Jalan Taman Puspa Raya B2 Nomor 17, Kecamatan Sambikerep, Kota Surabaya, Jawa Timur,',
        'kode_pos' => '60219',
        'email' => 'pt.wangisurganusakreasi@gmail.com',
        'telepon_kop' => '082142659122',
        'alamat' => 'Jl. Taman Puspa Raya B2 No. 17, Sambikerep, Citraland, Surabaya Barat, Jawa Timur 60219',
        'telepon' => '+62 821-4264-9122',
        'logo' => 'images/kop/logo-wsk.png',
    ],

    'po_syarat' => [
        '1. Barang wajib sesuai spesifikasi PO; barang cacat/tidak sesuai akan diretur.',
        '2. Wajib melampirkan Surat Jalan & salinan PO saat pengiriman barang.',
        '3. Invoice ditagihkan setelah Berita Acara Serah Terima (BAST) ditandatangani.',
    ],
];
```

- [ ] **Step 6: Layout dan kop**

- `pdf/layout.blade.php`: HTML lengkap, `@page { size: A4 portrait; margin: 12mm 12mm; }`, `body { font-family: 'DejaVu Sans'; font-size: 9pt; color: #111827; }`, kelas di blok Interfaces. Tanpa `@vite`, tanpa Tailwind.
- `pdf/partials/kop.blade.php`: tabel dua kolom. Kiri: `<img src="{{ public_path(config('dokumen.perusahaan.logo')) }}" height="55">`. Tengah: nama PT (font `Times`, 15pt, tebal), baris `alamat_kop`, baris `Kode Pos {{ kode_pos }}`, baris `Email : {{ email }}  Telp : {{ telepon_kop }}`. Di bawahnya garis 1.5px hitam. Semua teks lewat `{{ }}`.

- [ ] **Step 7: View `pdf/surat-jalan.blade.php` dan controller**

- View: `@extends('pdf.layout')`. Isi data sama dengan `transfers/surat-jalan.blade.php` yang lama (baca file itu sebelum dihapus): judul `SURAT JALAN`, No. Transfer, Tanggal, Status, Ref Request bila ada; dua blok `.blok-judul` "DARI (GUDANG ASAL)" / "KE (GUDANG TUJUAN)" berisi nama, tipe (kode), dan `alamat` bila terisi; tabel `.tabel` kolom NO, KODE, NAMA BARANG, SATUAN, QTY DIKIRIM, KETERANGAN (logika rusak sama dengan view lama); total item, dibuat oleh, dikirim oleh, waktu kirim; kotak catatan; tiga kolom `.ttd` Pengirim, Driver / Ekspedisi, Penerima; footer "Dicetak pada d/m/Y H:i WIB — Production Lab Online".
- `TransferController`: tambah `public const RELASI_SURAT_JALAN = ['gudangAsal', 'gudangTujuan', 'stockRequest', 'creator', 'sender', 'receiver', 'items.produk.uom'];`. `suratJalan()` tetap `authorize('transfer.view')`, lalu `$transfer->load(self::RELASI_SURAT_JALAN)` dan `return Pdf::loadView('pdf.surat-jalan', compact('transfer'))->setPaper('a4')->stream('Surat-Jalan-'.str_replace(['/', '\\'], '-', $transfer->no_transfer).'.pdf');` (`use Barryvdh\DomPDF\Facade\Pdf;`).
- Hapus `resources/views/transfers/surat-jalan.blade.php`.

- [ ] **Step 8: Sesuaikan `ViewRenderingSafetyTest`**

PDF terkompresi, jadi `assertSee` pada teks tidak berlaku lagi. Baris 275-277: ganti `->assertSee('TRF-TEST-001')` dengan `->assertHeader('Content-Type', 'application/pdf')`. Baris 518-520: ganti `->assertDontSee('hs-app-shell')` dengan `->assertHeader('Content-Type', 'application/pdf')`. Komentar di atasnya ("Dokumen cetak surat jalan tetap terisolasi tanpa hs-app-shell") dibiarkan.

- [ ] **Step 9: Jalankan test, pastikan lulus**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter='SuratJalanPdfTest|ViewRenderingSafetyTest|RequestAndTransfer'`
Expected: PASS, kecuali `test_transfer_lifecycle_and_strict_anti_fraud_receiving_http` yang sudah gagal sebelumnya.

- [ ] **Step 10: Cek visual**

Run: `php artisan tinker --execute="file_put_contents(storage_path('app/sj.pdf'), Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.surat-jalan', ['transfer' => App\Models\Transfer::latest()->first()->load(App\Http\Controllers\TransferController::RELASI_SURAT_JALAN)])->output());" && pdftoppm -r 70 -png -f 1 -l 1 storage/app/sj.pdf storage/app/sj`
Expected: `storage/app/sj-1.png` menampilkan kop dengan logo, header tabel biru tua, satu halaman A4. Bila DB lokal tidak punya transfer, lewati langkah ini dan catat. Hapus file `storage/app/sj*` setelah dilihat.

- [ ] **Step 11: Commit**

```bash
git add composer.json composer.lock config/dokumen.php public/images/kop/logo-wsk.png resources/views/pdf app/Http/Controllers/TransferController.php tests/Feature/SuratJalanPdfTest.php tests/Feature/ViewRenderingSafetyTest.php
git rm resources/views/transfers/surat-jalan.blade.php
git commit -m "feat(transfer): surat jalan sebagai PDF berkop perusahaan"
```

---

### Task 3: Aturan cetak PO di model

**Files:**
- Modify: `app/Models/PurchaseOrder.php`
- Modify: `app/Models/PurchaseOrderItem.php`
- Test: `tests/Feature/PurchaseOrderCetakRulesTest.php`

**Interfaces:**
- Produces on `PurchaseOrder`:
  - `public static function relasiCetak(): array` — mengembalikan `['supplier', 'gudang', 'items' => fn ($q) => $q->orderBy('created_at')->orderBy('id'), 'items.produk:id,sku,nama,satuan', 'creator:id,name', 'stages.picUser:id,name', 'termins']`. Method, bukan konstanta, karena berisi closure.
  - `public function approvalSelesai(): ?PoStage` — dari koleksi `stages` yang sudah dimuat: `stage === PoStage::STAGE_2`, `status === 'selesai'`, putaran terbesar.
  - `public function alasanTidakBisaCetakPoLokal(): ?string` — `null` bila boleh; selain itu pesan, dicek berurutan: `supplier?->kategori !== 'lokal'` → `'Cetak PO hanya tersedia untuk supplier lokal.'`; `isCancelled()` → `'PO yang dibatalkan tidak dapat dicetak.'`; `approvalSelesai() === null` → `'PO belum disetujui Manager.'`.
  - `public function bisaDicetakPoLokal(): bool` — `alasanTidakBisaCetakPoLokal() === null`.
  - `public function labelTermOfPayment(): string`.
- Produces on `PurchaseOrderItem`:
  - `public function qtyBeli(): float` — `(float) qty_satuan_beli` bila > 0, selain itu `(float) qty`.
  - `public function hargaSatuanBeli(): float` — `round(harga_total / qtyBeli())`, atau `0.0` bila `qtyBeli() <= 0`.

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/PurchaseOrderCetakRulesTest.php`, seed. Helper `createPo(string $kategoriSupplier = 'lokal', string $status = 'berjalan', bool $approved = true, array $override = [])` berpola `PurchasingInvoiceEtaEditTest::createPo`, memakai supplier dengan kategori sesuai; bila `$approved`, buat stage `PoStage::STAGE_2` status `selesai`, `putaran` 1, `pic_user_id` manager. Lalu `$po->load(PurchaseOrder::relasiCetak())`.

- `test_approved_local_po_can_be_printed`: `bisaDicetakPoLokal()` true, `alasanTidakBisaCetakPoLokal()` null, `approvalSelesai()->picUser->name` = nama manager seed.
- `test_import_supplier_po_cannot_be_printed`: alasan `'Cetak PO hanya tersedia untuk supplier lokal.'`.
- `test_cancelled_po_cannot_be_printed`: status `dibatalkan`; alasan `'PO yang dibatalkan tidak dapat dicetak.'`.
- `test_unapproved_po_cannot_be_printed`: tanpa stage approval; alasan `'PO belum disetujui Manager.'`.
- `test_latest_approval_round_wins`: dua stage approval selesai, putaran 1 PIC purchasing, putaran 2 PIC manager; `approvalSelesai()->putaran` = 2.
- `test_term_of_payment_labels`: `cash` → `'Cash'`; `tempo` dengan `tanggal` 2026-12-01 dan `tanggal_tempo` 2026-12-31 → `'TOP 30 Hari'`; `tempo` tanpa `tanggal_tempo` → `'Tempo'`; `termin` dengan 3 baris termin → `'Termin 3 kali'`; `pelunasan` → `'Pelunasan'`.
- `test_item_qty_and_unit_price_use_purchase_unit`: item `qty` 5000, `qty_satuan_beli` 5, `satuan_beli` `'drum'`, `harga_total` 2500000 → `qtyBeli()` 5.0, `hargaSatuanBeli()` 500000.0.
- `test_item_without_purchase_qty_falls_back_to_base_qty`: `qty_satuan_beli` null, `qty` 100, `harga_total` 1000000 → `qtyBeli()` 100.0, `hargaSatuanBeli()` 10000.0; `qty` 0 dan `qty_satuan_beli` 0 → `hargaSatuanBeli()` 0.0 tanpa error.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=PurchaseOrderCetakRulesTest`
Expected: FAIL (method tidak ada).

- [ ] **Step 3: Implementasi method di blok Interfaces**

`labelTermOfPayment()` memakai `match ($this->skema_bayar)`: `'tempo'` → `'TOP '.(int) abs($this->tanggal->diffInDays($this->tanggal_tempo)).' Hari'` bila `tanggal` dan `tanggal_tempo` terisi, selain itu `'Tempo'`; `'termin'` → `'Termin '.$this->termins->count().' kali'`; `'pelunasan'` → `'Pelunasan'`; default `'Cash'`.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=PurchaseOrderCetakRulesTest`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Models/PurchaseOrder.php app/Models/PurchaseOrderItem.php tests/Feature/PurchaseOrderCetakRulesTest.php
git commit -m "feat(purchasing): aturan dan data cetak PO lokal di model"
```

---

### Task 4: Cetak PO Lokal (route, PDF, tombol)

**Files:**
- Create: `app/Http/Controllers/PurchasingCetakController.php`
- Create: `resources/views/pdf/po-lokal.blade.php`
- Modify: `routes/web.php` (grup `purchasing.`, setelah route `invoice-eta`)
- Modify: `resources/views/purchasing/show.blade.php` (header actions, setelah blok `@can('purchasing.edit')` tombol Edit PO)
- Test: `tests/Feature/PurchasingCetakPoLokalTest.php`

**Interfaces:**
- Consumes: Task 1 kolom gudang; Task 2 `pdf.layout`, kelas CSS, `config('dokumen.*')`; Task 3 `PurchaseOrder::relasiCetak()`, `approvalSelesai()`, `alasanTidakBisaCetakPoLokal()`, `bisaDicetakPoLokal()`, `labelTermOfPayment()`, `PurchaseOrderItem::qtyBeli()`, `hargaSatuanBeli()`, `satuanBeliLabel()`.
- Produces: route `purchasing.cetak` (`GET purchasing/{purchaseOrder}/cetak`).

- [ ] **Step 1: Tulis test yang gagal**

`tests/Feature/PurchasingCetakPoLokalTest.php`, seed. Pakai ulang pola `createPo` Task 3 (salin helper; supplier lokal seed `PT Alkohol Nusantara`). Gudang tujuan `GD-PUSAT` diisi `alamat` `'Komplek Sinar Buduran III, Blok A-45'`, `pic_nama` `'Yumna'`, `pic_telepon` `'+62 822-2932-6357'`, `jam_bongkar` `'Senin–Sabtu (08.00–14.00 WIB)'`. PO `subtotal_produk` 1000000, `diskon_total` 0, `ppn_nominal` 110000, `ongkos_kirim` 0, `adjustment` 0, `grand_total` 1110000.

Helper `renderPo(PurchaseOrder $po): string` = `view('pdf.po-lokal', ['po' => $po->load(PurchaseOrder::relasiCetak())])->render()`.

- `test_purchasing_gets_inline_pdf_for_approved_local_po`: `purchasing@` `GET route('purchasing.cetak', $po)`; `assertOk()`, `assertHeader('Content-Type', 'application/pdf')`, `Content-Disposition` memuat `inline` dan `{$po->no_po}.pdf`.
- `test_forbidden_cases_return_403_with_reason`: supplier impor, status `dibatalkan`, tanpa approval: masing-masing 403 dan body memuat pesan dari Task 3.
- `test_user_without_price_permission_is_forbidden`: role custom dengan `['purchasing.view']` saja → 403.
- `test_pdf_view_contains_template_fields`: `renderPo` memuat `'PURCHASE ORDER (PO)'`, `$po->no_po`, tanggal `'d F Y'` bahasa Indonesia (mis. `now()->locale('id')->translatedFormat('d F Y')`), `'PT Alkohol Nusantara'`, `'Gudang Bahan Baku Pusat'`, `'Komplek Sinar Buduran III, Blok A-45'`, `'Yumna / +62 822-2932-6357'`, `'Senin–Sabtu (08.00–14.00 WIB)'`, `'1.110.000'`, nama manager (approver), nama purchasing (creator), ketiga baris `config('dokumen.po_syarat')`, `'60219'`.
- `test_zero_cost_rows_are_hidden`: `renderPo` tidak memuat `'Diskon'`, `'Ongkos Kirim'`, `'Adjustment'`; memuat `'Subtotal'`, `'PPN'`, `'GRAND TOTAL'`. Lalu PO dengan `ongkos_kirim` 50000: memuat `'Ongkos Kirim'` dan `'50.000'`.
- `test_empty_contact_lines_are_not_printed`: supplier `kontak` dan `alamat` null, gudang keempat kolom null: `renderPo` tidak memuat `'UP:'`, `'Alamat:'`, `'Jam Operasional Bongkar'`.
- `test_special_characters_are_escaped`: supplier `nama` `'CV Bunga & Daun <Wangi>'`: `renderPo` memuat `'CV Bunga &amp; Daun &lt;Wangi&gt;'`.
- `test_many_items_still_render_pdf`: PO dengan 30 item → `GET route('purchasing.cetak', $po)` `assertOk()` dan `Content-Type` `application/pdf`.
- `test_print_button_visibility`: `GET route('purchasing.show', $po)` sebagai `purchasing@` memuat `route('purchasing.cetak', $po)`; untuk PO tanpa approval dan PO supplier impor tidak memuatnya.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=PurchasingCetakPoLokalTest`
Expected: FAIL (route `purchasing.cetak` tidak ada).

- [ ] **Step 3: Route dan controller**

- Route: `Route::get('{purchaseOrder}/cetak', PurchasingCetakController::class)->middleware('can:purchasing.price.view')->name('cetak');`
- `PurchasingCetakController::__invoke(PurchaseOrder $purchaseOrder): Response` memakai trait `App\Traits\ResolvesGudangOnlyUser`: `authorize('purchasing.price.view')`; `abort_if($this->isGudangOnly(auth()->user()) && ! $purchaseOrder->isVisibleToGudang(), 403, 'Anda tidak memiliki akses ke PO ini pada tahap saat ini.')`; `load(PurchaseOrder::relasiCetak())`; `abort_if($alasan = $purchaseOrder->alasanTidakBisaCetakPoLokal(), 403, $alasan)`; `Pdf::loadView('pdf.po-lokal', ['po' => $purchaseOrder])->setPaper('a4')->stream(str_replace(['/', '\\'], '-', $purchaseOrder->no_po).'.pdf')`.

- [ ] **Step 4: View `pdf/po-lokal.blade.php`**

`@extends('pdf.layout')`, isi sesuai tabel "Isi dokumen" di spec bagian 3, berurutan. Ketentuan yang tidak boleh berubah:

- Judul `.judul-dokumen` teks `PURCHASE ORDER (PO)`.
- Baris dua kolom: kiri nama PT tebal, `config('dokumen.perusahaan.alamat')`, `Telp: {{ telepon }}`; kanan label tebal dengan `: nilai` untuk `No. PO`, `Tanggal PO` (`$po->tanggal->locale('id')->translatedFormat('d F Y')`), `No. Ref PR / Quote` (`no_referensi_supplier ?: '-'`), `Term of Payment` (`labelTermOfPayment()`).
- Dua kolom `.blok-judul` `KEPADA (VENDOR):` dan `ALAMAT PENGIRIMAN (SHIP TO):`. Vendor: nama tebal; `UP: kontak` dan `Alamat: alamat` hanya bila terisi. Ship To: nama gudang tebal; `UP: pic_nama / pic_telepon` (gabung yang terisi dengan ` / `) hanya bila salah satu terisi; `Alamat:` dan `Jam Operasional Bongkar:` hanya bila terisi.
- `.tabel` kolom `No`, `Kode SKU`, `Deskripsi & Spesifikasi Barang`, `Qty`, `Satuan`, `Harga Satuan (Rp)`, `Total Harga (Rp)`; isi `$loop->iteration`, `produk->sku`, `produk->nama`, `NumberHelper::formatQty($item->qtyBeli())`, `satuanBeliLabel()`, `hargaSatuanBeli()`, `harga_total`; isi baris kosong sampai minimal 5 baris.
- Rupiah: `number_format($n, 0, ',', '.')`. Diskon ditulis dengan tanda `-`; adjustment negatif dengan `-`.
- Blok bawah dua kolom: kiri `Syarat & Ketentuan:` dan `config('dokumen.po_syarat')`; kanan total `Subtotal (DPP)`, `Diskon`, `PPN`, `Ongkos Kirim`, `Adjustment`, `GRAND TOTAL`, dengan baris selain Subtotal dan Grand Total hanya bila nilainya `!= 0`. Grand Total berlatar `#E5E7EB` dan tebal.
- Tanda tangan: kiri `Dibuat Oleh,` / `Purchasing` / `creator?->name`; kanan `Disetujui Oleh,` / `Manager Supply Chain` / `approvalSelesai()?->picUser?->name`.

- [ ] **Step 5: Tombol di detail PO**

Di `purchasing/show.blade.php` header actions, setelah blok `@can('purchasing.edit')` tombol Edit PO: `@if($canSeePrice && $po->bisaDicetakPoLokal())` `<x-button href="{{ route('purchasing.cetak', $po) }}" target="_blank" rel="noopener" variant="outline" size="xs">` dengan ikon printer yang sama dengan tombol "Cetak Rincian Bahan" (`show.blade.php` sekitar baris 1327) dan teks `Cetak PO`. Pastikan `PurchasingController::show()` memuat `stages.picUser` dan `supplier` (sudah) sehingga `bisaDicetakPoLokal()` tidak memicu lazy loading.

- [ ] **Step 6: Jalankan test, pastikan lulus**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter='PurchasingCetakPoLokalTest|PurchaseOrderCetakRulesTest|Purchasing'`
Expected: PASS

- [ ] **Step 7: Cek visual**

Run: `php artisan tinker --execute="\$po = App\Models\PurchaseOrder::whereHas('supplier', fn(\$q) => \$q->where('kategori','lokal'))->latest()->first()->load(App\Models\PurchaseOrder::relasiCetak()); file_put_contents(storage_path('app/po.pdf'), Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.po-lokal', ['po' => \$po])->output());" && pdftoppm -r 70 -png -f 1 -l 1 storage/app/po.pdf storage/app/po`
Expected: `storage/app/po-1.png` sebanding dengan render template (kop, blok biru tua, tabel, total, tanda tangan) dalam satu halaman A4. Bila DB lokal tidak punya PO lokal, lewati dan catat. Hapus `storage/app/po*` setelah dilihat.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/PurchasingCetakController.php resources/views/pdf/po-lokal.blade.php routes/web.php resources/views/purchasing/show.blade.php tests/Feature/PurchasingCetakPoLokalTest.php
git commit -m "feat(purchasing): cetak PO lokal sebagai PDF mengikuti template"
```

---

### Task 5: Verifikasi akhir

**Files:**
- Modify: `CLAUDE.md` (paragraf Purchasing dan Frontend)

- [ ] **Step 1: Format kode**

Run: `vendor/bin/pint --dirty`
Expected: file PHP yang berubah terformat, tanpa error.

- [ ] **Step 2: Catat di CLAUDE.md**

Satu kalimat di paragraf **Frontend**: dokumen cetak PDF dirender dompdf dari `resources/views/pdf/` (layout + kop bersama, data perusahaan di `config/dokumen.php`), bukan Tailwind. Satu kalimat di paragraf **Purchasing**: cetak PO lokal (`purchasing.cetak`) hanya untuk supplier `lokal`, sudah disetujui, tidak batal, butuh `purchasing.price.view`; syaratnya di `PurchaseOrder::alasanTidakBisaCetakPoLokal()`.

- [ ] **Step 3: Jalankan seluruh test**

Run: `php artisan config:clear && php -d memory_limit=1G vendor/bin/phpunit`
Expected: hanya 3 test yang sudah gagal sebelumnya (lihat Global Constraints) yang gagal.

- [ ] **Step 4: Perbarui graph**

Run: `graphify update .`
Expected: "Code graph updated".

- [ ] **Step 5: Commit**

```bash
git add CLAUDE.md graphify-out
git commit -m "docs: catat dokumen cetak PDF dan cetak PO lokal"
```

Jangan push. Serahkan ke user untuk diputuskan (merge ke `main` memicu deploy produksi).
