# HPP Produk Jadi (snapshot per batch + lapisan FIFO) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menyimpan HPP produk jadi per batch produksi (snapshot yang tidak berubah), melacak stok produk jadi dalam lapisan FIFO per gudang yang ikut berpindah bersama transfer, dan menampilkannya di menu baru "HPP Produk Jadi" (daftar + detail) dengan HPP Acuan rata-rata tertimbang.

**Architecture:** Dua tabel baru (`stok_lapisan`, `stok_lapisan_pemakaian`) diubah hanya oleh `LapisanBiayaService`, yang dipanggil dari `StokService::post` (transaksi dan `lockForUpdate` yang sama) khusus produk bertipe `produk_jadi`. Biaya batch dihitung `BatchBiayaService` saat Release (simpan HPP bahan) dan Selesai (snapshot per output). Konteks yang tidak bisa disimpulkan dari `referensi_tipe` (batch, item transfer) dikirim lewat DTO `LapisanKonteks`.

**Tech Stack:** Laravel 13 / PHP 8.3, Eloquent, yajra DataTables, Blade + Alpine + Tailwind 4, Spatie permission, PHPUnit (SQLite in-memory; produksi PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-03-hpp-produk-jadi-fifo-design.md`

## Global Constraints

- Semua mutasi stok tetap lewat `StokService`; tidak boleh update `stok`/`kartu_stok` langsung. Lapisan diubah di transaksi yang sama dengan mutasi (galat membatalkan keduanya).
- FIFO hanya untuk produk `tipe = 'produk_jadi'`. Bahan dan kemasan tidak tersentuh.
- Urutan FIFO: `tanggal_produksi` naik, lalu `seq` naik. `qty_sisa` tidak boleh negatif.
- HPP disimpan `decimal(18,4)`, dikali qty tanpa dibulatkan, dibulatkan 2 desimal hanya pada nilai rupiah akhir / tampilan.
- Layar Stok & Mutasi (`StokController`, kolom HPP dan Nilai Stok produk jadi) **tidak diubah**.
- Migrasi dan query portabel PostgreSQL + SQLite. Tidak ada `ILIKE`, JSON operator khusus, atau `lockForUpdate` yang bergantung vendor.
- `Model::preventLazyLoading` aktif di test: eager-load semua relasi yang dipakai view/service.
- Galat bisnis memakai subclass `App\Exceptions\DomainException`. Fitur ini tidak boleh memblokir pergerakan stok yang sebelumnya boleh jalan.
- Permission baru: `stok.hpp_produk_jadi.view`, didaftarkan di `PermissionCatalogService` **dan** `PermissionSeeder`, plus migrasi untuk DB yang sudah jalan. Default hanya Manager (bypass `Gate::before`).
- Data menu dibatasi gudang yang boleh diakses pengguna (`LocationScopeService`), seperti `StokController::data`.
- Tanpa feature flag runtime. Rollback = deploy ulang image sebelumnya; `down()` migrasi menghapus tabel lapisan.
- Commit tanpa trailer `Co-Authored-By` atau atribusi Claude (aturan `~/.claude/CLAUDE.md`).
- Setelah mengubah kode: `graphify update .`

## Review Focus

Kasus yang tidak disebut eksplisit di spec tetapi paling mungkin merusak. Tiap baris punya test di task pemiliknya.

1. **Keluar melebihi total lapisan di gudang `allow_negative_stock`** (Task 3): tidak boleh error, tidak boleh `qty_sisa` negatif; sisa tak bertaut dicatat sebagai pemakaian tanpa lapisan. Masuk berikutnya menutup defisit dulu (qty lapisan baru dikurangi defisit) sehingga invarian `Σ qty_sisa = max(saldo, 0)` tetap benar.
2. **Transfer diterima dengan `qty_baik = 0` (semua rusak) atau `qty_baik` pecahan** (Task 5): tidak membuat lapisan kosong; jumlah lapisan hasil terima persis `qty_baik` (sisa pembulatan ke lapisan terakhir).
3. **Batch Selesai dengan semua output `qty_baik = 0`** (Task 4): tidak ada pembagian dengan nol, tidak ada lapisan, biaya batch tetap tersimpan, `hpp_snapshot` tetap null.
4. **Bahan resep tanpa HPP (0) atau `alokasi_bahan.hpp_satuan` null saat Selesai** (Task 4): batch tetap bisa Selesai; `biaya_lengkap = false` atau `biaya_estimasi = true`; tidak ada biaya 0 yang tampak lengkap.
5. **Pengguna dengan scope gudang terbatas dan produk tanpa lapisan** (Task 8-9): total, HPP Acuan, dan riwayat hanya dari gudang yang boleh diakses; produk tanpa stok menampilkan "—" dan halaman kosong, bukan 500; produk non-`produk_jadi` di URL detail menghasilkan 404.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `database/migrations/2026_12_03_000001_create_stok_lapisan_tables.php` (baru) | Tabel `stok_lapisan`, `stok_lapisan_pemakaian`; kolom baru di `batch_produksi_outputs`, `alokasi_bahan`, `batch_produksi`, `requests` |
| `database/migrations/2026_12_03_000002_add_stok_hpp_produk_jadi_view_permission.php` (baru) | Membuat permission di DB yang sudah jalan |
| `database/migrations/2026_12_03_000003_backfill_saldo_awal_lapisan.php` (baru) | Memanggil `SaldoAwalLapisanService` dan `BatchBiayaService::backfillBatchRelease` |
| `app/Models/StokLapisan.php`, `app/Models/StokLapisanPemakaian.php` (baru) | Model Eloquent kedua tabel |
| `app/Services/Stok/LapisanKonteks.php` (baru) | DTO konteks mutasi (batch / transfer) |
| `app/Services/Stok/LapisanBiayaService.php` (baru) | Satu-satunya yang menulis lapisan dan pemakaian; FIFO, restore, HPP Acuan |
| `app/Services/Stok/BatchBiayaService.php` (baru) | Biaya batch, snapshot per output, backfill batch Release |
| `app/Services/Stok/SaldoAwalLapisanService.php` (baru) | Membuat lapisan `saldo_awal` dari saldo `stok` produk jadi (idempotent) |
| `app/Console/Commands/RekonsiliasiLapisanCommand.php` (baru) | Laporan selisih lapisan vs `stok` |
| `app/Http/Controllers/HppProdukJadiController.php` (baru) | Halaman daftar, detail, dan JSON DataTables |
| `resources/views/stok/hpp-produk-jadi/index.blade.php`, `show.blade.php` (baru) | Tampilan menu |
| `app/Services/StokService.php`, `TransferService.php`, `app/Http/Controllers/BatchController.php` (ubah) | Hook lapisan |
| `routes/web.php`, `resources/views/components/app-layout.blade.php`, `PermissionCatalogService.php`, `PermissionSeeder.php` (ubah) | Route, navigasi, permission |
| `tests/Feature/HppProdukJadi/*Test.php` (baru) | Test per task |

---

### Task 1: Skema dan model

**Files:**
- Create: `database/migrations/2026_12_03_000001_create_stok_lapisan_tables.php`, `app/Models/StokLapisan.php`, `app/Models/StokLapisanPemakaian.php`
- Test: `tests/Feature/HppProdukJadi/SkemaLapisanTest.php`

**Interfaces:**
- Produces: tabel `stok_lapisan(id, produk_id, gudang_id, batch_id null, sumber, tanggal_produksi date, qty_awal dec(18,4), qty_sisa dec(18,4), hpp_satuan dec(18,4), timestamps)`; `stok_lapisan_pemakaian(id, lapisan_id null, kartu_stok_id, qty dec(18,4), hpp_satuan dec(18,4) null, transfer_item_id null, dipulihkan_pada timestamp null, timestamps)`; kolom `batch_produksi_outputs.hpp_snapshot` (18,4 null), `alokasi_bahan.hpp_satuan` (18,4 null), `batch_produksi.biaya_bahan_resep` / `biaya_bahan_tambahan` (18,4 null), `batch_produksi.biaya_lengkap` (bool null), `batch_produksi.biaya_estimasi` (bool default false), `requests.is_bahan_tambahan` (bool default false). Model `StokLapisan` (relasi `produk`, `gudang`, `batch`, `pemakaian`; scope `scopeFifo($q)` = urut `tanggal_produksi`, `seq`; konstanta `SUMBER = ['batch','transfer','saldo_awal','penyesuaian']`), model `StokLapisanPemakaian` (relasi `lapisan`, `kartuStok`, `transferItem`).
- Catatan: `id` autoincrement berfungsi sebagai `seq` di spec (tidak ada kolom `seq` terpisah); `scopeFifo` mengurutkan `tanggal_produksi` lalu `id`.

- [ ] **Step 1: Catat baseline.** Jalankan `php artisan test` dan simpan nama 3 test yang gagal sebelum perubahan (kegagalan lama yang tidak terkait; jangan diperbaiki di plan ini).
- [ ] **Step 2: Tulis test gagal** `test_tabel_dan_kolom_lapisan_ada`: `Schema::hasTable('stok_lapisan')`, `hasColumns('stok_lapisan', ['produk_id','gudang_id','batch_id','sumber','tanggal_produksi','qty_awal','qty_sisa','hpp_satuan'])`, `hasColumns('stok_lapisan_pemakaian', ['lapisan_id','kartu_stok_id','qty','hpp_satuan','transfer_item_id'])`, `hasColumn('batch_produksi_outputs','hpp_snapshot')`, `hasColumn('alokasi_bahan','hpp_satuan')`, `hasColumns('batch_produksi', ['biaya_bahan_resep','biaya_bahan_tambahan','biaya_lengkap','biaya_estimasi'])`, `hasColumn('requests','is_bahan_tambahan')`. Tambah `test_scope_fifo_mengurutkan_tanggal_produksi_lalu_urutan_buat`: buat tiga lapisan (tanggal 2026-01-05 id-pertama, 2026-01-01, 2026-01-05 id-kedua) dan assert urutan `[2026-01-01, 2026-01-05 pertama, 2026-01-05 kedua]`.
- [ ] **Step 3: Jalankan** `php artisan test --filter=SkemaLapisanTest`. Expected: FAIL (tabel belum ada).
- [ ] **Step 4: Implementasi** migrasi (indeks `(produk_id, gudang_id, tanggal_produksi)` dan `(batch_id)` pada `stok_lapisan`, `transfer_item_id` dan `lapisan_id` pada pemakaian; `down()` menghapus tabel dan kolom) dan dua model (`$fillable`, cast decimal 4 sebagai string tidak dipakai: cast `float` agar aritmetika tidak kehilangan presisi di PHP).
- [ ] **Step 5: Jalankan** `php artisan test --filter=SkemaLapisanTest`. Expected: PASS.
- [ ] **Step 6: Commit** `git add database app/Models tests/Feature/HppProdukJadi && git commit -m "feat(hpp-produk-jadi): skema lapisan FIFO dan kolom snapshot biaya batch"`

---

### Task 2: Permission

**Files:**
- Modify: `app/Services/Authorization/PermissionCatalogService.php` (grup stok, dekat baris 201-206), `database/seeders/PermissionSeeder.php` (daftar permission baris 24; tidak diberikan ke role non-manager)
- Create: `database/migrations/2026_12_03_000002_add_stok_hpp_produk_jadi_view_permission.php` (pola sama dengan `2026_11_26_000001_add_purchasing_edit_invoice_eta_permission.php`, tanpa grant ke role)
- Test: `tests/Feature/HppProdukJadi/HppProdukJadiPermissionTest.php`

**Interfaces:**
- Produces: permission `stok.hpp_produk_jadi.view` (label katalog: "Lihat HPP Produk Jadi (Snapshot Batch & FIFO)").

- [ ] **Step 1: Tulis test gagal**: `test_permission_terdaftar_di_seeder_dan_katalog` (permission ada di DB setelah `$this->seed()`, dan `PermissionCatalogService` memuatnya), `test_hanya_manager_punya_akses_default`: manager `can(...)` true; user `purchasing@`, `gudang@`, `operasional@`, `fulfillment@heavenscent.id` false.
- [ ] **Step 2: Jalankan** `php artisan test --filter=HppProdukJadiPermissionTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** ketiga file di atas. Pastikan katalog dan seeder sama persis (aturan proyek).
- [ ] **Step 4: Jalankan** test itu plus `php artisan test --filter=CustomRoleManagementTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): permission stok.hpp_produk_jadi.view`

---

### Task 3: LapisanBiayaService: masuk penyesuaian, keluar FIFO, hook StokService

**Files:**
- Create: `app/Services/Stok/LapisanKonteks.php`, `app/Services/Stok/LapisanBiayaService.php`
- Modify: `app/Services/StokService.php` (konstruktor + `masuk`, `keluar`, `post`), semua tempat yang membuat `new StokService` (cari dengan `grep -rn "new StokService" app tests`)
- Test: `tests/Feature/HppProdukJadi/LapisanFifoTest.php`

**Interfaces:**
- Produces `final readonly class LapisanKonteks` (namespace `App\Services\Stok`) dengan properti publik `string $jenis` (`'batch'|'transfer_kirim'|'transfer_terima'|'transfer_batal'`), `?int $batchId`, `?float $hppSnapshot`, `?string $tanggalProduksi`, `?int $transferItemId`, `?float $qtyDikirim`, dan konstruktor statis: `batch(int $batchId, float $hppSnapshot, string $tanggalProduksi)`, `transferKirim(int $transferItemId)`, `transferTerima(int $transferItemId, float $qtyDikirim)`, `transferBatal(int $transferItemId)`.
- Produces `LapisanBiayaService`:
  - `catatMasuk(KartuStok $kartu, float $saldoSebelum, ?LapisanKonteks $konteks = null): void`
  - `catatKeluar(KartuStok $kartu, ?LapisanKonteks $konteks = null): void`
  - `hppAcuan(int $produkId, ?array $gudangIds): ?float` (null bila total sisa 0; `null` pada `$gudangIds` = semua gudang)
  - `totalSisa(int $produkId, ?array $gudangIds): float`
  - `rataTertimbangGudang(int $produkId, int $gudangId): ?float`
- Mengubah signature: `StokService::masuk(..., ?Carbon $tanggal = null, ?LapisanKonteks $lapisan = null): KartuStok`, sama untuk `keluar`; `post` menerima `?LapisanKonteks $lapisan` dan, setelah `KartuStok::create`, memanggil `catatMasuk`/`catatKeluar` hanya bila produk bertipe `produk_jadi`. `pindah` dan `setAbsolut` tidak berubah signature (`setAbsolut` lewat `post` dengan `referensi_tipe = mutasi_manual`).
- Aturan di service ini (cabang `batch` dan `transfer_*` diisi Task 4-5; di task ini konteks null atau cabang tersebut melempar `LogicException('belum didukung')`):
  - Masuk tanpa konteks (mutasi manual, opname surplus, referensi lain) = lapisan `penyesuaian`, `tanggal_produksi` = hari ini, HPP = `rataTertimbangGudang`; bila gudang tanpa lapisan, HPP BOM saat ini (`StokService::resolveHppMap([$produkId])`).
  - Defisit: `defisit = max(0, -$saldoSebelum)`; `qtyLapisan = qty - defisit`; bila ≤ 0 tidak ada lapisan.
  - Keluar: ambil lapisan gudang dengan `qty_sisa > 0` urut `scopeFifo` dengan `lockForUpdate`, kurangi, tulis satu `StokLapisanPemakaian` per lapisan tersentuh (`kartu_stok_id`, `qty`, `hpp_satuan` lapisan, `transfer_item_id` bila konteks `transfer_kirim`). Sisa qty yang tak tertutup lapisan ditulis sebagai pemakaian dengan `lapisan_id = null`, `hpp_satuan = null`.

- [ ] **Step 1: Tulis test gagal** (`LapisanFifoTest`, seed + manager login, produk `GOH-P50`, gudang operasional dan fulfillment):
  - `test_mutasi_manual_masuk_membuat_lapisan_penyesuaian_dengan_hpp_bom`: `masuk` 10 pcs (mutasi_manual) ke gudang kosong → satu lapisan `sumber=penyesuaian`, `qty_sisa=10`, `hpp_satuan` = `resolveHppMap([produk])[produk]` (assertEqualsWithDelta 0.0001).
  - `test_keluar_menghabiskan_lapisan_tertua_dulu`: buat lapisan A (tanggal 2026-01-01, qty 5, hpp 1000) dan B (2026-02-01, qty 5, hpp 1200) langsung lewat model + `stok` diatur 10 lewat insert; `keluar` 7 → A `qty_sisa=0`, B `qty_sisa=3`; dua baris pemakaian (5@1000, 2@1200).
  - `test_penyesuaian_masuk_memakai_rata_tertimbang_gudang`: lapisan 4@1000 dan 6@2000 ada; `masuk` 10 → lapisan baru `hpp_satuan = 1600.0000`.
  - `test_invarian_total_sisa_sama_dengan_saldo_setelah_rangkaian_mutasi`: serangkaian `masuk`/`keluar`/`setAbsolut` (naik, turun) → `Σ qty_sisa == StokService::saldo()`.
  - Review Focus 1: `test_gudang_negatif_tidak_melempar_dan_tidak_ada_qty_sisa_negatif`: set `allow_negative_stock = true` pada gudang, saldo 3 (lapisan 3), `keluar` 5 → tidak melempar, lapisan 0, ada pemakaian `lapisan_id=null qty=2`, tidak ada `qty_sisa < 0`; lalu `masuk` 10 → saldo 8, lapisan baru `qty_awal = 8` (10 dikurangi defisit 2), invarian `Σ qty_sisa == 8`.
  - `test_produk_bahan_tidak_membuat_lapisan`: `masuk` bahan `ALK-01` → `StokLapisan::count()` tidak bertambah.
- [ ] **Step 2: Jalankan** `php artisan test --filter=LapisanFifoTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** `LapisanKonteks`, `LapisanBiayaService`, dan perubahan `StokService` (injeksi konstruktor `LapisanBiayaService`; perbaiki semua `new StokService`). Cek tipe produk dengan satu query ringan di `post`, bukan lazy relation.
- [ ] **Step 4: Jalankan** `php artisan test --filter=LapisanFifoTest`, lalu seluruh `php artisan test` dan bandingkan dengan baseline Task 1 (tidak ada kegagalan baru; banyak test lama memakai `setAbsolut` produk jadi dan kini membuat lapisan `penyesuaian`).
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): lapisan FIFO di StokService untuk produk jadi`

---

### Task 4: Biaya batch dan snapshot

**Files:**
- Create: `app/Services/Stok/BatchBiayaService.php`
- Modify: `app/Http/Controllers/BatchController.php` (`release` baris ~381-413, `complete` ~416-539, `adjustBahan` ~608-737), `app/Services/Stok/LapisanBiayaService.php` (cabang `batch`), model `BatchProduksiOutput` / `AlokasiBahan` / `BatchProduksi` / `StockRequest` (`$fillable` dan cast kolom baru)
- Test: `tests/Feature/HppProdukJadi/BatchBiayaSnapshotTest.php`

**Interfaces:**
- Consumes: `StokService::resolveHppMap(array $produkIds): array<int,float>`, `LapisanKonteks::batch(...)`.
- Produces `BatchBiayaService`:
  - `simpanHppBahanSaatRelease(BatchProduksi $batch): void` — isi `alokasi_bahan.hpp_satuan` (alokasi `aktif`) dari `resolveHppMap(bahanIds)` (satu panggilan).
  - `hitung(BatchProduksi $batch, array $qtyBaikPerOutput): HasilBiayaBatch` dengan `HasilBiayaBatch` (value object di file yang sama atau `App\Services\Stok\HasilBiayaBatch`): `float $biayaBahanResep`, `float $biayaBahanTambahan`, `bool $lengkap`, `bool $estimasi`, `array<int,float|null> $hppSnapshotPerOutput` (key = `batch_produksi_outputs.id`).
  - `backfillBatchRelease(): int` — untuk batch `status = 'release'` yang `alokasi_bahan.hpp_satuan` masih null: isi dari `resolveHppMap` dan set `biaya_estimasi = true`; kembalikan jumlah batch; idempotent.
- Aturan `hitung` (spec, bagian Biaya batch):
  - `biayaBahanResep = Σ qty_dialokasikan × hpp_satuan` atas alokasi berstatus bukan `dibatalkan`. Bila `hpp_satuan` null: pakai `resolveHppMap` saat ini dan `estimasi = true`.
  - `biayaBahanTambahan = Σ qty_baik item transfer berjenis `pemenuhan_request_bahan` berstatus `selesai` dari request bahan tambahan batch × HPP bahan saat ini`. Request bahan tambahan = `requests.is_bahan_tambahan = true` ATAU id request tercantum di `metadata.request_id` audit `adjust_bahan` batch itu (data lama; baca di PHP, bukan operator JSON DB). `adjustBahan` mulai sekarang mengisi `is_bahan_tambahan = true` pada request yang dibuatnya (dalam transaksi yang sama).
  - `lengkap = false` bila ada bahan (resep atau tambahan) dengan HPP 0.
  - Total dibagi `Σ qty_baik` semua output. Multi-output: bagian per output ∝ `qty_rencana_output × Σ(qty_per_unit BOM × hpp_satuan bahan)`; output `qty_baik = 0` tidak dapat bagian dan bagiannya dibagi ulang proporsional ke output lain; `hpp_snapshot = bagian ÷ qty_baik_output` (4 desimal). Bila `Σ qty_baik = 0`: semua snapshot null, biaya tetap dikembalikan.
- `BatchController::release` memanggil `simpanHppBahanSaatRelease` di dalam transaksi sebelum loop `keluar`. `complete` memanggil `hitung`, mengisi `batch_produksi_outputs.hpp_snapshot` dan kolom biaya batch, lalu memanggil `masuk(..., lapisan: LapisanKonteks::batch($batch->id, $hpp, $tanggal))` per output (jalur single-output lama tanpa baris output memakai snapshot batch dan `batch->produk_id`). `tanggal_produksi` = tanggal `waktu_selesai` (hari ini).
- `LapisanBiayaService::catatMasuk` cabang `batch`: satu lapisan `sumber=batch` dengan `batch_id`, `hpp_satuan = hppSnapshot`, `qty_awal = qty - defisit`.

- [ ] **Step 1: Tulis test gagal** (`BatchBiayaSnapshotTest`; pola setup dari `MultiOutputBatchProductionTest` dan `BatchAdjustBahanTest`):
  - `test_release_menyimpan_hpp_bahan_di_alokasi`: setelah release, tiap `alokasi_bahan.hpp_satuan` = HPP bahan saat itu; ubah harga bahan sesudahnya, nilai tersimpan tidak berubah.
  - `test_selesai_menyimpan_snapshot_dan_lapisan_batch`: batch 10 pcs, qty_baik 8, qty_rusak 2, HPP bahan diketahui → `hpp_snapshot = biaya_total / 8`, lapisan `sumber=batch qty_awal=8 hpp_satuan=hpp_snapshot` di gudang operasional; `biaya_lengkap = true`, `biaya_estimasi = false`.
  - `test_snapshot_tidak_berubah_saat_harga_bahan_berubah_setelah_selesai`.
  - `test_multi_output_membagi_biaya_proporsional_bom`: dua output dengan BOM standar beda; Σ(`hpp_snapshot × qty_baik`) = `biaya_bahan_resep + biaya_bahan_tambahan` (delta 0.01).
  - `test_bahan_tambahan_dari_request_adjust_bahan_dihitung_sekali`: lakukan `adjustBahan`, penuhi dan terima transfernya (selesai), lalu complete → `biaya_bahan_tambahan = qty_baik_item × HPP`; request bahan biasa (bukan tambahan) tidak ikut.
  - `test_bahan_tambahan_lama_terdeteksi_dari_audit_adjust_bahan`: request tanpa `is_bahan_tambahan` tapi ada audit `adjust_bahan` dengan `request_id` → ikut dihitung.
  - Review Focus 3: `test_semua_output_rusak_tidak_membuat_snapshot_atau_lapisan`: `qty_baik = 0`, `qty_rusak = qty_rencana` → complete sukses, `hpp_snapshot` null, `StokLapisan` tidak bertambah, kolom biaya batch terisi.
  - Review Focus 4: `test_bahan_tanpa_hpp_menandai_biaya_tidak_lengkap` (HPP bahan 0 → `biaya_lengkap = false`, complete tetap sukses) dan `test_alokasi_tanpa_hpp_satuan_memakai_hpp_saat_selesai_dan_ditandai_estimasi` (set `hpp_satuan = null` sebelum complete → `biaya_estimasi = true`, tidak melempar).
  - `test_backfill_batch_release_mengisi_hpp_dan_menandai_estimasi`: batch `release` tanpa `hpp_satuan` → `backfillBatchRelease()` mengembalikan 1, kolom terisi, `biaya_estimasi = true`; panggilan kedua mengembalikan 0.
- [ ] **Step 2: Jalankan** `php artisan test --filter=BatchBiayaSnapshotTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** `BatchBiayaService`, `HasilBiayaBatch`, perubahan `BatchController` (release/complete/adjustBahan), cabang `batch` di `LapisanBiayaService`, `$fillable`/cast model.
- [ ] **Step 4: Jalankan** `php artisan test --filter=BatchBiayaSnapshotTest`, lalu `php artisan test --filter="Batch|MultiOutput|ProductionFlow"`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): snapshot biaya batch dan lapisan dari hasil produksi`

---

### Task 5: Lapisan ikut transfer (kirim, terima, batal)

**Files:**
- Modify: `app/Services/TransferService.php` (`ship` baris ~232-280, `receive` ~287-391, `executeCancellation` ~180-226), `app/Services/Stok/LapisanBiayaService.php` (cabang `transfer_*`)
- Test: `tests/Feature/HppProdukJadi/TransferLapisanTest.php`

**Interfaces:**
- Consumes: `LapisanKonteks::transferKirim(int $transferItemId)`, `::transferTerima(int $transferItemId, float $qtyDikirim)`, `::transferBatal(int $transferItemId)`.
- Perubahan pemanggilan di `TransferService`: `ship` → `keluar(..., lapisan: LapisanKonteks::transferKirim($item->id))`; `receive` → `masuk(..., lapisan: LapisanKonteks::transferTerima($item->id, (float) $item->qty_dikirim))` dengan qty `qty_baik`; `executeCancellation` (hanya cabang `wasInTransit`) → `masuk(..., lapisan: LapisanKonteks::transferBatal($item->id))`. Argumen posisi `tanggal` diberi `null` atau dipakai named argument.
- Aturan di `LapisanBiayaService` (semua hanya untuk produk jadi):
  - `transfer_kirim`: FIFO seperti Task 3, pemakaian membawa `transfer_item_id`.
  - `transfer_terima`: baca pemakaian item itu (`transfer_item_id`, `lapisan_id` tidak null). Buat lapisan baru di gudang tujuan per pemakaian: `sumber=transfer`, `batch_id`, `tanggal_produksi`, `hpp_satuan` dari lapisan asal; `qty_awal = pemakaian.qty × faktor`, `faktor = (qty - defisit) ÷ qtyDikirim`; lapisan terakhir mengambil sisa agar Σ persis `qty - defisit` (pembulatan 4 desimal). Pemakaian tanpa lapisan (`lapisan_id` null) diabaikan. Bila item tidak punya pemakaian sama sekali (transfer In Transit sebelum rilis): satu lapisan `saldo_awal` dengan HPP BOM saat ini.
  - `transfer_batal`: tambahkan kembali `qty` tiap pemakaian ke `qty_sisa` lapisan asalnya (lapisan dikunci); tidak ada pemakaian → lapisan `saldo_awal` di gudang asal dengan HPP BOM saat itu. Pemakaian yang dipulihkan tetap tersimpan, tetapi ditandai agar tidak dihitung ulang (isi kolom `dipulihkan_pada`, dibuat di Task 1) dan tidak muncul di riwayat keluar.
  - `ship` tanpa `gudang_asal_id` tidak mengonsumsi apa pun (tidak ada pengurangan stok); `receive`-nya membuat satu lapisan `saldo_awal` dengan HPP BOM saat ini. (Keputusan builder dari "Dibiarkan ke builder" di spec.)

- [ ] **Step 1: Tulis test gagal** (`TransferLapisanTest`; transfer dibuat lewat `TransferService::create/ship/receive` seperti di test transfer yang ada):
  - `test_kirim_mengonsumsi_fifo_dan_terima_membawa_batch_hpp_dan_tanggal_asli`: gudang asal punya A(5@1000, 2026-01-01) dan B(5@1200, 2026-02-01); kirim 7, terima baik 7 → di gudang tujuan lapisan `transfer` 5@1000 (tanggal 2026-01-01, batch A) dan 2@1200 (tanggal 2026-02-01, batch B); asal: B `qty_sisa=3`.
  - `test_terima_sebagian_rusak_menskalakan_lapisan`: kirim 10 (komposisi 6@1000 + 4@1200), baik 5 rusak 5 → total lapisan tujuan 5 persis; Σ nilai = hasil skala; `Σ qty_sisa` tujuan = `stok` tujuan.
  - Review Focus 2: `test_terima_semua_rusak_tidak_membuat_lapisan` (qty_baik 0) dan `test_terima_pecahan_menjumlah_tepat_qty_baik` (qty_baik pecahan, mis. 3.3333 dari komposisi tiga lapisan; Σ == qty_baik).
  - `test_batal_saat_in_transit_memulihkan_lapisan_asal`: kirim 7 lalu cancel → A dan B kembali 5 dan 5; invarian lapisan asal = stok asal; pemakaian tidak muncul di riwayat keluar.
  - `test_transfer_in_transit_sebelum_rilis_membuat_lapisan_saldo_awal_saat_terima`: kirim lewat `stok` langsung (tanpa pemakaian) → terima membuat lapisan `saldo_awal` HPP BOM; dan versi batal membuat `saldo_awal` di asal.
  - `test_transfer_bahan_baku_tidak_menyentuh_lapisan`.
- [ ] **Step 2: Jalankan** `php artisan test --filter=TransferLapisanTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** cabang `transfer_*` dan tiga perubahan `TransferService`.
- [ ] **Step 4: Jalankan** `php artisan test --filter="TransferLapisanTest|Transfer|Request"`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): lapisan FIFO ikut transfer kirim, terima, dan batal`

---

### Task 6: Saldo awal dan migrasi data

**Files:**
- Create: `app/Services/Stok/SaldoAwalLapisanService.php`, `database/migrations/2026_12_03_000003_backfill_saldo_awal_lapisan.php`
- Test: `tests/Feature/HppProdukJadi/SaldoAwalLapisanTest.php`

**Interfaces:**
- Produces `SaldoAwalLapisanService::jalankan(): int` — untuk tiap `stok` produk `produk_jadi` dengan `qty_saat_ini > 0` dan selisih positif terhadap `Σ qty_sisa` lapisan gudang itu, buat lapisan `saldo_awal` (`qty_awal = selisih`, `hpp_satuan` dari `StokService::resolveHppMap`, `tanggal_produksi` = hari ini, `batch_id` null); kembalikan jumlah lapisan dibuat. Idempotent: jalan kedua mengembalikan 0.
- Migrasi memanggil `app(SaldoAwalLapisanService::class)->jalankan()` dan `app(BatchBiayaService::class)->backfillBatchRelease()` dalam satu `up()`; `down()` kosong (tabel dihapus oleh migrasi Task 1).

- [ ] **Step 1: Tulis test gagal**:
  - `test_membuat_lapisan_saldo_awal_dari_stok_yang_ada`: isi `stok` produk jadi 290 di dua gudang lewat insert langsung (tanpa lapisan) → `jalankan()` mengembalikan 2; tiap lapisan `sumber=saldo_awal`, `qty_sisa` = saldo, HPP = HPP BOM; `Σ qty_sisa == stok`.
  - `test_idempotent`: panggilan kedua mengembalikan 0 dan tidak menambah lapisan.
  - `test_hanya_menambal_selisih`: stok 10 dengan lapisan 6 → lapisan `saldo_awal` baru `qty_awal = 4`.
  - `test_bahan_baku_dan_saldo_nol_diabaikan`.
- [ ] **Step 2: Jalankan** `php artisan test --filter=SaldoAwalLapisanTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** service dan migrasi. Satu query agregasi untuk saldo lapisan per gudang (tidak N+1).
- [ ] **Step 4: Jalankan** `php artisan test --filter=SaldoAwalLapisanTest`, lalu `php artisan test` penuh. Expected: tidak ada kegagalan baru dibanding baseline.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): saldo awal lapisan dan backfill batch release`

---

### Task 7: Perintah rekonsiliasi

**Files:**
- Create: `app/Console/Commands/RekonsiliasiLapisanCommand.php`
- Test: `tests/Feature/HppProdukJadi/RekonsiliasiLapisanTest.php`

**Interfaces:**
- Produces perintah `php artisan stok:rekonsiliasi-lapisan`: untuk tiap (produk jadi, gudang) bandingkan `max(stok.qty_saat_ini, 0)` dengan `Σ qty_sisa`; cetak tabel (SKU, gudang, saldo, Σ lapisan, selisih) untuk yang tidak cocok, plus jumlah pemakaian `lapisan_id` null yang belum terpulihkan; exit code 0 bila semua cocok, 1 bila ada selisih. Hanya melaporkan, tidak memperbaiki.

- [ ] **Step 1: Tulis test gagal**: `test_exit_0_saat_cocok` (mutasi normal via `StokService`), `test_exit_1_dan_menampilkan_selisih_saat_lapisan_tidak_cocok` (ubah `qty_sisa` langsung; `artisan('stok:rekonsiliasi-lapisan')->assertExitCode(1)->expectsOutputToContain(<SKU>)`), `test_gudang_negatif_dibandingkan_dengan_nol` (saldo -2, lapisan 0 → cocok).
- [ ] **Step 2: Jalankan** `php artisan test --filter=RekonsiliasiLapisanTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** command (auto-discovered dari `app/Console/Commands`; cek pola `ImportStampsBomCommand` untuk signature).
- [ ] **Step 4: Jalankan** test itu. Expected: PASS.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): perintah rekonsiliasi lapisan vs stok`

---

### Task 8: Menu: halaman daftar

**Files:**
- Create: `app/Http/Controllers/HppProdukJadiController.php`, `resources/views/stok/hpp-produk-jadi/index.blade.php`
- Modify: `routes/web.php` (grup baru dekat blok Stok, baris ~126-146), `resources/views/components/app-layout.blade.php` (grup Stok ~295-310: tambah permission ke `@canany` dan satu `x-nav-item`, `:active="request()->routeIs('stok.hpp-produk-jadi.*')"`)
- Test: `tests/Feature/HppProdukJadi/HppProdukJadiMenuTest.php`

**Interfaces:**
- Consumes: `LapisanBiayaService::hppAcuan`, `totalSisa`; cara `StokController::data` (baris ~75-250) mendapatkan `$allowedGudangIds` dari `LocationScopeService`.
- Produces route (middleware `can:stok.hpp_produk_jadi.view`, prefix `stok/hpp-produk-jadi`, nama `stok.hpp-produk-jadi.*`): `index` (GET `/`), `data` (GET `data`), `show` (GET `{produk}`), `masuk-data` (GET `{produk}/masuk`), `keluar-data` (GET `{produk}/keluar`). Controller: `index()`, `data(Request): JsonResponse`, `show(Produk)`, `masukData(Request, Produk)`, `keluarData(Request, Produk)` (dua terakhir di Task 9).
- `data` mengembalikan semua produk `produk_jadi` aktif: `sku`, `nama`, `total_stok` (Σ `qty_sisa` gudang yang boleh diakses, format `NumberHelper::formatQty`), `hpp_acuan` (2 desimal `Rp x.xxx,xx`, "—" bila `null`), `peringatan` (jumlah batch `biaya_lengkap = false` atau `biaya_estimasi = true` yang masih punya sisa), `action` (link detail). Satu query agregasi per halaman, bukan per baris. Halaman memakai `x-page-header`, `x-card class="tbl-modern"` dan DataTables seperti `stok/index.blade.php`; teks UI Indonesia, termasuk keterangan bahwa HPP Acuan = rata-rata tertimbang sisa stok.

- [ ] **Step 1: Tulis test gagal**:
  - `test_manager_melihat_daftar_dengan_total_dan_hpp_acuan`: lapisan 4@1000 dan 6@2000 (gudang A) → JSON `data` produk itu: `total_stok` "10 pcs"-setara (cocokkan format `NumberHelper`), `hpp_acuan` "Rp 1.600,00".
  - `test_role_tanpa_permission_ditolak`: user `gudang@heavenscent.id` GET index dan data → 403; setelah `givePermissionTo('stok.hpp_produk_jadi.view')` → 200.
  - Review Focus 5: `test_scope_gudang_membatasi_total_dan_hpp_acuan` (user dengan akses satu gudang melihat total/HPP hanya dari gudang itu; role non-manager diberi permission) dan `test_produk_tanpa_stok_menampilkan_strip`.
  - `test_nav_item_hanya_tampil_untuk_pemilik_permission`.
- [ ] **Step 2: Jalankan** `php artisan test --filter=HppProdukJadiMenuTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** route, controller (`index`, `data`), view dan nav.
- [ ] **Step 4: Jalankan** `php artisan test --filter="HppProdukJadiMenuTest|BladeUiPrd24AlignmentTest|DesignSystem"`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): menu HPP Produk Jadi, halaman daftar`

---

### Task 9: Menu: halaman detail produk

**Files:**
- Modify: `app/Http/Controllers/HppProdukJadiController.php` (`show`, `masukData`, `keluarData`)
- Create: `resources/views/stok/hpp-produk-jadi/show.blade.php`
- Test: `tests/Feature/HppProdukJadi/HppProdukJadiDetailTest.php`

**Interfaces:**
- `show(Produk $produk)`: 404 bila `tipe !== 'produk_jadi'`; kartu ringkasan (total stok, HPP Acuan, peringatan) dan dua tabel DataTables.
- `masukData` (Riwayat Produksi), satu baris per output batch Selesai dengan `hpp_snapshot` terisi untuk produk itu, ditambah satu baris per lapisan `saldo_awal` / `penyesuaian` produk itu: `tanggal_produksi`, `kode_batch` (atau "Saldo awal" / "Penyesuaian"), `stok_hasil` (`qty_baik` atau `qty_awal`), `sisa` (Σ `qty_sisa` lapisan dengan `batch_id` yang sama dan produk itu, hanya gudang yang boleh diakses), `hpp_snapshot` (2 desimal), `gudang` (gudang yang masih menyimpan sisa), lencana "estimasi" bila `batch.biaya_estimasi`, lencana "biaya tidak lengkap" bila `biaya_lengkap = false`. Urut `tanggal_produksi` lalu id.
- `keluarData` (Riwayat Keluar), dari `stok_lapisan_pemakaian` (kecuali `dipulihkan_pada` terisi dan baris `lapisan_id` null) join `kartu_stok` dan lapisan: `tanggal` kartu stok, `referensi` (tipe + nomor, link bila transfer/mutasi memakai pola `StokController::formatReferenceLink`), `qty`, `batch` / asal lapisan, `hpp_satuan`, `nilai` = `qty × hpp_satuan` dibulatkan 2 desimal di akhir; dibatasi gudang lapisan yang boleh diakses. Semua relasi di-eager-load atau di-join (preventLazyLoading).

- [ ] **Step 1: Tulis test gagal**:
  - `test_riwayat_produksi_menampilkan_batch_hpp_snapshot_dan_sisa`: dua batch selesai (dibuat lewat flow nyata Task 4), sebagian dikirim lewat transfer → baris batch tertua `sisa` berkurang lebih dulu; `hpp_snapshot` format `Rp x,xx`.
  - `test_riwayat_keluar_mengikuti_fifo_dan_menampilkan_batch_dan_hpp_terpakai`: kirim 7 dari A(5)+B(5) → dua baris (5 dari A, 2 dari B) dengan HPP masing-masing.
  - `test_transfer_batal_tidak_muncul_di_riwayat_keluar`.
  - `test_lencana_estimasi_dan_tidak_lengkap_tampil`.
  - Review Focus 5: `test_produk_non_produk_jadi_404`, `test_detail_produk_tanpa_riwayat_tidak_error` (kedua endpoint data mengembalikan `data: []`), `test_scope_gudang_membatasi_riwayat`.
- [ ] **Step 2: Jalankan** `php artisan test --filter=HppProdukJadiDetailTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** `show`, `masukData`, `keluarData` dan view.
- [ ] **Step 4: Jalankan** `php artisan test --filter="HppProdukJadi"`. Expected: PASS semua.
- [ ] **Step 5: Commit** `feat(hpp-produk-jadi): halaman detail riwayat produksi dan keluar`

---

### Task 10: Dokumentasi, graph, dan verifikasi akhir

**Files:**
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (bagian stok/produksi: tambahkan ringkas rumus snapshot, aturan FIFO, HPP Acuan, dan perintah rekonsiliasi), `CLAUDE.md` (satu paragraf di bagian Stock ledger: lapisan hanya diubah `LapisanBiayaService` lewat `StokService`)

- [ ] **Step 1:** Perbarui kedua dokumen sesuai bagian Design di spec.
- [ ] **Step 2:** Jalankan `vendor/bin/pint --dirty` lalu `php artisan test`. Expected: kegagalan hanya 3 test lama dari baseline Task 1.
- [ ] **Step 3:** Jalankan `php artisan stok:rekonsiliasi-lapisan` pada DB lokal hasil `migrate:fresh --seed`. Expected: exit 0.
- [ ] **Step 4:** `graphify update .`
- [ ] **Step 5: Commit** `docs(hpp-produk-jadi): dokumentasi flow dan catatan arsitektur`

---

## Self-Review

- **Cakupan spec:** Data (Task 1), biaya batch dan snapshot (Task 4), lapisan masuk/keluar (Task 3), transfer kirim/terima/batal (Task 5), penyesuaian manual/opname (Task 3), invarian + rekonsiliasi (Task 3, 7), HPP Acuan dan menu (Task 8-9), permission (Task 2), saldo awal + backfill + In Transit lama + `complete` tidak gagal bila `hpp_satuan` kosong (Task 4, 5, 6), rilis tanpa flag (Task 1, 6), tanda estimasi (Task 4, 9).
- **Keputusan builder yang sudah diambil di plan:** `Σ qty_sisa = max(saldo, 0)` untuk gudang negatif; transfer tanpa gudang asal; penanda bahan tambahan = kolom `requests.is_bahan_tambahan` + audit untuk data lama; kolom `dipulihkan_pada` pada pemakaian; daftar menampilkan semua produk jadi aktif.
- **Konsistensi tipe:** `LapisanKonteks`, `LapisanBiayaService` (`catatMasuk`/`catatKeluar`/`hppAcuan`/`totalSisa`/`rataTertimbangGudang`), `BatchBiayaService` (`simpanHppBahanSaatRelease`/`hitung`/`backfillBatchRelease`), `SaldoAwalLapisanService::jalankan` dipakai dengan nama yang sama di semua task.
