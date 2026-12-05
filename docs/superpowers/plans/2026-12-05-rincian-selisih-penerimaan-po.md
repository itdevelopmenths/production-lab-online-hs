# Rincian Selisih Penerimaan PO Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Subagents (implementer and reviewer) run on **Sonnet** (`model: "sonnet"`). Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Catat setiap penerimaan PO per jenis (sesuai, rusak, susut, reject, kurang kirim, free, lebih ditagih, toleransi, retur) sehingga jejak stoknya jelas di kartu stok dan laporan barang rusak.

**Architecture:** Tabel baru `barang_datang_rincian` diisi saat Tahap 7. Semua aturan angka ada di satu service `RincianPenerimaanService`. Tahap 8 memposting kartu stok dari rincian lewat `StokService`. Penerimaan tanpa rincian (data lama) tetap memakai aturan lama.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js, PHPUnit (SQLite in-memory), PostgreSQL di dev/prod.

**Spec:** [docs/superpowers/specs/2026-12-05-rincian-selisih-penerimaan-po-design.md](../specs/2026-12-05-rincian-selisih-penerimaan-po-design.md)

## Global Constraints

- Nama kode dan teks UI berbahasa Indonesia.
- HPP per satuan tetap harga PO. Jangan ubah rumus HPP, tagihan, atau pembayaran. Jangan ubah form/route penerimaan lama (`PurchasingController::receive`).
- Mutasi stok hanya lewat `StokService::masuk` / `keluar`.
- Migration dan query harus jalan di PostgreSQL dan SQLite.
- `Model::preventLazyLoading` aktif di test: eager-load relasi `rincian`.
- Jalankan test dengan `php -d memory_limit=1G vendor/bin/phpunit` (batas 128M tidak cukup untuk seluruh suite).
- Tiga test sudah gagal sebelum pekerjaan ini dan bukan tanggung jawab plan: `DesignSystemComponentsTest::test_core_primitives_match_blueprint_markup_and_dark_mode_parity`, `RequestAndTransferHttpTest::test_transfer_lifecycle_and_strict_anti_fraud_receiving_http`, `TransferMonthlyWarehouseDefectDashboardTest::test_tc42_monthly_warehouse_defect_analytics_calculation`.
- Working tree berisi perubahan lain yang belum di-commit. Jangan `git checkout`, `git reset`, atau `git stash`. Commit hanya jika user menyetujuinya; jangan tambahkan trailer `Co-Authored-By` atau atribusi Claude. Jangan push (push ke `main` = deploy).
- Setelah mengubah kode: `graphify update .`. Eksplorasi kode dimulai dengan `graphify query`.

## Review Focus

1. Server menolak form unloading: baris rincian yang sudah diketik harus tetap ada (Task 4).
2. Catatan panjang (500 karakter): posting tidak boleh gagal di PostgreSQL karena `kartu_stok.catatan` hanya 255 (Task 2).
3. Qty desimal (89,7 baik + 10,3 rusak dari 100) harus lolos validasi tanpa galat pembulatan float (Task 1).
4. Input aneh: baris kosong diabaikan; jenis tidak dikenal, jenis `sesuai` dari klien, dan qty ≤ 0 ditolak (Task 1).
5. PO yang sudah di Tahap 8 saat rilis (tanpa rincian) tetap bisa diposting dengan cara lama (Task 2).

## File Structure

| File | Tanggung jawab |
|---|---|
| `database/migrations/2026_12_05_000003_create_barang_datang_rincian_table.php` | Tabel baru |
| `app/Models/BarangDatangRincian.php` | Daftar jenis, label, kelompok |
| `app/Services/Purchasing/RincianPenerimaanService.php` | Validasi, hitungan stok, teks catatan |
| `app/Models/BarangDatangItem.php` | Relasi `rincian`, kondisi, qty stok, baris tampilan |
| `app/Services/Purchasing/PurchasingStageService.php` | Tahap 7 simpan rincian, Tahap 8 posting |
| `app/Http/Controllers/StokController.php` | Tautan referensi kartu stok |
| `app/Services/TransferService.php` | Tiga query laporan barang rusak |
| `resources/views/purchasing/show.blade.php` | Form dan tabel |

---

### Task 1: Tabel, model, dan aturan rincian

**Files:**
- Create: `database/migrations/2026_12_05_000003_create_barang_datang_rincian_table.php`
- Create: `app/Models/BarangDatangRincian.php`
- Create: `app/Services/Purchasing/RincianPenerimaanService.php`
- Test: `tests/Unit/RincianPenerimaanServiceTest.php` (extends `Tests\TestCase`)

**Interfaces — Produces:**
- Tabel `barang_datang_rincian`: `uuid id`, `foreignUuid bardat_item_id` (→ `barang_datang_items`, cascade), `string jenis(20)`, `decimal qty(15,2)`, `text catatan nullable`, timestamps.
- `BarangDatangRincian` (HasUuids): `const JENIS = [key => ['label' => string, 'kelompok' => 'sesuai'|'rugi'|'untung']]` sesuai tabel "Data" di spec (label dan urutan persis); `const JENIS_LOSS = ['rusak','susut','reject']`.
- `RincianPenerimaanService`:
  - `susun(float $qtyPo, float $qtyFisik, array $input, string $namaBarang, string $errorKey): array` mengembalikan `list<array{jenis:string,qty:float,catatan:?string}>`, baris `sesuai` di urutan pertama (dilewati jika qty-nya 0). Melempar `ValidationException` pada key `$errorKey`.
  - `hitungStok(float $qtyFisik, iterable $baris): array{masuk:float,bersih:float}`
  - `ringkasan(iterable $baris): ?string`
  - `catatanMasuk(string $noPo, iterable $baris): string`
  - `$baris` boleh array atau model; akses dengan `$b['jenis']`, `$b['qty']`, `$b['catatan']`.

**Aturan (semua qty dibulatkan 2 desimal sebelum dibandingkan):**
- Baris input yang `jenis` dan `qty`-nya kosong dilewati.
- Ditolak: jenis di luar `JENIS` atau `sesuai`; qty ≤ 0; catatan kosong setelah `trim`; catatan > 500 karakter.
- `Σuntung − Σrugi` harus sama dengan `qtyFisik − qtyPo`.
- `sesuai = qtyPo − Σrugi` tidak boleh negatif. Ini sekaligus menjamin `retur ≤ qtyFisik`.
- Pesan tolakan memuat `$namaBarang`; untuk selisih tidak cocok, memuat juga angka selisih dan angka yang sudah dijelaskan.
- `bersih = qtyFisik − Σretur`; `masuk = bersih + Σ(JENIS_LOSS)`.
- `ringkasan`: baris selain `sesuai`, format `"{Label} {qty}: {catatan}"`, dipisah `"; "`; `null` jika tidak ada.
- `catatanMasuk`: `"Penerimaan PO {noPo}"`. Jika ada `free`, `lebih_ditagih`, atau `toleransi`, tambahkan ` (… PO + {qty} {label huruf kecil singkat})`, dengan angka PO = `Σsesuai + ΣJENIS_LOSS`. Label singkat: `free`, `lebih ditagih`, `toleransi`. Contoh: `Penerimaan PO PO-1 (100 PO + 100 free)`.
- Format qty di teks: `App\Helpers\NumberHelper::formatQty`.

- [ ] **Step 1: Tulis test yang gagal**

```php
private function susun(float $fisik, array $input, float $po = 100): array
{
    return app(RincianPenerimaanService::class)->susun($po, $fisik, $input, 'Alkohol', 'k');
}

private function r(string $jenis, float $qty, string $catatan = 'x'): array
{
    return compact('jenis', 'qty', 'catatan');
}

#[DataProvider('kasusValid')]
public function test_kasus_valid_menghasilkan_stok_yang_benar(float $fisik, array $input, float $sesuai, float $masuk, float $bersih): void
{
    $baris = $this->susun($fisik, array_map(fn ($i) => $this->r(...$i), $input));
    $this->assertEquals($sesuai, collect($baris)->where('jenis', 'sesuai')->sum('qty'));
    $this->assertEquals(['masuk' => $masuk, 'bersih' => $bersih], app(RincianPenerimaanService::class)->hitungStok($fisik, $baris));
}

public static function kasusValid(): array
{
    // fisik, [[jenis, qty]], sesuai, masuk, bersih
    return [
        'sesuai' => [100, [], 100, 100, 100],
        'rusak' => [90, [['rusak', 10]], 90, 100, 90],
        'kurang kirim' => [90, [['kurang_kirim', 10]], 90, 90, 90],
        'free' => [200, [['free', 100]], 100, 200, 200],
        'retur' => [120, [['retur', 20]], 100, 100, 100],
        'semua rusak' => [0, [['rusak', 100]], 0, 100, 0],
        'free dan rusak' => [190, [['free', 100], ['rusak', 10]], 90, 200, 190],
        'selisih nol' => [100, [['free', 10], ['rusak', 10]], 90, 110, 100],
        'desimal' => [89.7, [['rusak', 10.3]], 89.7, 100, 89.7],
    ];
}

#[DataProvider('kasusDitolak')]
public function test_kasus_ditolak(float $fisik, array $input): void
{
    $this->expectException(ValidationException::class);
    $this->susun($fisik, $input);
}

public static function kasusDitolak(): array
{
    $r = fn ($jenis, $qty, $catatan = 'x') => compact('jenis', 'qty', 'catatan');

    return [
        'selisih belum dijelaskan' => [90, []],
        'jumlah tidak cocok' => [90, [$r('rusak', 5)]],
        'jenis tidak dikenal' => [90, [$r('hilang', 10)]],
        'sesuai dari klien' => [90, [$r('sesuai', 10)]],
        'qty nol' => [100, [$r('rusak', 0)]],
        'qty negatif' => [110, [$r('rusak', -10)]],
        'catatan kosong' => [90, [$r('rusak', 10, '  ')]],
        'catatan 501' => [90, [$r('rusak', 10, str_repeat('a', 501))]],
        'sesuai negatif' => [0, [$r('rusak', 150), $r('free', 50)]],
    ];
}

public function test_baris_kosong_diabaikan(): void
{
    $this->assertCount(1, $this->susun(100, [['jenis' => '', 'qty' => '', 'catatan' => '']]));
}

public function test_teks_catatan(): void
{
    $s = app(RincianPenerimaanService::class);
    $free = $this->susun(200, [$this->r('free', 100, 'bonus')]);
    $this->assertSame('Penerimaan PO PO-1 (100 PO + 100 free)', $s->catatanMasuk('PO-1', $free));
    $this->assertSame('Free / Bonus Supplier 100: bonus', $s->ringkasan($free));
    $this->assertNull($s->ringkasan($this->susun(100, [])));
    $this->assertSame('Penerimaan PO PO-1', $s->catatanMasuk('PO-1', $this->susun(90, [$this->r('rusak', 10)])));
}
```

- [ ] **Step 2: Jalankan** `php -d memory_limit=1G vendor/bin/phpunit --filter=RincianPenerimaanServiceTest` → FAIL, class belum ada.
- [ ] **Step 3: Buat migration, model, dan service** sesuai Interfaces dan Aturan.
- [ ] **Step 4: Jalankan lagi** → PASS.

---

### Task 2: Tahap 7 menyimpan rincian, Tahap 8 memposting kartu stok

**Files:**
- Modify: `app/Models/BarangDatangItem.php`
- Modify: `app/Services/Purchasing/PurchasingStageService.php` (`__construct`, `completeStage7`, `completeStage8`)
- Modify: `app/Http/Controllers/StokController.php` (`formatReferenceLink`)
- Modify: `tests/Feature/PurchasingKondisiUnloadingTest.php`, `tests/Feature/PurchasingNineStageAndLeadTimeTest.php`

**Interfaces:**
- Consumes: semua signature Task 1.
- Input: `physical_check[items][{po_item_id}] = {qty_fisik, rincian: [{jenis, qty, catatan}]}`. `keterangan_selisih` dari klien tidak dipakai lagi. `qty_fisik` kosong tetap berarti qty PO.
- Produces pada `BarangDatangItem`:
  - `rincian(): HasMany` (FK `bardat_item_id`)
  - `kondisi(): string` — dari kelompok baris rincian lewat `BarangDatang::ringkasKondisi` (`rugi` → `tidak_sesuai_rugi`, `untung` → `tidak_sesuai_untung`, keduanya → `campuran`); tanpa rincian, dari `selisih` seperti sekarang.
  - `qtyStok(): float` — `qty_diterima`, atau jika null: `qty_fisik − Σretur`.
  - `barisRincian(): Collection` — `{label, kelompok, qty, catatan}` per baris rincian; tanpa rincian, satu baris `label = BarangDatang::labelKondisi($this->kondisi())`, `qty = qty_diterima ?? qty_fisik`, `catatan = keterangan_selisih`.

**Perilaku:**
- Tahap 7: `errorKey = "physical_check.items.{$poItem->id}.rincian"`. Simpan rincian per item; `keterangan_selisih = ringkasan()`; header `kondisi` dari kondisi semua item.
- Tahap 8: `loadMissing('items.poItem', 'items.rincian')`. Item dengan rincian: `qty_diterima = bersih`; jika `masuk > 0`, `StokService::masuk` (`'pembelian'`, `$po->id`, `catatanMasuk`); lalu satu `keluar` per baris `JENIS_LOSS` (`'rusak_penerimaan_po'`, `$po->id`, `"{Label} penerimaan PO {no_po}: {catatan}"`). Catatan kartu stok dipotong `Str::limit(..., 250)`. Item tanpa rincian: perilaku sekarang, tidak diubah.
- `formatReferenceLink`: `pembelian` dan `rusak_penerimaan_po` menaut ke `purchasing.show`; label `rusak_penerimaan_po` = `Rusak Penerimaan PO`.

- [ ] **Step 1: Ganti test lama dengan test yang gagal.** Di `PurchasingKondisiUnloadingTest`, pertahankan `setUp` dan `poAtUnloading`; ganti `kondisiProvider`, test kondisi, test campuran, test catatan wajib, dan `qtyTidakSesuaiProvider` dengan:

```php
private function terima(PurchaseOrder $po, float $fisik, array $rincian): BarangDatang
{
    return $this->stages->completeStage7($po, $this->gudangUser, [
        'items' => [$po->items[0]->id => ['qty_fisik' => $fisik, 'rincian' => array_map(
            fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => $r[2] ?? 'catatan gudang'], $rincian
        )]],
    ]);
}

public static function kasusProvider(): array
{
    // fisik, rincian, kondisi, [[tipe, qty]] kartu stok, tambah stok
    return [
        'sesuai' => [100, [], 'sesuai', [['in', 100]], 100],
        'rusak' => [90, [['rusak', 10]], 'tidak_sesuai_rugi', [['in', 100], ['out', 10]], 90],
        'kurang kirim' => [90, [['kurang_kirim', 10]], 'tidak_sesuai_rugi', [['in', 90]], 90],
        'free' => [200, [['free', 100]], 'tidak_sesuai_untung', [['in', 200]], 200],
        'retur' => [120, [['retur', 20]], 'tidak_sesuai_untung', [['in', 100]], 100],
        'semua rusak' => [0, [['rusak', 100]], 'tidak_sesuai_rugi', [['in', 100], ['out', 100]], 0],
        'free dan rusak' => [190, [['free', 100], ['rusak', 10]], 'campuran', [['in', 200], ['out', 10]], 190],
    ];
}

#[DataProvider('kasusProvider')]
public function test_kartu_stok_saldo_dan_hpp(float $fisik, array $rincian, string $kondisi, array $kartu, float $tambah): void
{
    $po = $this->poAtUnloading();
    $item = $po->items[0];
    $stok = app(StokService::class);
    $awal = $stok->saldo($item->produk_id, $this->gudang->id);

    $bardat = $this->terima($po, $fisik, $rincian);
    $this->assertSame($kondisi, $bardat->kondisi);
    $this->assertEquals(0, KartuStok::where('referensi_id', $po->id)->count());

    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $baris = KartuStok::where('referensi_id', $po->id)->get()
        ->sortBy(fn ($k) => $k->tipe === 'in' ? 0 : 1)->values();
    $this->assertEquals($kartu, $baris->map(fn ($k) => [$k->tipe, (float) $k->qty])->all());
    $this->assertEquals($awal + $tambah, $stok->saldo($item->produk_id, $this->gudang->id));
    $this->assertEquals($tambah, (float) $bardat->items()->first()->qty_diterima);
    if ($tambah > 0) {
        $this->assertEquals(100.0, $stok->averagePoHppMap([$item->produk_id])[$item->produk_id]);
    }
}

public function test_selisih_tanpa_rincian_ditolak(): void
{
    $this->expectException(ValidationException::class);
    $this->terima($this->poAtUnloading(), 90, []);
}

public function test_catatan_panjang_tetap_bisa_diposting(): void
{
    $po = $this->poAtUnloading();
    $this->terima($po, 90, [['rusak', 10, str_repeat('a', 500)]]);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    KartuStok::where('referensi_id', $po->id)->get()
        ->each(fn ($k) => $this->assertLessThanOrEqual(255, mb_strlen($k->catatan)));
}

public function test_penerimaan_tanpa_rincian_diposting_cara_lama(): void
{
    $po = $this->poAtUnloading();
    $this->terima($po, 90, [['rusak', 10]]);
    BarangDatangRincian::query()->delete();
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $this->assertEquals([['in', 90.0]], KartuStok::where('referensi_id', $po->id)->get()
        ->map(fn ($k) => [$k->tipe, (float) $k->qty])->all());
}
```

Di `PurchasingNineStageAndLeadTimeTest::test_stage_7_unloading_partial_damage_...`, ganti `keterangan_selisih` item 1 dengan `'rincian' => [['jenis' => 'rusak', 'qty' => 20, 'catatan' => '20 unit rusak dalam perjalanan']]`, hapus `keterangan_selisih` item 2, dan ubah assertion `keterangan_selisih` menjadi `assertStringContainsString('20 unit rusak dalam perjalanan', ...)`. Assertion stok setelah Tahap 8 tidak berubah (+80, +50).

- [ ] **Step 2: Jalankan** `--filter='PurchasingKondisiUnloadingTest|PurchasingNineStageAndLeadTimeTest'` → FAIL.
- [ ] **Step 3: Implementasikan** model, Tahap 7, Tahap 8, dan tautan kartu stok. Halaman PO memanggil `kondisi()`, jadi tambahkan `'barangDatang.items.rincian'` ke `load([...])` di `PurchasingController::show` sekarang.
- [ ] **Step 4: Jalankan lagi** → PASS. Test halaman di `PurchasingKondisiUnloadingTest` dan assertion halaman di test Nine Stage boleh masih gagal sampai Task 4; catat di laporan.

---

### Task 3: Laporan barang rusak

**Files:**
- Modify: `app/Services/TransferService.php` (`barangRusakPurchasingRows`, query `$purchasingLogs` di `getRecentDefectLogs`, `fetchPurchasingDefectEntries`, docblock `barangRusakList`)
- Modify: `resources/views/barang-rusak/index.blade.php` (subtitle: ganti "selisih kurang penerimaan PO" dengan "barang rusak, susut, dan reject penerimaan PO")
- Test: `tests/Feature/BarangRusakPenerimaanPoTest.php`

**Interfaces:**
- Consumes: `BarangDatangRincian::JENIS_LOSS`, tabel `barang_datang_rincian`.
- Produces: satu helper privat `lossPenerimaanSub(): Builder` yang mengembalikan per `bardat_item_id` kolom `qty_loss` (Σ `JENIS_LOSS`), dipakai ketiga query lewat `leftJoinSub`.

**Perilaku, sama untuk ketiga query:**
- Item dengan rincian: `qty_rusak = qty_loss`, hanya jika `bd.status_posting = 'diposting'` (belum diposting = 0).
- Item tanpa rincian: aturan lama (`selisih < 0` → `ABS(selisih)`).
- `barangRusakPurchasingRows` dan log terbaru hanya menampilkan baris dengan `qty_rusak > 0`. Tetap satu baris per item PO.
- `fetchPurchasingDefectEntries` tetap mengembalikan semua item (untuk pembagi); `qty_total` dan `qty_baik` tidak diubah.

- [ ] **Step 1: Tulis test yang gagal.** Fixture sama dengan `PurchasingKondisiUnloadingTest::poAtUnloading` (PO 100, GD-PUSAT).

```php
public function test_hanya_rusak_susut_reject_dari_penerimaan_terposting(): void
{
    $po = $this->poAtUnloading();
    // fisik 85: rusak 5 + susut 3 + reject 2 + kurang kirim 5
    $this->terima($po, 85, [['rusak', 5], ['susut', 3], ['reject', 2], ['kurang_kirim', 5]]);

    $this->assertCount(0, $this->laporan());

    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $laporan = $this->laporan();
    $this->assertCount(1, $laporan);
    $this->assertEquals(10.0, $laporan[0]->total_rusak);
    $this->assertCount(1, $laporan[0]->details);
    $this->assertEquals(100.0, $laporan[0]->total_dikirim);

    $log = app(TransferService::class)->getRecentDefectLogs(20)
        ->filter(fn ($l) => str_contains(json_encode($l), $po->no_po));
    $this->assertCount(1, $log);

    $analitik = app(TransferService::class)->getCombinedMonthlyWarehouseDefectAnalytics(now()->year, null, $this->gudang->id);
    $this->assertStringContainsString('"purchasing":10', json_encode($analitik));
}

public function test_kurang_kirim_saja_tidak_masuk_barang_rusak(): void
{
    $po = $this->poAtUnloading();
    $this->terima($po, 90, [['kurang_kirim', 10]]);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $this->assertCount(0, $this->laporan());
}

private function laporan(): \Illuminate\Support\Collection
{
    return app(TransferService::class)->barangRusakList([$this->gudang->id], now()->startOfMonth(), now());
}
```

Sebelum Step 2, cek bentuk return analitik (`getCombinedMonthlyWarehouseDefectAnalytics`) dan sesuaikan assertion terakhir ke key `purchasing` yang sebenarnya, dengan nilai tetap 10.

- [ ] **Step 2: Jalankan** `--filter=BarangRusakPenerimaanPoTest` → FAIL (laporan berisi sebelum posting; total 15).
- [ ] **Step 3: Implementasikan** helper dan ketiga query.
- [ ] **Step 4: Jalankan** `--filter='BarangRusak|Dashboard|Defect'` → hanya kegagalan lama yang tersisa. Test lama tanpa rincian harus tetap lulus tanpa diubah.

---

### Task 4: Form unloading dan tabel halaman PO

**Files:**
- Modify: `resources/views/purchasing/show.blade.php` (form Tahap 7; tabel Riwayat Penerimaan; tabel Verifikasi Tahap 8; `$qtyReceived` sekitar baris 640; `bardatForm()`)
- Modify: `tests/Feature/PurchasingKondisiUnloadingTest.php`, `tests/Feature/PurchasingNineStageAndLeadTimeTest.php`

**Interfaces — Consumes:** `BarangDatangItem::barisRincian()`, `kondisi()`, `qtyStok()`, `BarangDatangRincian::JENIS`.

**Form Tahap 7** (sketsa di spec, bagian "Form unloading"):
- Per barang: Qty Fisik, daftar baris (`select` jenis tanpa `sesuai`, input qty `step="0.01" min="0.01"`, input catatan `required maxlength="500"`, tombol "Hapus"), tombol "Tambah rincian".
- Nama field: `physical_check[items][{id}][rincian][{n}][jenis|qty|catatan]`.
- Status per barang: `sisa = (qtyFisik − qtyPo) − (Σuntung − Σrugi)`. `sisa = 0` dan selisih ≠ 0 → "Selisih sudah dijelaskan"; `sisa ≠ 0` → "Belum dijelaskan: {sisa}". Teks status `aria-live="polite"`.
- Setiap input punya label yang terbaca (`aria-label` memuat nama barang). Layar 390px: baris rincian menumpuk, tanpa scroll horizontal.
- `bardatForm()` mengisi ulang `qty_terima` dan `rincian` dari `old('physical_check.items')` (pakai `@js`). Pertahankan `receiptItems` dan `getDiff` karena form penerimaan lama juga memakainya.
- Error server sudah ditampilkan oleh `app-layout`; jangan tambah blok error baru.
- Ikuti kelas dan komponen yang sudah dipakai di form ini.

**Tabel Verifikasi Tahap 8 dan Riwayat Penerimaan:** kolom `Barang | Dipesan (PO) | Jenis | Qty | Catatan`, satu baris per `barisRincian()`. Nama barang dan Dipesan hanya di baris pertama tiap barang (`rowspan`). Warna badge jenis mengikuti kelompok: `sesuai` success, `rugi` danger, `untung` warning.

**Progres Penerimaan Fisik:** `$qtyReceived` = Σ `qtyStok()`.

- [ ] **Step 1: Tulis test yang gagal.** Ganti test halaman di `PurchasingKondisiUnloadingTest`:

```php
public function test_form_dan_tabel_rincian(): void
{
    $po = $this->poAtUnloading();
    $this->actingAs($this->gudangUser);

    $this->get(route('purchasing.show', $po))->assertOk()
        ->assertSee('Tambah rincian')
        ->assertSee('Kurang Kirim')
        ->assertSee('[rincian]', false)
        ->assertDontSee('[keterangan_selisih]', false);

    $this->terima($po, 90, [['rusak', 5, 'botol pecah'], ['kurang_kirim', 5, 'supplier kurang']]);

    $this->get(route('purchasing.show', $po))->assertOk()
        ->assertSeeInOrder(['Jenis', 'Qty', 'Catatan', 'Sesuai', 'Rusak', 'botol pecah', 'Kurang Kirim', 'supplier kurang']);
}

public function test_input_bertahan_setelah_ditolak_server(): void
{
    $po = $this->poAtUnloading();
    $id = $po->items[0]->id;
    $this->actingAs($this->gudangUser);

    $this->from(route('purchasing.show', $po))
        ->followingRedirects()
        ->post(route('purchasing.stages.complete', [$po, PoStage::STAGE_7]), [
            'physical_check' => ['items' => [$id => ['qty_fisik' => 90, 'rincian' => [
                ['jenis' => 'rusak', 'qty' => 5, 'catatan' => 'catatan-tetap-ada'],
            ]]]],
        ])
        ->assertOk()
        ->assertSee('catatan-tetap-ada');
}
```

Di test Nine Stage, ganti assertion halaman `-20` / `Tidak Sesuai (Rugi)` dan regex `<td>` 80/50 agar mencocokkan tabel baru: kondisi header "Tidak Sesuai (Rugi)", baris Sesuai 80, Rusak 20, Sesuai 50, dan tetap tanpa `,00`.

- [ ] **Step 2: Jalankan** `--filter='PurchasingKondisiUnloadingTest|PurchasingNineStageAndLeadTimeTest'` → FAIL pada test halaman.
- [ ] **Step 3: Implementasikan** form, `bardatForm()`, kedua tabel, dan progres.
- [ ] **Step 4: Jalankan lagi** → PASS.
- [ ] **Step 5: Cek tampilan** di 1440px dan 390px: ketik qty 90 dari PO 100, tambah dua baris, hapus satu, pastikan status "Belum dijelaskan" berubah. Jalankan `impeccable detect --json` pada `show.blade.php` bila tersedia.

---

### Task 5: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (baris Tahap 7 "Unloading" dan Tahap 8)
- Modify: `PANDUAN_PENGGUNA_NON_TEKNIS.md` (baris "Unloading (Bongkar Muat)")

- [ ] **Step 1: Perbarui dokumentasi** dengan tabel jenis, aturan angka, dan contoh kartu stok dari spec.
- [ ] **Step 2: Jalankan seluruh test** `php -d memory_limit=1G vendor/bin/phpunit` → hanya tiga kegagalan lama.
- [ ] **Step 3:** `php vendor/bin/pint` hanya pada file baru dari plan ini (jangan memformat ulang file lama).
- [ ] **Step 4:** `graphify update .`
- [ ] **Step 5: Laporkan** bahwa `php artisan migrate` perlu dijalankan di lokal.
