# Lembar Rincian Bahan PO Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Purchasing bisa mencetak lembar berisi bahan dan qty sebuah PO untuk diserahkan ke supplier.

**Architecture:** Satu method di model `PurchaseOrder` menentukan apakah lembar tersedia dan jenisnya. Route, controller, tombol detail PO, dan tombol daftar semuanya memakai method itu. Lembar adalah halaman Blade mandiri yang dicetak dari browser, meniru `resources/views/transfers/surat-jalan.blade.php`.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, Tailwind 4, PHPUnit (SQLite in-memory), yajra DataTables.

**Spec:** `docs/superpowers/specs/2026-12-07-po-rincian-bahan-design.md`

## Global Constraints

- Tidak ada library baru, permission baru, atau migrasi.
- Lembar tidak menampilkan harga dan tidak mencetak `purchase_orders.catatan`.
- Tombol dan lembar hanya untuk user dengan izin `purchasing.edit`.
- Aturan ketersediaan ditegakkan di server, bukan hanya dengan menyembunyikan tombol.
- `preventLazyLoading` aktif: eager-load semua relasi yang dipakai.
- Teks UI berbahasa Indonesia.
- Branch `feat/po-rincian-bahan`. Pesan commit tanpa `Co-Authored-By` atau atribusi Claude.
- Jalankan `graphify query` sebelum grep atau membaca source untuk pertanyaan tentang codebase.

## Review Focus

1. PO dibatalkan saat `stage_aktif` masih `konfirmasi_supplier`: lembar ditolak.
2. PO ditolak Manager lalu kembali ke konfirmasi: judul "permintaan"; setelah disetujui ulang, judul "pemesanan".
3. PO punya harga dan catatan internal: keduanya tidak muncul di lembar.
4. PO alur lama yang sudah disetujui tanpa baris tahap: lembar terbuka dengan "Disetujui Manager".
5. Satuan beli berbeda dari satuan dasar: qty menampilkan keduanya.

---

### Task 1: Aturan ketersediaan dan halaman lembar

**Files:**
- Modify: `app/Models/PurchaseOrder.php` (di dekat `isApprovedForPayment()`)
- Modify: `routes/web.php` (grup `purchasing.`, baris 157-192)
- Modify: `app/Http/Controllers/PurchasingController.php`
- Create: `resources/views/purchasing/rincian-bahan.blade.php`
- Test: `tests/Feature/PurchasingRincianBahanTest.php`

**Interfaces:**
- Produces: `PurchaseOrder::jenisRincianBahan(): ?string`, hasilnya `'permintaan'`, `'pemesanan'`, atau `null`.
- Produces: route `purchasing.rincian-bahan` (`GET purchasing/{purchaseOrder}/rincian-bahan`).

- [ ] **Step 1: Tulis test yang gagal**

```php
<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchasingStageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingRincianBahanTest extends TestCase
{
    use RefreshDatabase;

    private User $purchasing;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($this->purchasing);
    }

    private function stages(): PurchasingStageService
    {
        return app(PurchasingStageService::class);
    }

    private function buatPo(): PurchaseOrder
    {
        $bahan = Produk::bahan()->active()->take(2)->get();
        $this->post(route('purchasing.store'), [
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'tanggal' => now()->toDateString(),
            'eta' => now()->addDays(7)->toDateString(),
            'sumber_dana' => 'BCA Operasional',
            'catatan' => 'CATATAN-INTERNAL',
            'items' => [
                ['produk_id' => $bahan[0]->id, 'qty' => 100, 'harga_total' => 1234567],
                ['produk_id' => $bahan[1]->id, 'qty' => 50, 'harga_total' => 500000],
            ],
        ]);

        return PurchaseOrder::latest()->firstOrFail();
    }

    private function poKonfirmasi(): PurchaseOrder
    {
        $po = $this->buatPo();
        $this->stages()->completeStage1($po, $this->purchasing);

        return $po->fresh();
    }

    private function poDisetujui(): PurchaseOrder
    {
        $po = $this->poKonfirmasi();
        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);

        return $po->fresh();
    }

    private function lembar(PurchaseOrder $po)
    {
        return $this->get(route('purchasing.rincian-bahan', $po));
    }

    public function test_konfirmasi_supplier_menampilkan_lembar_permintaan_tanpa_harga_dan_catatan(): void
    {
        $po = $this->poKonfirmasi()->load('supplier', 'items.produk');

        $response = $this->lembar($po)->assertOk()
            ->assertSee('RINCIAN PERMINTAAN BAHAN')
            ->assertSee('Bukan PO resmi, menunggu konfirmasi')
            ->assertSee($po->no_po)
            ->assertSee($po->supplier->nama)
            ->assertSee($this->purchasing->name)
            ->assertDontSee('1.234.567')
            ->assertDontSee('1234567')
            ->assertDontSee('Rp ')
            ->assertDontSee('CATATAN-INTERNAL');

        foreach ($po->items as $item) {
            $response->assertSee($item->produk->sku)->assertSee($item->produk->nama);
        }
    }

    public function test_perencanaan_dan_menunggu_approval_ditolak(): void
    {
        $po = $this->buatPo();
        $this->lembar($po)->assertForbidden();

        $this->stages()->completeStage1($po, $this->purchasing);
        $this->stages()->completeStage3($po->fresh(), $this->purchasing);
        $this->lembar($po)->assertForbidden();
    }

    public function test_disetujui_menampilkan_lembar_pemesanan_dengan_nama_dan_tanggal_manager(): void
    {
        $this->lembar($this->poDisetujui())->assertOk()
            ->assertSee('RINCIAN PEMESANAN BAHAN')
            ->assertSee('Disetujui '.$this->manager->name.', '.now()->format('d/m/Y'))
            ->assertDontSee('Bukan PO resmi');
    }

    public function test_ditolak_manager_kembali_ke_permintaan_lalu_pemesanan_setelah_disetujui_ulang(): void
    {
        $po = $this->poKonfirmasi();
        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->rejectStage2($po->fresh(), $this->manager, 'Qty salah');
        $this->lembar($po)->assertOk()->assertSee('RINCIAN PERMINTAAN BAHAN');

        $this->stages()->completeStage3($po->fresh(), $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);
        $this->lembar($po)->assertOk()->assertSee('RINCIAN PEMESANAN BAHAN');
    }

    public function test_po_dibatalkan_ditolak_walau_masih_di_konfirmasi_supplier(): void
    {
        $po = $this->poKonfirmasi();
        $this->stages()->cancelPo($po, $this->manager, 'Batal order');

        $this->lembar($po)->assertForbidden();
    }

    public function test_po_alur_lama_yang_disetujui_menampilkan_disetujui_manager(): void
    {
        $po = $this->buatPo();
        $po->stages()->delete();
        $po->update(['status' => 'dikirim_ke_gudang']);

        $this->lembar($po)->assertOk()
            ->assertSee('RINCIAN PEMESANAN BAHAN')
            ->assertSee('Disetujui Manager');
    }

    public function test_qty_menampilkan_satuan_beli_dan_satuan_dasar(): void
    {
        $po = $this->poKonfirmasi();
        $item = $po->items()->with('produk')->orderByDesc('qty')->firstOrFail();
        $item->update(['qty_satuan_beli' => 2, 'satuan_beli' => 'drum', 'faktor_konversi' => 50]);

        $this->lembar($po)->assertOk()->assertSee('2 drum (100 '.$item->produk->satuan.')');
    }

    public function test_tanpa_izin_edit_ditolak(): void
    {
        $po = $this->poDisetujui();
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->lembar($po)->assertForbidden();
    }
}
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --filter=PurchasingRincianBahanTest`
Expected: FAIL, `Route [purchasing.rincian-bahan] not defined.`

- [ ] **Step 3: Tambah `jenisRincianBahan(): ?string` di `PurchaseOrder`**

Urutan cek: `isCancelled()` menghasilkan `null`; `isApprovedForPayment()` menghasilkan `'pemesanan'`; `usesStageFlow()` dengan `stage_aktif === PoStage::STAGE_3` menghasilkan `'permintaan'`; selain itu `null`.

- [ ] **Step 4: Tambah route dan `PurchasingController::rincianBahan(PurchaseOrder $purchaseOrder)`**

- Route di grup `purchasing.`: path `{purchaseOrder}/rincian-bahan`, name `rincian-bahan`, middleware `can:purchasing.edit`.
- Eager-load `supplier`, `items.produk:id,sku,nama,satuan`, `stages.picUser:id,name`.
- `abort_if` jenisnya `null`: 403, pesan `Rincian bahan belum tersedia pada tahap ini.`
- Penyetuju: baris `$purchaseOrder->stages` dengan `stage === PoStage::STAGE_2` dan `status === 'selesai'`, `putaran` terbesar. Hanya dipakai bila jenis `'pemesanan'`.
- Kirim ke view `purchasing.rincian-bahan`: `po`, `jenis`, `approval` (`?PoStage`).

- [ ] **Step 5: Buat view `purchasing/rincian-bahan.blade.php`**

Salin kerangka `transfers/surat-jalan.blade.php` (dokumen HTML mandiri, `@vite`, toolbar `no-print`, kartu A4, `@media print`, footer "Dicetak pada").

| Bagian | Isi |
|---|---|
| Toolbar | "Kembali ke Detail PO" (`purchasing.show`), "Cetak Rincian Bahan" (`window.print()`) |
| Judul `permintaan` | `RINCIAN PERMINTAAN BAHAN` + `Bukan PO resmi, menunggu konfirmasi` |
| Judul `pemesanan` | `RINCIAN PEMESANAN BAHAN` + `Disetujui {nama}, {d/m/Y}`; tanpa `approval` atau tanpa nama: `Disetujui Manager` |
| Kanan atas | No. Ref (`no_po`), Tanggal (`po->tanggal`, `d/m/Y`) |
| Kepada | `supplier?->nama` |
| Tabel | NO, KODE (`produk?->sku`), NAMA BAHAN (`produk?->nama`), QTY (`displayQtyPurchased()`), KETERANGAN (sel kosong) |
| Catatan | kotak kosong untuk tulis tangan |
| Disiapkan oleh | `auth()->user()->name` |

Nilai kosong tampil sebagai `—`. Di CSS print, baris tabel diberi `break-inside: avoid` agar tidak terpotong antar halaman.

- [ ] **Step 6: Jalankan test, pastikan lulus**

Run: `php artisan test --filter=PurchasingRincianBahanTest`
Expected: PASS, 8 test.

- [ ] **Step 7: Poles tampilan**

Pakai skill `impeccable:impeccable` pada view baru saja. Pertahankan bahasa visual surat jalan dan isi pada tabel Step 5. Jangan membuat `PRODUCT.md` atau `DESIGN.md`. Cek pratinjau cetak A4 di browser, termasuk PO dengan lebih dari satu halaman item. Jalankan ulang test Step 6.

- [ ] **Step 8: Commit**

```bash
git add app/Models/PurchaseOrder.php app/Http/Controllers/PurchasingController.php routes/web.php resources/views/purchasing/rincian-bahan.blade.php tests/Feature/PurchasingRincianBahanTest.php
git commit -m "feat(purchasing): lembar rincian bahan PO untuk supplier"
```

---

### Task 2: Tombol di detail PO dan daftar Purchasing

**Files:**
- Modify: `resources/views/purchasing/show.blade.php:1323-1347`
- Modify: `app/Http/Controllers/PurchasingController.php` (`data()`, kolom `action`, sekitar baris 215-232)
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (bagian alur purchasing)
- Test: `tests/Feature/PurchasingRincianBahanTest.php`

**Interfaces:**
- Consumes: `PurchaseOrder::jenisRincianBahan()`, route `purchasing.rincian-bahan`.

- [ ] **Step 1: Tambah test yang gagal**

```php
    private function aksiDaftar(PurchaseOrder $po): string
    {
        $rows = $this->getJson(route('purchasing.data'))->assertOk()->json('data');

        return collect($rows)->firstWhere('id', $po->id)['action'];
    }

    public function test_tombol_di_detail_hanya_saat_konfirmasi_supplier(): void
    {
        $po = $this->poKonfirmasi();
        $url = route('purchasing.rincian-bahan', $po);
        $this->get(route('purchasing.show', $po))->assertOk()->assertSee($url);

        $this->stages()->completeStage3($po, $this->purchasing);
        $this->get(route('purchasing.show', $po))->assertOk()->assertDontSee($url);
    }

    public function test_tombol_di_daftar_hanya_setelah_disetujui(): void
    {
        $po = $this->poKonfirmasi();
        $url = route('purchasing.rincian-bahan', $po);
        $this->assertStringNotContainsString($url, $this->aksiDaftar($po));

        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);
        $this->assertStringContainsString($url, $this->aksiDaftar($po));
    }

    public function test_tombol_di_daftar_tidak_ada_tanpa_izin_edit(): void
    {
        $po = $this->poDisetujui();
        $po->update(['status' => 'dikirim_ke_gudang']);
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->assertStringNotContainsString(route('purchasing.rincian-bahan', $po), $this->aksiDaftar($po));
    }
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --filter=PurchasingRincianBahanTest`
Expected: 2 FAIL (`test_tombol_di_detail_...`, `test_tombol_di_daftar_hanya_...`).

- [ ] **Step 3: Tombol di panel Konfirmasi Supplier**

Di `show.blade.php`, di dalam `@can('purchasing.edit')` cabang `STAGE_3`, sebelum `<form>`: `<x-button :href="route('purchasing.rincian-bahan', $po)" target="_blank" rel="noopener" variant="outline" size="sm" class="w-full mb-2.5">` dengan ikon printer (SVG sama dengan surat jalan) dan label `Cetak Rincian Bahan`. Panel ini sudah tersembunyi untuk PO `selesai` dan `dibatalkan`.

- [ ] **Step 4: Tombol di kolom aksi daftar**

Di `data()`, bila `$canEditUser && $po->jenisRincianBahan() === 'pemesanan'`: `UiTableHelper::actionLink(route('purchasing.rincian-bahan', $po), 'Rincian Bahan', 'printer', 'default', ['target' => '_blank'])`, diletakkan setelah tombol Detail. Relasi `stages` sudah di-eager-load di query.

- [ ] **Step 5: Dokumentasikan aturannya**

Tambah satu paragraf di alur purchasing `DOKUMENTASI_FLOW_BISNIS.md`: kapan lembar tersedia, di mana tombolnya, siapa yang boleh, dan bahwa lembar tidak memuat harga.

- [ ] **Step 6: Verifikasi**

Run: `php artisan test --filter=Purchasing`
Expected: semua PASS.

Run: `vendor/bin/pint app/Models/PurchaseOrder.php app/Http/Controllers/PurchasingController.php tests/Feature/PurchasingRincianBahanTest.php --test`
Expected: bila Pint melaporkan gaya lama di file yang sudah ada, perbaiki hanya baris baru; jangan memformat ulang seluruh file.

Run: `graphify update .`

- [ ] **Step 7: Commit**

```bash
git add resources/views/purchasing/show.blade.php app/Http/Controllers/PurchasingController.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/PurchasingRincianBahanTest.php
git commit -m "feat(purchasing): tombol cetak rincian bahan di detail dan daftar PO"
```

Bila `git status` menunjukkan `graphify-out/` yang terlacak ikut berubah, sertakan di commit ini.
