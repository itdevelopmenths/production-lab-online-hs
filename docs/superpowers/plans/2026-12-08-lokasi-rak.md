# Modul Lokasi Rak Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Stok barang rak di gudang berlokasi tercatat per lokasi dan lot FIFO, dan jumlahnya selalu sama dengan stok gudang.

**Architecture:** `LokasiService` dipanggil dari `StokService::post` dalam transaksi yang sama, mengikuti pola `LapisanBiayaService`. Pemanggil menyertakan `LokasiKonteks`; barang rak tanpa konteks ditolak. Layar, saldo awal, dan ringkasan dibangun di atas service itu.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Alpine, yajra DataTables, Spatie permission, PostgreSQL (dev/prod) dan SQLite in-memory (test).

**Spec:** `docs/superpowers/specs/2026-12-08-lokasi-rak-design.md`

## Global Constraints

- Kerja di branch `feat/lokasi-rak`. Jangan push ke `main` (memicu deploy production). Commit tanpa trailer atribusi Claude. Jangan commit `DOKUMENTASI_DATABASE.md`.
- Test: `php -d memory_limit=1G vendor/bin/phpunit`. Tiga test sudah gagal di `main` dan bukan tanggung jawab rencana ini: `DesignSystemComponentsTest`, `RequestAndTransferHttpTest::test_transfer_lifecycle_and_strict_anti_fraud_receiving_http`, `TransferMonthlyWarehouseDefectDashboardTest`.
- Migration dan query harus jalan di PostgreSQL dan SQLite. `Model::preventLazyLoading` aktif di test: eager-load semua relasi yang disentuh.
- Aturan rak berlaku hanya bila `gudang.pakai_lokasi_rak` **dan** `kategori.dicatat_di_rak`. Selain itu perilaku lama tidak berubah.
- Stok hanya berubah lewat `StokService`. Tabel `stok_lokasi` dan `mutasi_lokasi` hanya ditulis service di `app/Services/Lokasi/`. `mutasi_lokasi` hanya bertambah.
- Qty lot 2 desimal, tidak boleh negatif. Kode Area Penerimaan: `RCV`.
- Error aturan bisnis: lempar `App\Exceptions\LokasiException` (turunan `DomainException`); jangan catch-redirect di controller.
- Akses gudang per user lewat `LocationScopeService`. Manager tidak otomatis lolos permission.
- Nama, pesan, dan teks UI bahasa Indonesia. Setelah ubah kode jalankan `graphify update .`.

## Review Focus

- Qty `1.5` di CSV saldo awal harus ditolak, bukan terbaca 15 (Task 8).
- CSV hasil simpan Excel dengan pemisah `;` dan BOM tetap terbaca (Task 6).
- Transfer dengan dua baris SKU sama lalu dibatalkan: tiap baris kembali tepat sekali (Task 2).
- Produk dipindah ke kategori rak lewat model (importer, bukan form) saat berstok di gudang aktif: ditolak (Task 5).
- Nama barang berawalan `=` di export CSV tidak dijalankan sebagai rumus Excel (Task 9).

---

## Struktur file

| File | Tanggung jawab |
|---|---|
| `app/Services/Lokasi/LokasiKonteks.php` | Dari mana / ke mana sebuah mutasi |
| `app/Services/Lokasi/LokasiService.php` | Satu-satunya penulis lot saat stok berubah atau pindah |
| `app/Services/Lokasi/LokasiRakService.php` | Master lokasi dan import-nya |
| `app/Services/Lokasi/SaldoAwalLokasiService.php` | Muat saldo, selisih, aktivasi |
| `app/Services/Lokasi/LokasiQuery.php` | Query layar dan export |
| `app/Services/Lokasi/LokasiRingkasanService.php` | Angka ringkasan |
| `app/Services/Lokasi/BacaCsv.php` | Baca CSV dan amankan sel export |

---

### Task 1: Skema, model, dan hak akses

**Files:**
- Create: `database/migrations/2026_12_08_000001_create_lokasi_rak_tables.php`, `database/migrations/2026_12_08_000002_add_lokasi_permissions.php`, `app/Models/LokasiRak.php`, `app/Models/StokLokasi.php`, `app/Models/MutasiLokasi.php`, `app/Exceptions/LokasiException.php`, `config/lokasi.php`
- Modify: `app/Models/Gudang.php`, `app/Models/Kategori.php` (fillable + cast), `app/Services/Authorization/PermissionCatalogService.php`, `database/seeders/PermissionSeeder.php`
- Test: `tests/Feature/Lokasi/SkemaLokasiTest.php`

**Interfaces:**
- Produces: kolom `gudang.pakai_lokasi_rak`, `kategori.dicatat_di_rak` (boolean, default false). Tabel:
  - `lokasi_rak(id, gudang_id, kode(30), rak(10)?, level(10)?, bin(10)?, tipe(15), is_active, keterangan?, timestamps)`; unique `(gudang_id, kode)`.
  - `stok_lokasi(id, gudang_id, lokasi_id, produk_id, tanggal_fifo date, sumber_tipe(30), sumber_id(36) NOT NULL default '', qty_sisa decimal(15,2), timestamps)`; unique `(lokasi_id, produk_id, tanggal_fifo, sumber_tipe, sumber_id)`; index `(gudang_id, produk_id, tanggal_fifo)`.
  - `mutasi_lokasi(id uuid, waktu, tanggal, gudang_id, produk_id, jenis(15), dari_lokasi_id?, ke_lokasi_id?, qty, tanggal_fifo, sumber_tipe?, sumber_id?, referensi_tipe(30), referensi_id(36)?, kelompok_id uuid?, kartu_stok_id uuid?, catatan?, created_by?, created_at)`.
  - Semua FK ke gudang/produk/lokasi/kartu_stok `restrictOnDelete`; `created_by` `nullOnDelete`.
  - `CHECK (qty_sisa >= 0)` hanya bila bisa dibuat portabel (PostgreSQL dan SQLite); bila tidak, lot negatif dijaga `LokasiService`.
- Produces: model `LokasiRak` (`TIPE_SIMPAN='simpan'`, `TIPE_PENERIMAAN='penerimaan'`, `TIPE_KARANTINA='karantina'`, relasi `gudang`, `lot`), `StokLokasi` (relasi `lokasi`, `produk`, `gudang`), `MutasiLokasi` (`HasUuids`, `UPDATED_AT = null`, relasi `produk`, `dariLokasi`, `keLokasi`, `pencatat`).
- Produces: `LokasiException extends DomainException`; `config('lokasi.aktivasi_dibuka') === false`.
- Produces: permission `lokasi.kelola`, `lokasi.mutasi` (manager, gudang), `lokasi.koreksi` (manager).

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_hak_akses_lokasi_dibagi_sesuai_peran(): void
{
    $this->seed();
    $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
    $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
    $purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();

    foreach (['lokasi.kelola', 'lokasi.mutasi', 'lokasi.koreksi'] as $izin) {
        $this->assertContains($izin, app(PermissionCatalogService::class)->getAllPermissionKeys());
        $this->assertTrue($manager->can($izin), $izin);
        $this->assertFalse($purchasing->can($izin), $izin);
    }
    $this->assertTrue($gudang->can('lokasi.kelola') && $gudang->can('lokasi.mutasi'));
    $this->assertFalse($gudang->can('lokasi.koreksi'));
}

public function test_migration_memberi_izin_ke_peran_yang_sudah_ada(): void
{
    $this->seed();
    Permission::whereIn('name', ['lokasi.kelola', 'lokasi.mutasi', 'lokasi.koreksi'])->get()->each->delete();

    (require database_path('migrations/2026_12_08_000002_add_lokasi_permissions.php'))->up();

    $this->assertTrue(Role::findByName('gudang')->hasPermissionTo('lokasi.mutasi'));
    $this->assertTrue(Role::findByName('manager')->hasPermissionTo('lokasi.koreksi'));
}

public function test_fitur_mati_secara_default(): void
{
    $this->seed();
    $this->assertFalse((bool) Gudang::where('kode', 'GD-PUSAT')->value('pakai_lokasi_rak'));
    $this->assertFalse(config('lokasi.aktivasi_dibuka'));
}
```

- [ ] **Step 2: Jalankan** `--filter=SkemaLokasiTest`. Expected: FAIL (izin dan kolom belum ada).
- [ ] **Step 3: Implementasi.** Katalog: grup `Inventori & Analisis`, kunci `lokasi`, label `Lokasi Rak`, icon `circle-stack`. Seeder: tambah ke daftar permission dan ke `sinkronAwal` role gudang. Migration permission mengikuti pola `2026_12_05_000004_add_report_otif_permission.php` (forget cache, `firstOrCreate`) lalu `givePermissionTo` bila role ada.
- [ ] **Step 4: Jalankan** `--filter='SkemaLokasiTest|CustomRoleManagementTest|PagePermissionTest'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): skema, model, dan hak akses lokasi rak`

---

### Task 2: Pencatatan lot di dalam StokService

**Files:**
- Create: `app/Services/Lokasi/LokasiKonteks.php`, `app/Services/Lokasi/LokasiService.php`, `tests/Feature/Lokasi/SiapkanRak.php`
- Modify: `app/Services/StokService.php` (`masuk`, `keluar`, `post`, constructor)
- Test: `tests/Feature/Lokasi/LokasiStokTest.php`

**Interfaces:**
- Produces:

```php
final readonly class LokasiKonteks
{
    public static function masuk(int $lokasiId, string $tanggalFifo, string $sumberTipe = 'mutasi_manual', string $sumberId = ''): self;
    public static function penerimaan(string $tanggalFifo, string $sumberTipe, string $sumberId): self; // ke RCV gudang itu
    public static function dariLokasi(int $lokasiId): self;                      // lot tertua di lokasi itu
    public static function dariLot(array $ambil): self;                          // [stok_lokasi_id => qty], dipakai juga oleh bagian D
    public static function dariSumber(string $sumberTipe, string $sumberId): self;
    public static function batalTransfer(string $transferItemId): self;
}
// LokasiService
public function berlaku(int $produkId, int $gudangId): bool;
public function areaPenerimaan(int $gudangId): LokasiRak;                        // firstOrCreate kode RCV, tipe penerimaan
public function catat(KartuStok $kartu, ?LokasiKonteks $konteks): void;
// StokService: parameter baru di akhir
masuk(..., ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null)
keluar(..., ?LapisanKonteks $lapisan = null, ?LokasiKonteks $lokasi = null)
```

- `post` membulatkan qty dan saldo 2 desimal bila `berlaku()` (seperti produk jadi), lalu memanggil `catat` setelah `KartuStok` dibuat.
- `mutasi_lokasi.referensi_tipe/referensi_id` menyalin kartu stok; untuk batal transfer `referensi_tipe = 'transfer_batal'`.
- Batal transfer: ambil baris `keluar` dengan `referensi_tipe='transfer'`, `referensi_id` = transfer, produk dan gudang sama; kurangi yang sudah kembali (baris `transfer_batal`) per lot, lalu kembalikan sisanya sampai qty kartu. Lokasi nonaktif atau sisa tanpa riwayat masuk ke `RCV` dengan tanggal hari ini, `sumber_tipe='transfer_item'`.

- [ ] **Step 1: Tulis trait test** `SiapkanRak`

```php
trait SiapkanRak
{
    protected Gudang $pusat;
    protected Produk $botol;
    protected LokasiRak $binA;
    protected LokasiRak $binB;
    protected LokasiRak $rcv;

    protected function siapkanRak(): void
    {
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
        $this->pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->pusat->forceFill(['pakai_lokasi_rak' => true, 'allow_negative_stock' => false])->save();
        $this->botol = $this->produkRak('B-RAK-1');
        $this->binA = $this->bin('B01');
        $this->binB = $this->bin('B02');
        $this->rcv = app(LokasiService::class)->areaPenerimaan($this->pusat->id);
    }

    protected function produkRak(string $sku): Produk
    {
        $kategori = Kategori::firstOrCreate(['nama' => 'Kemasan Rak'], ['dicatat_di_rak' => true]);

        return Produk::create(['kategori_id' => $kategori->id, 'sku' => $sku, 'nama' => "Botol {$sku}", 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
    }

    protected function bin(string $bin): LokasiRak
    {
        return LokasiRak::create(['gudang_id' => $this->pusat->id, 'kode' => "RB01-L01-{$bin}", 'rak' => 'RB01', 'level' => 'L01', 'bin' => $bin, 'tipe' => 'simpan', 'is_active' => true]);
    }

    protected function isi(LokasiRak $lokasi, float $qty, string $tanggal = '2026-11-01', ?Produk $produk = null): StokLokasi
    {
        $produk ??= $this->botol;
        app(StokService::class)->masuk($produk->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: LokasiKonteks::masuk($lokasi->id, $tanggal));

        return StokLokasi::where('lokasi_id', $lokasi->id)->where('produk_id', $produk->id)->whereDate('tanggal_fifo', $tanggal)->firstOrFail();
    }

    protected function saldoRak(?Produk $produk = null): float
    {
        return (float) StokLokasi::where('produk_id', ($produk ?? $this->botol)->id)->where('gudang_id', $this->pusat->id)->sum('qty_sisa');
    }
}
```

- [ ] **Step 2: Tulis test yang gagal** (`LokasiStokTest`, `setUp` memanggil `siapkanRak()`; `$stok = app(StokService::class)`)

```php
public function test_barang_non_rak_dan_gudang_tanpa_rak_tidak_berubah(): void
{
    $oil = Produk::bahan()->whereNull('kategori_id')->first() ?? Produk::create(['sku' => 'OIL-X', 'nama' => 'Oil X', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
    app(StokService::class)->masuk($oil->id, $this->pusat->id, 10, 'mutasi_manual');
    $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
    app(StokService::class)->masuk($this->botol->id, $ops->id, 10, 'mutasi_manual');

    $this->assertSame(0, StokLokasi::count());
}

public function test_barang_rak_tanpa_konteks_ditolak_dan_stok_tidak_berubah(): void
{
    $this->isi($this->binA, 100);
    foreach ([
        fn () => app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 10, 'transfer', 'x'),
        fn () => app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 10, 'mutasi_manual'),
        fn () => app(StokService::class)->setAbsolut($this->botol->id, $this->pusat->id, 5),
    ] as $aksi) {
        try { $aksi(); $this->fail('harus ditolak'); } catch (LokasiException) {}
    }
    $this->assertEquals(100, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertEquals(100, $this->saldoRak());
}

public function test_keluar_dari_lokasi_memakai_lot_tertua_dan_mencatat_mutasi(): void
{
    $lama = $this->isi($this->binA, 40, '2026-10-01');
    $baru = $this->isi($this->binA, 50, '2026-11-01');

    $kartu = app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 60, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id));

    $this->assertEquals(0, $lama->fresh()->qty_sisa);
    $this->assertEquals(30, $baru->fresh()->qty_sisa);
    $this->assertSame(2, MutasiLokasi::where('kartu_stok_id', $kartu->id)->where('jenis', 'keluar')->count());
}

public function test_keluar_melebihi_lot_atau_jumlah_lot_tidak_pas_ditolak(): void
{
    $a = $this->isi($this->binA, 40);
    $this->isi($this->binB, 40);
    foreach ([
        [60, LokasiKonteks::dariLokasi($this->binA->id)],
        [30, LokasiKonteks::dariLot([$a->id => 20])],
        [50, LokasiKonteks::dariLot([$a->id => 50])],
    ] as [$qty, $konteks]) {
        try { app(StokService::class)->keluar($this->botol->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: $konteks); $this->fail('harus ditolak'); } catch (LokasiException) {}
    }
    $this->assertEquals(80, $this->saldoRak());
}

public function test_batal_transfer_dengan_dua_baris_sku_sama_kembali_tepat_sekali(): void
{
    $a = $this->isi($this->binA, 100, '2026-10-01');
    $b = $this->isi($this->binB, 100, '2026-11-01');
    $stok = app(StokService::class);
    $stok->keluar($this->botol->id, $this->pusat->id, 30, 'transfer', 'trf-1', lokasi: LokasiKonteks::dariLot([$a->id => 30]));
    $stok->keluar($this->botol->id, $this->pusat->id, 20, 'transfer', 'trf-1', lokasi: LokasiKonteks::dariLot([$b->id => 20]));

    $stok->masuk($this->botol->id, $this->pusat->id, 30, 'transfer', 'trf-1', lokasi: LokasiKonteks::batalTransfer('item-1'));
    $stok->masuk($this->botol->id, $this->pusat->id, 20, 'transfer', 'trf-1', lokasi: LokasiKonteks::batalTransfer('item-2'));

    $this->assertEquals(100, $a->fresh()->qty_sisa);
    $this->assertEquals(100, $b->fresh()->qty_sisa);
}

public function test_batal_transfer_tanpa_riwayat_masuk_area_penerimaan(): void
{
    app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 15, 'transfer', 'trf-lama', lokasi: LokasiKonteks::batalTransfer('item-9'));

    $this->assertEquals(15, StokLokasi::where('lokasi_id', $this->rcv->id)->sum('qty_sisa'));
}
```

Satu test lagi: lot dikeluarkan seluruhnya dengan referensi transfer, lokasinya dinonaktifkan, lalu dibatalkan; qty masuk ke `RCV`.

- [ ] **Step 3: Jalankan** `--filter=LokasiStokTest`. Expected: FAIL.
- [ ] **Step 4: Implementasi.** Kunci lot dengan `lockForUpdate`. `penerimaan`/`masuk` menambah lot yang identitasnya sama atau membuat baru. `dariSumber` mengambil dari lot `RCV` bersumber itu. Konteks yang arahnya tidak cocok dengan `in`/`out` ditolak. Pesan tanpa konteks: `Barang {sku} dicatat per rak, sehingga lokasinya wajib diisi. Untuk koreksi pakai Mutasi Manual; pengiriman transfer menunggu Picking List.`
- [ ] **Step 5: Jalankan** `--filter='LokasiStokTest|LapisanFifoTest|TransferLapisanTest'`. Expected: PASS.
- [ ] **Step 6: Commit** `feat(lokasi): catat lot rak di dalam StokService`

---

### Task 3: Pindah lokasi (service)

**Files:**
- Modify: `app/Services/Lokasi/LokasiService.php`
- Test: `tests/Feature/Lokasi/PindahLokasiTest.php`

**Interfaces:**
- Produces: `pindah(int $stokLokasiId, array $tujuan, ?string $catatan = null, bool $bolehKeRcv = false): void` dengan `$tujuan = [['lokasi_id' => int, 'qty' => float], ...]`.

- [ ] **Step 1: Test yang gagal**

```php
public function test_penempatan_bisa_dipecah_dan_stok_gudang_tetap(): void
{
    $lot = $this->isi($this->rcv, 1000, '2026-12-05');
    $kartu = KartuStok::count();

    app(LokasiService::class)->pindah($lot->id, [['lokasi_id' => $this->binA->id, 'qty' => 600], ['lokasi_id' => $this->binB->id, 'qty' => 400]]);

    $this->assertEquals(0, $lot->fresh()->qty_sisa);
    $this->assertEquals(['2026-12-05', '2026-12-05'], StokLokasi::whereIn('lokasi_id', [$this->binA->id, $this->binB->id])->get()->map(fn ($l) => $l->tanggal_fifo->toDateString())->all());
    $this->assertEquals(1000, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertSame($kartu, KartuStok::count());
    $this->assertSame(1, MutasiLokasi::where('jenis', 'pindah')->distinct()->count('kelompok_id'));
}
```

Tambah satu test per penolakan, masing-masing menegaskan `LokasiException` dan lot asal tidak berubah: pindah 700 dari lot 600; total beberapa tujuan melebihi lot; qty 0; tujuan = lokasi asal; tujuan nonaktif; tujuan di gudang lain; tujuan `RCV` tanpa `$bolehKeRcv` (dengan `true` berhasil); gudang tidak aktif; memindahkan seluruh lot dua kali (yang kedua ditolak).

- [ ] **Step 2: Jalankan** `--filter=PindahLokasiTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi** dalam satu transaksi; satu `kelompok_id` per simpan; `referensi_tipe = 'penempatan'`.
- [ ] **Step 4: Jalankan** lagi. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): pindah dan penempatan lokasi`

---

### Task 4: Sambungkan penerimaan PO dan transfer

**Files:**
- Modify: `app/Services/Purchasing/PurchasingStageService.php` (posting di `completeStage8` dan `postingRincian`), `app/Http/Controllers/PurchasingController.php` (`receive`), `app/Services/TransferService.php` (`receive`, `executeCancellation`)
- Test: `tests/Feature/Lokasi/PenerimaanKeRakTest.php`

**Interfaces:**
- Consumes: `LokasiKonteks::penerimaan`, `::dariSumber`, `::batalTransfer`.
- Produces: sumber lot `barang_datang_item` + id `BarangDatangItem` (tanggal FIFO = `barang_datang.tanggal_terima`), `transfer_item` + id item (tanggal FIFO = hari diterima).

- [ ] **Step 1: Test yang gagal.** Salin helper `poAtUnloading` dan `terima` dari `tests/Feature/BarangRusakPenerimaanPoTest.php`, dengan item PO memakai `$this->botol`.

```php
public function test_input_sistem_po_membuat_lot_di_rcv_dan_rusak_dikurangi_dari_lot_itu(): void
{
    $po = $this->poAtUnloading();
    $bardat = $this->terima($po, 100, [['rusak', 5]]);
    $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

    $lot = StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail();
    $this->assertSame('barang_datang_item', $lot->sumber_tipe);
    $this->assertSame($bardat->tanggal_terima->toDateString(), $lot->tanggal_fifo->toDateString());
    $this->assertEquals(app(StokService::class)->saldo($this->botol->id, $this->pusat->id), $this->saldoRak());
}
```

Tiga test lagi, semua menegaskan `saldoRak() == saldo()`:
- `purchasing.receive` pada PO jalur lama (status `dikirim_ke_gudang`, tanpa `po_stages`) membuat lot di `RCV`.
- Terima transfer ke pusat dengan `['items' => [['id' => $item->id, 'qty_baik' => 200, 'qty_rusak' => 10, 'keterangan_rusak' => 'pecah']]]` membuat lot `RCV` 200.
- `TransferService::cancel` pada transfer `dikirim` yang keluarnya memakai `dariLot` mengembalikan lot asal; `TransferService::ship` pada transfer draft berisi barang rak melempar `LokasiException` dan status tetap `draft`.

- [ ] **Step 2: Jalankan** `--filter=PenerimaanKeRakTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** Teruskan konteks `lokasi:` di setiap panggilan; konteks diabaikan `StokService` bila aturan rak tidak berlaku. Jangan lazy-load `barangDatang` dari item; oper tanggal dari `$bardat`.
- [ ] **Step 4: Jalankan** `--filter='PenerimaanKeRakTest|Purchasing|Transfer|BarangRusak'`. Expected: PASS kecuali dua test lama yang tercatat di Global Constraints.
- [ ] **Step 5: Commit** `feat(lokasi): penerimaan PO dan transfer masuk ke area penerimaan`

---

### Task 5: Menjaga master tetap konsisten

**Files:**
- Modify: `app/Models/Kategori.php`, `app/Models/Produk.php` (hook `updating`), `app/Http/Controllers/KategoriController.php` (`validated`), `resources/views/kategori/_form.blade.php` (checkbox `Dicatat di rak`), `app/Http/Controllers/GudangController.php` (`validated`, `deletionBlocker`, `destroy`), `app/Http/Controllers/ProdukController.php` (`destroy`)
- Test: `tests/Feature/Lokasi/MasterRakTest.php`

**Interfaces:**
- Consumes: `LokasiException`, trait `SiapkanRak`.
- Produces: `Produk::punyaStokDiGudangRak(array $produkIds): bool` (static).

- [ ] **Step 1: Test yang gagal**

```php
public function test_centang_kategori_tidak_bisa_diubah_saat_berstok(): void
{
    $this->isi($this->binA, 5);
    $kategori = $this->botol->kategori()->firstOrFail();

    $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama])->assertSessionHas('error');
    $this->assertTrue($kategori->fresh()->dicatat_di_rak);
}

public function test_pindah_kategori_produk_lewat_model_ditolak_saat_berstok(): void
{
    $biasa = Kategori::create(['nama' => 'Tanpa Rak']);
    $this->isi($this->binA, 5);

    $this->expectException(LokasiException::class);
    $this->botol->update(['kategori_id' => $biasa->id]);
}
```

Test lain: kategori boleh dicentang/dilepas saat stok nol; arah sebaliknya (produk berstok di pusat dipindah ke kategori rak) ditolak; `gudang.update` pusat aktif dengan `allow_negative_stock=1` → `assertSessionHasErrors('allow_negative_stock')`; `produk.destroy` produk berriwayat lokasi → 422 dengan pesan memuat `lokasi`; `gudang.destroy` gudang berriwayat lokasi → 422; gudang yang hanya punya master lokasi tetap bisa dihapus.

- [ ] **Step 2: Jalankan** `--filter=MasterRakTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** "Berstok" = ada baris `stok` dengan `qty_saat_ini != 0` di gudang `pakai_lokasi_rak`. Checkbox dibaca `$request->boolean('dicatat_di_rak')` di store dan update.
- [ ] **Step 4: Jalankan** `--filter='MasterRakTest|KategoriVarian|Produk|WarehouseArchitecture|MasterCreateModal'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): centang kategori rak dan pengaman master`

---

### Task 6: Master Lokasi Rak dan import

**Files:**
- Create: `app/Services/Lokasi/LokasiRakService.php`, `app/Services/Lokasi/BacaCsv.php`, `app/Http/Controllers/LokasiRakController.php`, `resources/views/lokasi-rak/index.blade.php`, `resources/views/lokasi-rak/_form.blade.php`
- Modify: `routes/web.php` (prefix `lokasi-rak`, middleware `can:lokasi.kelola`, nama `lokasi-rak.{index,data,store,update,destroy,import}`), `resources/views/components/app-layout.blade.php` (menu Master Data > Lokasi Rak)
- Test: `tests/Feature/Lokasi/MasterLokasiTest.php`

**Interfaces:**
- Produces: `BacaCsv::baris(string $path): array` → `[nomorBaris => [header_lowercase => nilai]]`, mengenali pemisah `,` atau `;` dan membuang BOM.
- Produces: `LokasiRakService::simpan(int $gudangId, array $data, ?LokasiRak $lokasi = null): LokasiRak`; `hapus(LokasiRak $lokasi): void`; `importCsv(int $gudangId, string $path): array{dibuat:int, dilewati:int}`.

- [ ] **Step 1: Test yang gagal**

```php
public function test_import_membaca_titik_koma_dan_bom_lalu_melewati_kode_yang_ada(): void
{
    $csv = "\u{FEFF}Kode Lokasi;Rak;Level;Bin;Status\nRB01-L01-B01;RB01;L01;B01;Terisi\nRB09-L01-B01;RB09;L01;B01;Kosong\n";
    $file = UploadedFile::fake()->createWithContent('lokasi.csv', $csv);

    $this->post(route('lokasi-rak.import'), ['gudang_id' => $this->pusat->id, 'file' => $file])->assertSessionHas('success');

    $this->assertTrue(LokasiRak::where('kode', 'RB09-L01-B01')->exists());
    $this->assertSame(1, LokasiRak::where('kode', 'RB01-L01-B01')->count());
}
```

Test lain: kode dibentuk huruf besar `Rak-Level-Bin`; spasi ditolak; kode ganda di gudang sama ditolak (TC-L02), di gudang lain boleh; file dengan kode ganda atau kode ≠ gabungan kolom ditolak seluruhnya (jumlah lokasi tidak berubah); nonaktifkan/hapus bin berisi ditolak (TC-L15); hapus bin berriwayat ditolak; `RCV` tidak bisa diubah/dihapus; membuat lokasi pertama di gudang otomatis membuat `RCV`; user tanpa `lokasi.kelola` → 403; user dibatasi gudang lain → 403.

- [ ] **Step 2: Jalankan** `--filter=MasterLokasiTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** Form berisi tipe `simpan` (default) atau `karantina`; `penerimaan` hanya untuk `RCV`. Daftar memakai DataTables seperti `kategori/index`; kolom status Terisi/Kosong dihitung, tidak disimpan. Upload `mimes:csv,txt`, maksimal 1 MB.
- [ ] **Step 4: Jalankan** `--filter='MasterLokasiTest|PagePermission|ViewRendering'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): master lokasi rak dan import CSV`

---

### Task 7: Mutasi manual per lokasi

**Files:**
- Modify: `app/Http/Controllers/StokController.php` (`mutasi`, method baru `lokasiInfo`), `routes/web.php` (`stok/lokasi-info`, nama `stok.lokasi-info`, di grup `can:stok.view`), `resources/views/stok/index.blade.php` (modal Mutasi Stok Manual)
- Test: `tests/Feature/Lokasi/MutasiManualRakTest.php`

**Interfaces:**
- Consumes: `LokasiKonteks::masuk`, `::dariLokasi`, `::dariLot`, `LokasiService::berlaku`.
- Produces: input `stok.mutasi` tambahan `lokasi_id`, `tanggal_fifo`, `lot_id`. JSON `stok.lokasi-info`: `{berlaku: bool, lokasi: [{id, kode, tipe}], lot: [{id, lokasi_id, kode, tanggal_fifo, qty}]}`.

- [ ] **Step 1: Test yang gagal**

```php
public function test_mutasi_masuk_tanpa_lokasi_pakai_rcv_dan_tanggal_hari_ini(): void
{
    $this->post(route('stok.mutasi'), ['produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id, 'tipe' => 'in', 'qty' => 7])
        ->assertSessionHas('success');

    $lot = StokLokasi::firstOrFail();
    $this->assertSame([$this->rcv->id, now()->toDateString()], [$lot->lokasi_id, $lot->tanggal_fifo->toDateString()]);
}
```

Test lain: keluar tanpa `lokasi_id` ditolak (TC-L14); keluar dengan `lokasi_id` memakai FIFO; `lot_id` tanpa `catatan` → error `catatan`; `lot_id` milik produk/gudang lain ditolak; barang non-rak mengabaikan field lokasi; `stok.opname.store` dengan qty berbeda untuk barang rak → `assertSessionHas('error')` dan stok tetap.

- [ ] **Step 2: Jalankan** `--filter=MutasiManualRakTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** Modal memuat `lokasi-info` saat produk atau gudang berubah (pola `stokMutasiForm`), dan menampilkan field lokasi hanya bila `berlaku`.
- [ ] **Step 4: Jalankan** `--filter='MutasiManualRakTest|QtyBulat|StokEnhancement|StokRencana'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): mutasi manual memilih lokasi`

---

### Task 8: Saldo awal dan aktivasi

**Files:**
- Create: `app/Services/Lokasi/SaldoAwalLokasiService.php`, `app/Http/Controllers/GudangLokasiController.php`, `resources/views/gudang/lokasi.blade.php`
- Modify: `routes/web.php` (`gudang/{gudang}/lokasi` nama `gudang.lokasi.{show,muat}` dengan `can:lokasi.kelola`; `{aktifkan,nonaktifkan}` dengan `can:lokasi.koreksi`; di luar grup `gudang.view`), `resources/views/gudang/index.blade.php` atau `GudangController::data` (tombol Lokasi Rak)
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Consumes: `BacaCsv::baris`, `LokasiService::areaPenerimaan`.
- Produces: `muat(int $gudangId, string $path): int` (jumlah lot; error file lewat `ValidationException` kunci `file`); `selisih(int $gudangId): Collection` (`produk_id, sku, nama, stok_sistem, saldo_rak, selisih`, hanya yang ≠ 0); `aktifkan(int $gudangId): void`; `nonaktifkan(int $gudangId): void`; `public static parseQty(string $teks): ?float`; `public static parseTanggal(string $teks): ?string` (`Y-m-d`).

- [ ] **Step 1: Test yang gagal** (`setUp`: `siapkanRak()`, set `pakai_lokasi_rak=false`)

```php
public function test_parse_qty_dan_tanggal(): void
{
    foreach (['3.647' => 3647.0, '1000' => 1000.0, '219.000' => 219000.0, '12,5' => 12.5, '-1.944' => -1944.0] as $teks => $nilai) {
        $this->assertSame($nilai, SaldoAwalLokasiService::parseQty((string) $teks), (string) $teks);
    }
    foreach (['1.5', '12,555', 'abc', '1.00.000', ''] as $teks) {
        $this->assertNull(SaldoAwalLokasiService::parseQty($teks), $teks);
    }
    $this->assertSame('2026-11-12', SaldoAwalLokasiService::parseTanggal('12 November 2026'));
    $this->assertSame('2026-01-02', SaldoAwalLokasiService::parseTanggal('2 Januari 2026'));
    $this->assertSame('2026-11-12', SaldoAwalLokasiService::parseTanggal('12/11/2026'));
    $this->assertNull(SaldoAwalLokasiService::parseTanggal('31 Februari 2026'));
}

public function test_muat_lalu_selisih_lalu_aktifkan(): void
{
    config(['lokasi.aktivasi_dibuka' => true]);
    app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 3700, 'mutasi_manual');
    $path = $this->csv("Kode Barang,Tanggal FIFO,Nama Barang,Lokasi,Sisa Stok FIFO\nB-RAK-1,12 November 2026,x,RB01-L01-B01,3.647\n,,,,0\n");

    $this->assertSame(1, app(SaldoAwalLokasiService::class)->muat($this->pusat->id, $path));
    $this->assertEquals(53, app(SaldoAwalLokasiService::class)->selisih($this->pusat->id)->first()['selisih']);

    app(StokService::class)->setAbsolut($this->botol->id, $this->pusat->id, 3647);
    app(SaldoAwalLokasiService::class)->aktifkan($this->pusat->id);

    $this->assertTrue((bool) $this->pusat->fresh()->pakai_lokasi_rak);
    $this->assertSame(1, MutasiLokasi::where('referensi_tipe', 'saldo_awal')->where('jenis', 'masuk')->count());
}

private function csv(string $isi): string
{
    $path = tempnam(sys_get_temp_dir(), 'saldo');
    file_put_contents($path, $isi);

    return $path;
}
```

`selisih` = `stok_sistem - saldo_rak`. Test lain: file dengan SKU tak dikenal, lokasi tak dikenal, barang non-rak, qty negatif, atau tanggal kosong ditolak seluruhnya dengan nomor baris dan tidak menyimpan apa pun; baris lokasi+barang+tanggal sama dijumlahkan; muat ulang mengganti isi; muat ditolak saat gudang aktif; barang rak berstok yang tidak ada di file muncul di selisih; aktivasi ditolak bila masih selisih, bila `allow_negative_stock`, atau bila `config('lokasi.aktivasi_dibuka')` false; nonaktifkan lalu muat ulang berhasil; role gudang tidak bisa `aktifkan` (403); halaman menampilkan tombol Aktifkan nonaktif dengan teks `Menunggu fitur Picking List` saat config false.

- [ ] **Step 2: Jalankan** `--filter=SaldoAwalLokasiTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** `muat` menghapus lot gudang itu lalu menulis `sumber_tipe='saldo_awal'`, dalam satu transaksi. Catatan untuk bagian D: bila `picking_list_items` kelak merujuk lot, penghapusan ini harus disesuaikan. `aktifkan` mengunci baris `stok` gudang lalu memeriksa ulang selisih dan kategori. Pesan error dibatasi 20 baris pertama.
- [ ] **Step 4: Jalankan** lagi. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): saldo awal dan aktivasi gudang berlokasi`

---

### Task 9: Layar stok per rak, pindah, dan export

**Files:**
- Create: `app/Services/Lokasi/LokasiQuery.php`, `app/Http/Controllers/StokLokasiController.php`, `resources/views/stok/lokasi/index.blade.php`
- Modify: `app/Services/Lokasi/BacaCsv.php` (`amankan`), `app/Http/Controllers/StokController.php` (`data`: kolom `belum_ditempatkan`, `jumlah_lokasi`, `fifo_tertua`, link Rincian Rak), `resources/views/stok/index.blade.php`, `routes/web.php` (`stok/lokasi`, nama `stok.lokasi.{index,data,export}` dengan `can:stok.view`; `stok.lokasi.pindah` POST dengan `can:lokasi.mutasi`), `resources/views/components/app-layout.blade.php` (Stok & Mutasi > Stok per Rak)
- Test: `tests/Feature/Lokasi/LayarStokRakTest.php`

**Interfaces:**
- Produces: `LokasiQuery::stokPerLokasi|stokFifo|mutasi|belumDitempatkan(?array $gudangIds, array $filter = []): Builder`; hanya gudang `pakai_lokasi_rak`. Filter: `gudang_id, produk_id, lokasi_id, rak, kategori_id, status_bin`.
- Produces: tab `lokasi`, `fifo`, `mutasi`, `belum`; `BacaCsv::amankan(string $sel): string`; input pindah `stok_lokasi_id`, `tujuan[][lokasi_id|qty]` (`QtyBulat`), `catatan`.
- Kolom: Stok per Lokasi = Kode Lokasi, Kode Barang, Nama Barang, Stok Saat Ini, Satuan, Keterangan. Stok FIFO = Kode Barang, Nama Barang, Tanggal FIFO, Lokasi, Sisa Stok, Nomor PO (diurut SKU lalu tanggal). Log = Tanggal, Kode, Nama, Qty, Satuan, Dari, Ke, Jenis, Keterangan, Tanggal FIFO, Referensi, Pencatat.

- [ ] **Step 1: Test yang gagal**

```php
public function test_export_csv_menetralkan_rumus(): void
{
    $this->botol->update(['nama' => '=HYPERLINK("x")']);
    $this->isi($this->binA, 5);

    $isi = $this->get(route('stok.lokasi.export', 'lokasi'))->assertOk()->streamedContent();

    $this->assertStringContainsString("'=HYPERLINK", $isi);
    $this->assertStringContainsString('RB01-L01-B01', $isi);
}
```

Test lain: tiap tab `data` mengembalikan baris lot yang benar (JSON); gudang belum aktif tidak muncul; user dibatasi gudang lain tidak melihat barisnya dan `pindah`-nya 403; POST pindah memindahkan lot (`assertSessionHas('success')`); pindah ke `RCV` oleh role gudang ditolak, oleh manager berhasil; kolom Nomor PO terisi untuk lot `barang_datang_item` dan kosong untuk `saldo_awal`; `stok.data` memuat `belum_ditempatkan` untuk barang rak dan `-` untuk lainnya; halaman index render 200 untuk keempat tab.

- [ ] **Step 2: Jalankan** `--filter=LayarStokRakTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** Tab memakai `x-status-tabs` dengan `?tab=`; tabel DataTables server-side seperti `stok/pergerakan-log`; export `streamDownload` + `fputcsv` memakai query yang sama; `amankan` memberi awalan `'` pada sel teks berawalan `= + - @`, tab, atau CR. Form Pindah/Tempatkan berupa `x-modal` dengan baris tujuan yang bisa ditambah.
- [ ] **Step 4: Jalankan** `--filter='LayarStokRakTest|ViewRendering|PagePermission|Stok'`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(lokasi): layar stok per rak, pindah lokasi, dan export`

---

### Task 10: Ringkasan, rekonsiliasi, dan dokumentasi

**Files:**
- Create: `app/Services/Lokasi/LokasiRingkasanService.php`, `app/Console/Commands/RekonsiliasiLokasi.php`, `resources/views/stok/lokasi/_ringkasan.blade.php`
- Modify: `app/Http/Controllers/StokLokasiController.php` (`index`), `app/Http/Controllers/DashboardController.php` (`index`), `resources/views/dashboard.blade.php`, `routes/console.php`, `DOKUMENTASI_FLOW_BISNIS.md` (bagian baru Lokasi Rak), `CLAUDE.md` (paragraf Stock ledger)
- Test: `tests/Feature/Lokasi/RingkasanDanRekonsiliasiTest.php`

**Interfaces:**
- Produces: `LokasiRingkasanService::untuk(?array $gudangIds): ?array` — `null` bila tidak ada gudang aktif; kunci `bin_terisi, total_bin, bin_kosong, jenis_barang, belum_ditempatkan, rcv_lebih_sehari, total_per_satuan` (`[satuan => qty]`). Bin hanya tipe `simpan` yang aktif.
- Produces: `php artisan stok:rekonsiliasi-lokasi` (baca saja; exit 0 cocok, 1 selisih), terjadwal `daily()`.

- [ ] **Step 1: Test yang gagal**

```php
public function test_rekonsiliasi_melaporkan_selisih(): void
{
    $lot = $this->isi($this->binA, 10);
    $this->artisan('stok:rekonsiliasi-lokasi')->assertExitCode(0);

    $lot->update(['qty_sisa' => 8]);
    $this->artisan('stok:rekonsiliasi-lokasi')->expectsOutputToContain('B-RAK-1')->assertExitCode(1);
}

public function test_ringkasan_menghitung_bin_tanpa_area_penerimaan(): void
{
    $this->isi($this->binA, 10);
    $this->isi($this->rcv, 4, '2026-01-01');

    $r = app(LokasiRingkasanService::class)->untuk(null);

    $this->assertSame([1, 2, 1, 1, 1], [$r['bin_terisi'], $r['total_bin'], $r['bin_kosong'], $r['jenis_barang'], $r['belum_ditempatkan']]);
    $this->assertEquals(['pcs' => 14], $r['total_per_satuan']);
}
```

Test lain: lot di `RCV` berumur > 1 hari (set `created_at` mundur 2 hari) masuk `rcv_lebih_sehari`; `untuk` bernilai `null` saat tidak ada gudang aktif dan Beranda tetap 200 tanpa kartu lokasi; dengan gudang aktif Beranda manager menampilkan `Bin Terisi`.

- [ ] **Step 2: Jalankan** `--filter=RingkasanDanRekonsiliasiTest`. Expected: FAIL.
- [ ] **Step 3: Implementasi.** Rekonsiliasi mengikuti pola `stok:rekonsiliasi-lapisan`; bandingkan per (gudang aktif, produk) termasuk lot milik produk non-rak.
- [ ] **Step 4: Jalankan seluruh suite.** Expected: hanya tiga kegagalan lama.
- [ ] **Step 5:** `graphify update .` lalu **Commit** `feat(lokasi): ringkasan, rekonsiliasi, dan dokumentasi lokasi rak`
