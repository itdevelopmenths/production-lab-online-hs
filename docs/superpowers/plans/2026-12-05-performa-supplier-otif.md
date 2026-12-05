# Performa Supplier (OTIF) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman laporan yang meranking supplier berdasarkan OTIF dari penerimaan PO, dengan rincian per invoice dan bahan.

**Architecture:** `SupplierOtifService` menghitung langsung dari `purchase_orders`, `barang_datang`, `barang_datang_items`, dan `barang_datang_rincian`; tidak ada tabel baru dan tidak ada penulisan data. `ReportController::otif` merender satu halaman Blade di bawah menu Laporan, dijaga permission baru `report.otif`.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js + Tailwind 4, Spatie laravel-permission, PHPUnit (SQLite in-memory; produksi PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-05-performa-supplier-otif-design.md`

## Global Constraints

- Hanya membaca data. Halaman detail PO dan alur penerimaan tidak diubah.
- Tanpa tabel baru, ekspor, grafik, atau nilai rupiah.
- Teks UI berbahasa Indonesia. Nama halaman: "Performa Supplier (OTIF)".
- `Model::preventLazyLoading` aktif di test: semua relasi harus di-eager-load.
- Kueri harus portabel antara SQLite dan PostgreSQL.
- Qty ditampilkan dengan `NumberHelper::formatQty`.
- Commit tanpa trailer `Co-Authored-By` atau atribusi Claude. Jangan push.
- Working tree sudah berisi perubahan fitur rincian selisih yang belum di-commit (termasuk `DOKUMENTASI_FLOW_BISNIS.md`). Sebelum mulai, tanyakan kepada pemilik repo apakah itu di-commit dulu. Jangan ikutkan perubahan itu ke commit fitur ini.
- Jika menjelajah kode, jalankan `graphify query "<pertanyaan>"` sebelum grep atau membaca file; setelah mengubah kode, jalankan `graphify update .`.

## Review Focus

1. Penerimaan lama tanpa rincian: yang ditampilkan harus qty selisihnya (misalnya 10), bukan qty yang diterima (90).
2. Bahan PO yang tidak tercatat di penerimaan: muncul di daftar dan membuat PO tidak In Full.
3. Supplier yang semua PO-nya tanpa ETA: On Time dan OTIF "—", di urutan bawah, tanpa pembagian nol.
4. PO dibatalkan atau penerimaan belum diposting: tidak ikut angka apa pun.
5. Filter tanggal: batas periode inklusif, parameter kosong memakai default, rentang terbalik ditolak.

Test untuk kelimanya ada di Task 1 (1–4, batas periode) dan Task 2 (parameter kosong dan rentang terbalik).

---

### Task 1: `SupplierOtifService`

**Files:**
- Create: `app/Services/Purchasing/SupplierOtifService.php`
- Test: `tests/Feature/SupplierOtifTest.php`

**Interfaces:**
- Consumes: `BarangDatangRincian::JENIS` (`label`, `kelompok`), `BarangDatangItem::barisRincian()`, `BarangDatangItem::qtyStok()`.
- Produces:

```php
/**
 * Satu elemen per PO yang dihitung.
 * Kunci: po (PurchaseOrder), supplier_id (int), supplier_nama (string), tanggal_terima (Carbon),
 * on_time (?bool), hari_telat (?int, 0 bila tepat waktu), in_full (bool), otif (?bool),
 * items: list<array{nama: string, satuan: string, qty_po: float, qty_stok: float,
 *                   rincian: list<array{label: string, kelompok: string, qty: float, catatan: ?string}>}>
 * Urut tanggal_terima terbaru. $gudangIds null = semua gudang; [] = tidak ada.
 */
public function transaksi(CarbonInterface $dari, CarbonInterface $sampai, ?int $supplierId = null, ?array $gudangIds = null): Collection

/**
 * Satu elemen per supplier, sudah terurut.
 * Kunci: supplier_id, supplier_nama, jumlah_po (int), transaksi (Collection),
 * on_time, in_full, otif: masing-masing array{memenuhi: int, dinilai: int, rate: ?float}
 */
public function ranking(Collection $transaksi): Collection
```

- [ ] **Step 1: Write the failing test**

`tests/Feature/SupplierOtifTest.php`, `use RefreshDatabase`, `setUp` memanggil `$this->seed()`. Helper:

```php
private function supplier(string $nama): Supplier
{
    return Supplier::create(['nama' => $nama, 'kategori' => 'lokal', 'is_active' => true]);
}

/** PO satu bahan qty 100 dengan satu penerimaan. $rincian: [[jenis, qty], ...] */
private function poDiterima(Supplier $supplier, array $opsi = []): PurchaseOrder
{
    $o = $opsi + [
        'eta' => '2026-11-10', 'terima' => '2026-11-10', 'rincian' => [], 'selisih' => null,
        'posting' => 'diposting', 'status' => 'selesai', 'gudang' => 'GD-PUSAT', 'catat_item' => true,
    ];
    $user = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
    $baris = array_map(fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => 'catatan '.$r[0]], $o['rincian']);
    $fisik = app(RincianPenerimaanService::class)->qtyFisik(100, $baris);
    $selisih = $o['selisih'] ?? $fisik - 100;

    $po = PurchaseOrder::create([
        'no_po' => 'PO-'.uniqid(), 'supplier_id' => $supplier->id,
        'gudang_id' => Gudang::where('kode', $o['gudang'])->firstOrFail()->id,
        'tanggal' => '2025-01-01', 'eta' => $o['eta'], 'status' => $o['status'],
        'skema_bayar' => 'tempo', 'created_by' => $user->id,
    ]);
    $item = $po->items()->create([
        'produk_id' => Produk::bahan()->active()->firstOrFail()->id,
        'qty' => 100, 'harga_total' => 10000, 'hpp_per_satuan' => 100,
    ]);
    $bardat = BarangDatang::create([
        'po_id' => $po->id, 'tanggal_terima' => $o['terima'], 'kondisi' => 'sesuai',
        'status_posting' => $o['posting'], 'created_by' => $user->id,
    ]);
    if ($o['catat_item']) {
        $bardat->items()->create([
            'po_item_id' => $item->id, 'qty_fisik' => 100 + $selisih,
            'qty_diterima' => 100 + $selisih, 'selisih' => $selisih,
        ])->rincian()->createMany($baris);
    }

    return $po;
}

private function transaksi(string $dari = '2026-01-01', string $sampai = '2026-12-31', ?array $gudangIds = null): Collection
{
    return app(SupplierOtifService::class)->transaksi(Carbon::parse($dari), Carbon::parse($sampai), null, $gudangIds);
}

private function ranking(): Collection
{
    return app(SupplierOtifService::class)->ranking($this->transaksi());
}
```

Test:

```php
public function test_rate_sesuai_contoh_sepuluh_po(): void
{
    $s = $this->supplier('PT Aroma');
    $telat = ['terima' => '2026-11-12'];
    $kurang = ['rincian' => [['kurang_kirim', 10]]];
    foreach (range(1, 6) as $i) { $this->poDiterima($s); }
    $this->poDiterima($s, $kurang);
    $this->poDiterima($s, $kurang);
    $this->poDiterima($s, $telat);
    $this->poDiterima($s, $telat + $kurang);

    $baris = $this->ranking()->sole();

    $this->assertSame(10, $baris['jumlah_po']);
    $this->assertSame(['memenuhi' => 8, 'dinilai' => 10, 'rate' => 80.0], $baris['on_time']);
    $this->assertSame(['memenuhi' => 7, 'dinilai' => 10, 'rate' => 70.0], $baris['in_full']);
    $this->assertSame(['memenuhi' => 6, 'dinilai' => 10, 'rate' => 60.0], $baris['otif']);
}

public static function jenisProvider(): array
{
    return [
        'rusak' => [[['rusak', 10]], false],
        'susut' => [[['susut', 10]], false],
        'reject' => [[['reject', 10]], false],
        'kurang kirim' => [[['kurang_kirim', 10]], false],
        'free' => [[['free', 10]], true],
        'lebih ditagih' => [[['lebih_ditagih', 10]], true],
        'toleransi' => [[['toleransi', 10]], true],
        'retur' => [[['retur', 10]], true],
        'free tidak menutupi rusak' => [[['free', 10], ['rusak', 10]], false],
    ];
}

#[DataProvider('jenisProvider')]
public function test_jenis_rincian_menentukan_in_full(array $rincian, bool $inFull): void
{
    $this->poDiterima($this->supplier('A'), ['rincian' => $rincian]);

    $this->assertSame($inFull, $this->transaksi()->sole()['in_full']);
}

public function test_on_time_memakai_eta_terakhir(): void
{
    $po = $this->poDiterima($this->supplier('A'), ['eta' => '2026-11-10', 'terima' => '2026-11-12']);

    $t = $this->transaksi()->sole();
    $this->assertFalse($t['on_time']);
    $this->assertSame(2, $t['hari_telat']);
    $this->assertFalse($t['otif']);

    $po->update(['eta' => '2026-11-12']);

    $t = $this->transaksi()->sole();
    $this->assertTrue($t['on_time']);
    $this->assertSame(0, $t['hari_telat']);
    $this->assertTrue($t['otif']);
}

public function test_po_tanpa_eta_hanya_dinilai_in_full(): void
{
    $this->poDiterima($this->supplier('Tanpa ETA'), ['eta' => null]);
    $this->poDiterima($this->supplier('Selalu Telat'), ['terima' => '2026-11-20']);

    $ranking = $this->ranking();

    $this->assertSame(['Selalu Telat', 'Tanpa ETA'], $ranking->pluck('supplier_nama')->all());
    $this->assertSame(['memenuhi' => 0, 'dinilai' => 0, 'rate' => null], $ranking[1]['otif']);
    $this->assertSame(['memenuhi' => 0, 'dinilai' => 0, 'rate' => null], $ranking[1]['on_time']);
    $this->assertSame(['memenuhi' => 1, 'dinilai' => 1, 'rate' => 100.0], $ranking[1]['in_full']);
}

public function test_satu_bahan_gagal_membuat_po_tidak_in_full(): void
{
    $po = $this->poDiterima($this->supplier('A'));
    $item = $po->items()->create([
        'produk_id' => Produk::bahan()->active()->skip(1)->firstOrFail()->id,
        'qty' => 50, 'harga_total' => 5000, 'hpp_per_satuan' => 100,
    ]);
    $po->barangDatang()->firstOrFail()->items()->create([
        'po_item_id' => $item->id, 'qty_fisik' => 45, 'qty_diterima' => 45, 'selisih' => -5,
    ])->rincian()->create(['jenis' => 'rusak', 'qty' => 5, 'catatan' => 'pecah']);

    $t = $this->transaksi()->sole();

    $this->assertCount(2, $t['items']);
    $this->assertFalse($t['in_full']);
}

public function test_penerimaan_lama_tanpa_rincian_menampilkan_qty_selisih(): void
{
    $this->poDiterima($this->supplier('A'), ['selisih' => -10]);

    $t = $this->transaksi()->sole();

    $this->assertFalse($t['in_full']);
    $this->assertSame(90.0, $t['items'][0]['qty_stok']);
    $this->assertSame('Kurang/Rusak (data lama)', $t['items'][0]['rincian'][0]['label']);
    $this->assertSame(10.0, $t['items'][0]['rincian'][0]['qty']);
}

public function test_bahan_tidak_tercatat_di_penerimaan_tidak_in_full(): void
{
    $this->poDiterima($this->supplier('A'), ['catat_item' => false]);

    $t = $this->transaksi()->sole();

    $this->assertFalse($t['in_full']);
    $this->assertSame(0.0, $t['items'][0]['qty_stok']);
    $this->assertSame('Tidak tercatat di penerimaan', $t['items'][0]['rincian'][0]['label']);
    $this->assertSame(100.0, $t['items'][0]['rincian'][0]['qty']);
}

public function test_po_batal_dan_belum_diposting_diabaikan(): void
{
    $s = $this->supplier('A');
    $this->poDiterima($s, ['status' => 'dibatalkan']);
    $this->poDiterima($s, ['posting' => 'belum', 'status' => 'berjalan']);

    $this->assertCount(0, $this->transaksi());
}

public function test_batas_periode_inklusif(): void
{
    $s = $this->supplier('A');
    foreach (['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'] as $tgl) {
        $this->poDiterima($s, ['terima' => $tgl]);
    }

    $this->assertSame(
        ['2026-11-30', '2026-11-01'],
        $this->transaksi('2026-11-01', '2026-11-30')->map(fn ($t) => $t['tanggal_terima']->toDateString())->all()
    );
}

public function test_urutan_ranking(): void
{
    // OTIF sama (0%) diurutkan In Full, lalu jumlah PO, lalu nama.
    $telat = ['terima' => '2026-11-20'];
    $this->poDiterima($this->supplier('D Kurang'), $telat + ['rincian' => [['kurang_kirim', 1]]]);
    $this->poDiterima($this->supplier('C Satu'), $telat);
    $this->poDiterima($this->supplier('B Satu'), $telat);
    $dua = $this->supplier('E Dua');
    $this->poDiterima($dua, $telat);
    $this->poDiterima($dua, $telat);
    $this->poDiterima($this->supplier('Z Sempurna'));

    $this->assertSame(
        ['Z Sempurna', 'E Dua', 'B Satu', 'C Satu', 'D Kurang'],
        $this->ranking()->pluck('supplier_nama')->all()
    );
}

public function test_dibatasi_gudang(): void
{
    $po = $this->poDiterima($this->supplier('A'));

    $this->assertCount(1, $this->transaksi(gudangIds: [$po->gudang_id]));
    $this->assertCount(0, $this->transaksi(gudangIds: []));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SupplierOtifTest`
Expected: FAIL, `Class "App\Services\Purchasing\SupplierOtifService" not found`

- [ ] **Step 3: Implement `SupplierOtifService`**

Keputusan yang tidak ditentukan oleh signature:
- Kueri: `PurchaseOrder` dengan `status != 'dibatalkan'` dan punya `barangDatang` berstatus `diposting` pada periode (`whereDate`); muat hanya penerimaan `diposting`. Eager load `supplier`, `items.produk`, `barangDatang.items.rincian`. Gudang memakai `purchase_orders.gudang_id`.
- Satu PO bisa punya lebih dari satu penerimaan: `tanggal_terima` = yang terakhir, qty dan rincian dijumlahkan per `po_item_id`.
- `in_full` per bahan gagal bila: ada rincian berkelompok `rugi`; atau tanpa rincian dan `selisih < 0`; atau tidak tercatat.
- `rincian` keluaran tidak memuat kelompok `sesuai`. Dengan rincian: pakai `barisRincian()`. Tanpa rincian dan `selisih != 0`: satu baris, qty `abs(selisih)`, catatan `keterangan_selisih`, label `Kurang/Rusak (data lama)` (kelompok `rugi`) atau `Lebih (data lama)` (kelompok `untung`). Tidak tercatat: label `Tidak tercatat di penerimaan`, kelompok `rugi`, qty = qty PO.
- `rate` = `round(memenuhi / dinilai * 100, 1)`, `null` bila `dinilai` 0.
- Urutan: rate OTIF turun (`null` paling bawah), rate In Full turun, `jumlah_po` turun, nama naik.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=SupplierOtifTest`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Services/Purchasing/SupplierOtifService.php tests/Feature/SupplierOtifTest.php
git add app/Services/Purchasing/SupplierOtifService.php tests/Feature/SupplierOtifTest.php
git commit -m "feat(laporan): hitung On Time, In Full, dan OTIF per supplier"
```

---

### Task 2: Permission, halaman, menu, dan dokumentasi

**Files:**
- Create: `database/migrations/2026_12_05_000004_add_report_otif_permission.php`
- Create: `resources/views/reports/otif.blade.php`
- Modify: `app/Services/Authorization/PermissionCatalogService.php` (aksi grup `report`)
- Modify: `database/seeders/PermissionSeeder.php` (daftar `$permissions` dan daftar role purchasing)
- Modify: `app/Http/Controllers/ReportController.php`
- Modify: `routes/web.php` (grup `reports.`)
- Modify: `resources/views/components/app-layout.blade.php` (grup menu Laporan)
- Modify: `resources/views/reports/index.blade.php` (kartu baru)
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (bagian baru 5.10 dan matriks bagian 7)
- Test: `tests/Feature/SupplierOtifTest.php`

**Interfaces:**
- Consumes: `SupplierOtifService::transaksi()` dan `::ranking()` dari Task 1; `LocationScopeService::getAccessibleWarehouseIds(User): ?array`.
- Produces: permission `report.otif` (label `Lihat Performa Supplier (OTIF)`); route `reports.otif` = GET `laporan/otif` dengan `can:report.otif`; `ReportController::otif(Request $request, SupplierOtifService $otif, LocationScopeService $scope)`; query string `dari`, `sampai`, `supplier_id`.

- [ ] **Step 1: Write the failing test** (tambahkan ke `SupplierOtifTest`)

```php
public static function aksesProvider(): array
{
    return [
        ['manager', 200], ['purchasing', 200],
        ['gudang', 403], ['operasional', 403], ['fulfillment', 403],
    ];
}

#[DataProvider('aksesProvider')]
public function test_akses_per_role(string $role, int $status): void
{
    $user = User::where('email', "{$role}@heavenscent.id")->firstOrFail();

    $this->actingAs($user)->get(route('reports.otif'))->assertStatus($status);

    $menu = $this->actingAs($user)->get(route('reports.index'));
    $status === 200
        ? $menu->assertSee(route('reports.otif'))
        : $menu->assertDontSee(route('reports.otif'));
}

public function test_halaman_menampilkan_ranking_dan_rincian_invoice(): void
{
    $this->travelTo('2026-12-05');
    $s = $this->supplier('PT Aroma');
    $this->poDiterima($s);
    $this->poDiterima($s);
    $po = $this->poDiterima($s, ['terima' => '2026-11-12', 'rincian' => [['rusak', 10]]]);

    $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
        ->get(route('reports.otif'))
        ->assertOk()
        ->assertSee('PT Aroma')
        ->assertSee('66,7%')
        ->assertSee('(2/3)')
        ->assertSee(route('purchasing.show', $po))
        ->assertSee('Telat 2 hari')
        ->assertSee('Tidak In Full')
        ->assertSee('catatan rusak');
}

public function test_periode_default_dua_belas_bulan_dan_parameter_kosong(): void
{
    $this->travelTo('2026-12-05');
    $this->poDiterima($this->supplier('Baru'), ['terima' => '2025-12-05']);
    $this->poDiterima($this->supplier('Lama'), ['terima' => '2025-12-04']);
    $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail());

    foreach ([[], ['dari' => '', 'sampai' => '', 'supplier_id' => '']] as $query) {
        $ranking = $this->get(route('reports.otif', $query))->assertOk()->viewData('ranking');
        $this->assertSame(['Baru'], $ranking->pluck('supplier_nama')->all());
    }
}

public function test_rentang_tanggal_terbalik_ditolak(): void
{
    $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
        ->get(route('reports.otif', ['dari' => '2026-11-30', 'sampai' => '2026-11-01']))
        ->assertSessionHasErrors('sampai');
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=SupplierOtifTest`
Expected: FAIL, `Route [reports.otif] not defined`

- [ ] **Step 3: Permission**

Tambahkan `report.otif` ke `PermissionCatalogService` dan `PermissionSeeder`. Migration mengikuti `2026_11_26_000001_add_purchasing_edit_invoice_eta_permission.php`: buat permission, berikan ke role `purchasing`, bersihkan cache; `down()` menghapusnya.

- [ ] **Step 4: Route dan `ReportController::otif`**

- Default: `sampai` = hari ini, `dari` = `sampai` dikurangi 12 bulan. Pakai `filled()` agar parameter kosong jatuh ke default.
- Validasi: `dari` dan `sampai` bertipe date, `sampai` `after_or_equal` `dari`; `supplier_id` nullable integer.
- Gudang dari `getAccessibleWarehouseIds()`.
- View data: `ranking`, `suppliers` (semua supplier termasuk nonaktif, urut nama), `dari`, `sampai`, `supplierId`.

- [ ] **Step 5: View `reports/otif.blade.php`**

Ikuti pola `reports/lead-time.blade.php` (`x-app-layout`, `x-page-header`, form filter GET, `x-card` dengan class `tbl-modern`).
- Tabel ranking: `#`, Supplier, PO, On Time, In Full, OTIF. Sel rate: `80% (8/10)`, koma desimal (`66,7%`), `—` bila `rate` null.
- Klik nama supplier (tombol dengan `aria-expanded`, Alpine) membuka daftar PO di bawah barisnya.
- Kepala PO: `no_invoice` (`—` bila kosong), `no_po` menaut ke `purchasing.show`, ETA, tanggal terima, badge `Tepat Waktu` / `Telat N hari` / `Tanpa ETA`, badge `In Full` / `Tidak In Full`.
- Tabel bahan: Bahan, Dipesan, Stok bertambah, Rincian selisih (label, qty, catatan; `—` bila tidak ada).
- Tanpa data: `Belum ada penerimaan PO pada periode ini.`
- Tanpa pagination; filter periode membatasi jumlah data.

- [ ] **Step 6: Menu**

Di `app-layout.blade.php`, tambahkan item "Performa Supplier (OTIF)" dalam `@can('report.otif')` di grup Laporan, mengikuti item Lead Time (termasuk pencarian menu), dan kecualikan `reports.otif` dari kondisi aktif item "Laporan". Di `reports/index.blade.php`, tambahkan kartu serupa dalam `@can('report.otif')`.

- [ ] **Step 7: Dokumentasi**

`DOKUMENTASI_FLOW_BISNIS.md`: tambah `### 5.10 Performa Supplier (OTIF)` berisi tabel dan butir "Aturan hitung" dari spec beserta contoh 80% / 70% / 60%. Di matriks bagian 7, tambah baris `Lihat Performa Supplier (OTIF)`: ✅ Purchasing dan Manager, ❌ lainnya.

- [ ] **Step 8: Run tests to verify they pass**

Run: `php artisan test --filter=SupplierOtifTest`
Expected: PASS

Run: `composer test`
Expected: seluruh suite PASS

Run: `npm run build`
Expected: build selesai tanpa error (kelas Tailwind baru ikut terbentuk)

- [ ] **Step 9: Cek di browser**

Login sebagai purchasing, buka Laporan → Performa Supplier (OTIF), buka satu supplier. Periksa tema terang, gelap, dan lebar ponsel.

- [ ] **Step 10: Commit**

```bash
vendor/bin/pint app/Http/Controllers/ReportController.php database/migrations/2026_12_05_000004_add_report_otif_permission.php tests/Feature/SupplierOtifTest.php
graphify update .
git add database/migrations/2026_12_05_000004_add_report_otif_permission.php resources/views/reports app/Services/Authorization/PermissionCatalogService.php database/seeders/PermissionSeeder.php app/Http/Controllers/ReportController.php routes/web.php resources/views/components/app-layout.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/SupplierOtifTest.php docs/superpowers/specs/2026-12-05-performa-supplier-otif-design.md docs/superpowers/plans/2026-12-05-performa-supplier-otif.md
git commit -m "feat(laporan): halaman Performa Supplier (OTIF)"
```
