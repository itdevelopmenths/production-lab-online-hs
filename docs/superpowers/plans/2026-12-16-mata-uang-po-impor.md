# Mata Uang PO Impor (USD/EUR) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** PO impor memakai mata uang USD atau EUR per PO, pengguna mengisi total harga per baris, dan HPP tetap Rupiah dengan pratinjau mata uang PO.

**Architecture:** Kolom `*_usd` diganti nama menjadi `*_valas` dalam satu migrasi, ditambah `purchase_orders.mata_uang` dan `purchase_order_items.harga_total_valas`. Enum `App\Support\MataUang` menjadi satu-satunya sumber simbol untuk PHP dan JavaScript. Logika kurs, pembayaran, dan HPP tidak berubah rumusnya.

**Tech Stack:** Laravel 13, PHP 8.3+, Blade, Alpine.js, PHPUnit (SQLite in-memory), PostgreSQL di produksi, dompdf.

**Spec:** `docs/superpowers/specs/2026-12-16-mata-uang-po-impor-design.md`

## Global Constraints

- Mata uang hanya `USD` (`$`) dan `EUR` (`€`). Format angka keduanya `1,000.00`.
- Satu mata uang per PO. `mata_uang` wajib untuk supplier impor, selalu null untuk supplier lokal.
- `kurs_valas` = Rupiah per 1 unit mata uang PO. HPP selalu Rupiah.
- `harga_total_valas` adalah sumber kebenaran. `harga_satuan_valas = round(total / qty_beli, 4)` diturunkan server, hanya untuk PDF.
- PO EUR tidak boleh menampilkan `$` atau teks "USD". Nilai PO USD yang sudah ada tidak berubah.
- Migrasi lama (`2026_12_15_000001`, `2026_12_16_000001`) tidak diedit. Migrasi dan query harus jalan di PostgreSQL dan SQLite.
- `Model::preventLazyLoading` aktif di test.
- Teks UI dalam bahasa Indonesia (PDF PO impor dalam bahasa Inggris).
- Commit tanpa trailer `Co-Authored-By` atau atribusi Claude apa pun.
- Branch kerja: `feat/mata-uang-po-impor`, dibuat dari `main`.

## Review Focus

1. Total yang tidak habis dibagi qty (1,000 untuk 30.000 pcs) harus tersimpan utuh. Test di Task 4.
2. Draft PO EUR yang suppliernya diganti ke lokal harus bersih dari mata uang, kurs, dan nilai valas. Test di Task 2.
3. Total diketik dengan koma desimal (`250,50`) harus ditolak dengan pesan validasi, bukan disimpan salah. Test di Task 4.
4. PO dengan kurs tetapi `mata_uang` null harus tampil sebagai USD, tidak error. Test di Task 2.
5. Mengganti mata uang setelah mengetik kurs tidak boleh memakai kurs lama. Tidak ada test JS; diperiksa manual di Task 2.

---

## File Structure

| File | Tanggung jawab |
| --- | --- |
| `database/migrations/2026_12_16_000004_ganti_kolom_usd_ke_valas.php` (baru) | Rename, kolom baru, isi data lama |
| `app/Support/MataUang.php` (baru) | Kode, simbol, format |
| `app/Services/Purchasing/PurchasingImporService.php` | Validasi mata uang, konversi total ke Rupiah |
| `app/Models/PurchaseOrder.php` | `mataUang()`, label uang, `pratinjauHpp()` |
| `resources/views/purchasing/partials/impor-*.blade.php` | Dropdown, input total, biaya, termin (dipakai create, edit, analisa) |
| `resources/views/purchasing/{create,edit,show}.blade.php`, `resources/views/analisa/create-po.blade.php` | State form dan tampilan |
| `resources/views/pdf/po-impor.blade.php` | PDF sesuai mata uang |

---

### Task 1: Ganti nama `*_usd` menjadi `*_valas` dan tambah kolom

**Files:**
- Create: `database/migrations/2026_12_16_000004_ganti_kolom_usd_ke_valas.php`
- Modify: semua file di `app/`, `resources/views/`, `tests/` yang memakai `usd`; `app/Models/PurchaseOrder.php`, `app/Models/PurchaseOrderItem.php`
- Test: `tests/Feature/PurchasingImporKursBayarTest.php`

**Interfaces:**
- Produces: kolom `*_valas`; `purchase_orders.mata_uang` (string 3, nullable); `purchase_order_items.harga_total_valas` (decimal 15,2, nullable); method `pakaiValas()`, `hitungDalamValas()`, `dibayarValas()`, `sisaValas()`, `keValas(float): float`, `PurchaseOrderItem::totalValas(): float`, `PurchaseOrderTermin::sisaValas()`; alias query `total_dibayar_valas`; state Alpine `kursValas`, `diskonValas`, `ppnValas`, `ongkirValas`, `adjValas`, `row.valas`, `tm.valas`; helper test `biayaValas()`.

- [ ] **Step 1: Buat branch dari `main`**

Gunakan superpowers:using-git-worktrees, branch `feat/mata-uang-po-impor`, base `main`. Spec dan plan ini belum di-commit: salin keduanya ke worktree dan commit sebagai commit pertama.

- [ ] **Step 2: Jalankan test sebelum perubahan**

Run: `composer test`
Expected: semua PASS. Catat jumlahnya.

- [ ] **Step 3: Ganti nama secara mekanis**

```bash
grep -rlE '_usd\b|Usd|\busd' app resources/views tests \
  | xargs sed -i -E 's/_usd\b/_valas/g; s/Usd/Valas/g; s/\busd\b/valas/g; s/\busd([A-Z])/valas\1/g'
git diff --stat
```

Huruf besar `USD` (teks tampilan) sengaja tidak diubah; itu Task 2 dan 3. Periksa diff: tidak boleh ada perubahan pada `statusDot` atau kata lain yang bukan USD.

- [ ] **Step 4: Ganti test backfill lama dengan test migrasi**

Di `tests/Feature/PurchasingImporKursBayarTest.php`, hapus `test_backfill_fills_legacy_import_po_so_it_still_balances` dan tulis:

```php
public function test_migrasi_valas_mengisi_data_lama_tanpa_mengubah_nilai(): void
{
    $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
    $lokal = $this->storePo($this->payload(['kurs_valas' => null], ['harga_total' => 100000, 'harga_satuan_valas' => null], Supplier::where('kategori', 'lokal')->firstOrFail()));
    $termin = $po->termins()->orderBy('termin_ke')->firstOrFail();
    $po->payments()->create(['skema' => 'termin', 'tanggal_bayar' => '2026-12-15', 'nominal' => 16000000, 'nominal_valas' => 1000]);
    $termin->update(['nominal_dibayar' => 16000000, 'nominal_valas' => null]);
    $po->update(['grand_total_valas' => null]);

    $baru = require database_path('migrations/2026_12_16_000004_ganti_kolom_usd_ke_valas.php');
    $baru->down();
    $lama = require database_path('migrations/2026_12_16_000001_add_kurs_bayar_impor.php');
    (new \ReflectionMethod($lama, 'isiDataLama'))->invoke($lama);
    $baru->up();

    $this->assertSame(3605.0, (float) $po->fresh()->grand_total_valas);
    $this->assertSame(16000.0, (float) $po->payments()->firstOrFail()->kurs_valas);
    $this->assertSame([1000.0, 1000.0], [(float) $termin->fresh()->nominal_valas, (float) $termin->fresh()->nominal_dibayar_valas]);
    $this->assertSame('USD', DB::table('purchase_orders')->where('id', $po->id)->value('mata_uang'));
    $this->assertNull(DB::table('purchase_orders')->where('id', $lokal->id)->value('mata_uang'));
    $item = $po->items()->firstOrFail();
    $this->assertSame([3605.0, 5.15], [(float) $item->harga_total_valas, (float) $item->harga_satuan_valas]);
    $this->assertNull($lokal->items()->firstOrFail()->harga_total_valas);
}
```

Run: `php artisan test --filter=test_migrasi_valas`
Expected: FAIL, file migrasi belum ada.

- [ ] **Step 5: Tulis migrasi**

`up()`: `renameColumn` pada `purchase_orders` (`kurs_usd`, `diskon_usd`, `ppn_usd`, `ongkir_usd`, `adjustment_usd`, `grand_total_usd`), `purchase_order_items` (`harga_satuan_usd`), `purchase_order_termins` (`nominal_usd`, `nominal_dibayar_usd`), `payments` (`nominal_usd`, `kurs_usd`), masing-masing ke akhiran `_valas`; tambah dua kolom baru; panggil `private function isiDataLama(): void` yang memakai `DB::table` (bukan model):
- `mata_uang = 'USD'` untuk PO dengan `kurs_valas > 0`.
- `harga_total_valas = round(qtyBeli * harga_satuan_valas, 2)` untuk item yang harga satuannya terisi, `qtyBeli = qty_satuan_beli ?: qty`.

`down()`: hapus dua kolom baru, rename balik.

Tambahkan `mata_uang` ke `$fillable` `PurchaseOrder`; `harga_total_valas` ke `$fillable` dan `$casts` (`decimal:2`) `PurchaseOrderItem`.

- [ ] **Step 6: Jalankan seluruh test**

Run: `composer test`
Expected: semua PASS, jumlah sama dengan Step 2.

- [ ] **Step 7: Coba migrasi di PostgreSQL**

Cadangkan database dev `sc_online` dulu, lalu run: `php artisan migrate && php artisan migrate:rollback --step=1 && php artisan migrate`
Expected: ketiganya selesai tanpa error.

- [ ] **Step 8: Commit**

```bash
git add -A app resources/views tests database
git commit -m "refactor(purchasing): ganti kolom usd menjadi valas dan tambah mata_uang"
```

---

### Task 2: Pilih dan simpan mata uang

**Files:**
- Create: `app/Support/MataUang.php`, `tests/Feature/PurchasingMataUangTest.php`
- Modify: `PurchasingImporService.php`, `PurchaseOrder.php`, `PurchasingController.php` (store, update), `AnalisaController.php` (create-po store), `tests/Feature/Concerns/BuatPoImpor.php`, partial `impor-header`, `impor-js`, `impor-biaya`, `impor-row`, serta `create.blade.php`, `edit.blade.php`, `analisa/create-po.blade.php`

**Interfaces:**
- Consumes: nama `*_valas` dari Task 1.
- Produces:
  - `enum App\Support\MataUang: string { case USD; case EUR; public function simbol(): string; public function format(float $nilai): string; public static function peta(): array /* ['USD' => '$', 'EUR' => '€'] */ }`
  - `PurchaseOrder::mataUang(): MataUang` (null dianggap USD); cast `mata_uang => MataUang::class`
  - `PurchasingImporService::RULES['mata_uang'] = ['nullable', 'string', 'in:USD,EUR']`
  - Alpine: `mataUang`, `simbol()`, `gantiMataUang()`

- [ ] **Step 1: Tulis test yang gagal**

Tambah `'mata_uang' => 'USD'` ke default `payload()`. Di `PurchasingMataUangTest` (pakai `BuatPoImpor`, `RefreshDatabase`):

```php
public function test_mata_uang_disimpan_dari_buat_edit_dan_analisa(): void
// store EUR -> $po->mata_uang === MataUang::EUR; PUT update 'USD' -> USD;
// POST analisa.create-po.store 'EUR' -> PO dari_analisa EUR

public function test_mata_uang_wajib_dan_hanya_usd_eur_untuk_impor(): void
// 'mata_uang' => null dan 'GBP' -> assertSessionHasErrors('mata_uang')

public function test_draft_eur_yang_pindah_ke_supplier_lokal_dibersihkan(): void
// store EUR, lalu update dengan payload supplier lokal (harga_total 100000):
// mata_uang, kurs_valas, grand_total_valas, items.harga_satuan_valas, items.harga_total_valas semuanya null

public function test_po_berkurs_tanpa_mata_uang_dianggap_usd(): void
// DB::table(...)->update(['mata_uang' => null]); $po->fresh()->totalLabel() === '$3,605.00'

public function test_form_punya_dropdown_mata_uang(): void
// create, analisa.create-po, edit: assertSee('name="mata_uang"', false) dan assertSee('€')
```

Run: `php artisan test --filter=PurchasingMataUangTest`
Expected: FAIL.

- [ ] **Step 2: Implementasi server**

Di `terapkanKurs`: supplier impor tanpa `mata_uang` melempar `ValidationException` kunci `mata_uang`, pesan "Mata uang wajib dipilih untuk PO impor."; supplier lokal diset null. Simpan `mata_uang` di tiga tempat `PurchaseOrder::create/update`.

- [ ] **Step 3: Implementasi form**

- `impor-header`: `<select name="mata_uang" x-model="mataUang" @change="gantiMataUang()">`, mati bila bukan impor. Label kurs reaktif: "Kurs EUR (Rp per 1 EUR)" (label `x-form-field` menerima HTML).
- `gantiMataUang()` mengosongkan `kursValas`. Jangan pakai `$watch`, supaya pemulihan draf tidak menghapus kurs.
- State awal `mataUang`: create `old('mata_uang', 'USD')` + simpan/pulihkan di draf `localStorage`; edit `old('mata_uang', $purchaseOrder->mata_uang?->value ?? 'USD')`; analisa `old('mata_uang', 'USD')`.
- Ganti semua `$` dan "USD" di partial impor, `uangTermin()`, header kolom termin, dan pesan JS dengan `simbol()` atau `mataUang`. Simbol berasal dari `@js(\App\Support\MataUang::peta())`.

- [ ] **Step 4: Jalankan test**

Run: `composer test`
Expected: PASS.

- [ ] **Step 5: Periksa manual**

Run: `composer dev`, login `purchasing@heavenscent.id`, buka Buat PO, pilih supplier impor. Isi kurs, ganti mata uang ke EUR.
Expected: kurs kosong, semua simbol menjadi `€`. Muat ulang halaman: draf tetap EUR.

- [ ] **Step 6: Commit** — `feat(purchasing): pilih mata uang USD atau EUR pada PO impor`

---

### Task 3: Semua keluaran mengikuti mata uang PO

**Files:**
- Modify: `PurchaseOrder.php` (label, `uang()`, pesan cetak), `PurchasingImporService.php` (pesan termin), `PurchasingPaymentService.php` (pesan), `PurchasingController.php` (judul audit bayar), `PurchasingHppImporService.php` (judul audit), `show.blade.php`, `partials/kurs-bayar.blade.php`, `pdf/po-impor.blade.php`
- Test: `tests/Feature/PurchasingMataUangTest.php`

**Interfaces:**
- Consumes: `PurchaseOrder::mataUang()`, `MataUang::format()/simbol()/value`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_po_eur_tampil_euro_di_semua_keluaran_tanpa_dolar(): void
{
    $po = $this->approve($this->storePo($this->payload(['mata_uang' => 'EUR', 'skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-31'] + $this->biayaValas())));
    $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 1000, 'kurs_valas' => 16000])->assertSessionHasNoErrors();
    $teks = fn (string $html) => html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)));

    $detail = $teks($this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()->getContent());
    foreach (['€3,710.50', '€3,605.00', '-€5.00', '+€10.00', '€1,000.00', '€2,710.50'] as $nilai) {
        $this->assertStringContainsString($nilai, $detail);
    }

    $pdf = $teks(view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render());
    foreach (['Unit Price (EUR)', 'TOTAL AMOUNT (EUR)', '€5.15', '€3,710.50'] as $nilai) {
        $this->assertStringContainsString($nilai, $pdf);
    }

    foreach ([$detail, $pdf] as $halaman) {
        $this->assertDoesNotMatchRegularExpression('/\$\s?\d/', $halaman);
        $this->assertStringNotContainsString('USD', $halaman);
    }

    foreach (['purchasing.data', 'purchasing.data-ap'] as $route) {
        $baris = collect($this->actingAs($this->manager)->getJson(route($route).'?draw=1&start=0&length=50')->json('data'))->firstWhere('no_po', $po->no_po);
        $this->assertSame('€3,710.50', $baris['total_label']);
    }

    $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 2710.51, 'kurs_valas' => 16000])
        ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran (€2,710.51) melebihi sisa tagihan PO (€2,710.50). Kelebihan bayar tidak diperbolehkan.']);

    $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 2710.50, 'kurs_valas' => 17000])->assertSessionHasNoErrors();
    $this->assertSame('lunas', $po->fresh()->status_pembayaran);
}

public function test_sisa_di_form_bayar_dihitung_dari_valas_bukan_rupiah(): void
{
    $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-31'])));
    $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 1000, 'kurs_valas' => 18000])->assertSessionHasNoErrors();

    $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()
        ->assertSee('Pelunasan Penuh ($2,605.00)', false)
        ->assertDontSee('$2,480.00');
}
```

Run: `php artisan test --filter=PurchasingMataUangTest`
Expected: FAIL pada dua test baru ini.

- [ ] **Step 2: Implementasi**

Cari sisanya dengan `grep -rnE "USD|'\\\$'|>\\\$<|\\\$\{\{|\\\$\\\$" app resources/views/purchasing resources/views/pdf`. Di `show.blade.php`, titik yang harus berubah: ringkasan nilai pesanan dan "Dibayar", kolom Total Kotor dan Net Total, rincian biaya (`$mt`), "Kurs PO (estimasi) Rp … / USD", form bayar (`$simbolUang`), riwayat bayar, dan modal Invoice & ETA. Pastikan query daftar yang membatasi kolom ikut mengambil `mata_uang`.

Bug lama yang ikut diperbaiki: opsi "Pelunasan Penuh", tombol bayar tunai, dan sisa per termin di form bayar memakai `$po->uang($po->sisaTagihan())` atau `sisaNominal()`, yaitu Rupiah dibagi kurs PO. Untuk PO dengan `hitungDalamValas()`, pakai `$po->sisaLabel()` dan `PurchaseOrderTermin::sisaValas()`.

- [ ] **Step 3: Jalankan test**

Run: `composer test`
Expected: PASS, termasuk test USD yang sudah ada tanpa diubah.

- [ ] **Step 4: Commit** — `feat(purchasing): detail, daftar, AP, dan PDF PO impor mengikuti mata uang PO`

---

### Task 4: Input total harga, hapus harga satuan

**Files:**
- Modify: `PurchasingImporService.php`, `PurchasingCostCalculator.php` (teruskan `harga_total_valas`), `PurchaseOrderItem.php` (`totalValas()`), `PurchaseOrder.php` (syarat cetak), partial `impor-row`, `impor-js`, `create.blade.php`, `edit.blade.php`, `analisa/create-po.blade.php`
- Test: `tests/Feature/Concerns/BuatPoImpor.php`, `PurchasingCetakPoImporTest.php`, `PurchasingImporKursBayarTest.php`, `PurchasingMataUangTest.php`, `AnalisaImporEngineTest.php`

**Interfaces:**
- Produces: request `items.*.harga_total_valas` (`['nullable', 'numeric', 'min:0']`, wajib untuk impor). `items.*.harga_satuan_valas` tidak lagi diterima dari request. `totalValas()` mengembalikan `(float) harga_total_valas`. `row.valas` berarti total baris.

- [ ] **Step 1: Ubah helper dan test lama ke total**

Di `payload()`: `'harga_satuan_valas' => 5.15` menjadi `'harga_total_valas' => 3605`. Override lain menjadi total = qty × satuan lama (5.1537 → `3607.59`; 0.45 × 1000 → `450`; `AnalisaImporEngineTest` 0.2 × 500 → `100`). Override null, `update([... => null])`, kunci error `items.0.harga_satuan_valas`, dan `assertSee('harga_satuan_valas')` pada test form ikut menjadi `harga_total_valas`. Assert nilai `harga_satuan_valas` tersimpan (5.15) dan `$5.15` di PDF tetap.

- [ ] **Step 2: Tulis test baru yang gagal**

```php
public function test_total_yang_tidak_habis_dibagi_tersimpan_utuh(): void
{
    $po = $this->storePo($this->payload(item: ['qty' => 30000, 'qty_satuan_beli' => 30000, 'harga_total_valas' => 1000]));
    $item = $po->items()->firstOrFail();

    $this->assertSame([1000.0, 0.0333], [(float) $item->harga_total_valas, (float) $item->harga_satuan_valas]);
    $this->assertSame(1000.0, (float) $po->grand_total_valas);
    $this->assertSame(16000000.0, (float) $po->grand_total);
}

public function test_total_kosong_atau_berkoma_ditolak(): void
// harga_total_valas null dan '250,50' -> assertSessionHasErrors('items.0.harga_total_valas')

public function test_item_gratis_bertotal_nol_diterima(): void
// harga_total_valas 0 -> tersimpan, grand_total 0.0
```

Run: `composer test`
Expected: FAIL pada test impor.

- [ ] **Step 3: Implementasi server**

`terapkanKurs`: `total = round(harga_total_valas, 2)`, `harga_total = keRupiah(total, kurs)`, `harga_satuan_valas = qtyBeli > 0 ? round(total / qtyBeli, 4) : null`, jumlahkan `total` ke `grand_total_valas`. Supplier lokal: kedua kolom valas null. Syarat cetak PO impor memeriksa `harga_total_valas`.

- [ ] **Step 4: Implementasi form (create, edit, analisa)**

- Kolom "Total Harga": input Rupiah lama `x-show="!isImpor()"` dengan `:required="!isImpor()"` (tanpa `:readonly`); `impor-row` berisi input angka `items[i][harga_total_valas]` berawalan `simbol()`, `step="0.01"`, `min="0"`, mati bila bukan impor, dengan "= Rp …" di bawahnya. Header kolom menjadi "Total Harga (EUR)" untuk impor. Hidden `items[i][harga_total]` tetap.
- Hapus input harga satuan dan baris "Total: $".
- `impor-js`: `totalValas(row)` = nilai `row.valas` dibulatkan 2 desimal; `terapkanValas(row)` = `keRupiah(totalValas(row))`. Qty tidak lagi mengalikan harga.
- Edit: `row.valas` dari `$item->harga_total_valas`; `old()` memakai `harga_total_valas`.

- [ ] **Step 5: Jalankan test**

Run: `composer test`
Expected: PASS.

- [ ] **Step 6: Commit** — `feat(purchasing): input total harga valas per baris PO impor`

---

### Task 5: Pratinjau HPP, ringkasan form, dokumentasi

**Files:**
- Modify: `PurchaseOrder.php`, `show.blade.php`, `create.blade.php`, `edit.blade.php`, `analisa/create-po.blade.php`, `partials/impor-js.blade.php`, `DOKUMENTASI_FLOW_BISNIS.md` (bagian 5.5), `CLAUDE.md` (paragraf Purchasing)
- Test: `tests/Feature/PurchasingMataUangTest.php`

**Interfaces:**
- Produces: `PurchaseOrder::pratinjauHpp(float $hppRupiah): ?string` — null bila tidak `pakaiValas()`; kurs = `kurs_hpp ?: kurs_valas`; simbol PO, minimal 2 dan maksimal 4 desimal. JS: `pratinjauHppValas(row)` dengan aturan format yang sama.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_pratinjau_hpp_memakai_kurs_hpp_bila_sudah_terkunci(): void
{
    $po = new PurchaseOrder(['mata_uang' => 'USD', 'kurs_valas' => 16000]);
    $this->assertSame('$0.625', $po->pratinjauHpp(10000));
    $po->kurs_hpp = 20000;
    $this->assertSame('$0.50', $po->pratinjauHpp(10000));
    $this->assertNull((new PurchaseOrder())->pratinjauHpp(10000));
}

public function test_detail_menampilkan_hpp_rupiah_dan_pratinjau_valas(): void
// PO EUR, item ['qty' => 1000, 'qty_satuan_beli' => 1000, 'harga_total_valas' => 250], kurs_valas 17500
// teks detail memuat 'Rp 4.375' dan '≈ €0.25'
```

Run: `php artisan test --filter=PurchasingMataUangTest`
Expected: FAIL.

- [ ] **Step 2: Implementasi detail dan form**

- Detail: di bawah HPP per satuan tampilkan "≈ {pratinjauHpp}".
- Form: di bawah HPP Rupiah dan "Net" tampilkan "≈ …" bila impor dan kurs > 0.
- Kartu "Ringkasan Nilai Pengadaan" di tiga form: untuk impor, angka utama dalam mata uang PO (`subtotalValas()`, `diskonValas`, `ppnValas`, `ongkirValas`, `adjValas`, `grandTotalValas()`), Rupiah sebagai keterangan kecil. PO lokal tidak berubah.

- [ ] **Step 3: Jalankan test dan style**

Run: `composer test && vendor/bin/pint --dirty`
Expected: PASS.

- [ ] **Step 4: Periksa manual dan screenshot**

Run: `composer dev`. Di Buat PO, supplier impor, EUR, kurs 17500, 1.000 pcs, total 250.
Expected: "= Rp 4.375.000", HPP "Rp 4.375", "≈ €0.25", grand total "€250.00". Periksa juga Edit PO, draft dari Analisa, detail PO, dan lebar layar ponsel. Unduh PDF dan pastikan `€` tercetak.

- [ ] **Step 5: Perbarui dokumentasi dan graph**

Bagian 5.5 dan paragraf Purchasing: mata uang USD/EUR, input total, nama kolom `*_valas`. Run: `graphify update .`

- [ ] **Step 6: Commit** — `feat(purchasing): pratinjau HPP dan ringkasan PO impor dalam mata uang PO`

---

## Deploy

Cadangkan database PostgreSQL sebelum deploy: migrasi mengganti nama kolom. Rollback setelah ada PO EUR menghilangkan informasi mata uangnya.
