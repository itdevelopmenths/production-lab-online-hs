# Stok Awal dan HPP Mutasi Manual Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mutasi Manual punya tipe Stok Awal ber-HPP, Masuk (IN) boleh ber-HPP, dan kedua harga ikut HPP rata-rata.

**Architecture:** Harga disimpan per baris di `kartu_stok.hpp_satuan`. `StokService::averagePoHppMap` menggabungkan penerimaan PO dengan baris berharga itu, sehingga semua pemakai HPP ikut tanpa diubah. Lapisan FIFO produk jadi membaca harga dari baris kartu yang sama.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js, SweetAlert2 (`window.Swal`), PHPUnit (SQLite), PostgreSQL di dev/prod.

**Spec:** [docs/superpowers/specs/2026-12-16-stok-awal-hpp-mutasi-design.md](../specs/2026-12-16-stok-awal-hpp-mutasi-design.md)

## Global Constraints

- Tipe mutasi: `stok_awal`, `in`, `in_free`, `out`. Label: "Stok Awal", "Masuk (IN)", "Masuk (IN) – Free", "Keluar (OUT)".
- Semua pengguna berizin `stok.mutasi` boleh mengisi HPP. HPP rata-rata hanya dikirim ke pengguna berizin `purchasing.price.view`.
- HPP per satuan dasar barang, `decimal(15,4)`.
- Stok Awal: HPP wajib dan > 0, hanya sekali per barang per gudang. Masuk: HPP boleh kosong.
- HPP = Σ(HPP × qty) ÷ Σ qty dari PO (tanpa free), Stok Awal, dan Masuk berharga. Satu nilai untuk semua gudang.
- Migrasi dan query harus jalan di PostgreSQL dan SQLite. `Model::preventLazyLoading` aktif di test.
- Teks UI berbahasa Indonesia.
- Buat branch `feat/stok-awal-hpp` sebelum commit pertama. Working tree punya perubahan lain yang belum di-commit: `git add` hanya file yang disebut di task. Jangan push. Jangan tambah trailer `Co-Authored-By`.

## Review Focus

1. HPP diketik "1.500" (pemisah ribuan) harus tersimpan 1500, bukan 1,5. Harga tidak bisa diperbaiki setelah disimpan. (Task 4)
2. Stok Awal kedua untuk barang dan gudang yang sama (klik dobel, dua pengguna) ditolak tanpa menambah saldo. (Task 1, 3)
3. HPP 0, negatif, atau raksasa menghasilkan pesan validasi, bukan error database. (Task 3)
4. Barang yang sudah punya stok lalu dicatat Stok Awal akan dobel qty. Sistem tidak melarang, tetapi konfirmasi menampilkan stok saat ini. (Task 4)
5. HPP dari tipe atau barang sebelumnya tidak boleh ikut terkirim setelah pengguna menggantinya. (Task 3, 4)

---

### Task 1: Simpan harga dan hitung rata-rata

**Files:**
- Create: `database/migrations/2026_12_16_000001_add_hpp_satuan_to_kartu_stok_table.php`
- Modify: `app/Models/KartuStok.php`
- Modify: `app/Services/StokService.php` (`masuk`, `post`, `averagePoHppMap`, `porsiBayarMap`)
- Test: `tests/Feature/StokHppMutasiTest.php`

**Interfaces:**
- Produces: `StokService::masuk(..., ?LokasiKonteks $lokasi = null, bool $isFree = false, ?float $hppSatuan = null): KartuStok` (parameter baru di urutan terakhir).
- Produces: kolom `kartu_stok.hpp_satuan` nullable, cast `decimal:4`; `referensi_tipe = 'stok_awal'`.
- Produces: `masuk` melempar `RuntimeException` berpesan "Stok Awal untuk barang ini di gudang ini sudah pernah dicatat." untuk Stok Awal kedua.

- [ ] **Step 1: Tulis test yang gagal**

```php
<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class StokHppMutasiTest extends TestCase
{
    use RefreshDatabase;

    private Produk $alkohol;

    private Gudang $pusat;

    private StokService $stok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->alkohol = Produk::where('sku', 'ALK-01')->firstOrFail();
        $this->pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->stok = app(StokService::class);
        KartuStok::where('produk_id', $this->alkohol->id)->delete();
    }

    private function poSelesai(float $qty, float $hpp): void
    {
        $po = PurchaseOrder::create([
            'no_po' => 'PO-HPP-1', 'supplier_id' => Supplier::where('kategori', 'lokal')->value('id'),
            'gudang_id' => $this->pusat->id, 'tanggal' => now()->toDateString(), 'status' => 'selesai',
            'stage_aktif' => 'perencanaan', 'status_pembayaran' => 'belum_lunas', 'skema_bayar' => 'cash',
            'subtotal_produk' => $qty * $hpp, 'grand_total' => $qty * $hpp, 'created_by' => auth()->id(),
        ]);
        PurchaseOrderItem::create([
            'po_id' => $po->id, 'produk_id' => $this->alkohol->id,
            'qty' => $qty, 'harga_total' => $qty * $hpp, 'hpp_per_satuan' => $hpp,
        ]);
    }

    private function catat(string $referensi, float $qty, ?float $hpp = null, bool $free = false): void
    {
        $this->stok->masuk($this->alkohol->id, $this->pusat->id, $qty, $referensi, isFree: $free, hppSatuan: $hpp);
    }

    private function rataRata(): float
    {
        return $this->stok->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id] ?? 0.0;
    }

    public function test_rata_rata_menghitung_stok_awal_dan_masuk_berharga(): void
    {
        $this->poSelesai(100, 500);
        $this->catat('stok_awal', 100, 700);
        $this->assertEquals(600.0, $this->rataRata());

        $this->catat('mutasi_manual', 200, 600);
        $this->assertEquals(600.0, $this->rataRata());

        $this->catat('mutasi_manual', 50);            // tanpa harga
        $this->catat('mutasi_manual', 50, 9999, true); // free
        $this->stok->keluar($this->alkohol->id, $this->pusat->id, 150, 'mutasi_manual');
        $this->assertEquals(600.0, $this->rataRata());
    }

    public function test_porsi_bayar_menghitung_stok_awal_sebagai_dibayar(): void
    {
        $this->catat('stok_awal', 100, 500);
        $this->catat('mutasi_manual', 100, free: true);

        $this->assertEquals(0.5, $this->stok->porsiBayarMap([$this->alkohol->id])[$this->alkohol->id]);
    }

    public function test_stok_awal_hanya_sekali_per_barang_per_gudang(): void
    {
        $this->catat('stok_awal', 10, 500);
        $saldo = $this->stok->saldo($this->alkohol->id, $this->pusat->id);

        try {
            $this->catat('stok_awal', 10, 500);
            $this->fail('Stok Awal kedua harus ditolak.');
        } catch (RuntimeException $e) {
            $this->assertSame('Stok Awal untuk barang ini di gudang ini sudah pernah dicatat.', $e->getMessage());
        }

        $this->assertEquals($saldo, $this->stok->saldo($this->alkohol->id, $this->pusat->id));
    }
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php`
Expected: FAIL, `Unknown named parameter $hppSatuan`.

- [ ] **Step 3: Implementasi**

- Migrasi: `$table->decimal('hpp_satuan', 15, 4)->nullable()->after('qty');`, `down()` menghapus kolom.
- `KartuStok`: tambah ke `$fillable` dan `$casts`.
- `post` menerima `?float $hppSatuan = null` dan menyimpannya. Cek Stok Awal kedua dilakukan di dalam transaksi, setelah `lockForUpdate`, sebelum saldo ditulis.
- `averagePoHppMap`: jumlahkan `total_nilai` dan `qty` dari PO dengan `SUM(hpp_satuan * qty)` dan `SUM(qty)` dari `kartu_stok` yang `tipe = 'in'`, `referensi_tipe` in (`mutasi_manual`, `stok_awal`), `hpp_satuan > 0`, `is_free = false`; baru dibagi. `$produkIds` kosong tetap berarti semua produk. Perbarui docblock.
- `porsiBayarMap`: `referensi_tipe` yang dihitung menjadi `mutasi_manual` dan `stok_awal`.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php tests/Feature/AverageHppTest.php tests/Feature/StokBarangFreeTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_12_16_000001_add_hpp_satuan_to_kartu_stok_table.php app/Models/KartuStok.php app/Services/StokService.php tests/Feature/StokHppMutasiTest.php
git commit -m "feat(stok): HPP mutasi manual dan stok awal ikut rata-rata"
```

---

### Task 2: Lapisan FIFO produk jadi memakai harga yang diisi

**Files:**
- Modify: `app/Services/Stok/LapisanBiayaService.php` (`catatMasuk`)
- Test: `tests/Feature/StokHppMutasiTest.php`

**Interfaces:**
- Consumes: `masuk(..., hppSatuan:)` dan `KartuStok::$hpp_satuan` dari Task 1.
- Produces: tanpa konteks, lapisan memakai `kartu->hpp_satuan` bila ada; `sumber` = `saldo_awal` untuk `stok_awal`, selain itu `penyesuaian`. Signature `catatMasuk` tidak berubah.

- [ ] **Step 1: Tulis test yang gagal** (tambahkan ke class; import `App\Models\StokLapisan` dan `Illuminate\Support\Facades\DB`)

```php
public function test_lapisan_produk_jadi_memakai_hpp_yang_diisi(): void
{
    $goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
    $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
    StokLapisan::where('produk_id', $goh->id)->delete();
    DB::table('stok')->where('produk_id', $goh->id)->delete();

    $this->stok->masuk($goh->id, $ops->id, 10, 'stok_awal', hppSatuan: 25000);
    $this->stok->masuk($goh->id, $ops->id, 5, 'mutasi_manual', hppSatuan: 30000);
    $this->stok->masuk($goh->id, $ops->id, 5, 'mutasi_manual');

    $lapisan = StokLapisan::where('produk_id', $goh->id)->get();
    $this->assertEqualsCanonicalizing(['saldo_awal', 'penyesuaian', 'penyesuaian'], $lapisan->pluck('sumber')->all());
    $this->assertEqualsCanonicalizing([25000.0, 30000.0, 26666.6667], $lapisan->map(fn ($l) => (float) $l->hpp_satuan)->all());
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=test_lapisan_produk_jadi_memakai_hpp_yang_diisi`
Expected: FAIL, sumber semua `penyesuaian`.

- [ ] **Step 3: Implementasi** di cabang `$konteks === null` pada `catatMasuk`. Cabang batch dan transfer tidak disentuh.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php tests/Feature/HppProdukJadi`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Stok/LapisanBiayaService.php tests/Feature/StokHppMutasiTest.php
git commit -m "feat(hpp): lapisan produk jadi memakai HPP mutasi manual"
```

---

### Task 3: Controller menerima Stok Awal dan HPP

**Files:**
- Modify: `app/Http/Controllers/StokController.php` (`mutasi`, `currentStock`)
- Test: `tests/Feature/StokHppMutasiTest.php`, `tests/Feature/Lokasi/MutasiManualRakTest.php`

**Interfaces:**
- Consumes: `masuk(..., hppSatuan:)`, `syncHargaHppAverage(array $produkIds): void`.
- Produces: `POST stok.mutasi` menerima `tipe=stok_awal` dan field `hpp_satuan` (angka mentah, titik desimal).
- Produces: `GET stok.current-stock` menambah key `hpp_rata_rata` (float|null) hanya untuk pengguna berizin `purchasing.price.view` dan produk `bahan`/`kemas`; selain itu key tidak ada.

- [ ] **Step 1: Tulis test yang gagal**

Di `StokHppMutasiTest`:

```php
private function mutasi(string $tipe, float $qty, array $extra = [])
{
    return $this->post(route('stok.mutasi'), array_merge([
        'produk_id' => $this->alkohol->id, 'gudang_id' => $this->pusat->id, 'tipe' => $tipe, 'qty' => $qty,
    ], $extra));
}

public function test_stok_awal_wajib_hpp_dan_hpp_harus_wajar(): void
{
    $this->mutasi('stok_awal', 10)->assertSessionHasErrors('hpp_satuan');
    foreach ([0, -5, 1000000000000] as $hpp) {
        $this->mutasi('in', 10, ['hpp_satuan' => $hpp])->assertSessionHasErrors('hpp_satuan');
    }
    $this->assertSame(0, KartuStok::where('produk_id', $this->alkohol->id)->count());
}

public function test_stok_awal_tersimpan_memperbarui_master_dan_hanya_sekali(): void
{
    $this->mutasi('stok_awal', 100, ['hpp_satuan' => 700])->assertSessionHas('success');

    $kartu = KartuStok::where('produk_id', $this->alkohol->id)->sole();
    $this->assertSame(['in', 'stok_awal'], [$kartu->tipe, $kartu->referensi_tipe]);
    $this->assertEquals(700, $kartu->hpp_satuan);
    $this->assertEquals(700, $this->alkohol->fresh()->harga_hpp);

    $this->mutasi('stok_awal', 100, ['hpp_satuan' => 700])->assertSessionHas('error');
    $this->assertSame(1, KartuStok::where('produk_id', $this->alkohol->id)->count());
}

public function test_free_dan_keluar_tidak_menyimpan_harga_dan_masuk_boleh_kosong(): void
{
    $this->mutasi('in', 10)->assertSessionHas('success');
    $this->mutasi('in_free', 5, ['hpp_satuan' => 999])->assertSessionHas('success');
    $this->mutasi('out', 3, ['hpp_satuan' => 999])->assertSessionHas('success');

    $this->assertSame(0, KartuStok::where('produk_id', $this->alkohol->id)->whereNotNull('hpp_satuan')->count());
}

public function test_staff_gudang_boleh_isi_hpp_tetapi_tidak_menerima_rata_rata(): void
{
    $url = route('stok.current-stock', ['produk_id' => $this->alkohol->id, 'gudang_id' => $this->pusat->id]);
    $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();

    $this->actingAs($gudang);
    $this->mutasi('in', 10, ['hpp_satuan' => 800])->assertSessionHas('success');
    $this->getJson($url)->assertOk()->assertJsonMissingPath('hpp_rata_rata');

    $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
    $this->assertEquals(800, $this->getJson($url)->json('hpp_rata_rata'));
}
```

Di `MutasiManualRakTest`:

```php
public function test_stok_awal_barang_rak_masuk_rcv(): void
{
    $this->mutasi('stok_awal', 7, ['hpp_satuan' => 1000])->assertSessionHas('success');

    $this->assertSame($this->rcv->id, StokLokasi::firstOrFail()->lokasi_id);
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php tests/Feature/Lokasi/MutasiManualRakTest.php`
Expected: FAIL, tipe `stok_awal` tidak valid.

- [ ] **Step 3: Implementasi**

- Validasi: `tipe` memakai empat nilai; `hpp_satuan` = `['nullable', Rule::requiredIf($request->input('tipe') === 'stok_awal'), 'numeric', 'gt:0', 'max:99999999999']` dengan nama atribut "HPP".
- `hppSatuan` diteruskan hanya untuk `stok_awal` dan `in`; `referensi_tipe` = `stok_awal` untuk Stok Awal, selain itu `mutasi_manual`. `konteksLokasi` tidak berubah.
- Bila ada harga, panggil `syncHargaHppAverage([$data['produk_id']])` setelah mutasi berhasil.
- `currentStock`: `hpp_rata_rata` = `averagePoHppMap([$id])[$id] ?? null` (bukan `resolveHppMap`, agar harga acuan analisa tidak ikut menjadi "pembelian").

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php tests/Feature/Lokasi/MutasiManualRakTest.php tests/Feature/QtyBulatModulStokTest.php tests/Feature/StokEnhancementTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/StokController.php tests/Feature/StokHppMutasiTest.php tests/Feature/Lokasi/MutasiManualRakTest.php
git commit -m "feat(stok): mutasi manual menerima stok awal dan HPP"
```

---

### Task 4: Form modal, konfirmasi, dan dokumentasi

**Files:**
- Modify: `resources/views/stok/index.blade.php` (`stokMutasiForm`, form `#form-mutasi-manual`)
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (Modul 6 poin 3, section 5.4 poin 4)
- Test: `tests/Feature/StokHppMutasiTest.php`

**Interfaces:**
- Consumes: field `hpp_satuan`, nilai `stok_awal`, key `hpp_rata_rata` dari Task 3.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_form_mutasi_menampilkan_stok_awal_dan_isian_hpp_untuk_staff_gudang(): void
{
    $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

    $this->get(route('stok.index'))
        ->assertSee('value="stok_awal"', false)
        ->assertSee('name="hpp_satuan"', false);
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=test_form_mutasi_menampilkan_stok_awal`
Expected: FAIL, `value="stok_awal"` tidak ditemukan.

- [ ] **Step 3: Implementasi form**

- Opsi tipe: tambah `stok_awal` di urutan pertama. Default tetap `in`.
- Isian "HPP per {satuan}" tampil hanya untuk `stok_awal` dan `in`, wajib untuk `stok_awal`. Input terlihat bertipe `text` dengan `inputmode="decimal"`, tanpa `name`; yang terkirim adalah input hidden `name="hpp_satuan"` berisi angka mentah, `disabled` untuk tipe lain.
- Cara baca isian (mengikuti format ribuan di form PO): hapus semua `.`, ganti `,` dengan `.`. Saat blur, tampilkan ulang dengan `id-ID`, maksimal 4 desimal.
- Di bawahnya "Total HPP: Rp …" = qty × HPP, tampil bila keduanya > 0.
- Isi otomatis: untuk `in`, isi dari `hpp_rata_rata` selama pengguna belum mengetik. Ganti tipe atau barang mengosongkan isian dan tanda "sudah diketik". Respons `current-stock` yang `produk_id`-nya bukan barang terpilih diabaikan.
- Konfirmasi: saat submit dengan tipe berharga dan HPP > 0, tahan lalu tampilkan `Swal.fire` (judul "Simpan mutasi berharga?", isi qty, HPP, Total HPP, dan "Harga tidak bisa diubah setelah disimpan."; tombol "Simpan" / "Periksa lagi"). Untuk `stok_awal` dengan stok saat ini > 0, tambahkan "Barang ini sudah punya stok {n}. Stok Awal akan menambah di atasnya." Setelah dikonfirmasi panggil `form.submit()`.
- Gaya mengikuti isian lain di modal (`x-form-field`, `variant="seamless"`), termasuk dark mode.

- [ ] **Step 4: Jalankan test**

Run: `php artisan test tests/Feature/StokHppMutasiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Cek di browser**

Run: `php artisan migrate && composer dev`, buka `/stok`, lalu "Mutasi Manual".
Expected:
- Ketik `1.500`: konfirmasi menampilkan Rp 1.500. Ketik `466,6667`: tampil utuh.
- Isi HPP pada Masuk, ganti ke Keluar, simpan: tidak ada harga terkirim.
- Ganti barang: HPP barang lama tidak tertinggal.
- Dialog konfirmasi tampil di atas modal, di mode terang dan gelap, pada lebar 390px dan 1440px.

- [ ] **Step 6: Perbarui dokumentasi**

- Modul 6 poin 3: tambahkan "**Stok Awal** mencatat barang yang sudah ada sebelum masuk sistem; HPP wajib dan hanya sekali per barang per gudang. **Masuk (IN)** boleh membawa HPP per satuan. Harga yang sudah disimpan tidak bisa diubah."
- Section 5.4 Prioritas 1: rumus menjadi Σ(HPP × qty) ÷ Σ qty dari penerimaan PO, Stok Awal, dan Masuk berharga; masukkan Stok Awal ke daftar Masuk Bayar.

- [ ] **Step 7: Verifikasi akhir**

Run: `vendor/bin/pint app/Services/StokService.php app/Services/Stok/LapisanBiayaService.php app/Http/Controllers/StokController.php app/Models/KartuStok.php tests/Feature/StokHppMutasiTest.php && composer test && graphify update .`
Expected: seluruh test PASS. Bila ada yang gagal di file yang tidak disentuh rencana ini, laporkan, jangan diperbaiki.

- [ ] **Step 8: Commit**

```bash
git add resources/views/stok/index.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/StokHppMutasiTest.php
git commit -m "feat(stok): form stok awal dan HPP pada mutasi manual"
```
