# Centang "Dicatat di rak" untuk Barang Berstok: Rencana Implementasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Barang yang sudah berstok bisa dijadikan barang rak, lalu stok lamanya dimasukkan ke `RCV` lewat tombol dan ditata dengan Pindah Rak.

**Architecture:** Guard model hanya menolak mematikan aturan rak. Tombol "Masukkan selisih ke RCV" dibuka juga untuk gudang yang rak-nya aktif. Picking List draft yang sudah ada bisa dihitung ulang untuk barang yang baru menjadi barang rak.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, PHPUnit (SQLite in-memory; produksi PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-10-centang-rak-barang-berstok-design.md`

## Global Constraints

- Angka stok gudang (`stok`, `kartu_stok`) tidak boleh berubah oleh fitur ini.
- Mematikan aturan rak saat masih ada stok tetap ditolak, dengan pesan yang ada sekarang.
- Tombol RCV: izin `lokasi.kelola` plus akses gudang; tanggal FIFO wajib dan tidak boleh di masa depan; lot bersumber `saldo_awal`.
- Tidak ada migration, permission, atau route baru.
- Teks UI Bahasa Indonesia.
- Commit **tanpa** `Co-Authored-By` atau atribusi Claude.
- `vendor/bin/pint` hanya untuk file yang disebut di task, dan jangan untuk `TransferService.php` (sudah tidak rapi sebelum perubahan ini).
- Kerjakan di worktree terpisah: `main` punya perubahan lain yang belum di-commit, termasuk `DOKUMENTASI_FLOW_BISNIS.md`.
- Baseline `php artisan test tests/Feature/Lokasi`: 214 lulus, 6 dilewati.

## Review Focus

1. Barang sudah dicentang, tombol belum ditekan, lalu dikeluarkan: ditolak, stok tetap (Task 1).
2. Tombol ditekan dua kali: tidak ada lot ganda (Task 2).
3. Barang masuk setelah dicentang tetapi sebelum tombol: hanya stok lama yang ditambahkan (Task 2).
4. Stok hanya ada di gudang tanpa rak: centang tidak memberi petunjuk RCV (Task 1).
5. Draft Transfer tanpa Picking List yang memuat barang yang baru dicentang: "Buat Picking List" berjalan setelah RCV terisi (Task 3).

---

### Task 1: Guard hanya menolak mematikan aturan rak, plus petunjuk RCV

**Files:**
- Modify: `app/Models/Kategori.php` (`booted`), `app/Models/Produk.php` (`booted`)
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php`
- Modify: `app/Http/Controllers/KategoriController.php` (`update`), `app/Http/Controllers/ProdukController.php` (`update`)
- Test: `tests/Feature/Lokasi/MasterRakTest.php`

**Interfaces:**
- Produces: `SaldoAwalLokasiService::petunjukRcv(array $produkIds): string`. Memeriksa setiap gudang `pakai_lokasi_rak` dengan `selisih()`. Mengembalikan `''` bila tidak ada selisih lebih untuk produk itu; selain itu satu kalimat diawali spasi: ` Stok di {nama gudang, dipisah koma} belum punya lokasi: buka Lokasi Rak → Master Lokasi, pilih gudangnya, lalu tekan "Masukkan selisih ke RCV".`

- [ ] **Step 1: Siapkan worktree**

```bash
git worktree add .worktrees/centang-rak -b feat/centang-rak-barang-berstok
mkdir -p .worktrees/centang-rak/docs/superpowers/{specs,plans}
cp docs/superpowers/specs/2026-12-10-centang-rak-barang-berstok-design.md .worktrees/centang-rak/docs/superpowers/specs/
cp docs/superpowers/plans/2026-12-10-centang-rak-barang-berstok.md .worktrees/centang-rak/docs/superpowers/plans/
cp .env .worktrees/centang-rak/ && cp -r public/build .worktrees/centang-rak/public/
cd .worktrees/centang-rak && composer install
git add docs/superpowers && git commit -m "docs: design and plan for ticking rack tracking on stocked items"
```

`vendor` jangan di-symlink: autoload akan memuat kode dari checkout utama. Semua langkah berikutnya dijalankan di worktree.

- [ ] **Step 2: Tulis tes yang gagal**

Di `MasterRakTest`, ganti `test_produk_berstok_tidak_bisa_dipindah_ke_kategori_rak` dengan tes di bawah. `test_centang_kategori_tidak_bisa_diubah_saat_berstok` dan `test_pindah_kategori_produk_lewat_model_ditolak_saat_berstok` tetap.

```php
private const PETUNJUK = ' belum punya lokasi: buka Lokasi Rak → Master Lokasi, pilih gudangnya, lalu tekan "Masukkan selisih ke RCV".';

private function barangBelumRak(float $qty, ?Gudang $gudang = null): Produk
{
    $kategori = Kategori::create(['nama' => 'Bahan Uji', 'dicatat_di_rak' => false]);
    $produk = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'BHN-UJI', 'nama' => 'Bahan Uji', 'tipe' => 'bahan', 'satuan' => 'pcs', 'is_active' => true]);
    app(StokService::class)->masuk($produk->id, ($gudang ?? $this->pusat)->id, $qty, 'mutasi_manual');

    return $produk;
}

private function centang(Kategori $kategori): TestResponse
{
    return $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama, 'dicatat_di_rak' => '1']);
}

public function test_centang_kategori_berstok_diizinkan_dan_memberi_petunjuk_rcv(): void
{
    $produk = $this->barangBelumRak(12.5);

    $this->centang($produk->kategori()->firstOrFail())
        ->assertSessionHas('success', "Kategori produk berhasil diperbarui. Stok di {$this->pusat->nama}".self::PETUNJUK);

    $this->assertTrue($produk->kategori()->firstOrFail()->dicatat_di_rak);
    $this->assertSame(0, StokLokasi::count());
    $this->assertEquals(12.5, app(StokService::class)->saldo($produk->id, $this->pusat->id));
}

public function test_barang_yang_belum_masuk_rcv_tidak_bisa_dikeluarkan(): void
{
    $produk = $this->barangBelumRak(10);
    $this->centang($produk->kategori()->firstOrFail());

    $this->assertThrows(fn () => app(StokService::class)->keluar($produk->id, $this->pusat->id, 1, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->rcv->id)), LokasiException::class);
    $this->assertEquals(10, app(StokService::class)->saldo($produk->id, $this->pusat->id));
}

public function test_stok_di_gudang_tanpa_rak_tidak_memberi_petunjuk(): void
{
    $produk = $this->barangBelumRak(10, Gudang::where('tipe', 'operasional')->firstOrFail());

    $this->centang($produk->kategori()->firstOrFail())
        ->assertSessionHas('success', 'Kategori produk berhasil diperbarui.');
}

public function test_produk_berstok_boleh_dipindah_ke_kategori_rak(): void
{
    $produk = $this->barangBelumRak(5);

    $this->put(route('produk.update', $produk), [
        'sku' => $produk->sku, 'kategori_id' => $this->botol->kategori_id, 'nama_produk' => 'Bahan Uji',
        'tipe' => 'bahan', 'satuan' => 'pcs', 'satuan_order_moq' => 0, 'is_active' => 1,
    ])->assertSessionHas('success', "Produk berhasil diperbarui. Stok di {$this->pusat->nama}".self::PETUNJUK);

    $this->assertSame($this->botol->kategori_id, $produk->fresh()->kategori_id);
}
```

- [ ] **Step 3: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/MasterRakTest.php`
Expected: FAIL pada tes centang dan pindah (session berisi `error`, bukan `success`).

- [ ] **Step 4: Implementasi**

- `Kategori::booted`: tolak hanya bila `dicatat_di_rak` dirty **dan** nilai barunya `false`.
- `Produk::booted`: tolak hanya bila kategori lama dicatat di rak, kategori baru tidak, dan `punyaStokDiGudangRak`. Perbarui komentar di atasnya.
- Tambah `petunjukRcv`, lalu sambungkan ke pesan `success` pada `KategoriController::update` (`$kategori->produk()->pluck('id')->all()`) dan `ProdukController::update` (`[$produk->id]`). Inject service lewat parameter method.

- [ ] **Step 5: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/Lokasi/MasterRakTest.php`
Expected: PASS semua.

- [ ] **Step 6: Commit**

```bash
git add app/Models app/Services/Lokasi app/Http/Controllers tests/Feature/Lokasi/MasterRakTest.php
git commit -m "feat: allow turning on rack tracking for items that already have stock"
```

---

### Task 2: Tombol "Masukkan selisih ke RCV" untuk gudang yang rak-nya aktif

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php` (`isiSelisihKeRcv`)
- Modify: `app/Http/Controllers/GudangLokasiController.php` (`isiRcv`)
- Modify: `resources/views/gudang/lokasi.blade.php` (kartu Laporan Selisih)
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Signature tetap: `isiSelisihKeRcv(int $gudangId, string $tanggalFifo): array{lot: int, total: float, desimal: array<int, string>}`. Saat rak aktif `desimal` selalu `[]`. Task 3 memakai method ini.

- [ ] **Step 1: Tulis tes yang gagal**

Ganti `test_isi_rcv_ditolak_bila_tidak_ada_selisih_lebih_atau_sudah_aktif` menjadi `test_isi_rcv_ditolak_bila_tidak_ada_selisih_lebih` (buang tiga baris terakhir yang mengaktifkan gudang, ganti dengan `$this->assertSame(0, StokLokasi::count());`). Tambahkan:

```php
private function aktif(): void
{
    $this->pusat->forceFill(['pakai_lokasi_rak' => true])->save();
}

public function test_isi_rcv_saat_aktif_membuat_lot_dan_log_tanpa_mengubah_stok(): void
{
    $this->stok(12.5);
    $this->aktif();
    $kartu = KartuStok::count();

    $hasil = $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05');

    $this->assertSame(['lot' => 1, 'total' => 12.5, 'desimal' => []], $hasil);
    $this->assertSame(12.5, $this->saldoRak());
    $this->assertEquals(12.5, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertSame($kartu, KartuStok::count());
    $this->assertSame(1, MutasiLokasi::where(['jenis' => 'masuk', 'referensi_tipe' => 'saldo_awal', 'ke_lokasi_id' => $this->rcv->id, 'produk_id' => $this->botol->id])->count());

    $this->assertStringContainsString('Tidak ada selisih lebih', $this->ditolakIsi());
    $this->assertSame(12.5, $this->saldoRak());
}

public function test_isi_rcv_saat_aktif_hanya_mengisi_yang_belum_punya_lot(): void
{
    $this->stok(100);
    $this->aktif();
    $this->isi($this->rcv, 30, '2026-11-05');

    $this->assertSame(100.0, $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05')['total']);
    $this->assertSame(130.0, $this->saldoRak());
}

public function test_tombol_isi_rcv_saat_aktif(): void
{
    $this->stok(12.5);
    $this->aktif();

    $this->get(route('gudang.lokasi.show', $this->pusat))
        ->assertSee('Masukkan selisih ke RCV')
        ->assertSee('Qty desimal ikut masuk RCV.');

    $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), ['tanggal_fifo' => now()->toDateString()])
        ->assertSessionHas('success', '1 lot dimasukkan ke RCV, total 12,50.');
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/SaldoAwalLokasiTest.php`
Expected: FAIL dengan "Lokasi rak sudah aktif; selisih tidak bisa lagi dimasukkan ke RCV."

- [ ] **Step 3: Implementasi**

Service:
- Hapus penolakan gudang aktif; simpan statusnya di `$aktif` dari baris gudang yang sudah dikunci.
- Bila `$aktif`, semua selisih lebih barang rak masuk (tidak dipisah desimal).
- Bila `$aktif`, tulis satu `MutasiLokasi` per lot: `waktu` = now, `tanggal` = hari ini, `jenis` `masuk`, `ke_lokasi_id` RCV, `qty` = selisih, `tanggal_fifo`, `sumber_tipe` `saldo_awal`, `sumber_id` `''`, `referensi_tipe` `saldo_awal`, `kelompok_id` satu UUID per panggilan, `created_by`. Gudang belum aktif tidak menulis log (ditulis saat aktivasi).
- Kunci lot yang dibaca (`lockForUpdate`) dan, seperti `LokasiService::tambahLot`, set ulang `created_at` bila lot lama sudah kosong.
- Perbarui docblock method.

Controller: bila gudang aktif, pesan `"{lot} lot dimasukkan ke RCV, total {total}."` tanpa `pcs`; total memakai 0 desimal bila bulat, 2 bila tidak. Gudang belum aktif: pesan tidak berubah.

View:
- Form tampil bila ada selisih lebih, aktif atau belum.
- Keterangan di samping tombol saat aktif: `Hanya selisih lebih. Qty desimal ikut masuk RCV.`; saat belum aktif tetap teks lama.
- Subtitle kartu saat aktif: `Stok sistem dibandingkan jumlah per lokasi.`

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/Lokasi/SaldoAwalLokasiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Lokasi app/Http/Controllers/GudangLokasiController.php resources/views/gudang/lokasi.blade.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "feat: put unlocated stock into RCV on warehouses with active racks"
```

---

### Task 3: Draft Transfer tetap bisa dikirim

**Files:**
- Modify: `app/Services/Picking/PickingListService.php` (`itemMilik`, method baru)
- Modify: `app/Services/TransferService.php` (`selesaikanPicking`)
- Test: `tests/Feature/Lokasi/KirimPickingTest.php`

**Interfaces:**
- Consumes: `SaldoAwalLokasiService::isiSelisihKeRcv` (Task 2), guard baru (Task 1).
- Produces: `PickingListService::skuTanpaLot(PickingList $picking, Transfer $transfer): array` berisi SKU barang rak dengan `qty_dikirim > 0` yang tidak punya baris di Picking List.

- [ ] **Step 1: Tulis tes yang gagal**

```php
private function oilBelumRak(): Produk
{
    $kategori = Kategori::create(['nama' => 'Bibit Uji', 'dicatat_di_rak' => false]);
    $oil = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'OIL-UJI', 'nama' => 'Bibit', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
    app(StokService::class)->masuk($oil->id, $this->pusat->id, 20, 'mutasi_manual');

    return $oil;
}

private function jadikanRak(Produk $produk): void
{
    $produk->kategori()->firstOrFail()->update(['dicatat_di_rak' => true]);
}

private function isiRcv(): void
{
    app(SaldoAwalLokasiService::class)->isiSelisihKeRcv($this->pusat->id, '2026-11-05');
}

public function test_draft_berpicking_bisa_dikirim_setelah_hitung_ulang_fifo(): void
{
    $this->isi($this->binA, 100);
    $oil = $this->oilBelumRak();
    $t = $this->transfer([[$this->botol->id, 40], [$oil->id, 10]]);
    $item = $t->items->firstWhere('produk_id', $oil->id);
    $picking = app(PickingListService::class);
    $this->jadikanRak($oil);
    $picking->siapAmbil($t->pickingList);

    try {
        $this->kirim($t);
        $this->fail('Seharusnya ditolak.');
    } catch (ValidationException $e) {
        $this->assertSame('Barang OIL-UJI belum punya lot di Picking List. Tekan "Hitung ulang FIFO" pada barang itu.', $e->errors()['status'][0]);
    }

    // Ditekan terlalu dini: qty turun ke 0 tetapi permintaan semula tersimpan.
    $picking->kembaliFifo($t->pickingList, $item);
    $this->assertEquals([0, 10], [$item->fresh()->qty_dikirim, $item->fresh()->qty_diminta]);

    $this->isiRcv();
    $picking->kembaliFifo($t->pickingList, $item->fresh());
    $this->kirim($t);

    $this->assertSame('dikirim', $t->fresh()->status);
    $this->assertEquals([10, 10], [$this->saldo($oil), $this->saldoRak($oil)]);
}

public function test_non_fifo_bisa_dipakai_pada_barang_yang_baru_jadi_barang_rak(): void
{
    $this->isi($this->binA, 100);
    $oil = $this->oilBelumRak();
    $t = $this->transfer([[$this->botol->id, 40], [$oil->id, 10]]);
    $item = $t->items->firstWhere('produk_id', $oil->id);
    $this->jadikanRak($oil);
    $this->isiRcv();
    $lot = StokLokasi::where('produk_id', $oil->id)->firstOrFail();

    app(PickingListService::class)->nonFifo($t->pickingList, $item, [$lot->id => 10], 'Uji');

    $this->assertEquals([10, 10], [$item->fresh()->qty_dikirim, $item->fresh()->qty_diminta]);
}

public function test_draft_tanpa_picking_bisa_dibuatkan_setelah_rcv_terisi(): void
{
    $oil = $this->oilBelumRak();
    $t = $this->transfer([[$oil->id, 10]]);
    $this->jadikanRak($oil);
    $this->isiRcv();

    $picking = app(PickingListService::class)->buat($t->fresh());
    app(PickingListService::class)->siapAmbil($picking);
    $this->kirim($t);

    $this->assertEquals([10, 10], [$this->saldo($oil), $this->saldoRak($oil)]);
}
```

Tambahkan `use App\Models\StokLokasi;`.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/KirimPickingTest.php`
Expected: dua tes pertama FAIL (`LokasiException` saat kirim; "Total qty melebihi qty yang diminta."). Tes ketiga boleh sudah lulus.

- [ ] **Step 3: Implementasi**

- `itemMilik`: sebelum mengembalikan, `$milik->qty_diminta ??= $milik->qty_dikirim;`. Ini mencakup `nonFifo` dan `kembaliFifo`.
- Tambah `skuTanpaLot`; pakai `$this->lokasiRak->berlaku(...)`; ambil SKU dengan query, jangan lazy load.
- `selesaikanPicking`: di dalam blok `perlu`, setelah cek `siap_ambil`, lempar `ValidationException` kunci `status` dengan pesan persis seperti di tes (beberapa SKU dipisah koma).

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test tests/Feature/Lokasi`
Expected: PASS semua, 6 dilewati.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Picking app/Services/TransferService.php tests/Feature/Lokasi/KirimPickingTest.php
git commit -m "fix: let draft transfers pick items that became rack-tracked"
```

---

### Task 4: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (bagian 5.12)

- [ ] **Step 1: Perbarui 5.12**

Tambahkan satu butir setelah butir 6 berjudul **Menjadikan barang berstok sebagai barang rak** (nomori ulang butir sesudahnya), memuat: urutan centang → "Masukkan selisih ke RCV" → Pindah Rak; barang tidak bisa dikeluarkan sebelum tombol ditekan; mematikan aturan rak saat berstok ditolak; draft Transfer ber-Picking List perlu "Hitung ulang FIFO"; semua stok lama mendapat satu tanggal FIFO. Di butir 6, ganti "(tanpa CSV, hanya sebelum aktif)" menjadi "(tanpa CSV)" dan jelaskan bahwa setelah aktif qty desimal ikut masuk.

- [ ] **Step 2: Verifikasi**

Run: `composer test`
Expected: tidak ada kegagalan.

Run: `vendor/bin/pint --test app/Models/Kategori.php app/Models/Produk.php app/Services/Lokasi/SaldoAwalLokasiService.php app/Services/Picking/PickingListService.php app/Http/Controllers/GudangLokasiController.php`
Expected: pass.

Run: `graphify update .`

- [ ] **Step 3: Commit**

```bash
git add DOKUMENTASI_FLOW_BISNIS.md
git commit -m "docs: describe turning on rack tracking for stocked items"
```
