# Request Bahan Tambahan Manual Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Simpan Rekonsiliasi tidak lagi membuat Request Bahan; pengguna membuatnya sendiri lewat Penyesuaian Bahan, dan batch tetap terkunci sampai bahan diterima.

**Architecture:** Blok pembuatan Request di `BatchController::opname()` dihapus; kuncian penyelesaian sudah ada di `BahanTambahanService::belumTerpenuhi()` dan tidak diubah. Form Penyesuaian Bahan mengambil barisnya dari `RekonsiliasiBahanService::baris()` agar bahan di luar resep ikut bisa diminta.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js, SQLite in-memory (test).

**Spec:** [docs/superpowers/specs/2026-12-07-request-manual-rekonsiliasi-design.md](../specs/2026-12-07-request-manual-rekonsiliasi-design.md)

## Global Constraints

- Selesaikan Batch tetap terkunci selama ada bahan "belum diminta" atau "menunggu pemenuhan request".
- Alasan dan keterangan rekonsiliasi tetap wajib bila Loss > 0 atau Terpakai + Loss melebihi Total.
- Qty di form Penyesuaian Bahan tidak diisikan otomatis (hanya dari `old()`).
- Tidak mengubah: tombol Request batch Rencana, Barang Rusak, HPP, pergerakan stok, permission.
- `preventLazyLoading` aktif di test. Teks UI Bahasa Indonesia.
- Commit **tanpa** trailer `Co-Authored-By` atau atribusi Claude. Branch: `feat/request-manual-rekonsiliasi`.
- Seluruh test: `php -d memory_limit=1G vendor/bin/phpunit`. Terakhir 967/970; 3 sudah gagal sebelumnya (`DesignSystemComponentsTest::test_core_primitives_match_blueprint_markup_and_dark_mode_parity`, `RequestAndTransferHttpTest::test_transfer_lifecycle_and_strict_anti_fraud_receiving_http`, `TransferMonthlyWarehouseDefectDashboardTest::test_tc42_monthly_warehouse_defect_analytics_calculation`). Jangan diperbaiki di sini.
- `vendor/bin/pint` jangan dijalankan pada `BatchController` (sudah tidak bersih sebelum perubahan).

## Review Focus

1. Request yang berjalan baru menutup sebagian kekurangan: form hanya menyebut sisanya (Task 2).
2. Request ditolak: kekurangan muncul lagi dan batch tetap terkunci (Task 2).
3. Pengguna meminta lebih dari kekurangan: setelah diterima, kelebihannya harus masuk Kembali sebelum batch bisa selesai (Task 1).
4. Pengguna tanpa `request.bahan.create` menyimpan kekurangan: tersimpan, dan halaman menyuruh minta rekan (Task 1 dan 2).
5. Bahan yang bukan resep dan bukan tambahan diterima dikirim ke Penyesuaian Bahan: tetap ditolak (Task 1).

---

### Task 1: Simpan tanpa Request, Penyesuaian Bahan menerima semua bahan batch

**Files:**
- Modify: `app/Http/Controllers/BatchController.php` (`opname()` ±L672-820, `adjustBahan()` ±L825-870, `buatRequestTambahan()` ±L945, `use Illuminate\Support\Str` L29)
- Modify: `database/seeders/UjiOpnameBatchSeeder.php:21`
- Test: `tests/Feature/BatchBahanTambahanTest.php`, `BarangRusakBahanLossTest.php`, `RekonsiliasiBahanTest.php`, `UjiOpnameBatchSeederTest.php`

**Interfaces:**
- Consumes: `BahanTambahanService::perluDiminta(BatchProduksi): array<int,float>`; `RekonsiliasiBahanService::baris(BatchProduksi): Collection` (keyed by bahan_id).
- Produces: `opname(Request $request, BatchProduksi $batch)` (parameter `RequestService` dan `InventoryTransferAuthorizationService` dihapus). Helper test `minta()` di `BatchBahanTambahanTest`, dipakai Task 2.

- [ ] **Step 1: Tulis test yang gagal di `BatchBahanTambahanTest`**

Tambah helper:

```php
private function minta(int $bahanId, string $qty)
{
    return $this->sebagai('operasional')->post(route('batches.adjust-bahan', $this->batch), [
        'alasan' => 'penguapan',
        'catatan' => 'Suhu ruang tinggi',
        'items' => [['bahan_id' => $bahanId, 'qty' => $qty]],
    ]);
}
```

Ganti `test_pemakaian_lebih_membuat_request_dengan_audit_alasan_lengkap` dan `test_simpan_ulang_opname_tidak_menggandakan_request` dengan:

```php
public function test_simpan_pemakaian_lebih_tidak_membuat_request_tetapi_mengunci(): void
{
    $this->release();
    $this->opname('410')->assertSessionHas('success');
    $this->assertStringContainsString('Penyesuaian Bahan', session('success'));
    $this->opname('415');
    $this->assertSame(0, StockRequest::count());

    $this->selesaikan()->assertSessionHas('error');
    $this->assertStringContainsString('Alkohol 96%: 15 ml belum diminta', session('error'));

    $audit = $this->batch->operationalAudits()->where('event', 'opname')->get()
        ->first(fn ($a) => ($a->new_values['Pemakaian Aktual Alkohol 96% (RAW-ALK)'] ?? null) === '410 ml (Suhu ruang tinggi)');
    $this->assertSame('penguapan', $audit->metadata['alasan']);
}

public function test_request_lewat_penyesuaian_diajukan_dan_diaudit(): void
{
    $this->release();
    $this->opname('410');
    $this->minta($this->alkohol->id, '10')->assertSessionHasNoErrors();

    $request = StockRequest::with('items')->firstOrFail();
    $this->assertSame('diajukan', $request->status);
    $this->assertTrue((bool) $request->is_bahan_tambahan);
    $this->assertEqualsWithDelta(10, (float) $request->items->first()->qty_diminta, 0.0001);

    $audit = $this->batch->operationalAudits()->where('event', 'adjust_bahan')->firstOrFail();
    $this->assertSame('10 ml', $audit->new_values['Tambahan Alkohol 96% (RAW-ALK)']);
    $this->assertSame('Penyesuaian bahan', $audit->metadata['sumber']);

    $this->selesaikan()->assertSessionHas('error');
    $this->assertStringContainsString('10 ml menunggu pemenuhan request', session('error'));
}

public function test_user_tanpa_izin_request_tetap_bisa_menyimpan_kekurangan(): void
{
    $this->release();
    $staf = User::factory()->create();
    $staf->givePermissionTo(['batch.view', 'batch.opname']);

    $this->actingAs($staf)->post(route('batches.opname', $this->batch), ['items' => [
        ['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => '410', 'alasan' => 'penguapan', 'keterangan' => 'Panas'],
    ]])->assertSessionHas('success');
    $this->assertSame(1, $this->batch->opname()->count());
}

public function test_permintaan_berlebih_harus_dikembalikan_sebelum_selesai(): void
{
    $this->release();
    $this->opname('410');
    $this->minta($this->alkohol->id, '20');
    $this->penuhi(StockRequest::firstOrFail());
    $this->selesaikan()->assertSessionHas('error');

    $this->sebagai('operasional')->post(route('batches.opname', $this->batch), ['items' => [
        ['bahan_id' => $this->alkohol->id, 'pemakaian_aktual' => '410', 'qty_kembali' => '10'],
        ['bahan_id' => $this->oil->id, 'pemakaian_aktual' => '100'],
    ]]);
    $this->selesaikan()->assertSessionHas('success');
}

public function test_bahan_di_luar_resep_yang_sudah_diterima_bisa_diminta_lagi(): void
{
    $fiksatif = Produk::create(['sku' => 'RAW-FIX', 'nama' => 'Fiksatif', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
    app(StokService::class)->masuk($fiksatif->id, $this->gudangPusat->id, 50, 'mutasi_manual');
    $this->release();
    $this->minta($fiksatif->id, '5')->assertSessionHasErrors('items');

    $this->sebagai('operasional')->post(route('requests.store'), [
        'jenis' => 'request_bahan',
        'gudang_pemohon_id' => $this->gudangOp->id,
        'gudang_tujuan_id' => $this->gudangPusat->id,
        'batch_id' => $this->batch->id,
        'action' => 'submit',
        'items' => [['produk_id' => $fiksatif->id, 'qty_diminta' => 5]],
    ])->assertSessionHas('success');
    $this->penuhi(StockRequest::firstOrFail());

    $this->minta($fiksatif->id, '3')->assertSessionHasNoErrors();
    $this->assertSame(2, StockRequest::count());
}
```

Pada test lama yang mengandalkan Request otomatis, sisipkan `$this->minta($this->alkohol->id, '10');` tepat setelah `$this->opname('410')`: `test_batch_terkunci_...`, `test_stok_tambahan_...`, `test_tabel_alokasi_...`, `test_progres_pemenuhan_...`, `test_form_request_batch_release_...`, `test_request_dari_form_...`.

- [ ] **Step 2: Sesuaikan test lain**

`BarangRusakBahanLossTest`:
- Ganti nama `..._masuk_lewat_request_otomatis_tanpa_dobel` menjadi `test_opname_release_beralasan_penguapan_masuk_tanpa_membuat_request`; `assertSame(0, StockRequest::count())`.
- `test_request_opname_yang_ditolak_tetap_tercatat_sebagai_selisih_opname`: setelah `opname(...)`, panggil `$this->sesuaikan('penguapan', 20, 'Tambah bahan');` sebelum status diubah menjadi `ditolak`.

`RekonsiliasiBahanTest::test_form_menjelaskan_akibat_selisih_dan_request`: bagian akhir menjadi

```php
$this->simpan(['pemakaian_aktual' => 1010, 'alasan' => 'lainnya', 'keterangan' => 'Kurang takar']);
$halaman()->assertSee('data-info="request">', false)->assertDontSee('data-info="menunggu">', false);

$this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $this->batch), [
    'alasan' => 'lainnya', 'catatan' => 'Kurang takar', 'items' => [['bahan_id' => $this->alkohol->id, 'qty' => 10]],
])->assertSessionHasNoErrors();
$halaman()->assertSee('data-info="menunggu">', false)->assertDontSee('data-info="request">', false);
```

lalu baris reject dan asersi sesudahnya tetap.

`UjiOpnameBatchSeederTest::test_alur_manual_...`: setelah opname, sebelum mengambil `$request`:

```php
$this->assertSame(0, StockRequest::where('referensi_batch_id', $batch->id)->count());
$this->sebagai('operasional')->post(route('batches.adjust-bahan', $batch), [
    'alasan' => 'penguapan', 'catatan' => '10 ml menguap', 'items' => [['bahan_id' => $alkohol->id, 'qty' => 10]],
])->assertSessionHasNoErrors();
```

- [ ] **Step 3: Jalankan, pastikan gagal**

Run: `php artisan test --filter='BatchBahanTambahanTest|BarangRusakBahanLossTest|RekonsiliasiBahanTest|UjiOpnameBatchSeederTest'`
Expected: FAIL, antara lain "Failed asserting that 1 is identical to 0" (Request masih dibuat otomatis).

- [ ] **Step 4: Ubah `BatchController`**

- `opname()`: hapus semua mulai `$perlu = ...` sampai `buatRequestTambahan(...)`; transaksi tidak mengembalikan nilai. Flash `success`: bila `perluDiminta($batch) !== []` pakai `'Rekonsiliasi bahan dicatat. Masih ada bahan kurang: buat Request lewat Penyesuaian Bahan. Batch terkunci sampai bahan diterima.'`, selain itu `'Rekonsiliasi bahan batch dicatat.'`.
- Perbarui docblock `opname()` (kalimat "otomatis dibuatkan Request Bahan").
- `adjustBahan()`: `$allowedBahanIds = $this->rekonsiliasi->baris($batch)->keys()->all();`; pesan tolak `'Bahan yang dipilih bukan bagian dari batch ini.'`.
- `buatRequestTambahan()`: hapus `$catatanPerBahan` (tidak ada lagi pemanggil yang mengirim `keterangan`). `use Illuminate\Support\Str` dihapus bila tidak dipakai lagi.
- Komentar skenario A di seeder: `Simpan, lalu buat Request 10 ml lewat Penyesuaian Bahan; batch terkunci sampai bahan diterima.`

- [ ] **Step 5: Jalankan, pastikan lulus**

Run: perintah Step 3.
Expected: PASS semua.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/BatchController.php database/seeders/UjiOpnameBatchSeeder.php tests/Feature
git commit -m "feat(produksi): request bahan tambahan dibuat manual lewat penyesuaian bahan"
```

---

### Task 2: Halaman batch mengarahkan ke Penyesuaian Bahan

**Files:**
- Modify: `app/Http/Controllers/BatchController.php` (`show()` ±L337-400)
- Modify: `resources/views/batches/show.blade.php` (legenda ±L598, pesan baris ±L703-713, banner kunci ±L746, tombol kuning ±L1086-1103, form Penyesuaian ±L1105-1195)
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` ±L351-353
- Test: `tests/Feature/BatchBahanTambahanTest.php`, `tests/Feature/RekonsiliasiBahanTest.php`

**Interfaces:**
- Consumes: helper `minta()` dan `$barisRekonsiliasi` (sudah dikirim ke view).
- Produces: variabel view `$perluDiminta` (`array<int,float>`, `[]` bila bukan Release).

- [ ] **Step 1: Tulis test yang gagal**

`BatchBahanTambahanTest`:

```php
public function test_form_penyesuaian_menunjukkan_sisa_kekurangan(): void
{
    $this->release();
    $this->opname('410');
    $this->halamanBatch()
        ->assertSee('data-kurang="'.$this->alkohol->id.'"', false)
        ->assertDontSee('data-kurang="'.$this->oil->id.'"', false)
        ->assertSee('Kurang 10 ml')
        ->assertSee('Buat Request Bahan lewat tombol Penyesuaian Bahan.')
        ->assertDontSee('Buat Request Bahan (Kekurangan Stok)');

    $this->minta($this->alkohol->id, '4');
    $this->halamanBatch()->assertSee('Kurang 6 ml');

    $this->minta($this->alkohol->id, '6');
    $this->halamanBatch()
        ->assertDontSee('data-kurang="', false)
        ->assertDontSee('Buat Request Bahan lewat tombol Penyesuaian Bahan.');

    $this->sebagai('manager')->post(route('requests.reject', StockRequest::latest('no_request')->firstOrFail()), ['alasan' => 'Cek']);
    $this->halamanBatch()->assertSee('Kurang 6 ml');
}
```

Tambahan pada test yang sudah ada:
- `test_user_tanpa_izin_request_...`: `$this->actingAs($staf)->get(route('batches.show', $this->batch))->assertOk()->assertSee('minta rekan yang berizin')->assertDontSee('batch-adjust-form', false);`
- `test_bahan_di_luar_resep_...`: sebelum `minta($fiksatif->id, '3')`, panggil `$this->halamanBatch()->assertSee('aria-label="Tambahan Fiksatif"', false);`
- `test_form_request_batch_release_...`: asersi terakhir menjadi `assertDontSee('Buat Request Bahan (Kekurangan Stok)')`.

`RekonsiliasiBahanTest::test_form_menjelaskan_...`: ganti `assertSee('Request Bahan otomatis dibuat')` dengan `assertSee('terkunci sampai Anda membuat Request Bahan')->assertDontSee('dibuat otomatis')`.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter='BatchBahanTambahanTest|RekonsiliasiBahanTest'`
Expected: FAIL pada `data-kurang`.

- [ ] **Step 3: Ubah `show()` dan view**

`show()`: `$perluDiminta = $batch->status === 'release' ? $this->bahanTambahan->perluDiminta($batch) : [];`, masukkan ke `compact`.

Teks (persis):

| Tempat | Teks |
|---|---|
| Legenda "Terpakai + Loss melebihi Total" | `boleh disimpan, tetapi batch terkunci sampai Anda membuat Request Bahan lewat Penyesuaian Bahan dan bahannya diterima.` |
| `data-info="request"`, berizin | `Kurang {qty} {satuan}. Simpan dulu, lalu buat Request Bahan lewat tombol Penyesuaian Bahan. Isi alasan dan keterangan.` |
| `data-info="request"`, tanpa izin | `Kurang {qty} {satuan}. Simpan dulu, lalu minta rekan yang berizin membuat Request lewat Penyesuaian Bahan.` |
| `data-info="menunggu"` | `Kekurangan sudah diminta ({qty} {satuan} menunggu diterima). Batch terkunci sampai bahan diterima.` |
| Banner "bahan tambahan belum dipenuhi", hanya bila `$perluDiminta` | `Buat Request Bahan lewat tombol Penyesuaian Bahan.` |
| Keterangan di bawah tombol Penyesuaian Bahan | `Bahan kurang atau terpakai lebih? Simpan rekonsiliasi dulu, lalu buat Request Bahan di sini.` |

`{qty}` tetap `<span x-text=...>` seperti sekarang.

Tombol kuning: hapus seluruh blok `$hasKekuranganRelease`.

Form Penyesuaian:
- Baris dan inisialisasi Alpine `qty` memakai `$barisRekonsiliasi->values()` (`$r->bahan_id`, `$r->bahan?->nama|sku|satuan`), bukan `$batch->alokasi`.
- Kolom "Di-Issue" menjadi "Total Bahan" berisi `$r->total`.
- Di bawah input, bila `isset($perluDiminta[$r->bahan_id])`: `<p data-kurang="{{ $r->bahan_id }}" ...>Kurang {{ \App\Helpers\NumberHelper::formatQty($perluDiminta[$r->bahan_id]) }} {{ $r->bahan?->satuan }}</p>` dalam satu baris, warna amber.

`DOKUMENTASI_FLOW_BISNIS.md`: butir "Bahan tambahan setelah Release" menyatakan Request dibuat pengguna lewat **Penyesuaian Bahan** (satu-satunya tombol pada batch Release), simpan rekonsiliasi tidak membuat Request, dan batch terkunci sampai diterima.

- [ ] **Step 4: Jalankan test, build, dan seluruh suite**

Run: `php artisan test --filter='BatchBahanTambahanTest|RekonsiliasiBahanTest'` lalu `npm run build` lalu `php -d memory_limit=1G vendor/bin/phpunit`
Expected: dua filter PASS; build sukses; hanya 3 kegagalan lama.

- [ ] **Step 5: Perbarui graph dan commit**

```bash
graphify update .
git add app/Http/Controllers/BatchController.php resources/views/batches/show.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature
git status --short   # DOKUMENTASI_DATABASE.md tidak boleh ikut
git commit -m "feat(produksi): arahkan kekurangan bahan ke penyesuaian bahan di halaman batch"
```

Bila `graphify-out/` terlacak git dan berubah, ikutkan dalam commit ini.
