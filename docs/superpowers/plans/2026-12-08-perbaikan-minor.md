# Perbaikan Temuan Minor (Picking List, Lokasi Rak, Cetak PDF) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup 17 temuan minor dari review Cetak PO/Surat Jalan, Lokasi Rak, dan Picking List.

**Architecture:** Tidak ada modul baru. Perbaikan dilakukan di service, controller, dan view yang sudah ada; satu migration menambah kolom `picking_list_items.alasan_qty`.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine, yajra DataTables, dompdf 3.1; test di SQLite in-memory, satu test kunci database khusus PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-07-cetak-po-lokal-surat-jalan-pdf-design.md`, `docs/superpowers/specs/2026-12-08-lokasi-rak-design.md`, `docs/superpowers/specs/2026-12-08-picking-list-design.md`

## Keputusan yang perlu disetujui

Tiga hal ini mengubah perilaku, bukan sekadar memperbaiki bug.

| # | Keputusan di rencana ini | Alternatif |
|---|---|---|
| K1 | Semua nilai uang di PO cetak tampil sampai 2 desimal (nol di belakang dibuang), sehingga jumlah baris selalu sama dengan subtotal. Desain A+B awalnya membulatkan ke rupiah. | Tetap rupiah bulat dan terima selisih Rp 1. |
| K2 | PO tanpa catatan persetujuan tetap tidak bisa dicetak; hanya pesannya diganti. | Izinkan cetak PO lama dengan nama penyetuju kosong. |
| K3 | Export CSV stok rak dan Picking List memakai pemisah `;`, sama dengan template BOM dan Excel berbahasa Indonesia. | Tetap `,`. |

## Global Constraints

- Kerjakan di branch `fix/minor-lokasi-picking-cetak` dari `main`. Tidak merge atau push tanpa persetujuan user (push ke `main` men-deploy produksi). Commit file rencana ini lebih dulu di branch tersebut.
- Pesan commit tanpa trailer `Co-Authored-By` atau atribusi Claude.
- `DOKUMENTASI_DATABASE.md` tidak ikut di-commit.
- Teks UI berbahasa Indonesia; query dan migration jalan di SQLite dan PostgreSQL.
- `Model::preventLazyLoading` aktif di test: eager-load relasi yang disentuh.
- CSS PDF tanpa Tailwind, flex, atau grid.
- Perintah test: `php -d memory_limit=1G vendor/bin/phpunit --filter=<nama>`.

## Review Focus

- Transfer berisi campuran barang rak dan bukan rak dari gudang berlokasi: tombol "Kirim Sekarang" tetap tersembunyi (Task 7).
- Pencarian export yang tidak cocok dengan apa pun: file berisi judul kolom saja, bukan error (Task 4).
- Lot Area Penerimaan yang masih berisi lalu ditambah: umurnya tetap umur isi tertua (Task 3).
- Dua Transfer disimpan bersamaan dari gudang yang sama: tidak saling mengunci mati akibat kunci gudang (Task 9, kunci bersama).
- Baris Picking List lama yang alasannya sudah tersimpan di `alasan_override`: tetap tampil setelah kolom baru ada (Task 8).

---

### Task 1: PDF kecil dan nama barang panjang tidak mendorong kolom

**Files:**
- Modify: `app/Providers/AppServiceProvider.php` (`boot`)
- Modify: `resources/views/pdf/layout.blade.php`, `pdf/po-lokal.blade.php`, `pdf/surat-jalan.blade.php`, `pdf/picking-list.blade.php`
- Test: `tests/Feature/PurchasingCetakPoLokalTest.php`

- [ ] **Step 1: Tulis test**

```php
public function test_pdf_po_berukuran_kecil(): void
{
    $isi = $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $this->createPo()))->getContent();

    $this->assertLessThan(200_000, strlen($isi));
}

public function test_nama_barang_panjang_tanpa_spasi_tidak_mendorong_total_keluar_halaman(): void
{
    if (! Process::run(['which', 'pdftotext'])->successful()) {
        $this->markTestSkipped('pdftotext tidak tersedia.');
    }
    $po = $this->createPo();
    $po->items()->update(['harga_total' => 1234567]);
    $po->items()->first()->produk->update(['nama' => str_repeat('ABCDEFGHIJ', 9)]);

    $file = tempnam(sys_get_temp_dir(), 'po');
    file_put_contents($file, $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $po))->getContent());
    $teks = Process::run(['pdftotext', $file, '-'])->output();
    unlink($file);

    $this->assertStringContainsString('1.234.567', $teks);
}
```

`$po->items()->first()->produk` perlu di-load dengan `->with('produk')`.

- [ ] **Step 2:** Run `--filter='berukuran_kecil|panjang_tanpa_spasi'`. Expected: 2 FAIL (ukuran sekitar 1,2 MB; `1.234.567` tidak ada di teks).
- [ ] **Step 3:** Di `AppServiceProvider::boot` tambahkan `config(['dompdf.options.enable_font_subsetting' => true]);`. Jangan membuat `config/dompdf.php` sebagian: penggabungan config hanya satu tingkat dan akan membuang opsi lain.
- [ ] **Step 4:** Di `layout.blade.php` tambahkan `.tabel td.nama { overflow-wrap: anywhere; }` dan beri `class="nama"` pada sel nama barang di ketiga view. (Sudah diuji di dompdf 3.1.6: `break-word` tanpa `table-layout: fixed` tidak bekerja, `anywhere` bekerja.)
- [ ] **Step 5:** Run filter yang sama plus `--filter='PurchasingCetakPoLokalTest|SuratJalanPdfTest|CetakPickingTest'`. Expected: PASS.
- [ ] **Step 6:** Commit `fix(cetak): PDF lebih kecil dan nama panjang tidak mendorong kolom`.

---

### Task 2: Alamat multi-baris, jumlah baris PO, dan pesan persetujuan

**Files:**
- Modify: `resources/views/pdf/po-lokal.blade.php`, `pdf/surat-jalan.blade.php`
- Modify: `app/Models/PurchaseOrder.php` (`alasanTidakBisaCetakPoLokal`)
- Test: `tests/Feature/PurchasingCetakPoLokalTest.php`, `SuratJalanPdfTest.php`, `PurchaseOrderCetakRulesTest.php`

- [ ] **Step 1: Tulis test**

```php
// PurchasingCetakPoLokalTest
public function test_alamat_multi_baris_dicetak_per_baris(): void
{
    $po = $this->createPo();
    $po->supplier->update(['alamat' => "Jl. Satu\nBlok Dua"]);
    $this->gudang->update(['alamat' => "Gudang Satu\nLantai Dua"]);

    $html = $this->renderPo($po);

    $this->assertStringContainsString('Jl. Satu<br />', $html);
    $this->assertStringContainsString('Gudang Satu<br />', $html);
}

public function test_jumlah_baris_sama_dengan_subtotal_bila_ada_pecahan(): void
{
    $po = $this->createPo(override: ['subtotal_produk' => 2001, 'ppn_nominal' => 0, 'grand_total' => 2001], jumlahItem: 2);
    $po->items()->update(['harga_total' => 1000.5]);

    $html = $this->renderPo($po);

    $this->assertSame(2, substr_count($html, '>1.000,5<'));
    $this->assertStringContainsString('>2.001<', $html);
}

// SuratJalanPdfTest
public function test_alamat_multi_baris(): void
{
    Gudang::query()->update(['alamat' => "Baris Satu\nBaris Dua"]);

    $html = view('pdf.surat-jalan', ['transfer' => $this->transfer->fresh()->load(TransferController::RELASI_SURAT_JALAN)])->render();

    $this->assertStringContainsString('Baris Satu<br />', $html);
}
```

Ganti juga string yang diharapkan di `PurchaseOrderCetakRulesTest::test_unapproved_po_cannot_be_printed` dan `PurchasingCetakPoLokalTest::test_forbidden_cases_return_403_with_reason` menjadi `Belum ada catatan persetujuan Manager untuk PO ini.`

- [ ] **Step 2:** Run `--filter='PurchasingCetakPoLokalTest|SuratJalanPdfTest|PurchaseOrderCetakRulesTest'`. Expected: test baru dan dua test pesan FAIL.
- [ ] **Step 3:** Alamat supplier dan gudang di kedua view: `{!! nl2br(e($alamat)) !!}`. Jangan pakai `{!! !!}` tanpa `e()`.
- [ ] **Step 4:** Di `po-lokal.blade.php` pakai `$desimal` untuk total baris, subtotal, biaya, dan grand total; hapus `$rupiah` (K1).
- [ ] **Step 5:** Ganti pesan di `alasanTidakBisaCetakPoLokal()` (K2).
- [ ] **Step 6:** Run ulang filter Step 2. Expected: PASS.
- [ ] **Step 7:** Commit `fix(cetak): alamat multi-baris, total PO konsisten, pesan persetujuan`.

---

### Task 3: Umur barang di Area Penerimaan

**Files:**
- Modify: `app/Services/Lokasi/LokasiService.php` (`tambahLot`)
- Modify: `app/Http/Controllers/StokLokasiController.php` (`KOLOM['belum']`, `nilai`)
- Modify: `resources/views/stok/lokasi/index.blade.php` (kolom angka rata kanan: tambah `umur`)
- Test: `tests/Feature/Lokasi/LayarStokRakTest.php`

- [ ] **Step 1: Tulis test**

```php
public function test_umur_rcv_dihitung_dari_kedatangan_terakhir_setelah_lot_kosong(): void
{
    $lot = $this->masukRcv(10, 'barang_datang_item', 'X');
    app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 10, 'mutasi_manual', lokasi: LokasiKonteks::dariLot([$lot->id => 10]));
    $this->travel(3)->days();
    $this->masukRcv(10, 'barang_datang_item', 'X');

    $this->assertSame(0, app(LokasiRingkasanService::class)->untuk(null)['rcv_lebih_sehari']);
}

public function test_tab_belum_menampilkan_umur_isi_tertua(): void
{
    $this->masukRcv(10, 'barang_datang_item', 'X');
    $this->travel(3)->days();
    $this->masukRcv(5, 'barang_datang_item', 'X');

    $this->assertEquals(3, $this->baris('belum')[0]['umur']);
}
```

- [ ] **Step 2:** Run `--filter=LayarStokRakTest`. Expected: 2 FAIL.
- [ ] **Step 3:** Di `tambahLot`, bila lot sudah ada dan `qty_sisa <= 0`, set `$lot->created_at = now()` sebelum menambah qty.
- [ ] **Step 4:** Tambah kolom `'umur' => 'Umur (hari)'` setelah `satuan` di tab `belum`; `nilai()` mengembalikan `(float) floor($baris->created_at->diffInDays(now()))`.
- [ ] **Step 5:** Run `--filter='LayarStokRakTest|LokasiStokTest'`. Expected: PASS.
- [ ] **Step 6:** Commit `fix(rak): umur Area Penerimaan dihitung benar dan ditampilkan`.

---

### Task 4: Filter lokasi dan export yang mengikuti pencarian

**Files:**
- Modify: `app/Http/Controllers/StokLokasiController.php` (`data`, `export`)
- Modify: `app/Http/Controllers/PickingListController.php` (`export`)
- Modify: `resources/views/stok/lokasi/index.blade.php`
- Test: `tests/Feature/Lokasi/LayarStokRakTest.php`, `RiwayatPickingTest.php`

**Interfaces:**
- Produces: `StokLokasiController::cariDi(Builder $q, string $cari, string $tab): void` (private); parameter query `cari` pada `stok.lokasi.export`.

- [ ] **Step 1: Tulis test**

```php
// LayarStokRakTest
public function test_ada_dropdown_filter_lokasi(): void
{
    $this->get(route('stok.lokasi.index'))->assertOk()->assertSee('name="lokasi_id"', false)->assertSee('Semua Lokasi');
}

public function test_export_mengikuti_pencarian_dengan_titik_koma(): void
{
    $this->isi($this->binA, 5);
    $this->isi($this->binB, 7, produk: $this->produkRak('B-RAK-2'));

    $isi = $this->get(route('stok.lokasi.export', ['tab' => 'fifo', 'cari' => 'rak-2']))->assertOk()->streamedContent();
    $this->assertStringContainsString('"Kode Barang";"Nama Barang"', $isi);
    $this->assertStringContainsString('B-RAK-2', $isi);
    $this->assertStringNotContainsString('B-RAK-1', $isi);

    $kosong = $this->get(route('stok.lokasi.export', ['tab' => 'fifo', 'cari' => 'tidak-ada']))->assertOk()->streamedContent();
    $this->assertSame(1, substr_count(trim($kosong), "\n") + 1);
}
```

Di test export `RiwayatPickingTest` tambahkan `$this->assertStringContainsString('"No. PL";"No. Transfer"', $csv);`.

- [ ] **Step 2:** Run `--filter='LayarStokRakTest|RiwayatPickingTest'`. Expected: FAIL pada ketiganya.
- [ ] **Step 3:** Pindahkan closure pencarian di `data()` ke `cariDi()`; `export()` memanggilnya dengan `(string) $request->query('cari')`.
- [ ] **Step 4:** Ganti pemisah `fputcsv` di kedua controller menjadi `';'` (K3).
- [ ] **Step 5:** Di view: tambah `<select name="lokasi_id">` ("Semua Lokasi", isi dari `$lokasi`, dibatasi gudang terpilih, auto-submit seperti filter lain). Link Export diberi id; pada event `search.dt` DataTables, tulis `cari` ke query string link itu.
- [ ] **Step 6:** Run ulang filter Step 2. Expected: PASS.
- [ ] **Step 7:** Cek di browser dengan klik asli: ketik pencarian, klik Export, isi file sama dengan tabel.
- [ ] **Step 8:** Commit `fix(rak): filter lokasi dan export mengikuti pencarian`.

---

### Task 5: Pesan saat proses tidak membawa lokasi

**Files:**
- Modify: `app/Services/Lokasi/LokasiService.php` (`catat`)
- Test: `tests/Feature/Lokasi/LokasiStokTest.php`

- [ ] **Step 1: Tulis test**

```php
public function test_pesan_tanpa_lokasi_menyebut_gudang_dan_proses(): void
{
    $this->isi($this->binA, 10);
    $this->expectException(LokasiException::class);
    $this->expectExceptionMessage("Barang B-RAK-1 dicatat per rak di {$this->pusat->nama}. Proses Batch Produksi belum bisa memilih lokasi rak, jadi stok tidak diubah. Hubungi admin.");

    app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 1, 'batch_produksi');
}
```

- [ ] **Step 2:** Run `--filter=pesan_tanpa_lokasi`. Expected: FAIL, pesan lama.
- [ ] **Step 3:** Susun pesan di atas; nama proses = `ucwords(str_replace('_', ' ', $kartu->referensi_tipe))`.
- [ ] **Step 4:** Run `--filter=Lokasi`. Expected: PASS.
- [ ] **Step 5:** Commit `fix(rak): pesan penolakan menyebut gudang dan proses`.

---

### Task 6: Input Picking List yang tidak sah

**Files:**
- Modify: `app/Services/Picking/PickingListService.php` (`nonFifo`)
- Modify: `app/Http/Controllers/PickingListController.php` (`filter`)
- Test: `tests/Feature/Lokasi/UbahPickingListTest.php`, `RiwayatPickingTest.php`

- [ ] **Step 1: Tulis test**

```php
// UbahPickingListTest
public function test_non_fifo_menolak_lot_yang_sama_ditulis_dua_kali(): void
{
    $lot = $this->isi($this->binA, 100);
    $t = $this->transfer([[$this->botol->id, 80]]);

    $this->ditolak(fn () => $this->picking->nonFifo($t->pickingList, $t->items[0], [$lot->id => 40, '0'.$lot->id => 40], 'uji'));

    $this->assertSame(1, $t->pickingList->items()->count());
}

// RiwayatPickingTest
public function test_tanggal_filter_tidak_sah_diabaikan(): void
{
    $jumlah = $this->getJson(route('picking-list.data', ['draw' => 1, 'dari' => '2026-13-99']))->assertOk()->json('recordsFiltered');

    $this->assertSame(2, $jumlah);
}
```

- [ ] **Step 2:** Run `--filter='dua_kali|tidak_sah_diabaikan'`. Expected: 2 FAIL.
- [ ] **Step 3:** Di `nonFifo`, sebelum menghapus baris lama: tolak (`ValidationException`, kunci `ambil`, "Lot tidak dikenal.") bila ada kunci dengan `(string) (int) $id !== (string) $id`.
- [ ] **Step 4:** Di `filter()`, terima tanggal hanya bila cocok pola dan lolos `checkdate()`.
- [ ] **Step 5:** Run `--filter='UbahPickingListTest|RiwayatPickingTest'`. Expected: PASS.
- [ ] **Step 6:** Commit `fix(picking): tolak lot ganda dan abaikan tanggal tidak sah`.

---

### Task 7: Tombol "Hitung ulang FIFO" dan "Kirim Sekarang"

**Files:**
- Modify: `resources/views/transfers/_picking.blade.php`
- Modify: `app/Http/Controllers/TransferController.php` (`create`)
- Modify: `resources/views/transfers/create.blade.php`
- Test: `tests/Feature/Lokasi/LayarPickingTest.php`

**Interfaces:**
- Produces: variabel view `produkRak` (`Collection<string>`, id produk yang kategorinya `dicatat_di_rak`); method Alpine `butuhPicking()`.

- [ ] **Step 1: Tulis test**

```php
public function test_hitung_ulang_fifo_tampil_tanpa_izin_override(): void
{
    $this->isi($this->binA, 100);
    $t = $this->transfer([[$this->botol->id, 80]]);
    $orang = $this->orang('gudang@heavenscent.id');
    $orang->gudangs()->sync([$this->pusat->id]);
    $orang->roles->first()->revokePermissionTo('picking.override');

    $this->actingAs($orang->fresh())->get(route('transfers.show', $t))
        ->assertSee('Hitung ulang FIFO')
        ->assertDontSee('Pilih lot sendiri (NON FIFO)');
}

public function test_form_transfer_tahu_barang_mana_yang_dicatat_di_rak(): void
{
    $biasa = Produk::bahan()->firstOrFail();

    $this->get(route('transfers.create'))
        ->assertViewHas('produkRak', fn ($ids) => $ids->contains((string) $this->botol->id) && ! $ids->contains((string) $biasa->id))
        ->assertSee('butuhPicking()', false);
}
```

- [ ] **Step 2:** Run `--filter=LayarPickingTest`. Expected: 2 FAIL.
- [ ] **Step 3:** Di `_picking.blade.php`, baris aksi tampil bila `$ubahPicking`; hanya tombol NON FIFO dan modalnya yang dibatasi `$lotPilihan->has($item->id)`.
- [ ] **Step 4:** Controller mengirim `produkRak`; `butuhPicking()` bernilai benar bila gudang asal berlokasi **dan** salah satu baris berisi produk rak. Pakai untuk kedua `x-show` (catatan dan tombol).
- [ ] **Step 5:** Run `--filter='LayarPickingTest|KirimPickingTest'`. Expected: PASS.
- [ ] **Step 6:** Cek di browser dengan klik asli: dari gudang berlokasi, pilih barang bukan rak (tombol tampil), tambah barang rak (tombol hilang), kirim Transfer bukan rak (berhasil).
- [ ] **Step 7:** Commit `fix(picking): tombol FIFO dan Kirim Sekarang tampil sesuai kondisinya`.

---

### Task 8: Alasan qty terpisah dari alasan NON FIFO

**Files:**
- Create: `database/migrations/2026_12_09_000003_add_alasan_qty_to_picking_list_items.php`
- Modify: `app/Models/PickingListItem.php`, `app/Services/Picking/PickingListService.php` (`ubahQty`), `resources/views/transfers/_picking.blade.php`
- Test: `tests/Feature/Lokasi/UbahPickingListTest.php`, `SkemaPickingTest.php`

**Interfaces:**
- Produces: kolom `picking_list_items.alasan_qty` (string, nullable). `alasan_override` hanya berisi alasan NON FIFO.

- [ ] **Step 1: Tulis test**

```php
public function test_alasan_non_fifo_tetap_ada_saat_qty_dikurangi(): void
{
    $lot = $this->isi($this->binA, 100);
    $t = $this->transfer([[$this->botol->id, 80]]);
    $this->picking->nonFifo($t->pickingList, $t->items[0], [$lot->id => 50], 'Bin atas');
    $baris = $t->pickingList->items()->firstOrFail();

    $this->picking->ubahQty($t->pickingList, [$baris->id => 30], 'Fisik 30');
    $this->assertSame(['Bin atas', 'Fisik 30'], [$baris->fresh()->alasan_override, $baris->fresh()->alasan_qty]);

    $this->picking->ubahQty($t->pickingList, [$baris->id => 50], null);
    $this->assertSame(['Bin atas', null], [$baris->fresh()->alasan_override, $baris->fresh()->alasan_qty]);
}
```

Tambahkan juga di `LayarPickingTest` (data lama tetap terlihat; test ini langsung lulus dan menjaga Step 5):

```php
public function test_alasan_lama_di_alasan_override_tetap_tampil(): void
{
    $this->isi($this->binA, 100);
    $t = $this->transfer([[$this->botol->id, 80]]);
    $t->pickingList->items()->update(['alasan_override' => 'Alasan lama']);

    $this->get(route('transfers.show', $t))->assertSee('Alasan lama');
}
```

Di test qty yang sudah ada (`UbahPickingListTest` sekitar baris 92 dan 95) ganti `alasan_override` menjadi `alasan_qty`; tambahkan `alasan_qty` ke daftar kolom di `SkemaPickingTest`.

- [ ] **Step 2:** Run `--filter='UbahPickingListTest|SkemaPickingTest'`. Expected: FAIL, kolom belum ada.
- [ ] **Step 3:** Migration menambah kolom; tambahkan ke `$fillable`.
- [ ] **Step 4:** `ubahQty` menulis `alasan_qty` (alasan bila di bawah rekomendasi, selain itu `null`) dan tidak menyentuh `alasan_override`.
- [ ] **Step 5:** Kolom Keterangan menampilkan `alasan_override` dan `alasan_qty`, masing-masing satu baris, sehingga data lama tetap terlihat.
- [ ] **Step 6:** Run `--filter='UbahPickingListTest|SkemaPickingTest|LayarPickingTest'`. Expected: PASS.
- [ ] **Step 7:** Commit `fix(picking): alasan qty tidak menimpa alasan NON FIFO`.

---

### Task 9: Balapan nonaktifkan rak dan urutan kunci lot

**Files:**
- Modify: `app/Services/Picking/PickingListService.php` (`buat`), `app/Services/Lokasi/LokasiService.php` (`keluarkanFifo`)
- Create: `tests/Feature/Lokasi/UrutanKunciTest.php`, `tests/Feature/Lokasi/KunciGudangPickingTest.php`

- [ ] **Step 1: Tulis test urutan (SQLite dan PostgreSQL)** di `UrutanKunciTest` (`RefreshDatabase`, `SiapkanPicking`, `setUp` memanggil `siapkanRak()`):

```php
private function sqlLot(callable $aksi): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $aksi();

    return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'from "stok_lokasi" where')));
}

public function test_keluar_fifo_mengunci_lot_urut_id(): void
{
    $this->isi($this->binA, 10);

    $q = $this->sqlLot(fn () => app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 5, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id)));

    $this->assertStringContainsString('order by "id" asc', $q[0]);
    $this->assertStringNotContainsString('order by "tanggal_fifo"', $q[0]);
}

public function test_buat_picking_mengunci_lot_semua_barang_sekaligus(): void
{
    $kedua = $this->produkRak('B-RAK-2');
    $this->isi($this->binA, 10);
    $this->isi($this->binB, 10, produk: $kedua);

    $q = $this->sqlLot(fn () => $this->transfer([[$kedua->id, 1], [$this->botol->id, 1]]));

    $this->assertStringContainsString('"produk_id" in', $q[0]);
    $this->assertStringContainsString('order by "id" asc', $q[0]);
}
```

- [ ] **Step 2: Tulis test kunci gudang (khusus PostgreSQL)** di `KunciGudangPickingTest` (`DatabaseMigrations`, `SiapkanPicking`), supaya data ter-commit dan terlihat koneksi kedua:

```php
public function test_buat_picking_menahan_perubahan_gudang(): void
{
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Kunci baris hanya bisa diuji di PostgreSQL.');
    }
    $this->siapkanRak();
    $this->isi($this->binA, 10);
    $t = $this->transfer([[$this->botol->id, 5]]);
    $t->pickingList->items()->delete();
    $t->pickingList->delete();
    config(['database.connections.kedua' => config('database.connections.pgsql')]);

    DB::beginTransaction();
    try {
        app(PickingListService::class)->buat($t);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('55P03');
        // NO KEY UPDATE tidak bentrok dengan kunci foreign key, hanya dengan kunci eksplisit.
        DB::connection('kedua')->select('select id from gudang where id = ? for no key update nowait', [$this->pusat->id]);
    } finally {
        DB::rollBack();
        DB::purge('kedua');
    }
}
```

- [ ] **Step 3:** Jalankan PostgreSQL sementara, lalu test:

```bash
D=$(mktemp -d)
initdb -D "$D" -U postgres --auth=trust
pg_ctl -D "$D" -l "$D.log" -o "-p 54329 -c listen_addresses=127.0.0.1 -c unix_socket_directories=''" -w start
psql -h 127.0.0.1 -p 54329 -U postgres -c 'create database lokasi_test'
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=54329 DB_DATABASE=lokasi_test DB_USERNAME=postgres DB_PASSWORD= \
  php -d memory_limit=1G vendor/bin/phpunit --filter='UrutanKunciTest|KunciGudangPickingTest'
```

Expected: 3 FAIL.

- [ ] **Step 4:** Di `buat()`, setelah cek status dan sebelum `perlu()`: `Gudang::whereKey($transfer->gudang_asal_id)->sharedLock()->first(['id']);`. Wajib kunci bersama, bukan `lockForUpdate`: penyisipan Transfer sudah memegang kunci foreign key ke gudang, sehingga dua penyimpanan bersamaan akan saling mengunci mati. Beri komentar itu di kode.
- [ ] **Step 5:** Di `buat()`, setelah `perlu()`: kunci semua lot gudang asal untuk seluruh produk Transfer dalam satu query, `orderBy('id')->lockForUpdate()`.
- [ ] **Step 6:** Di `keluarkanFifo`, kunci dengan `orderBy('id')`, lalu urutkan di PHP menurut `[tanggal_fifo, id]`.
- [ ] **Step 7:** Run ulang perintah Step 3, lalu `--filter=Lokasi` di SQLite dan di PostgreSQL. Expected: PASS (SQLite: 1 skip). Matikan dengan `pg_ctl -D "$D" stop && rm -rf "$D" "$D.log"`.
- [ ] **Step 8:** Commit `fix(picking): kunci gudang dan urutan kunci lot`.

---

### Task 10: Verifikasi akhir

- [ ] **Step 1:** `vendor/bin/pint --dirty`, lalu pastikan `git status` tidak memuat file di luar rencana ini (`DOKUMENTASI_DATABASE.md` tetap untracked).
- [ ] **Step 2:** Jalankan seluruh suite: `php -d memory_limit=1G vendor/bin/phpunit`. Expected: hanya 3 kegagalan lama (`DesignSystemComponentsTest`, `RequestAndTransferHttpTest`, `TransferMonthlyWarehouseDefectDashboardTest`).
- [ ] **Step 3:** `npm run build` dan `graphify update .`.
- [ ] **Step 4:** Commit sisa perubahan, lalu minta keputusan user soal merge.
