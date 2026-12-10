# Barang Free di Stok & Mutasi + Filter Tanggal: Rencana Pengerjaan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Barang free tidak dinilai dengan HPP, barang masuk membedakan pembelian dan free, dan Stok & Mutasi bisa difilter per tanggal pergerakan.

**Architecture:** Kolom baru `kartu_stok.is_free` menandai baris masuk free. HPP rata-rata hanya berbobot qty yang dibayar, dan Nilai Stok dikali porsi bayar per barang (dihitung saat dibaca, tidak disimpan). Filter tanggal menggabungkan agregat `kartu_stok` ke query `stok` yang ada.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Alpine.js, yajra DataTables, PostgreSQL (prod), SQLite (test).

**Spec:** `docs/superpowers/specs/2026-12-10-stok-barang-free-filter-tanggal-design.md`

## Global Constraints

- Query harus jalan di PostgreSQL dan SQLite. Tanpa `GREATEST`/`LEAST`. Bandingkan `kartu_stok.tanggal` dengan `whereDate`.
- Stok hanya diubah lewat `StokService`. `referensi_tipe` yang ada tidak berubah.
- Eager-load relasi (`preventLazyLoading` aktif di test).
- Teks UI Bahasa Indonesia; gaya mengikuti komponen halaman yang ada.
- Baris PO free = `hpp_per_satuan <= 0`.
- Tidak mengubah lapisan FIFO / laporan HPP produk jadi, halaman detail PO, maupun halaman Log Pergerakan.
- Baris kartu stok lama tidak diubah. `produk.harga_hpp` tidak di-backfill; ikut tersinkron pada penerimaan berikutnya.
- Kerja di branch `feat/stok-barang-free`. Commit tanpa trailer `Co-Authored-By`. Jangan ikutkan `DOKUMENTASI_DATABASE.md` (untracked, bukan bagian pekerjaan ini).

**Keputusan rencana di luar spec:** hasil batch (`batch_produksi` masuk) pada produk jadi dihitung sebagai `masuk_bayar`. Tanpa itu, sedikit free manual membuat seluruh produk jadi bernilai Rp0.

## Review Focus

1. Baris PO lama dengan `hpp_per_satuan = 0` tetapi `harga_total > 0` akan dibaca free. Cek jumlahnya di data produksi sebelum deploy (Task 5).
2. Produk jadi hasil batch ditambah sedikit free manual: nilainya tidak boleh jadi Rp0 (Task 3).
3. Barang rak: PO dengan free dan rusak menulis dua IN lalu OUT dari lot yang sama (Task 1).
4. Opname menambah stok setelah ada free: dihitung barang bayar (Task 3).
5. Rentang tanggal terbalik atau tidak valid: tabel kosong atau filter diabaikan, bukan error (Task 4).

## Berkas

| Berkas | Tugas |
|---|---|
| `database/migrations/2026_12_10_000001_add_is_free_to_kartu_stok_table.php` (baru) | kolom `is_free` |
| `app/Models/KartuStok.php`, `app/Services/StokService.php` | penanda free; HPP; porsi bayar |
| `app/Services/Purchasing/PurchasingStageService.php`, `app/Http/Controllers/PurchasingController.php` | posting penerimaan |
| `app/Http/Controllers/StokController.php` | mutasi, nilai stok, label tipe, filter tanggal |
| `resources/views/stok/index.blade.php`, `resources/views/stok/ledger.blade.php` | opsi mutasi, filter, kolom |
| `DOKUMENTASI_FLOW_BISNIS.md` | aturan baru |

---

### Task 1: Penanda free dan penerimaan PO dua baris

**Files:** migration baru, `KartuStok.php`, `StokService.php`, `PurchasingStageService.php` (`completeStage8`, `postingRincian`), `PurchasingController.php` (`receive`, sekitar baris 920-970), `StokController.php` (`ledgerData`).
**Test:** `tests/Feature/PurchasingKondisiUnloadingTest.php`, `tests/Feature/Lokasi/PenerimaanKeRakTest.php`.

**Interfaces:**
- Produces: `kartu_stok.is_free` boolean default `false` (fillable, cast `boolean`).
- Produces: `StokService::masuk(..., ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null, bool $isFree = false): KartuStok`. `keluar`, `pindah`, `setAbsolut` tidak berubah.

- [ ] **Step 0: Branch dan commit dokumen**

```bash
git checkout -b feat/stok-barang-free
git add docs/superpowers/specs/2026-12-10-stok-barang-free-filter-tanggal-design.md docs/superpowers/plans/2026-12-10-stok-barang-free-filter-tanggal.md
git commit -m "docs: design and plan for free stock and date filter"
```

- [ ] **Step 1: Tulis test yang gagal**

Di `PurchasingKondisiUnloadingTest`: elemen kartu di `kasusProvider` menjadi `[tipe, qty, is_free]`. Semua kasus lama diberi `false`, kecuali:

```php
'free' => [200, [['free', 100]], 'tidak_sesuai_untung', [['in', 100, false], ['in', 100, true]], 200],
'free dan rusak' => [190, [['free', 100], ['rusak', 10]], 'campuran', [['in', 100, false], ['in', 100, true], ['out', 10, false]], 190],
```

Di `test_kartu_stok_saldo_dan_hpp` urutkan dengan `sortBy(fn ($k) => ($k->tipe === 'in' ? 0 : 2) + (int) $k->is_free)` dan petakan `[$k->tipe, (float) $k->qty, $k->is_free]`.

Tambah:

```php
public function test_baris_po_rp0_masuk_seluruhnya_sebagai_free(): void
{
    $po = $this->poAtUnloading();
    $po->items[0]->update(['harga_total' => 0, 'hpp_per_satuan' => 0]);
    $this->terima($po, 100, []);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $kartu = KartuStok::where('referensi_id', $po->id)->get();
    $this->assertCount(1, $kartu);
    $this->assertTrue($kartu[0]->is_free);
}

public function test_kartu_stok_menampilkan_label_pembelian_dan_free(): void
{
    $po = $this->poAtUnloading();
    $this->terima($po, 200, [['free', 100]]);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $tipe = $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
        ->getJson(route('stok.ledger.data', ['produk' => $po->items[0]->produk_id, 'gudang_id' => $this->gudang->id]))
        ->json('data.*.tipe');

    $this->assertContains('IN · Pembelian', $tipe);
    $this->assertContains('IN · Free', $tipe);
}
```

Di `PenerimaanKeRakTest`:

```php
public function test_free_dan_rusak_masuk_ke_satu_lot_rcv(): void
{
    $po = $this->poAtUnloading();
    $this->terima($po, 115, [['free', 20], ['rusak', 5]]);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $this->assertEquals(115, StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail()->qty_sisa);
    $this->assertRakSamaDenganStok();
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/PurchasingKondisiUnloadingTest.php tests/Feature/Lokasi/PenerimaanKeRakTest.php`
Expected: FAIL pada kasus free, Rp0, dan label.

- [ ] **Step 3: Migration, model, dan `StokService`**

`is_free` ditambahkan sesudah `tipe`, dengan `down()` yang men-drop kolom. `post()` menerima `bool $isFree` dan menyimpannya.

- [ ] **Step 4: Posting penerimaan**

Di `postingRincian`, `$stok['masuk']` dipecah:

```php
$qtyFree = (float) $item->poItem->hpp_per_satuan <= 0
    ? $stok['masuk']
    : min($stok['masuk'], round((float) $item->rincian->where('jenis', 'free')->sum('qty'), 2));
$qtyBeli = round($stok['masuk'] - $qtyFree, 2);
```

- Tulis baris beli lalu baris free, masing-masing hanya bila qty > 0, keduanya sebelum baris rusak. `referensi_tipe` tetap `pembelian`, `lokasi:` sama (`$lot`).
- Catatan beli: `catatanMasuk($po->no_po, $item->rincian->where('jenis', '!=', 'free'))`.
- Catatan free: `Free penerimaan PO {no_po}`, ditambah `: {catatan rincian free}` bila ada. `Str::limit(..., 250)`.
- Jalur tanpa rincian di `completeStage8` dan `PurchasingController::receive`: kirim `isFree:` = `hpp_per_satuan <= 0` dari baris PO.

- [ ] **Step 5: Label tipe di `ledgerData`**

`in` + `is_free` menjadi `IN · Free`; `in` dengan `referensi_tipe` `pembelian`/`purchase_order` menjadi `IN · Pembelian`; selain itu `strtoupper($k->tipe)`.

- [ ] **Step 6: Jalankan, pastikan lulus**

Run: perintah Step 2, lalu `php artisan test --filter=Penerimaan`
Expected: PASS

- [ ] **Step 7: Commit** `feat: record free goods as a separate stock-in row`

---

### Task 2: Mutasi Manual "Masuk – Free"

**Files:** `StokController.php` (`mutasi`), `resources/views/stok/index.blade.php` (form mutasi).
**Test:** `tests/Feature/StokBarangFreeTest.php` (baru; `RefreshDatabase`, `$this->seed()`, login `manager@heavenscent.id`).

**Interfaces:**
- Consumes: `StokService::masuk(..., isFree: bool)`.
- Produces: nilai form `tipe` = `in` | `in_free` | `out`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_mutasi_manual_masuk_free(): void
{
    $produk = Produk::where('sku', 'ALK-01')->firstOrFail();
    $gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
    $awal = app(StokService::class)->saldo($produk->id, $gudang->id);

    $this->post(route('stok.mutasi'), [
        'produk_id' => $produk->id, 'gudang_id' => $gudang->id,
        'tipe' => 'in_free', 'qty' => 10, 'catatan' => 'bonus',
    ])->assertSessionHas('success');

    $kartu = KartuStok::where('produk_id', $produk->id)->where('catatan', 'bonus')->firstOrFail();
    $this->assertSame('in', $kartu->tipe);
    $this->assertTrue($kartu->is_free);
    $this->assertEquals($awal + 10, app(StokService::class)->saldo($produk->id, $gudang->id));
    $this->get(route('stok.index'))->assertSee('value="in_free"', false);
}
```

- [ ] **Step 2:** Run `php artisan test tests/Feature/StokBarangFreeTest.php`. Expected: FAIL (validasi `tipe`).

- [ ] **Step 3: Controller**

Aturan `tipe` menjadi `in,in_free,out`. Selain `out` dipanggil `masuk` dengan `isFree: $data['tipe'] === 'in_free'`. `konteksLokasi` sudah benar karena hanya membedakan `out`.

- [ ] **Step 4: View**

Opsi baru `<option value="in_free">Masuk (IN) – Free</option>`; opsi `in` tetap "Masuk (IN)". Di Alpine, **semua** `tipe === 'in'` dan `tipe !== 'in'` diganti menjadi `tipe !== 'out'` dan `tipe === 'out'` (estimasi stok, label lokasi, Tanggal FIFO).

- [ ] **Step 5:** Run perintah Step 2, lalu `php artisan test tests/Feature/Lokasi`. Expected: PASS

- [ ] **Step 6: Commit** `feat: add free stock-in option to manual movement`

---

### Task 3: HPP hanya dari qty dibayar, dan Nilai Stok × porsi bayar

**Files:** `StokService.php` (`averagePoHppMap`, method baru), `StokController.php` (`data`, kolom `nilai_stok`).
**Test:** `tests/Feature/AverageHppTest.php`.

**Interfaces:**
- Consumes: `kartu_stok.is_free`.
- Produces: `StokService::porsiBayarMap(array $produkIds = []): array` berbentuk `[produk_id => float 0..1]`, hanya berisi barang yang punya free > 0. Yang tidak ada di map berarti 1.

- [ ] **Step 1: Tulis test yang gagal**

Helper di test: `bersihkanKartu()` = `KartuStok::where('produk_id', $this->alkohol->id)->delete()`; `porsi()` = `app(StokService::class)->porsiBayarMap([$this->alkohol->id])[$this->alkohol->id] ?? 1.0`. Panggil `bersihkanKartu()` di awal tiap test porsi.

Ubah `test_item_gratis_menurunkan_rata_rata...` menjadi `test_item_gratis_tidak_menurunkan_hpp`: sesudah `PO-FREE-2`, avg `500.0` dan porsi `0.5`; sesudah `PO-FREE-3`, avg tetap `500.0` dan porsi `0.3333` (delta 0.0001).

Tambah:

```php
public function test_free_di_rincian_penerimaan_tidak_menurunkan_hpp_dan_nilai_stok_proporsional(): void
{
    $this->bersihkanKartu();
    $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
    $po = $this->makePo('PO-FR-1', $gudang, 'berjalan', 100, 500);
    $this->postReceipt($po, 200);
    BarangDatangRincian::create([
        'bardat_item_id' => BarangDatangItem::where('po_item_id', $po->items()->value('id'))->value('id'),
        'jenis' => 'free', 'qty' => 100, 'catatan' => 'bonus',
    ]);

    $this->assertEquals(500.0, app(StokService::class)->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id]);
    $this->assertEquals(0.5, $this->porsi());

    app(StokService::class)->setAbsolut($this->alkohol->id, $gudang->id, 150, 'fixture');
    $this->bersihkanKartu();

    $row = collect($this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
        ->getJson(route('stok.data', ['gudang_id' => $gudang->id]))->json('data'))->firstWhere('sku', 'ALK-01');
    $this->assertSame('Rp 500', $row['hpp']);
    $this->assertSame('Rp 37.500,00', $row['nilai_stok']);
}

public function test_porsi_bayar_dari_mutasi_manual_dan_opname(): void
{
    $this->bersihkanKartu();
    $gudang = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
    $stok = app(StokService::class);

    $stok->masuk($this->alkohol->id, $gudang->id, 100, 'mutasi_manual', isFree: true);
    $this->assertEquals(0.0, $this->porsi());

    $stok->masuk($this->alkohol->id, $gudang->id, 100, 'mutasi_manual');
    $this->assertEquals(0.5, $this->porsi());

    $stok->setAbsolut($this->alkohol->id, $gudang->id, $stok->saldo($this->alkohol->id, $gudang->id) + 100, 'opname');
    $this->assertEqualsWithDelta(2 / 3, $this->porsi(), 0.0001);

    // Sisa produksi bahan dan transfer tidak dihitung.
    $stok->masuk($this->alkohol->id, $gudang->id, 500, 'batch_produksi');
    $stok->masuk($this->alkohol->id, $gudang->id, 500, 'transfer');
    $this->assertEqualsWithDelta(2 / 3, $this->porsi(), 0.0001);
}

public function test_hasil_batch_produk_jadi_dihitung_sebagai_barang_bayar(): void
{
    $produk = Produk::where('tipe', 'produk_jadi')->firstOrFail();
    $gudang = Gudang::where('tipe', 'fulfillment')->firstOrFail();
    KartuStok::where('produk_id', $produk->id)->delete();
    $stok = app(StokService::class);

    $stok->masuk($produk->id, $gudang->id, 90, 'batch_produksi');
    $stok->masuk($produk->id, $gudang->id, 10, 'mutasi_manual', isFree: true);

    $this->assertEquals(0.9, $stok->porsiBayarMap([$produk->id])[$produk->id]);
}
```

- [ ] **Step 2:** Run `php artisan test tests/Feature/AverageHppTest.php`. Expected: FAIL.

- [ ] **Step 3: Satu query penerimaan PO untuk HPP dan porsi**

Pindahkan query `averagePoHppMap` ke `private function penerimaanPoPerProduk(array $produkIds): Collection` (baris `produk_id`, `total_nilai`, `qty_bayar`, `qty_free`). Filter penerimaan dan PO batal tetap seperti sekarang. Tambah subquery free per `po_item_id` (join `barang_datang_rincian` `jenis = 'free'`, filter dokumen sama dengan `$received`), di-`leftJoinSub` sebagai `fr`:

```php
$free = "CASE WHEN poi.hpp_per_satuan <= 0 THEN ({$qtyEfektif})
              WHEN fr.qty_free IS NULL THEN 0
              WHEN fr.qty_free > ({$qtyEfektif}) THEN ({$qtyEfektif})
              ELSE fr.qty_free END";
// total_nilai = SUM(hpp_per_satuan * (qtyEfektif - free))
// qty_bayar   = SUM(qtyEfektif - free)
// qty_free    = SUM(free)
```

`averagePoHppMap` = `total_nilai / qty_bayar` (dilewati bila `qty_bayar <= 0`). Perbarui docblock-nya.

- [ ] **Step 4: `porsiBayarMap`**

`porsi = bayar / (bayar + free)`. Sumber: `penerimaanPoPerProduk` ditambah `kartu_stok` `tipe = 'in'` dengan (`referensi_tipe = 'mutasi_manual'`) atau (`referensi_tipe = 'batch_produksi'` dan `produk.tipe = 'produk_jadi'`); `is_free` menentukan masuk ke free atau bayar.

- [ ] **Step 5: Kolom `nilai_stok`**

Ambil map sekali di luar closure (hanya bila `$canSeePrice`), lalu `qty × hpp × ($porsi[produk_id] ?? 1.0)`.

- [ ] **Step 6:** Run perintah Step 2, lalu `composer test`. Expected: PASS. Bila test lain gagal karena angka HPP berubah, pastikan penyebabnya free sebelum mengubah angkanya.

- [ ] **Step 7: Commit** `feat: price only paid quantity in HPP and stock value`

---

### Task 4: Filter tanggal di index dan Kartu Stok

**Files:** `StokController.php` (`data`, `ledger`, `ledgerData`), `stok/index.blade.php`, `stok/ledger.blade.php`.
**Test:** `tests/Feature/StokFilterTanggalTest.php` (baru).

**Interfaces:**
- Produces: query param `dari`, `sampai` (`Y-m-d`) pada `stok.data`, `stok.ledger`, `stok.ledger.data`; kolom JSON `masuk`, `masuk_free`, `keluar` (`'-'` bila tanpa filter).

- [ ] **Step 1: Tulis test yang gagal**

Setup: seed, login manager, `$this->produk` = `replicate()` dari `ALK-01` dengan `sku` `TGL-01`, `$this->gudang` = `GD-PUSAT`, lalu lewat `StokService`:

- `masuk` 100 tanggal `2026-12-01`
- `masuk` 20 `isFree: true` tanggal `2026-12-05`
- `keluar` 30 tanggal `2026-12-08`

Helper `baris(array $param): ?array` = `firstWhere('sku', 'TGL-01')` dari `getJson(route('stok.data', ['gudang_id' => $this->gudang->id] + $param))->assertOk()->json('data')`. `$u` = satuan produk.

```php
public function test_filter_rentang_menjumlahkan_pergerakan(): void
{
    $row = $this->baris(['dari' => '2026-12-05', 'sampai' => '2026-12-08']);
    $this->assertSame(["0 {$u}", "20 {$u}", "30 {$u}"], [$row['masuk'], $row['masuk_free'], $row['keluar']]);
    $this->assertSame("90 {$u}", $row['stok_aktual']);
    $this->assertStringContainsString('dari=2026-12-05', $row['action']);

    $this->assertSame("100 {$u}", $this->baris(['dari' => '2026-12-01', 'sampai' => '2026-12-01'])['masuk']);
    $this->assertSame("30 {$u}", $this->baris(['dari' => '2026-12-06'])['keluar']);
}

public function test_filter_kosong_terbalik_dan_tidak_valid(): void
{
    $this->assertSame('-', $this->baris([])['masuk']);
    $this->assertSame('-', $this->baris(['dari' => 'abc'])['masuk']);
    $this->assertNull($this->baris(['dari' => '2026-12-09', 'sampai' => '2026-12-01']));
    $this->assertNull($this->baris(['sampai' => '2026-11-30']));
}

public function test_kartu_stok_memakai_rentang_yang_sama(): void
{
    $param = ['produk' => $this->produk->id, 'dari' => '2026-12-05', 'sampai' => '2026-12-05'];
    $this->assertCount(1, $this->getJson(route('stok.ledger.data', $param))->json('data'));
    $this->get(route('stok.ledger', $param))->assertSee('value="2026-12-05"', false);
    $this->get(route('stok.index'))->assertSee('id="filter-dari"', false)->assertSee('Masuk Free');
}
```

- [ ] **Step 2:** Run `php artisan test tests/Feature/StokFilterTanggalTest.php`. Expected: FAIL.

- [ ] **Step 3: Controller**

`private function rentangTanggal(Request $request): array` mengembalikan `[?string $dari, ?string $sampai]`; nilai yang bukan `Y-m-d` valid menjadi `null`.

Di `data`, bila salah satu terisi: `joinSub` agregat `kartu_stok` (`whereDate`, group `produk_id, gudang_id`, alias `gerak`) ke query `stok`, `addSelect` tiga totalnya:

```php
SUM(CASE WHEN tipe = 'in' AND NOT is_free THEN qty ELSE 0 END)  // masuk
SUM(CASE WHEN tipe = 'in' AND is_free THEN qty ELSE 0 END)      // masuk_free
SUM(CASE WHEN tipe = 'out' THEN qty ELSE 0 END)                 // keluar
```

Nama alias agregat dibuat berbeda dari nama kolom JSON (mis. `gerak_masuk`). Tautan Kartu Stok membawa `dari`/`sampai` yang terisi. `ledger` meneruskan `$dari`, `$sampai` ke view; `ledgerData` memfilter dengan `whereDate`.

- [ ] **Step 4: View index**

- Dua `<input type="date">` `#filter-dari` dan `#filter-sampai`, label "Dari" dan "Sampai", kelas sama dengan select di sebelahnya.
- Tiga `<th>` "Masuk", "Masuk Free", "Keluar" sesudah "Status", rata kanan; tiga kolom DataTables di posisi sama dengan `className` memuat `kol-gerak` dan `visible: false`.
- `tbl.columns('.kol-gerak').visible(Boolean(dari || sampai))` dipanggil sesudah init dan tiap perubahan tanggal, lalu `tbl.ajax.reload()`.
- `ajax.data` mengirim `dari`, `sampai`; nilainya ikut disimpan (`hsDari`, `hsSampai`) dan dipulihkan sebelum init.

- [ ] **Step 5: View ledger**

Input yang sama, nilai awal dari `$dari`/`$sampai`, dikirim di `ajax.data`, `change` memuat ulang tabel.

- [ ] **Step 6:** Run perintah Step 2, lalu `php artisan test --filter=Stok`. Expected: PASS

- [ ] **Step 7: Commit** `feat: filter stock pages by movement date`

---

### Task 5: Dokumentasi dan verifikasi

**Files:** `DOKUMENTASI_FLOW_BISNIS.md`.

- [ ] **Step 1: Perbarui dokumen**

- Contoh kartu stok: "Baik 200, free 100" menjadi "Masuk 100 (Pembelian), Masuk 100 (Free)"; baris PO Rp0 tercatat free.
- Modul 6: filter tanggal, kolom Masuk / Masuk Free / Keluar, opsi Mutasi Manual "Masuk (IN) – Free".
- Bagian 5.4: rumus HPP Average berbobot qty dibayar, dan `Nilai Stok = Stok Aktual × HPP × porsi_bayar` beserta sumber `masuk_bayar`/`masuk_free` (termasuk hasil batch produk jadi) dan contoh Rp37.500.

- [ ] **Step 2: Verifikasi**

```bash
composer test
git diff --name-only main -- '*.php' | grep -v blade | xargs vendor/bin/pint --test
php artisan migrate
graphify update .
```

Expected: test lulus. Laporkan temuan Pint, jangan reformat baris yang tidak disentuh.

- [ ] **Step 3: Cek di browser**

Skill `run`. Di Stok & Mutasi: isi/kosongkan tanggal (kolom muncul/hilang), buka Kartu Stok lalu kembali (filter bertahan), Mutasi Manual "Masuk – Free" pada barang rak (pilihan lokasi dan Tanggal FIFO tampil). Cek lebar ponsel dan mode gelap. Jalankan `/home/admin/.claude/plugins/cache/impeccable/impeccable/4.10.0/skills/impeccable/scripts/impeccable detect --json --changed`.

- [ ] **Step 4: Commit** `docs: free stock valuation and date filter rules`

- [ ] **Step 5: Catatan sebelum deploy (disampaikan ke pengguna, bukan dijalankan)**

Di data produksi:

```bash
php artisan tinker --execute="echo App\Models\PurchaseOrderItem::where('hpp_per_satuan','<=',0)->where('harga_total','>',0)->count();"
```

Hasil di atas 0 berarti ada baris lama yang akan dibaca free dan perlu diperiksa.
