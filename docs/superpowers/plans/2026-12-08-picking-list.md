# Picking List FIFO Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Transfer keluar dari gudang berlokasi mendapat Picking List FIFO yang mencadangkan lot, bisa dicetak, dan memotong rak saat dikirim; setelah itu aktivasi lokasi rak dibuka.

**Architecture:** Cadangan dihitung dari `picking_list_items` milik Picking List aktif (`CadanganService`); `LokasiService` memakainya untuk semua pengeluaran lot. `PickingListService` membuat dan mengubah Picking List; `TransferService` memanggilnya saat buat, kirim, dan batal.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine, yajra DataTables, Spatie Permission, dompdf; test di SQLite in-memory, lokasi juga di PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-08-picking-list-design.md`

## Global Constraints

- Branch `feat/picking-list`. Jangan commit ke `main`. Jangan tambahkan trailer Claude pada commit.
- Teks UI dan identifier berbahasa Indonesia. Query portabel SQLite dan PostgreSQL; cast uuid ke `VARCHAR(36)` saat join ke kolom string.
- `Model::preventLazyLoading` aktif di test: eager load semua relasi yang disentuh.
- Aturan bisnis yang gagal melempar `App\Exceptions\LokasiException` (atau `ValidationException` untuk isian form).
- `stok_lokasi` hanya ditulis oleh service di `app/Services/Lokasi/`. Pengunci lot memakai `lockForUpdate` urut `id`.
- Status: `draft`, `siap_ambil`, `selesai`, `dibatalkan`. Aktif = `draft` + `siap_ambil`. Nomor `PL-YYYYMM-0001`.
- Qty ambil selalu bilangan bulat.
- Permission baru `picking.kelola`, `picking.override`, `picking.cetak` untuk manager dan gudang, lewat migration + `PermissionSeeder` + `PermissionCatalogService`. Semua tindakan juga mengecek `LocationScopeService::canAccessWarehouse` terhadap gudang asal.
- Test: `php -d memory_limit=1G vendor/bin/phpunit --filter=<nama>`. Tiga test sudah gagal di `main` (`DesignSystemComponentsTest`, `RequestAndTransferHttpTest::test_transfer_lifecycle…`, `TransferMonthlyWarehouseDefectDashboardTest::test_tc42…`).
- Setelah mengubah kode: `graphify update .`.

## Review Focus

- Dua baris barang yang sama dalam satu Transfer: baris kedua tidak boleh memakai qty yang sudah dicadangkan baris pertama (Task 3).
- Form lama dikirim setelah Transfer sudah dikirim atau dibatalkan: ditolak, tidak mengubah apa pun (Task 4).
- Id lot milik barang atau gudang lain dikirim pada NON FIFO: ditolak (Task 4).
- Lot yang sebagian dicadangkan: pindah atau keluar tepat sebesar sisa bebas berhasil, lebih satu ditolak (Task 2).
- User tanpa akses gudang asal membuka URL ubah atau cetak: 403 (Task 6 dan 7).

---

### Task 1: Skema, model, permission

**Files:**
- Create: `database/migrations/2026_12_09_000001_create_picking_list_tables.php`, `database/migrations/2026_12_09_000002_add_picking_permissions.php`, `app/Models/PickingList.php`, `app/Models/PickingListItem.php`
- Modify: `app/Models/Transfer.php`, `app/Models/TransferItem.php`, `database/seeders/PermissionSeeder.php`, `app/Services/Authorization/PermissionCatalogService.php`
- Test: `tests/Feature/Lokasi/SkemaPickingTest.php`

**Interfaces:**
- Produces: tabel PRD 8.5/8.6 dengan perbedaan: `picking_list.created_by` nullable `nullOnDelete`; `picking_list_items.stok_lokasi_id` nullable `nullOnDelete`; tambahan `sumber_tipe` string(30) dan `sumber_id` string(36) default `''`. Kolom `transfer_items.qty_diminta` decimal(15,2) nullable.
- Produces: `PickingList` (uuid; `const AKTIF = ['draft','siap_ambil']`; relasi `items()`, `transfer()`, `gudang()`, `pic()`, `creator()`; `scopeAktif`; `bisaDicetak(): bool` = `siap_ambil|selesai`; `bisaDiubah(): bool` = aktif; `AuditableOperation` dengan `getAuditModuleName()` = `picking_list`, `getAuditReferenceNumber()` = `no_picking`).
- Produces: `PickingListItem` (uuid; relasi `pickingList()`, `transferItem()`, `produk()`, `lokasi()`; cast qty `float`, `tanggal_fifo` `date`). `Transfer::pickingList(): HasOne`. `TransferItem::pickingItems(): HasMany`, `qty_diminta` fillable.

- [ ] **Step 1: Tulis test gagal**

```php
public function test_permission_picking_untuk_manager_dan_gudang_saja(): void
{
    $this->seed();
    foreach (['picking.kelola', 'picking.override', 'picking.cetak'] as $izin) {
        $this->assertTrue(Role::findByName('manager')->hasPermissionTo($izin), $izin);
        $this->assertTrue(Role::findByName('gudang')->hasPermissionTo($izin), $izin);
        $this->assertFalse(Role::findByName('operasional')->hasPermissionTo($izin), $izin);
    }
}

public function test_tabel_dan_kolom_tersedia(): void
{
    $this->assertTrue(Schema::hasColumns('picking_list', ['no_picking', 'transfer_id', 'request_id', 'gudang_id', 'status', 'pic_user_id', 'dicetak_pada', 'jumlah_cetak', 'alasan_batal', 'created_by']));
    $this->assertTrue(Schema::hasColumns('picking_list_items', ['transfer_item_id', 'produk_id', 'stok_lokasi_id', 'lokasi_id', 'tanggal_fifo', 'sumber_tipe', 'sumber_id', 'urutan', 'metode', 'qty_rekomendasi', 'qty_ambil', 'alasan_override']));
    $this->assertTrue(Schema::hasColumn('transfer_items', 'qty_diminta'));
}
```

- [ ] **Step 2:** Run `--filter=SkemaPickingTest`. Expected: FAIL (tabel/permission tidak ada).
- [ ] **Step 3:** Implementasikan migration (pola permission: `2026_12_08_000002_add_lokasi_permissions.php`), model, seeder, dan grup katalog `picking` ("Picking List").
- [ ] **Step 4:** Run `--filter='SkemaPickingTest|CustomRoleManagementTest|PagePermissionTest'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): skema, model, dan permission picking list`.

### Task 2: Cadangan lot dan BR-L06

**Files:**
- Create: `app/Services/Lokasi/CadanganService.php`, `tests/Feature/Lokasi/SiapkanPicking.php`
- Modify: `app/Services/Lokasi/LokasiService.php` (`pindah`, `keluarkanFifo`, `keluarkanLot`)
- Test: `tests/Feature/Lokasi/CadanganTest.php`

**Interfaces:**
- Produces: `CadanganService::perLot(array $lotIds): array` (`[stok_lokasi_id => float]`, hanya Picking List aktif); `nomorPenahan(array $lotIds): string` (`PL-…, PL-…`); `tersediaPerProduk(int $gudangId): array` (`[produk_id => float]`: barang rak di gudang aktif = Σ(`qty_sisa` − cadangan) lokasi aktif bukan karantina; selain itu `stok.qty_saat_ini`).
- Produces: trait test `SiapkanPicking` (memakai `SiapkanRak`): `cadangkan(StokLokasi $lot, float $qty, string $status = 'draft'): PickingList` (menulis Transfer, PickingList, dan satu item langsung lewat model); `ops(): Gudang` (gudang tipe `operasional`).

- [ ] **Step 1: Tulis test gagal**

```php
public function test_pindah_hanya_boleh_sebesar_sisa_bebas(): void
{
    $lot = $this->isi($this->binA, 100);
    $pl = $this->cadangkan($lot, 70);
    $layanan = app(LokasiService::class);

    try {
        $layanan->pindah($lot->id, [['lokasi_id' => $this->binB->id, 'qty' => 31]]);
        $this->fail('harus ditolak');
    } catch (LokasiException $e) {
        $this->assertStringContainsString($pl->no_picking, $e->getMessage());
    }

    $layanan->pindah($lot->id, [['lokasi_id' => $this->binB->id, 'qty' => 30]]);
    $this->assertEquals(70, $lot->fresh()->qty_sisa);
}

public function test_mutasi_keluar_melewati_qty_yang_dicadangkan(): void
{
    $a = $this->isi($this->binA, 50, '2026-11-01');
    $b = $this->isi($this->binA, 50, '2026-11-05');
    $this->cadangkan($a, 40);

    app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 20, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id));

    $this->assertEquals(40, $a->fresh()->qty_sisa);
    $this->assertEquals(40, $b->fresh()->qty_sisa);
}
```
Tambah: `keluarkanLot` melebihi sisa bebas ditolak; Picking List `selesai`/`dibatalkan` tidak mencadangkan; `tersediaPerProduk` mengurangi cadangan dan mengabaikan lokasi karantina.

- [ ] **Step 2:** Run `--filter=CadanganTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan. Cadangan dihitung setelah baris lot terkunci. Pesan penolakan menyebut `nomorPenahan`.
- [ ] **Step 4:** Run `--filter='CadanganTest|PindahLokasiTest|LokasiStokTest|PenerimaanKeRakTest|MutasiManualRakTest'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): cadangan lot dihitung dari picking list aktif`.

### Task 3: Pembuatan otomatis dan rekomendasi FIFO

**Files:**
- Create: `app/Services/Picking/PickingListService.php`
- Modify: `app/Services/TransferService.php` (`create`)
- Test: `tests/Feature/Lokasi/BuatPickingListTest.php`

**Interfaces:**
- Consumes: `CadanganService::perLot`, `LokasiService::berlaku(int $produkId, int $gudangId)`.
- Produces: `PickingListService::perlu(Transfer $t): bool`; `buat(Transfer $t): ?PickingList` (null bila tidak perlu; dipakai juga untuk draft lama; menolak bila status bukan `draft` atau sudah punya Picking List); `isiFifo(PickingList $pl, TransferItem $item): void` (hapus baris item, isi ulang dari `qty_diminta`, set `qty_dikirim`).
- Produces: `SiapkanPicking::transfer(array $items): Transfer` (`[[produk_id, qty]]`, `jenis` `pemenuhan_request_bahan`, dari `$this->pusat` ke `ops()`, lewat `TransferService::create`, return `->fresh(['items', 'pickingList.items.lokasi'])`); `contohPrd(): array` mengisi `binA` 4000 (`2026-11-02`), `binB` 5000 (`2026-11-20`), `rcv` 990 (`2026-12-05`).

- [ ] **Step 1: Tulis test gagal**

```php
public function test_rekomendasi_fifo_contoh_prd(): void   // TC-L06
{
    [$a, $b] = $this->contohPrd();
    $t = $this->transfer([[$this->botol->id, 6000]]);

    $this->assertSame('draft', $t->pickingList->status);
    $this->assertStringStartsWith('PL-'.date('Ym').'-', $t->pickingList->no_picking);
    $this->assertEquals([$a->id => 4000, $b->id => 2000], $t->pickingList->items->pluck('qty_ambil', 'stok_lokasi_id')->all());
    $this->assertEquals(6000, $t->items[0]->qty_dikirim);
}

public function test_stok_kurang_menurunkan_qty_kirim(): void   // TC-L07
{
    $this->contohPrd();
    $t = $this->transfer([[$this->botol->id, 12000]]);

    $this->assertEquals(9990, $t->items[0]->qty_dikirim);
    $this->assertEquals(12000, $t->items[0]->qty_diminta);
}

public function test_baris_kedua_dan_transfer_kedua_tidak_memakai_cadangan(): void   // TC-L08
{
    $this->isi($this->binA, 600);
    $t1 = $this->transfer([[$this->botol->id, 400], [$this->botol->id, 150]]);
    $t2 = $this->transfer([[$this->botol->id, 200]]);

    $this->assertEquals(550, $t1->pickingList->items->sum('qty_ambil'));
    $this->assertEquals(50, $t2->items[0]->qty_dikirim);
}
```
Tambah: barang non-rak ikut Transfer tanpa baris picking dan `qty_dikirim` tetap; Transfer tanpa barang rak tidak punya Picking List; lokasi karantina dan nonaktif dilewati; urutan tanggal sama memakai kode lokasi; sisa 10.5 hanya diambil 10; item tanpa stok ber-`qty_dikirim` 0; semua item 0 melempar `ValidationException` dan Transfer tidak tersimpan; Request tetap `disetujui` saat ditolak.

- [ ] **Step 2:** Run `--filter=BuatPickingListTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan. Urutan calon: `tanggal_fifo`, `lokasi.kode`, `created_at` (kunci dulu urut `id`, urutkan di PHP). Tersedia dibulatkan ke bawah. `buat` dipanggil di akhir transaksi `TransferService::create`; `qty_diminta` diisi dari input.
- [ ] **Step 4:** Run `--filter='BuatPickingListTest|Transfer|Request'`. Expected: PASS kecuali test yang sudah gagal di `main`.
- [ ] **Step 5:** Commit `feat(picking): picking list otomatis dengan rekomendasi FIFO`.

### Task 4: Ubah Picking List

**Files:**
- Modify: `app/Services/Picking/PickingListService.php`
- Test: `tests/Feature/Lokasi/UbahPickingListTest.php`

**Interfaces:**
- Produces: `pilihPic(PickingList $pl, ?int $userId): void`; `nonFifo(PickingList $pl, TransferItem $item, array $ambil, string $alasan): void` (`[stok_lokasi_id => qty]`); `kembaliFifo(PickingList $pl, TransferItem $item): void`; `ubahQty(PickingList $pl, array $qty, ?string $alasan): void` (`[picking_list_item_id => qty]`, 0..`qty_rekomendasi`); `siapAmbil(PickingList $pl): void`. Semua mengunci baris `picking_list` dan menolak bila tidak `bisaDiubah()` atau Transfer bukan `draft`.

- [ ] **Step 1: Tulis test gagal**

```php
public function test_non_fifo_wajib_alasan(): void   // TC-L09
{
    [, , $c] = $this->contohPrd();
    $t = $this->transfer([[$this->botol->id, 500]]);
    $layanan = app(PickingListService::class);

    $this->assertThrows(fn () => $layanan->nonFifo($t->pickingList, $t->items[0], [$c->id => 500], ' '), ValidationException::class);

    $layanan->nonFifo($t->pickingList, $t->items[0], [$c->id => 500], 'Bin atas tidak terjangkau');
    $baris = $t->pickingList->items()->sole();
    $this->assertSame(['non_fifo', 500.0], [$baris->metode, $baris->qty_ambil]);
}

public function test_turunkan_qty_menurunkan_qty_kirim_dan_melepas_cadangan(): void
{
    $lot = $this->isi($this->binA, 100);
    $t = $this->transfer([[$this->botol->id, 80]]);
    $baris = $t->pickingList->items[0];

    app(PickingListService::class)->ubahQty($t->pickingList, [$baris->id => 60], 'Fisik hanya 60');

    $this->assertEquals(60, $t->items[0]->fresh()->qty_dikirim);
    $this->assertEquals([$lot->id => 60], app(CadanganService::class)->perLot([$lot->id]));
}
```
Tambah: lot milik barang lain / gudang lain ditolak; total NON FIFO > `qty_diminta` ditolak; qty desimal atau negatif ditolak; qty > `qty_rekomendasi` ditolak; menaikkan kembali ditolak bila lot sudah dicadangkan dokumen lain; `kembaliFifo` mengembalikan rekomendasi; ubah setelah status `selesai` atau Transfer dibatalkan ditolak; PIC tanpa akses gudang ditolak; `siapAmbil` dari `draft` menjadi `siap_ambil`.

- [ ] **Step 2:** Run `--filter=UbahPickingListTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan. Setiap perubahan baris menyetel `qty_dikirim` = Σ `qty_ambil` item itu. NON FIFO: hapus baris item dulu, lalu validasi terhadap sisa bebas; `qty_rekomendasi` = `qty_ambil`.
- [ ] **Step 4:** Run `--filter='UbahPickingListTest|BuatPickingListTest'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): NON FIFO, qty aktual, PIC, dan siap ambil`.

### Task 5: Kirim, batal, nonaktifkan

**Files:**
- Modify: `app/Services/TransferService.php` (`ship`, `executeCancellation`), `app/Services/Lokasi/LokasiService.php` (pesan di `catat`), `app/Services/Lokasi/SaldoAwalLokasiService.php` (`nonaktifkan`), `resources/views/pdf/surat-jalan.blade.php` (lewati qty 0)
- Test: `tests/Feature/Lokasi/KirimPickingTest.php`

**Interfaces:**
- Consumes: `PickingListService::perlu`, `LokasiKonteks::dariLot(array $ambil)`.
- Produces: `ship` menolak (`ValidationException` kunci `status`) bila `perlu` dan Picking List tidak ada atau bukan `siap_ambil`, atau semua item 0.

- [ ] **Step 1: Tulis test gagal**

```php
public function test_kirim_memotong_lot_lalu_batal_mengembalikan(): void   // TC-L10, L11, L12
{
    [$a, $b, $c] = $this->contohPrd();
    $t = $this->transfer([[$this->botol->id, 6000]]);
    $manager = auth()->user();
    $layanan = app(TransferService::class);

    $this->assertThrows(fn () => $layanan->ship($t->fresh(), $manager), ValidationException::class);

    app(PickingListService::class)->siapAmbil($t->pickingList);
    $layanan->ship($t->fresh(), $manager);

    $this->assertSame([0.0, 3000.0, 990.0], [$a->fresh()->qty_sisa, $b->fresh()->qty_sisa, $c->fresh()->qty_sisa]);
    $this->assertEquals(3990, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertSame('selesai', $t->pickingList->fresh()->status);
    $this->assertSame(2, MutasiLokasi::where('referensi_id', $t->id)->where('jenis', 'keluar')->count());

    $layanan->cancel($t->fresh(), $manager, 'Salah kirim');
    $this->assertSame([4000.0, 5000.0], [$a->fresh()->qty_sisa, $b->fresh()->qty_sisa]);
}
```
Tambah: batal draft → Picking List `dibatalkan` dan cadangan lepas; item ber-qty 0 dilewati; semua 0 ditolak; Transfer campuran memotong barang non-rak seperti biasa; POST `transfers.store` dengan `action=ship` dari gudang berlokasi ditolak tanpa menyimpan Transfer; draft yang dibuat sebelum gudang aktif ditolak kirim sampai `buat` + `siapAmbil`; `nonaktifkan` ditolak selama ada Picking List aktif dan berhasil setelah dibatalkan, riwayat baris tetap ada; dua Transfer yang berbagi satu lot sama-sama terkirim tanpa lot negatif, dan kirim ulang Transfer yang sama ditolak (TC-L19).

- [ ] **Step 2:** Run `--filter=KirimPickingTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan. Di dalam transaksi `ship`: set Picking List `selesai` **sebelum** `keluar` (melepas cadangannya sendiri), lalu per item kirim `lokasi: LokasiKonteks::dariLot(...)` bila punya baris atau `berlaku`. Pesan baru `LokasiException` di `catat`: `…lokasinya wajib diisi. Untuk koreksi pakai Mutasi Manual; pengiriman transfer lewat Picking List.`
- [ ] **Step 4:** Run `--filter='KirimPickingTest|Transfer|SaldoAwal|LokasiStok'`. Expected: PASS kecuali test yang sudah gagal di `main`.
- [ ] **Step 5:** Commit `feat(picking): kirim memotong lot sesuai picking list`.

### Task 6: Panel Picking List di detail Transfer

**Files:**
- Create: `app/Http/Controllers/PickingListController.php`, `resources/views/transfers/_picking.blade.php`
- Modify: `routes/web.php`, `app/Http/Controllers/TransferController.php` (`show`, `create`), `resources/views/transfers/show.blade.php`, `resources/views/transfers/create.blade.php`
- Test: `tests/Feature/Lokasi/LayarPickingTest.php`

**Interfaces:**
- Produces: route di grup `transfers.`: `picking.buat` (POST `{transfer}/picking`), `picking.pic` (PUT `{transfer}/picking/pic`, `pic_user_id`), `picking.siap-ambil` (POST), `picking.item` (PUT `{transfer}/picking/item/{item}`: `metode` `fifo|non_fifo`, `ambil[lot_id]`, `alasan`), `picking.qty` (PUT: `qty[item_id]`, `alasan`). Semua `can:picking.kelola`; `non_fifo` juga `picking.override`; `item` harus milik `{transfer}` (404).
- Produces: panel hanya tampil bila ada Picking List atau (`draft` dan `perlu`).

- [ ] **Step 1: Tulis test gagal:** manager melihat nomor PL, kode lokasi, `Siap Ambil`; tombol kirim tidak tampil saat PL `draft` dan tampil saat `siap_ambil`; PUT qty lewat HTTP mengubah `qty_dikirim`; role operasional melihat panel tanpa tombol ubah dan POST → 403; user `gudang@` yang dibatasi ke gudang lain → 403; `non_fifo` tanpa `picking.override` → 403; `{item}` milik Transfer lain → 404; form buat Transfer dari gudang berlokasi memuat id gudang itu di data penyembunyi tombol `Kirim Sekarang`; item "Tidak Cukup" berlabel; baris dengan `qty_ambil` < rekomendasi menampilkan `Koreksi lewat Mutasi Manual`.
- [ ] **Step 2:** Run `--filter=LayarPickingTest`. Expected: FAIL (route tidak ada).
- [ ] **Step 3:** Implementasikan. Form NON FIFO berupa modal per item berisi lot dengan sisa bebas (lot milik item ini dihitung bebas). Di form buat Transfer, tombol `value="ship"` `x-show` mati bila gudang asal berlokasi dan keterangan "Kirim setelah Picking List Siap Ambil." tampil.
- [ ] **Step 4:** Run `--filter='LayarPickingTest|ViewRendering|PagePermission'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): panel picking list di detail transfer`.

### Task 7: Cetak PDF

**Files:**
- Create: `resources/views/pdf/picking-list.blade.php`
- Modify: `PickingListController`, `PickingListService`, `routes/web.php`, `transfers/_picking.blade.php`, `resources/views/requests/show.blade.php`, `app/Http/Controllers/RequestController.php` (`data`, `show`)
- Test: `tests/Feature/Lokasi/CetakPickingTest.php`

**Interfaces:**
- Produces: `PickingListService::dataCetak(PickingList $pl): array{baris: Collection, nonRak: Collection, tidakTersedia: Collection}` (`baris`: `sku, nama, tanggal_fifo, kode_lokasi, qty, satuan, no_po`, urut `kode_lokasi`, `qty_ambil` > 0); route `transfers.picking.cetak` GET, `can:picking.cetak`.

- [ ] **Step 1: Tulis test gagal** (TC-L17): `dataCetak` mengurutkan menurut kode lokasi walau urutan FIFO berbeda; `no_po` terisi untuk lot dari penerimaan PO; barang non-rak ada di `nonRak`; item 0 di `tidakTersedia`; GET cetak → 200 `application/pdf` dan `jumlah_cetak` naik 1; `draft` → redirect dengan error, `jumlah_cetak` tetap; operasional dan user gudang lain → 403; tombol `Cetak Picking List` muncul di detail dan daftar Request hanya saat bisa dicetak; render view `pdf.picking-list` memuat `PARAF` dan No. Request.
- [ ] **Step 2:** Run `--filter=CetakPickingTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan dengan `pdf.layout` (tanpa flex/grid), kolom sesuai spec bagian 9.
- [ ] **Step 4:** Run `--filter='CetakPickingTest|SuratJalan|CetakPo'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): cetak picking list PDF`.

### Task 8: Riwayat Picking List

**Files:**
- Create: `resources/views/picking-list/index.blade.php`
- Modify: `PickingListController` (`index`, `data`, `export`), `routes/web.php`, `resources/views/requests/index.blade.php` (tab)
- Test: `tests/Feature/Lokasi/RiwayatPickingTest.php`

**Interfaces:**
- Produces: route `picking-list.index|data|export` (`can:transfer.view`); filter query `dari`, `sampai`, `status`, `pic`, `sku`, `selisih=1`.

- [ ] **Step 1: Tulis test gagal:** daftar memuat nomor PL, Transfer, Request, status, PIC; tiap filter menyaring; `selisih=1` hanya yang punya baris `qty_ambil` < `qty_rekomendasi`; user yang dibatasi gudang lain mendapat daftar kosong; export CSV mengikuti filter dan sel berawalan `=` diamankan (`BacaCsv::amankan`); halaman Request punya tautan tab `Picking List`.
- [ ] **Step 2:** Run `--filter=RiwayatPickingTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan mengikuti pola `StokLokasiController` (data + export).
- [ ] **Step 4:** Run `--filter='RiwayatPickingTest|ViewRendering|PagePermission'`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): riwayat picking list dan export`.

### Task 9: Dicadangkan dan Tersedia di layar stok

**Files:**
- Modify: `app/Services/Lokasi/LokasiQuery.php` (`stokFifo`), `app/Http/Controllers/StokLokasiController.php`, `app/Http/Controllers/StokController.php` (`lokasiInfo`), `resources/views/stok/index.blade.php`, `app/Services/Lokasi/LokasiRingkasanService.php`, `resources/views/stok/lokasi/_ringkasan.blade.php`, `app/Http/Controllers/RequestController.php` (`create`), `resources/views/requests/create.blade.php`
- Test: `tests/Feature/Lokasi/StokDicadangkanTest.php`

**Interfaces:**
- Consumes: `CadanganService::perLot`, `tersediaPerProduk`.
- Produces: `stokFifo` menambah kolom `dicadangkan`, `tersedia`; `lokasiInfo` lot menambah `tersedia`; ringkasan menambah `picking_siap_ambil` (int).

- [ ] **Step 1: Tulis test gagal:** lot 100 dicadangkan 70 → tab FIFO menampilkan 70 dan 30, export memuat kolom `Dicadangkan`, `Tersedia`; `lokasi-info` mengembalikan `tersedia` 30; ringkasan `picking_siap_ambil` = 1 setelah `siapAmbil`; form Request Bahan memilih Gudang Bahan Baku Pusat sebagai pengirim default dan memuat peta stok tersedia `produk_id => 30`; request produk jadi tidak berubah.
- [ ] **Step 2:** Run `--filter=StokDicadangkanTest`. Expected: FAIL.
- [ ] **Step 3:** Implementasikan. Subquery cadangan dengan `leftJoinSub`. Default pengirim hanya bila `jenis` `request_bahan` dan belum dipilih.
- [ ] **Step 4:** Run `--filter='StokDicadangkanTest|LayarStokRakTest|RingkasanDanRekonsiliasiTest|MutasiManualRakTest|Request'`. Expected: PASS kecuali test yang sudah gagal di `main`.
- [ ] **Step 5:** Commit `feat(picking): tampilkan qty dicadangkan dan tersedia`.

### Task 10: Buka aktivasi, saldo awal, dokumentasi

**Files:**
- Modify: `config/lokasi.php`, `app/Services/Lokasi/SaldoAwalLokasiService.php` (`muat`, `bacaFile`), `DOKUMENTASI_FLOW_BISNIS.md` (5.12), `CLAUDE.md` (paragraf Rack lots)
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

- [ ] **Step 1: Tulis test gagal:** `config('lokasi.aktivasi_dibuka')` bawaan bernilai `true` (baca `require config_path('lokasi.php')`); muat file berisi qty `12,5` ditolak dengan pesan `harus bulat` dan tidak menyimpan apa pun.
- [ ] **Step 2:** Run `--filter=SaldoAwalLokasiTest`. Expected: FAIL pada dua test baru.
- [ ] **Step 3:** Implementasikan. `muat` mengunci baris gudang dan memeriksa ulang status aktif **di dalam** transaksi. Komentar `Bagian D` di `muat` diganti: baris picking memakai `nullOnDelete`.
- [ ] **Step 4:** Run suite penuh. Expected: hanya 3 kegagalan lama. Jalankan juga `tests/Feature/Lokasi` pada PostgreSQL sementara (initdb di direktori scratchpad; set `DB_CONNECTION=pgsql` dan variabel `DB_*`). Expected: PASS.
- [ ] **Step 5:** Commit `feat(picking): buka aktivasi lokasi rak dan dokumentasi`.
