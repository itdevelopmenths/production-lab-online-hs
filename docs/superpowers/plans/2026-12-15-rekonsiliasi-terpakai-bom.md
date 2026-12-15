# Rekonsiliasi Terpakai Mengikuti BOM Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Terpakai dihitung dari BOM; user hanya mengisi Koreksi dan Loss; Loss dipotong dari stok Gudang Operasional.

**Architecture:** Kolom DB lama tetap dipakai: `pemakaian_aktual` = Resep − Koreksi, `qty_loss` = Loss, `qty_kembali` = Koreksi (masuk lagi ke stok). Penanda `ikut_bom` memisahkan baris aturan baru dari baris lama. Terpakai dan Kembali yang tampil di layar dihitung, tidak disimpan.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine.js, PHPUnit (SQLite in-memory; produksi PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-15-rekonsiliasi-terpakai-bom-design.md`

## Global Constraints

- `Terpakai = Resep − Koreksi + Loss`
- `Kembali = maks(0, maks(0, Diterima − Resep) + Koreksi − Loss)`
- Diterima = qty baik semua transfer selesai untuk batch itu, termasuk transfer bahan tambahan.
- Koreksi: bilangan bulat, 0 sampai Resep, keterangan wajib bila > 0. Loss: bilangan bulat ≥ 0, alasan dan keterangan wajib bila > 0.
- HPP = (Resep − Koreksi) × harga saat Release. Loss dan bahan tambahan tidak masuk HPP.
- Baris `ikut_bom = false` menampilkan `pemakaian_aktual`, `qty_loss`, `qty_kembali` apa adanya; tidak dihitung ulang.
- Semua mutasi stok lewat `StokService`. Eager-load semua relasi (`preventLazyLoading` aktif).
- Kerja di branch/worktree `feat/rekonsiliasi-ikut-bom`. Working tree `main` berisi perubahan PO impor yang belum di-commit: `git add` hanya path eksplisit, dan `vendor/bin/pint` hanya pada file yang Anda ubah.

## Review Focus

1. Koreksi menutup sebagian Loss (stok 0, Koreksi 4, Loss 10): kurang 6, bukan 10. Dites di Task 2.
2. Stok turun antara Simpan dan Selesaikan: ditolak, batch tetap Release, tidak ada mutasi. Task 2.
3. Dua bahan, satu kurang: tidak ada mutasi untuk bahan mana pun. Task 2.
4. Koreksi = Resep (Terpakai 0): batch tetap bisa selesai, stok kembali penuh. Task 2.
5. Batch Release dengan rekonsiliasi format 7 Desember: terkunci sampai disimpan ulang, Loss terisi, Koreksi 0. Task 2.

---

### Task 1: Penanda `ikut_bom`, rumus, dan pembaca baris baru

**Files:**
- Create: `database/migrations/2026_12_15_000002_add_ikut_bom_to_stock_opname_table.php`
- Modify: `app/Models/StockOpname.php`, `app/Services/RekonsiliasiBahanService.php`, `app/Services/TransferService.php` (`barangRusakRekonsiliasiRows`), `resources/views/reports/low-stock.blade.php`
- Test: `tests/Feature/RekonsiliasiBahanTest.php`

**Interfaces (Produces):**
- Kolom `stock_opname.ikut_bom` boolean default `false` (fillable, cast boolean).
- `StockOpname::ikutBom(): bool`
- `StockOpname::terpakai(): float` = `pemakaian_aktual + qty_loss` bila ikut BOM, selain itu `pemakaian_aktual`.
- `RekonsiliasiBahanService::sisa(float $resep, float $diterima, float $koreksi, float $loss): float`

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_sisa_mengikuti_rumus(): void
{
    $this->assertSame(10.0, $this->rek()->sisa(60, 80, 0, 10));
    $this->assertSame(12.0, $this->rek()->sisa(60, 80, 2, 10));
    $this->assertSame(1.0, $this->rek()->sisa(60, 0, 2, 1));
    $this->assertSame(0.0, $this->rek()->sisa(60, 50, 0, 10));
}

public function test_baris_ikut_bom_terpakai_termasuk_loss_dan_pembagi_loss_rate_resep_plus_loss(): void
{
    $this->terimaTambahan($this->alkohol, 50);
    $this->catat(['pemakaian_aktual' => 970, 'qty_loss' => 20, 'qty_kembali' => 30, 'ikut_bom' => true, 'alasan' => 'tumpah', 'ditemukan_pada' => now()]);

    $this->assertSame(990.0, $this->batch->opname()->firstOrFail()->terpakai());
    $this->assertEqualsWithDelta(1020, $this->barisRusak()->total_dikirim, 0.001);

    $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
    $this->actingAs($manager)->get(route('reports.low-stock'))->assertOk()
        ->assertSeeTextInOrder(['Loss', 'Kembali ke Stok', 'Alkohol Rek', '990', '20', '30']);
}
```

- [ ] **Step 2: Pastikan gagal.** Run: `php artisan test --filter=RekonsiliasiBahanTest` — Expected: FAIL (`sisa`/`terpakai` belum ada).
- [ ] **Step 3: Implementasi.** Migrasi dengan `down()` yang menghapus kolom. Di Barang Rusak, pembagi = `pemakaian_teoritis + qty_loss` untuk baris ikut BOM; baris lama tetap teoritis + diterima tambahan. Laporan memakai `terpakai()` dan header `Kembali ke Stok`.
- [ ] **Step 4: Pastikan lulus.** Run: `php artisan test --filter="RekonsiliasiBahanTest|BarangRusakBahanLossTest"` — Expected: PASS.
- [ ] **Step 5: Commit** — `feat: add BOM-based reconciliation marker and formulas`

---

### Task 2: Pindah ke aturan baru (form, kunci, stok, HPP)

Satu task karena form, kunci penyelesaian, dan stok tidak bisa benar sendiri-sendiri.

**Files:**
- Modify: `app/Http/Controllers/BatchController.php` (`show`, `opname`, `complete`, `buildSelesaiAudits`, `potongBahanTambahan`)
- Modify: `app/Services/RekonsiliasiBahanService.php`, `app/Services/BahanTambahanService.php`, `app/Services/JejakBahanService.php`, `app/Services/Stok/BatchBiayaService.php`
- Modify: `app/Exceptions/RekonsiliasiBahanBelumSeimbangException.php`, `app/Exceptions/BahanTambahanBelumTerpenuhiException.php`
- Modify: `resources/views/batches/show.blade.php`, `resources/views/batches/_jejak-bahan.blade.php`
- Test: `tests/Support/MerekonsiliasiBatch.php`, `tests/Feature/{RekonsiliasiBahanTest,BatchBahanTambahanTest,JejakBahanBatchTest,UjiJejakTransferSeederTest,UjiOpnameBatchSeederTest,BarangRusakBahanLossTest,ProductionFlowTest}.php`, `tests/Feature/HppProdukJadi/BatchBiayaSnapshotTest.php`

**Interfaces:**
- Consumes: `ikutBom()`, `terpakai()`, `sisa()` dari Task 1.
- Produces:
  - `RekonsiliasiBahanService::baris()` → `{bahan_id, bahan, resep, opname}` (bahan resep ∪ tambahan diterima). `selisih()` dan `tidakTerpakai()` dihapus. `belumSeimbang()` = baris tanpa rekonsiliasi `ikutBom()`.
  - `BahanTambahanService::kurangStok(BatchProduksi $batch): array<int,float>` = `loss − koreksi − saldo GD-OPS` yang > 0 dari baris ikut BOM; kosong bila gudang `allow_negative_stock`. Menggantikan `kelebihanOpname()`.
  - `perluDiminta()` = `kurangStok − menunggu` (tambahan diterima tidak dikurangkan lagi, sudah ada di stok). `belumTerpenuhi()` hanya untuk bahan di `kurangStok`.
  - `JejakBahanService::perBahan()` → `diterima` mencakup transfer tambahan; properti `lebih` dihapus.
  - `BatchBiayaService::__construct(StokService, RekonsiliasiBahanService)`; `biayaBahanTambahan` selalu 0.
  - View data `saldoBahan`: `array<int,float>|null` (null bila gudang boleh stok minus).
  - Input form: `items[i][bahan_id|qty_koreksi|qty_loss|alasan|keterangan]`. `pemakaian_aktual` dihitung server.

- [ ] **Step 1: Ganti helper test**

`MerekonsiliasiBatch::rekonsiliasiPas()`: `pemakaian_aktual` = `resep`, `qty_loss` 0, `qty_kembali` 0, `ikut_bom` true.

Di `RekonsiliasiBahanTest`: `CONTOH = ['qty_koreksi' => 30, 'qty_loss' => 20, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh']` dan helper:

```php
private function loss(float $loss, float $koreksi = 0): array
{
    return ['qty_loss' => $loss, 'qty_koreksi' => $koreksi, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh'];
}

private function stok(float $qty): void
{
    app(StokService::class)->masuk($this->alkohol->id, $this->gudangOp->id, $qty, 'mutasi_manual');
}
```

- [ ] **Step 2: Tulis test aturan baru** (resep 1000, stok GD-OPS 0 setelah Release)

```php
public function test_simpan_menghitung_terpakai_dari_resep(): void
{
    $this->simpan(self::CONTOH)->assertSessionHas('success');
    $op = $this->batch->opname()->firstOrFail();
    $this->assertEquals([970, 20, 30], [(float) $op->pemakaian_aktual, (float) $op->qty_loss, (float) $op->qty_kembali]);
    $this->assertTrue($op->ikutBom());
    $this->assertSame(0, KartuStok::where('referensi_id', $this->batch->id)->count());
}

public function test_koreksi_di_atas_resep_dan_isian_tanpa_alasan_ditolak(): void
{
    $this->simpan($this->loss(0, 1001))->assertSessionHasErrors('items.0.qty_koreksi');
    $this->simpan(['qty_koreksi' => 2])->assertSessionHasErrors('items.0.keterangan');
    $this->simpan(['qty_loss' => 2])->assertSessionHasErrors(['items.0.alasan', 'items.0.keterangan']);
    $this->assertSame(0, $this->batch->opname()->count());
}

public function test_selesai_memasukkan_koreksi_lalu_memotong_loss(): void
{
    $this->simpan(self::CONTOH);
    $this->selesaikan()->assertSessionHas('success');

    $this->assertEqualsWithDelta(10, $this->saldo($this->alkohol), 0.001);
    $this->assertSame(1, KartuStok::where('catatan', 'Loss B-REK-0001')->where('tipe', 'out')->count());
    $this->assertEqualsWithDelta(9700, (float) $this->batch->fresh()->biaya_bahan_resep, 0.01);
    $this->assertEqualsWithDelta(0, (float) $this->batch->fresh()->biaya_bahan_tambahan, 0.01);
}

public function test_stok_kurang_mengunci_tanpa_mutasi_lalu_terbuka_setelah_stok_cukup(): void
{
    $this->simpan($this->loss(10, 4));
    $this->selesaikan()->assertSessionHas('error');
    $this->assertStringContainsString('Alkohol Rek: kurang 6 ml, 6 ml belum diminta', session('error'));
    $this->assertSame('release', $this->batch->fresh()->status);
    $this->assertSame(0, KartuStok::where('referensi_id', $this->batch->id)->count());

    $this->stok(6);
    $this->selesaikan()->assertSessionHas('success');
    $this->assertEqualsWithDelta(0, $this->saldo($this->alkohol), 0.001);
}

public function test_gudang_boleh_minus_tidak_mengunci(): void
{
    $this->gudangOp->update(['allow_negative_stock' => true]);
    $this->simpan($this->loss(10));
    $this->selesaikan()->assertSessionHas('success');
    $this->assertEqualsWithDelta(-10, $this->saldo($this->alkohol), 0.001);
}

public function test_koreksi_sebesar_resep_tetap_bisa_selesai(): void
{
    $this->simpan(['qty_koreksi' => 1000, 'keterangan' => 'Tidak jadi dipakai']);
    $this->selesaikan()->assertSessionHas('success');
    $this->assertEqualsWithDelta(1000, $this->saldo($this->alkohol), 0.001);
}

public function test_dua_bahan_satu_kurang_tidak_ada_mutasi(): void
{
    $oil = Produk::create(['sku' => 'RAW-OIL-R', 'nama' => 'Oil Rek', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
    $this->batch->alokasi()->create(['bahan_id' => $oil->id, 'qty_dialokasikan' => 100, 'status' => 'dilepas', 'hpp_satuan' => 10]);

    $this->simpan(['qty_koreksi' => 30, 'keterangan' => 'Sisa'], [array_merge(['bahan_id' => $oil->id], $this->loss(5))]);
    $this->selesaikan()->assertSessionHas('error');
    $this->assertSame(0, KartuStok::where('referensi_id', $this->batch->id)->count());
}

public function test_format_7_desember_terkunci_dan_isian_membawa_loss(): void
{
    $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh']);

    $this->selesaikan()->assertSessionHas('error');
    $this->assertStringContainsString('Alkohol Rek: belum direkonsiliasi', session('error'));
    $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
        ->assertSee('name="items[0][qty_loss]" value="20"', false)
        ->assertSee('name="items[0][qty_koreksi]" value="0"', false);
}

public function test_tabel_menampilkan_terpakai_diterima_kembali(): void
{
    $this->terimaTambahan($this->alkohol, 1020);
    $this->simpan($this->loss(10));

    $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
        ->assertSeeTextInOrder(['Resep', 'Koreksi', 'Loss', 'Terpakai', 'Diterima', 'Kembali', 'Alkohol Rek', '1.010', '1.020', '10'])
        ->assertDontSee('Pembanding transfer');
}

public function test_batch_selesai_format_lama_menampilkan_angka_tersimpan(): void
{
    $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30]);
    $this->batch->update(['status' => 'selesai']);

    $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
        ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Alkohol Rek', '20', '950', '30']);
}
```

- [ ] **Step 3: Sesuaikan test lama ke aturan baru**

| Test | Perubahan |
|---|---|
| `RekonsiliasiBahanTest` | Hapus test `selisih`, `baris_dan_selisih`, `tambahan_di_luar_resep`, `loss_yang_diganti_bahan_tambahan`, `form_menjelaskan_akibat_selisih`. Test lain yang mengirim `pemakaian_aktual` memakai `CONTOH` baru; saldo akhir contoh = 10. ADU dan laporan material: 990. |
| `BatchBahanTambahanTest` | Helper `opname()` mengirim `qty_loss` (410 → 10). Pesan: `Alkohol 96%: kurang 10 ml`. Catatan mutasi `Loss B-TEST-0002`. |
| idem, `permintaan_berlebih_harus_dikembalikan` | Loss 10, minta 20, terima: selesai sukses, saldo 10. |
| idem, `stok_tambahan_yang_sudah_tidak_ada` | Sekarang ditolak: `kurang 6 ml`, status `release`. |
| idem, `penyesuaian_bahan_juga_mengunci` | Request menunggu tanpa Loss tidak mengunci: `rekonsiliasiPas`, selesai sukses. |
| `BatchBiayaSnapshotTest` (dua test bahan tambahan) | `biaya_bahan_tambahan` 0; `hpp_snapshot` 900. |
| `JejakBahanBatchTest` | `diterima` 500 dan 345; tanpa `lebih`; `+37` menjadi Kembali `37`. |
| `UjiJejakTransferSeederTest` | `diterima` alkohol 550, bibit 200, botol 97; tanpa `lebih` dan `tambahan`. |
| `UjiOpnameBatchSeederTest` | Kirim `qty_loss` 10, bukan `pemakaian_aktual` 1010. |
| `ProductionFlowTest` | Kirim `qty_koreksi` 5 dan `qty_loss` 5. |
| `BarangRusakBahanLossTest` | Hapus `pemakaian_aktual` dari helper; `total_dikirim` baris rekonsiliasi = resep + loss. |

- [ ] **Step 4: Pastikan gagal.** Run: `php artisan test --filter="Rekonsiliasi|BahanTambahan|Batch|Jejak|Uji|BarangRusak|Production"` — Expected: FAIL.

- [ ] **Step 5: Implementasi backend**

- `opname`: validasi `qty_koreksi` sama seperti `qty_loss`; lebih besar dari resep → error `{nama}: Koreksi melebihi resep.`. Simpan `pemakaian_aktual = resep − koreksi`, `qty_kembali = koreksi`, `ikut_bom = true`, `alasan` hanya bila loss > 0. Audit per bahan: `Terpakai`, `Loss`, `Koreksi`. Pesan sukses bila `perluDiminta` tidak kosong: `Rekonsiliasi bahan dicatat. Stok Gudang Operasional kurang untuk loss: {buat|minta rekan yang berizin membuat} Request lewat Penyesuaian Bahan. Batch terkunci sampai stok cukup.`
- `complete`: pindahkan cek `belumTerpenuhi` ke dalam transaksi, sesudah `belumSeimbang`. Urutan: `kembalikanSisa`, lalu `potongLoss(BatchProduksi $batch): array` (pengganti `potongBahanTambahan`, catatan `Loss {no_batch}`, qty = `qty_loss`). Hapus metadata `tidak_terpotong`.
- `buildSelesaiAudits`: query kartu issue juga mengecualikan catatan `Loss %`; `opname_aktual = terpakai()`; `qty_kembali` baris ikut BOM = `sisa()`.
- Pesan exception: `Batch belum bisa diselesaikan, rekonsiliasi bahan belum disimpan.` dan `Batch belum bisa diselesaikan, stok Gudang Operasional kurang untuk loss.`, diikuti rincian.
- HPP: resep dikurangi `rekonsiliasi->kembali()`; blok bahan tambahan dihapus.

- [ ] **Step 6: Implementasi tampilan**

- Kolom: Bahan, Resep, Koreksi, Loss, Terpakai, Diterima, Kembali, Alasan & Keterangan. Subtitle `Terpakai = Resep − Koreksi + Loss`.
- Terpakai dan Kembali dihitung live di Alpine dengan rumus yang sama; nilai awal dirender server lewat `sisa()`.
- Bahan di luar resep: Resep 0, Koreksi tanpa input. Alasan tampil bila Loss > 0; keterangan bila Loss > 0 atau Koreksi > 0.
- Peringatan per baris bila `loss − koreksi − saldoBahan > 0`: `Stok Gudang Operasional kurang {x} {satuan}.` Pertahankan `data-info="request"` / `data-info="menunggu"` dan kalimat lanjutannya. Hapus `data-info="sisa"` dan `"lebih"`.
- Aturan pengisian (form dan baca-saja):
  - `Terpakai = Resep − Koreksi + Loss.`
  - `Isi Koreksi hanya bila pemakaian lebih sedikit dari resep; wajib berketerangan.`
  - `Loss wajib beralasan dan berketerangan, masuk Barang Rusak, tidak masuk HPP.`
  - `Loss diambil dari stok Gudang Operasional saat batch diselesaikan; buat Request Bahan bila stoknya kurang.`
  - `Kembali = sisa di Gudang Operasional dari kiriman batch ini; tidak perlu diisi.`
- Baris baca-saja `ikut_bom = false`: Koreksi `-`, Terpakai/Loss/Kembali dari kolom tersimpan.
- Modal Penyesuaian Bahan: kolom `Total` menjadi `Resep`. Judul kotak kunci Selesaikan mengikuti pesan exception baru.
- `_jejak-bahan`: baris ikut BOM menulis `Koreksi` (bukan `Kembali`).

- [ ] **Step 7: Pastikan lulus.** Run: `composer test` — Expected: PASS semua. Lalu `vendor/bin/pint` pada file PHP yang diubah.
- [ ] **Step 8: Commit** — `feat: derive used quantity from BOM and take loss from operational stock`

---

### Task 3: Dokumentasi dan data uji

**Files:**
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (siklus batch butir Release/Selesai/Rekonsiliasi, rumus 5.x Rekonsiliasi, sumber Barang Rusak, aturan HPP)
- Modify: docblock `database/seeders/UjiOpnameBatchSeeder.php` (skenario A: isi Loss 10) dan `UjiJejakTransferSeeder.php` (istilah Lebih menjadi Kembali)

- [ ] **Step 1:** Perbarui dokumen sesuai Global Constraints, dengan contoh resep 60, diterima 80, Loss 10: Terpakai 70, Kembali 10.
- [ ] **Step 2:** Run: `grep -nE "Lebih|Selisih Rekonsiliasi|pembagi Loss Rate = total bahan" DOKUMENTASI_FLOW_BISNIS.md` — Expected: tidak ada sisa aturan lama rekonsiliasi.
- [ ] **Step 3:** Run: `graphify update .`
- [ ] **Step 4:** Commit — `docs: update batch reconciliation rules`
