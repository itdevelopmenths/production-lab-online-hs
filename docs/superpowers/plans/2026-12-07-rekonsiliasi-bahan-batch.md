# Rekonsiliasi Bahan Baku per Batch Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Setiap bahan yang keluar untuk batch tercatat sebagai Terpakai, Loss, atau Kembali, dengan Loss masuk Barang Rusak dan sisa masuk stok Gudang Operasional.

**Architecture:** Tabel `stock_opname` ditambah `qty_loss` dan `qty_kembali`; `qty_loss` NULL menandai baris format lama. Service baru `RekonsiliasiBahanService` menghitung baris, selisih, dan qty kembali, lalu dipakai halaman batch, penyelesaian batch, dan biaya batch. Stok hanya bergerak saat batch diselesaikan, lewat `StokService`.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js, PostgreSQL (dev/prod), SQLite in-memory (test).

**Spec:** [docs/superpowers/specs/2026-12-07-rekonsiliasi-bahan-batch-design.md](../specs/2026-12-07-rekonsiliasi-bahan-batch-design.md)

## Global Constraints

- Rumus: `Total bahan (resep + tambahan diterima) = Terpakai + Loss + Kembali`.
- `pemakaian_aktual` = Terpakai, tidak termasuk loss.
- Biaya batch (HPP) hanya menanggung Terpakai. Loss dan Kembali tidak masuk HPP.
- Semua mutasi stok lewat `StokService`. Migrasi dan query jalan di PostgreSQL dan SQLite.
- `preventLazyLoading` aktif di test: eager-load semua relasi yang disentuh.
- Qty bilangan bulat (`App\Rules\QtyBulat`). Bila Total pecahan (data lama), selisih di bawah 1 dianggap 0.
- Error bisnis dilempar sebagai subclass `App\Exceptions\DomainException`.
- Permission tidak berubah (`batch.opname`, `batch.complete`).
- Angka Barang Rusak untuk batch tanpa baris format baru tidak boleh berubah.
- Teks UI dan nama identifier Bahasa Indonesia.
- Commit **tanpa** trailer `Co-Authored-By` atau atribusi Claude. Branch: `feat/rekonsiliasi-bahan-batch`.
- Menjalankan seluruh test: `php -d memory_limit=1G vendor/bin/phpunit` (`php artisan test` mati kehabisan proses). Baseline: 951 test, **3 sudah gagal sebelum perubahan**: `DesignSystemComponentsTest::test_core_primitives_match_blueprint_markup_and_dark_mode_parity`, `RequestAndTransferHttpTest::test_transfer_lifecycle_and_strict_anti_fraud_receiving_http`, `TransferMonthlyWarehouseDefectDashboardTest::test_tc42_monthly_warehouse_defect_analytics_calculation`. Jangan diperbaiki di sini.

## Review Focus

1. Bahan tambahan diterima setelah rekonsiliasi disimpan: penyelesaian harus ditolak dengan selisih (Task 4).
2. Bahan tambahan di luar resep: punya baris sendiri, bisa dikembalikan, biayanya ikut berkurang (Task 4).
3. POST dengan bahan yang bukan milik batch, atau `bahan_id` ganda: ditolak, tidak ada baris tersimpan (Task 3).
4. Loss atau Kembali negatif atau desimal: ditolak (Task 3).
5. Tab lama: simpan rekonsiliasi atau Selesaikan setelah batch Selesai tidak boleh mengubah angka atau mengembalikan stok dua kali (Task 4).

---

### Task 1: Kolom data dan `RekonsiliasiBahanService`

**Files:**
- Create: `database/migrations/2026_12_07_000001_add_loss_kembali_to_stock_opname_table.php`
- Create: `app/Services/RekonsiliasiBahanService.php`
- Modify: `app/Models/StockOpname.php`
- Test: `tests/Feature/RekonsiliasiBahanTest.php`

**Interfaces (Produces):**
- Kolom `stock_opname.qty_loss`, `stock_opname.qty_kembali`: `decimal(15,2)` nullable. Cast `decimal:2`, masuk `$fillable`.
- `StockOpname::formatBaru(): bool` (`qty_loss !== null`).
- `StockOpname::variance(): float` = `pemakaian_aktual + qty_loss − pemakaian_teoritis` (NULL dihitung 0).
- `RekonsiliasiBahanService::__construct(BahanTambahanService $bahanTambahan)`
- `baris(BatchProduksi $batch): Illuminate\Support\Collection` keyed by `bahan_id`; tiap elemen objek `{bahan_id:int, bahan:Produk, resep:float, tambahan:float, total:float, opname:?StockOpname, selisih:?float}`. Isi: semua bahan alokasi berstatus bukan `dibatalkan` (resep dijumlah per bahan) lalu bahan tambahan diterima di luar resep (`resep` 0). `selisih` NULL bila tidak ada baris format baru.
- `selisih(float $total, float $terpakai, float $loss, float $kembali): float` = `total − terpakai − loss − kembali`; 0.0 bila |hasil| < 0.0001, atau bila total pecahan dan |hasil| < 1.
- `belumSeimbang(BatchProduksi $batch): array<int,string>` keyed by `bahan_id`: `"{nama}: belum direkonsiliasi"` atau `"{nama}: selisih {qty} {satuan}"` (qty lewat `NumberHelper::formatQty`).
- `kembali(BatchProduksi $batch): array<int,float>` hanya yang `qty_kembali > 0`.
- `tidakTerpakai(BatchProduksi $batch): array<int,float>` = `qty_loss + qty_kembali`, hanya yang > 0.

- [ ] **Step 1: Tulis test gagal**

```php
<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\RekonsiliasiBahanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Total bahan batch = Terpakai + Loss + Kembali. */
class RekonsiliasiBahanTest extends TestCase
{
    use RefreshDatabase;

    private const CONTOH = ['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh'];

    private User $operasional;
    private Gudang $gudangOp;
    private Produk $alkohol;
    private BatchProduksi $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->alkohol = Produk::create(['sku' => 'RAW-REK', 'nama' => 'Alkohol Rek', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $pj = Produk::create(['sku' => 'PJ-REK', 'nama' => 'Parfum Rek', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 100]);

        // Batch sudah Release: stok resep sudah keluar dari GD-OPS.
        $this->batch = BatchProduksi::create([
            'no_batch' => 'B-REK-0001', 'produk_id' => $pj->id, 'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id, 'status' => 'release',
            'tanggal' => now()->toDateString(), 'created_by' => $this->operasional->id,
        ]);
        $this->batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 1000, 'status' => 'dilepas', 'hpp_satuan' => 10]);
    }

    private function rek(): RekonsiliasiBahanService
    {
        return app(RekonsiliasiBahanService::class);
    }

    private function catat(array $nilai, ?Produk $bahan = null, float $teoritis = 1000): void
    {
        $this->batch->opname()->create(array_merge(
            ['bahan_id' => ($bahan ?? $this->alkohol)->id, 'pemakaian_teoritis' => $teoritis],
            $nilai,
        ));
    }

    private function terimaTambahan(Produk $bahan, float $qty): void
    {
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $req = StockRequest::create([
            'no_request' => 'REQ-REK-'.random_int(10000, 99999), 'jenis' => 'request_bahan',
            'referensi_batch_id' => $this->batch->id, 'gudang_asal_id' => $this->gudangOp->id,
            'gudang_tujuan_id' => $pusat->id, 'status' => 'selesai', 'is_bahan_tambahan' => true,
            'created_by' => $this->operasional->id,
        ]);
        $trf = Transfer::create([
            'no_transaksi' => 'TRF-REK-'.random_int(10000, 99999), 'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $pusat->id, 'gudang_tujuan_id' => $this->gudangOp->id,
            'request_id' => $req->id, 'referensi_batch_id' => $this->batch->id, 'status' => 'selesai',
            'created_by' => $this->operasional->id,
        ]);
        TransferItem::create(['transfer_id' => $trf->id, 'produk_id' => $bahan->id, 'qty_dikirim' => $qty, 'qty_diterima' => $qty, 'qty_baik' => $qty, 'qty_rusak' => 0]);
    }

    public function test_baris_dan_selisih_mengikuti_rumus(): void
    {
        $this->terimaTambahan($this->alkohol, 10);
        $baris = $this->rek()->baris($this->batch)->get($this->alkohol->id);
        $this->assertSame([1000.0, 10.0, 1010.0], [$baris->resep, $baris->tambahan, $baris->total]);
        $this->assertNull($baris->selisih);
        $this->assertSame([$this->alkohol->id => 'Alkohol Rek: belum direkonsiliasi'], $this->rek()->belumSeimbang($this->batch));

        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30]);
        $this->assertSame([$this->alkohol->id => 'Alkohol Rek: selisih 10 ml'], $this->rek()->belumSeimbang($this->batch));
        $this->assertSame([$this->alkohol->id => 30.0], $this->rek()->kembali($this->batch));
        $this->assertSame([$this->alkohol->id => 50.0], $this->rek()->tidakTerpakai($this->batch));
        $this->assertEqualsWithDelta(-30, $this->batch->opname()->first()->variance(), 0.001);
    }

    public function test_baris_format_lama_dianggap_belum_direkonsiliasi(): void
    {
        $this->catat(['pemakaian_aktual' => 1000]);

        $this->assertFalse($this->batch->opname()->first()->formatBaru());
        $this->assertSame('Alkohol Rek: belum direkonsiliasi', $this->rek()->belumSeimbang($this->batch)[$this->alkohol->id]);
    }

    public function test_total_pecahan_data_lama_menoleransi_selisih_di_bawah_satu(): void
    {
        $this->assertSame(0.0, $this->rek()->selisih(100.5, 100, 0, 0));
        $this->assertSame(1.0, $this->rek()->selisih(101, 100, 0, 0));
    }
}
```

- [ ] **Step 2:** `php artisan test --filter=RekonsiliasiBahanTest` → FAIL (`Class "App\Services\RekonsiliasiBahanService" not found`).
- [ ] **Step 3:** Buat migrasi, ubah model, buat service sesuai Interfaces.
- [ ] **Step 4:** `php artisan test --filter=RekonsiliasiBahanTest` → PASS (3).
- [ ] **Step 5:** Commit `feat(produksi): kolom loss dan kembali serta hitungan rekonsiliasi bahan`.

---

### Task 2: Barang Rusak membaca `qty_loss`

**Files:**
- Modify: `app/Services/TransferService.php` (`barangRusakList` ~L428, `barangRusakPenyesuaianRows` ~L750, `barangRusakOpnameRows` ~L796)
- Test: `tests/Feature/RekonsiliasiBahanTest.php`

**Interfaces:**
- Consumes: `stock_opname.qty_loss`, `BahanTambahanService::diterima()`.
- Produces: `private barangRusakRekonsiliasiRows(?array $gudangIds, CarbonInterface $start, CarbonInterface $end): Collection`, di-`concat` di `barangRusakList`. Memakai `barisBahanHilang(...)` dengan sumber `'Rekonsiliasi Batch'`, `diIssue = pemakaian_teoritis + tambahan diterima`, `hilang = qty_loss`, tanggal `ditemukan_pada ?? created_at`.

Aturan: batch yang punya minimal satu baris `qty_loss IS NOT NULL` tidak menghasilkan baris Penyesuaian maupun baris Opname lama.

- [ ] **Step 1: Tulis test gagal** (tambahkan ke `RekonsiliasiBahanTest`)

```php
    private function barisRusak(): ?object
    {
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();

        return $this->actingAs($manager)->get(route('barang-rusak.index'))->assertOk()
            ->viewData('items')->first(fn ($i) => $i->produk_id === $this->alkohol->id);
    }

    public function test_loss_masuk_barang_rusak_walau_pemakaian_di_bawah_resep(): void
    {
        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh', 'ditemukan_pada' => now()]);

        $baris = $this->barisRusak();

        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(1000, $baris->total_dikirim, 0.001);
        $this->assertEqualsWithDelta(2, $baris->loss_rate, 0.001);
        $this->assertSame('Tumpah (Rekonsiliasi Batch)', $baris->details->first()->jenis_label);
        $this->assertSame('Botol jatuh', $baris->details->first()->keterangan);
    }

    public function test_penyesuaian_dan_loss_pada_batch_yang_sama_hanya_dihitung_sekali(): void
    {
        $this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'tumpah', 'catatan' => 'Tambah bahan', 'items' => [['bahan_id' => $this->alkohol->id, 'qty' => 20]],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(20, $this->barisRusak()->total_rusak, 0.001);

        $this->catat(['pemakaian_aktual' => 1000, 'qty_loss' => 20, 'qty_kembali' => 0, 'alasan' => 'tumpah']);

        $this->assertEqualsWithDelta(20, $this->barisRusak()->total_rusak, 0.001);
        $this->assertCount(1, $this->barisRusak()->details);
    }

    public function test_terpakai_di_atas_resep_tanpa_loss_tidak_masuk_barang_rusak(): void
    {
        $this->catat(['pemakaian_aktual' => 1010, 'qty_loss' => 0, 'qty_kembali' => 0]);

        $this->assertNull($this->barisRusak());
    }
```

- [ ] **Step 2:** `php artisan test --filter=RekonsiliasiBahanTest` → 3 test baru FAIL.
- [ ] **Step 3:** Implementasi. Ambil daftar `batch_id` format baru sekali (`StockOpname::whereNotNull('qty_loss')`), pakai untuk menyaring dua metode lama (`barangRusakOpnameRows` cukup `whereNull('qty_loss')`).
- [ ] **Step 4:** `php artisan test --filter='RekonsiliasiBahanTest|BarangRusak'` → PASS, termasuk `BarangRusakBahanLossTest` yang belum diubah.
- [ ] **Step 5:** Commit `feat(barang-rusak): loss produksi dari rekonsiliasi bahan`.

---

### Task 3: Simpan rekonsiliasi (controller dan kartu halaman batch)

**Files:**
- Modify: `app/Http/Controllers/BatchController.php` (`__construct`, `show` ~L237-400, `opname` ~L655-764)
- Modify: `resources/views/batches/show.blade.php` (kartu opname L733-849, dipindah ke atas kartu "Selesaikan Batch Produksi" ~L553)
- Modify: `app/Services/BahanTambahanService.php` (hapus `terakhirDiterima`, tidak dipakai lagi)
- Test: `tests/Feature/RekonsiliasiBahanTest.php`, `BatchBahanTambahanTest.php`, `BarangRusakBahanLossTest.php`, `ProductionFlowTest.php`, `UjiOpnameBatchSeederTest.php`

**Interfaces:**
- Consumes: `RekonsiliasiBahanService::baris()`, `selisih()`.
- Produces: payload `POST batches.opname`: `items[i][bahan_id|pemakaian_aktual|qty_loss|qty_kembali|alasan|keterangan]`. Field `alasan` di luar `items` dihapus. `qty_loss` dan `qty_kembali` boleh kosong (disimpan 0). View menerima `$barisRekonsiliasi` (hasil `baris()`, kosong bila batch belum Release); `$tambahanTerakhirDiterima` dihapus.

**Aturan simpan:**
- Hanya batch `release`: `abort_unless(..., 422)`. Di dalam transaksi, kunci baris batch (`lockForUpdate`) dan cek status lagi.
- `items.*.bahan_id`: `distinct`, dan harus ada di `baris()`; selain itu error `items`.
- `pemakaian_aktual`, `qty_loss`, `qty_kembali`: `numeric`, `min:0`, `QtyBulat`.
- `qty_kembali > 0` dan terpakai + loss + kembali > total: error `items.{i}.qty_kembali`.
- Loss > 0 atau terpakai + loss > total: `items.{i}.alasan` (`Rule::in` ALASAN) dan `items.{i}.keterangan` wajib.
- `alasan` disimpan hanya bila loss > 0 atau `variance()` > 0; selain itu NULL.
- `ditemukan_pada`: NULL bila loss 0; pertahankan nilai lama bila `qty_loss` tidak berubah; selain itu `now()`.
- Request otomatis (`perluDiminta`) tetap. Alasannya = alasan baris pertama (urutan kiriman) yang ada di `$perlu`, fallback `lainnya`.
- Audit `opname`: label `Pemakaian Aktual {bahan}` tetap; tambah `Loss {bahan}` dan `Kembali {bahan}` bila berubah; `metadata.alasan` = alasan pertama yang tidak NULL.
- Tidak ada mutasi stok.

**Kartu "Rekonsiliasi Bahan Baku":**
- Kolom: Bahan, Resep, Tambahan, Total, Terpakai, Loss, Kembali, Selisih, Alasan, Keterangan. Bungkus `overflow-x-auto`.
- Form (`id="rekonsiliasi-form"`, tombol "Simpan Rekonsiliasi") hanya bila `release` dan `@can('batch.opname')`; selain itu tabel baca saja dari `$barisRekonsiliasi` (Loss/Kembali baris lama tampil `-`).
- Isian: baris format baru = angka tersimpan; baris lama = Terpakai dari angka lama; belum ada = Terpakai = Total, Loss 0, Kembali 0. Qty dicetak sebagai `(float)` (`value="405"`, bukan `405.00`). `old()` menang.
- Alasan: `<select name="items[i][alasan]">` per baris, terisi alasan tersimpan.
- Selisih dihitung langsung dengan Alpine (`x-data` per baris), nilai awal juga dirender server.
- Tampilkan error `items` dan `items.*` seperti blok error yang sekarang.
- Teks bantuan: "Total bahan = Terpakai + Loss + Kembali. Loss tercatat di menu Barang Rusak. Sisa yang dikembalikan masuk stok Gudang Operasional saat batch diselesaikan."
- Perubahan yang belum disimpan: input di `#rekonsiliasi-form` menandai `window.rekonsiliasiBelumDisimpan = true`; submit form Selesaikan menampilkan `confirm('Rekonsiliasi bahan belum disimpan. Selesaikan dengan angka tersimpan?')`.

- [ ] **Step 1: Tulis test gagal** (tambahkan ke `RekonsiliasiBahanTest`)

```php
    private function simpan(array $nilai, array $itemLain = [])
    {
        return $this->actingAs($this->operasional)->post(route('batches.opname', $this->batch), [
            'items' => array_merge([array_merge(['bahan_id' => $this->alkohol->id], $nilai)], $itemLain),
        ]);
    }

    public function test_simpan_mencatat_tiga_angka_tanpa_menggerakkan_stok(): void
    {
        $this->simpan(self::CONTOH)->assertSessionHas('success');

        $op = $this->batch->opname()->firstOrFail();
        $this->assertEquals([950, 20, 30], [(float) $op->pemakaian_aktual, (float) $op->qty_loss, (float) $op->qty_kembali]);
        $this->assertSame('tumpah', $op->alasan);
        $this->assertSame(0, \App\Models\KartuStok::where('referensi_id', $this->batch->id)->count());
        $this->assertSame(0, StockRequest::count());
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Terpakai', 'Loss', 'Kembali', 'Selisih', 'Simpan Rekonsiliasi', 'Selesaikan Batch Produksi']);
    }

    public function test_loss_wajib_alasan_dan_keterangan_serta_kembali_tidak_boleh_melebihi_total(): void
    {
        $this->simpan(['pemakaian_aktual' => 950, 'qty_loss' => 20])->assertSessionHasErrors(['items.0.alasan', 'items.0.keterangan']);
        $this->simpan(['pemakaian_aktual' => 990, 'qty_kembali' => 30])->assertSessionHasErrors('items.0.qty_kembali');
        $this->assertSame(0, $this->batch->opname()->count());
    }

    public function test_angka_negatif_desimal_bahan_asing_dan_ganda_ditolak(): void
    {
        $this->simpan(['pemakaian_aktual' => 1000, 'qty_loss' => -1])->assertSessionHasErrors('items.0.qty_loss');
        $this->simpan(['pemakaian_aktual' => 999, 'qty_kembali' => '0.5'])->assertSessionHasErrors('items.0.qty_kembali');

        $asing = Produk::create(['sku' => 'RAW-ASG', 'nama' => 'Bahan Asing', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $this->simpan(['pemakaian_aktual' => 1000], [['bahan_id' => $asing->id, 'pemakaian_aktual' => 1]])->assertSessionHasErrors('items');
        $this->simpan(['pemakaian_aktual' => 1000], [['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => 1]])->assertSessionHasErrors();
        $this->assertSame(0, $this->batch->opname()->count());
    }

    public function test_simpan_ditolak_pada_batch_selesai(): void
    {
        $this->batch->update(['status' => 'selesai']);

        $this->simpan(self::CONTOH)->assertStatus(422);
        $this->assertSame(0, $this->batch->opname()->count());
    }
```

- [ ] **Step 2:** `php artisan test --filter=RekonsiliasiBahanTest` → test baru FAIL.
- [ ] **Step 3:** Implementasi controller dan view.
- [ ] **Step 4: Sesuaikan test lama**
  - `BatchBahanTambahanTest::opname()`: `alasan` pindah ke item alkohol. `test_pemakaian_lebih_dari_resep_wajib_alasan_dan_keterangan` mengharapkan `items.0.alasan` lalu `items.0.keterangan`.
  - `BatchBahanTambahanTest::test_tabel_opname_ikut_terupdate_setelah_tambahan_diterima`: setelah tambahan diterima, nilai tersimpan **400** tetap tampil (`value="400"`), tidak diganti saran 410, dan tidak ada teks `Tersimpan 400 ml`. Urutan teks: `['Rekonsiliasi Bahan Baku', 'Resep', 'Tambahan', 'Total', 'Terpakai', '400', '+10', '410']`. Assert `value="405.00"` menjadi `value="405"`.
  - `UjiOpnameBatchSeederTest`: `alasan` per item (alkohol), hapus yang di luar `items`.
  - `BarangRusakBahanLossTest`: helper `opname(float $aktual, ?string $alasan, ?string $keterangan = 'Suhu ruang tinggi', float $loss = 0)` mengirim alasan per item. Tambah helper `opnameLama(float $aktual, ?string $alasan = null, ?string $keterangan = null)` yang menghapus lalu membuat baris format lama langsung di DB (`pemakaian_teoritis` 400, `ditemukan_pada` now).
    - Test batch **selesai** (`opname_batch_selesai_*`, `opname_selesai_dengan_alasan_apa_pun_*`, `opname_tanpa_kelebihan_*`, `tambahan_beralasan_lain_*`) memakai `opnameLama`; assertion tidak berubah.
    - Test batch **release** memakai loss: `opname(400, …, loss: 20)` (atau 12, atau 30 untuk test dobel). Label menjadi `… (Rekonsiliasi Batch)`, selalu 1 detail, `total_rusak` = loss.
    - `simpan_ulang_*`: tetap release; kirim `opname(400, 'penguapan', 'Catatan diperbarui', 20)` dan tanggal temuan lama dipertahankan; loss 25 memindahkannya ke hari ini.
    - Hapus `test_form_opname_batch_selesai_menyediakan_pilihan_alasan`.
  - `ProductionFlowTest` (~L127 dan ~L786): pindahkan opname ke **sebelum** `batches.complete`, kirim semua baris alokasi: baris pertama `pemakaian_aktual = qty − 5`, `qty_loss = 5`, `alasan = 'tumpah'`, `keterangan` diisi; baris lain `pemakaian_aktual = qty`. Sesuaikan assertion count dan `pemakaian_aktual`; hapus cabang `Belum opname` di test pertama yang `count() >= 3`.
- [ ] **Step 5:** `php artisan test --filter='Rekonsiliasi|BatchBahanTambahan|BarangRusak|ProductionFlow|UjiOpname|ViewRendering'` → PASS.
- [ ] **Step 6:** Commit `feat(produksi): form rekonsiliasi bahan di detail batch`.

---

### Task 4: Penyelesaian batch: kunci selisih, kembalikan stok, biaya

**Files:**
- Create: `app/Exceptions/RekonsiliasiBahanBelumSeimbangException.php`
- Create: `tests/Support/MerekonsiliasiBatch.php`
- Modify: `app/Http/Controllers/BatchController.php` (`complete` ~L456-620)
- Modify: `app/Services/Stok/BatchBiayaService.php` (`__construct`, `hitung`)
- Modify: `resources/views/batches/show.blade.php` (peringatan terkunci di kartu Selesaikan)
- Test: `RekonsiliasiBahanTest.php` dan semua test yang memanggil `batches.complete`

**Interfaces:**
- Consumes: `belumSeimbang()`, `kembali()` (mutasi stok), `tidakTerpakai()` (biaya).
- Produces: `new RekonsiliasiBahanBelumSeimbangException(array $rincian)`, pesan `'Batch belum bisa diselesaikan, rekonsiliasi bahan belum seimbang. '.implode('; ', $rincian).'.'`. Trait `Tests\Support\MerekonsiliasiBatch::rekonsiliasiPas(BatchProduksi $batch): void`: hapus baris opname batch, lalu buat satu baris per `baris()` dengan `pemakaian_teoritis = resep`, `pemakaian_aktual = total`, `qty_loss = 0`, `qty_kembali = 0`.

**Aturan:**
- Cek bahan tambahan yang sekarang dulu, lalu `belumSeimbang()`; lempar exception baru bila tidak kosong.
- Di dalam transaksi: kunci baris batch (`lockForUpdate`) dan cek status `release` lagi.
- `kembalikanSisa(BatchProduksi $batch): array` (private, bentuk perubahan audit sama dengan `potongBahanTambahan`): `StokService::masuk($bahanId, $gudangOpId, $qty, 'batch_produksi', $batch->id, "Sisa dikembalikan {$batch->no_batch}")`. Dipanggil **sebelum** `potongBahanTambahan`. Lewati bila batch tanpa gudang operasional.
- Audit `complete`: bila satu bahan dikembalikan lalu dipotong, satu entri `Stok {bahan}` = [sebelum kembali, sesudah potong].
- Biaya: per bahan, `tidakTerpakai` (loss + kembali) mengurangi qty tambahan lebih dulu, sisanya mengurangi qty alokasi resep (tidak di bawah 0); harga tiap bagian tidak berubah.
- View: bila `release` dan `belumSeimbang()` tidak kosong, tampilkan "Penyelesaian terkunci: rekonsiliasi bahan belum seimbang." beserta daftar, dan nonaktifkan kedua tombol Selesaikan (sama seperti `$tambahanBelum`). Controller `show` mengirim `$rekonsiliasiBelum`.

- [ ] **Step 1: Tulis test gagal** (tambahkan ke `RekonsiliasiBahanTest`)

```php
    private function selesaikan()
    {
        return $this->actingAs($this->operasional)->post(route('batches.complete', $this->batch), ['qty_baik' => 10, 'qty_rusak' => 0]);
    }

    private function saldo(Produk $bahan): float
    {
        return app(\App\Services\StokService::class)->saldo($bahan->id, $this->gudangOp->id);
    }

    public function test_selesai_mengembalikan_sisa_dan_mengurangi_biaya(): void
    {
        $this->simpan(self::CONTOH);

        $this->selesaikan()->assertSessionHas('success');

        $this->assertEqualsWithDelta(30, $this->saldo($this->alkohol), 0.001);
        $this->assertSame(1, \App\Models\KartuStok::where('catatan', 'Sisa dikembalikan B-REK-0001')->where('tipe', 'in')->count());
        $this->assertEqualsWithDelta(9500, (float) $this->batch->fresh()->biaya_bahan_resep, 0.01);
        $audit = $this->batch->operationalAudits()->where('event', 'complete')->firstOrFail();
        $this->assertSame('0 ml', $audit->old_values['Stok Alkohol Rek (RAW-REK)']);
        $this->assertSame('30 ml', $audit->new_values['Stok Alkohol Rek (RAW-REK)']);
    }

    public function test_loss_yang_diganti_bahan_tambahan_tidak_masuk_hpp(): void
    {
        $this->terimaTambahan($this->alkohol, 20);
        app(\App\Services\StokService::class)->masuk($this->alkohol->id, $this->gudangOp->id, 20, 'mutasi_manual');
        $this->simpan(['pemakaian_aktual' => 1000, 'qty_loss' => 20, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh'])->assertSessionHas('success');

        $this->selesaikan()->assertSessionHas('success');

        $batch = $this->batch->fresh();
        $this->assertEqualsWithDelta(10000, (float) $batch->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta(0, (float) $batch->biaya_bahan_tambahan, 0.01);
    }

    public function test_selesai_ditolak_bila_belum_direkonsiliasi_atau_tambahan_datang_belakangan(): void
    {
        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol Rek: belum direkonsiliasi', session('error'));

        $this->simpan(self::CONTOH);
        $this->terimaTambahan($this->alkohol, 10);
        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('selisih 10 ml', session('error'));
        $this->assertSame('release', $this->batch->fresh()->status);
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))
            ->assertSee('rekonsiliasi bahan belum seimbang');
    }

    public function test_tambahan_di_luar_resep_bisa_dikembalikan_dan_biayanya_berkurang(): void
    {
        $oil = Produk::create(['sku' => 'RAW-OIL-R', 'nama' => 'Oil Rek', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        \Illuminate\Support\Facades\DB::table('produk')->where('id', $oil->id)->update(['harga_hpp' => 20]);
        $this->terimaTambahan($oil, 10);
        app(\App\Services\StokService::class)->masuk($oil->id, $this->gudangOp->id, 10, 'mutasi_manual');

        $this->simpan(self::CONTOH, [['bahan_id' => $oil->id, 'pemakaian_aktual' => 6, 'qty_kembali' => 4]])->assertSessionHas('success');
        $this->selesaikan()->assertSessionHas('success');

        $this->assertEqualsWithDelta(4, $this->saldo($oil), 0.001);
        $this->assertEqualsWithDelta(6 * 20, (float) $this->batch->fresh()->biaya_bahan_tambahan, 0.01);
    }

    public function test_kirim_ulang_selesai_dan_simpan_tidak_mengembalikan_stok_dua_kali(): void
    {
        $this->simpan(self::CONTOH);
        $this->selesaikan();

        $this->selesaikan()->assertStatus(422);
        $this->simpan(['pemakaian_aktual' => 900, 'qty_kembali' => 100])->assertStatus(422);

        $this->assertEqualsWithDelta(30, $this->saldo($this->alkohol), 0.001);
        $this->assertEqualsWithDelta(30, (float) $this->batch->opname()->firstOrFail()->qty_kembali, 0.001);
    }
```

- [ ] **Step 2:** `php artisan test --filter=RekonsiliasiBahanTest` → test baru FAIL.
- [ ] **Step 3:** Implementasi exception, `complete`, `BatchBiayaService`, view.
- [ ] **Step 4:** Buat trait, lalu panggil `rekonsiliasiPas()` sebelum `batches.complete` yang diharapkan berhasil dan belum menyimpan rekonsiliasi seimbang, di: `ProductionFlowTest`, `BatchBahanTambahanTest`, `BatchMultiProductAndRequestLinkTest`, `Prd24EdgeCaseAndBugAnalysisTest`, `MultiOutputBatchProductionTest`, `GranularOperationalPermissionsTest`, `HppProdukJadi/HppProdukJadiDetailTest`, `HppProdukJadi/BatchBiayaSnapshotTest`, `UjiOpnameBatchSeederTest`. Assertion biaya dan stok lama tidak boleh diubah; bila berubah, itu bug.
- [ ] **Step 5:** `php -d memory_limit=1G vendor/bin/phpunit` → hanya 3 kegagalan baseline.
- [ ] **Step 6:** Commit `feat(produksi): selesaikan batch hanya bila bahan seimbang dan kembalikan sisa`.

---

### Task 5: Laporan, tabel batch Selesai, dokumentasi

**Files:**
- Modify: `app/Services/DemandAduService.php` (`pemakaianProduksi`)
- Modify: `app/Http/Controllers/ReportController.php` (`material`)
- Modify: `resources/views/reports/low-stock.blade.php`
- Modify: `app/Http/Controllers/BatchController.php` (`buildSelesaiAudits`), `resources/views/batches/show.blade.php` (tabel alokasi ~L180-300)
- Modify: `DOKUMENTASI_FLOW_BISNIS.md`
- Test: `RekonsiliasiBahanTest.php`, `ProductionFlowTest.php`

**Aturan:**
- Pemakaian = Σ `out` − Σ `in` mutasi `batch_produksi` untuk produk bertipe bukan `produk_jadi`, tidak kurang dari 0. Berlaku di `pemakaianProduksi` dan `material` (kolom `total_keluar`).
- `buildSelesaiAudits` menambah `qty_loss` dan `qty_kembali` (NULL untuk baris lama).
- Batch Selesai: header "Aktual Opname" diganti "Terpakai", "Loss", "Kembali" (`$jumlahKolom` 9 → 11). Badge selisih resep tetap di bawah Terpakai. Baris lama: Loss dan Kembali `-`. Tanpa opname: "Belum opname".
- `low-stock`: tambah kolom "Loss" dan "Kembali" setelah Aktual (`-` untuk baris lama), sesuaikan `colspan` baris kosong.

- [ ] **Step 1: Tulis test gagal** (tambahkan ke `RekonsiliasiBahanTest`)

```php
    public function test_adu_dan_laporan_pemakaian_dikurangi_sisa_yang_kembali(): void
    {
        $stok = app(\App\Services\StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 1000, 'mutasi_manual');
        $stok->keluar($this->alkohol->id, $this->gudangOp->id, 1000, 'batch_produksi', $this->batch->id);
        $this->simpan(self::CONTOH);
        $this->selesaikan()->assertSessionHas('success');

        $adu = app(\App\Services\DemandAduService::class)->aduBahanPusat([$this->alkohol->id]);
        $this->assertEqualsWithDelta(970, $adu[$this->alkohol->id]['total'], 0.001);

        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $row = $this->actingAs($manager)->get(route('reports.material'))->assertOk()
            ->viewData('rows')->firstWhere('produk_id', $this->alkohol->id);
        $this->assertEqualsWithDelta(970, (float) $row->total_keluar, 0.001);
    }

    public function test_batch_selesai_dan_laporan_selisih_menampilkan_loss_dan_kembali(): void
    {
        $this->simpan(self::CONTOH);
        $this->selesaikan();

        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Terpakai', 'Loss', 'Kembali', 'Alkohol Rek', '950', '20', '30'])
            ->assertDontSee('Aktual Opname');
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager)->get(route('reports.low-stock'))->assertOk()
            ->assertSeeTextInOrder(['Loss', 'Kembali', 'Alkohol Rek', '950', '20', '30']);
    }
```

- [ ] **Step 2:** `php artisan test --filter=RekonsiliasiBahanTest` → 2 test baru FAIL.
- [ ] **Step 3:** Implementasi. Ganti `assertSee('Aktual Opname')` di `ProductionFlowTest` menjadi `assertSee('Terpakai')`.
- [ ] **Step 4:** Perbarui `DOKUMENTASI_FLOW_BISNIS.md`: alur produksi butir 2-4 (~L343-362; rekonsiliasi, kunci selisih, stok kembali, terkunci setelah Selesai), 5.7 butir 4 (rumus), "Sumber Data Menu Barang Rusak" (aturan format baru vs lama), 5.9 biaya batch (hanya bahan Terpakai; Loss dan Kembali tidak masuk HPP).
- [ ] **Step 5:** `php -d memory_limit=1G vendor/bin/phpunit` → hanya 3 kegagalan baseline. `vendor/bin/pint --dirty`. `graphify update .`
- [ ] **Step 6:** Commit `feat(produksi): laporan dan dokumentasi rekonsiliasi bahan`.
