# Aktivasi Lokasi Rak Satu Langkah Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna berizin mengaktifkan lokasi rak gudang dengan satu tindakan, tanpa "Masukkan selisih" lebih dulu.

**Architecture:** `SaldoAwalLokasiService::aktifkan` menyamakan lot dengan stok sistem lalu mengaktifkan gudang dalam satu transaksi. Logika "tambah lot di RCV" dipakai bersama oleh aktivasi, tombol cadangan di gudang aktif, dan pemicu otomatis saat kategori dicentang.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, PHPUnit (SQLite in-memory; produksi PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-16-aktivasi-rak-satu-langkah-design.md`

## Global Constraints

- Stok gudang (`stok`, `kartu_stok`) tidak boleh berubah oleh aktivasi atau pengisian RCV.
- Setelah aktivasi, jumlah lot per barang rak sama dengan stok sistem.
- Izin Aktifkan tetap `lokasi.koreksi`. Tidak ada izin baru.
- Keterangan untuk user tanpa izin, persis: `Aktivasi butuh izin Aktivasi Lokasi Rak`. Tidak menyebut nama role.
- Tanggal FIFO `Y-m-d`, bawaan hari ini, tidak boleh di masa depan.
- Teks UI berbahasa Indonesia. Query harus jalan di SQLite dan PostgreSQL. `preventLazyLoading` aktif.
- Kerjakan di branch `feat/aktivasi-rak-satu-langkah`. Commit tanpa baris `Co-Authored-By` atau atribusi Claude. Jangan push.

## Review Focus

1. Barang keluar sebelum aktif, lot tersebar di beberapa tanggal: yang dikurangi lot tertua (Task 1).
2. Stok sistem nol atau tanpa baris `stok`, tetapi lot ada: lot hilang (Task 1).
3. Aktifkan ditekan dua kali: ditolak "sudah aktif", lot tidak ganda (Task 1).
4. Ganti nama kategori yang sudah dicentang: tidak mengisi RCV diam-diam (Task 3).
5. Barang berstok di dua gudang aktif saat kategori dicentang: keduanya terisi (Task 3).

---

### Task 1: Aktivasi menyamakan lot dengan stok

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php`
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Produces:
  - `selisih(int $gudangId)`: tiap baris mendapat kunci tambahan `dicatat_di_rak` (bool).
  - `public static function rencanaAktivasi(Collection $selisih): array` → `['masuk' => Collection, 'dikurangi' => Collection, 'minus' => Collection]`. `minus`: barang rak dengan `stok_sistem < 0`. `masuk`: barang rak dengan `selisih > 0`, bukan minus. `dikurangi`: barang bukan rak, atau `selisih < 0`, bukan minus.
  - `aktifkan(int $gudangId, ?string $tanggalFifo = null): array{masuk: int, dikurangi: int}` (jumlah barang).
  - `private function tambahKeRcv(int $gudangId, Collection $baris, string $tanggalFifo, bool $catatMutasi): void`, dipindahkan dari perulangan di `isiSelisihKeRcv`.

- [ ] **Step 1: Tulis tes yang gagal**

Ganti `test_barang_berstok_yang_tidak_ada_di_file_muncul_di_selisih` dan `test_aktivasi_ditolak_bila_barang_saldo_awal_bukan_lagi_kategori_rak` (perilaku lama: ditolak) dengan:

```php
public function test_aktivasi_memasukkan_stok_tanpa_lokasi_ke_rcv(): void
{
    $lain = $this->produkRak('B-RAK-2');
    $this->stok(10);
    $this->stok(4.5, $lain);
    $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
    $kartu = KartuStok::count();

    $this->assertSame(['masuk' => 1, 'dikurangi' => 0], $this->saldoAwal->aktifkan($this->pusat->id, '2026-11-05'));

    $lot = StokLokasi::where('produk_id', $lain->id)->firstOrFail();
    $this->assertSame([$this->rcv->id, 4.5, '2026-11-05'], [$lot->lokasi_id, (float) $lot->qty_sisa, $lot->tanggal_fifo->toDateString()]);
    $this->assertSame($kartu, KartuStok::count());
    $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
    $this->assertSame(2, MutasiLokasi::where(['referensi_tipe' => 'saldo_awal', 'jenis' => 'masuk'])->count());
}

public function test_aktivasi_mengurangi_lot_tertua_lebih_dulu(): void
{
    $this->stok(15);
    $this->muat("B-RAK-1,02/11/2026,x,RB01-L01-B01,10\nB-RAK-1,01/11/2026,x,RB01-L01-B02,5\n");
    $this->stok(8);

    $this->assertSame(['masuk' => 0, 'dikurangi' => 1], $this->saldoAwal->aktifkan($this->pusat->id));

    $this->assertSame([['2026-11-02', 8.0]], StokLokasi::get()->map(fn ($l) => [$l->tanggal_fifo->toDateString(), (float) $l->qty_sisa])->all());
}

public function test_aktivasi_menghapus_lot_barang_tanpa_stok_dan_bukan_rak(): void
{
    $lepas = $this->produkRak('B-LEPAS');
    $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-LEPAS,01/11/2026,x,RB01-L01-B02,3\n");
    $this->stok(3, $lepas);
    $lepas->update(['kategori_id' => Kategori::create(['nama' => 'Tanpa Rak'])->id]);

    $this->assertSame(['masuk' => 0, 'dikurangi' => 2], $this->saldoAwal->aktifkan($this->pusat->id));

    $this->assertSame(0, StokLokasi::count());
}

public function test_aktivasi_ditolak_bila_stok_sistem_minus(): void
{
    $this->pusat->forceFill(['allow_negative_stock' => true])->save();
    $this->stok(-2);
    $this->pusat->forceFill(['allow_negative_stock' => false])->save();

    $this->assertStringContainsString('B-RAK-1', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));
    $this->assertFalse((bool) $this->pusat->fresh()->pakai_lokasi_rak);
}

public function test_aktivasi_kedua_ditolak_tanpa_menggandakan_lot(): void
{
    $this->stok(10);
    $this->saldoAwal->aktifkan($this->pusat->id);

    $this->assertStringContainsString('sudah aktif', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));
    $this->assertSame(10.0, $this->saldoRak());
}

public function test_aktif_lagi_setelah_nonaktif_tanpa_muat_saldo_awal(): void
{
    $this->stok(10);
    $this->saldoAwal->aktifkan($this->pusat->id);
    $this->saldoAwal->nonaktifkan($this->pusat->id);
    $this->saldoAwal->aktifkan($this->pusat->id);

    $this->assertSame(10.0, $this->saldoRak());
}
```

Bila `setAbsolut` menolak nilai minus, set `stok.qty_saat_ini = -2` lewat `DB::table` di tes itu saja.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/SaldoAwalLokasiTest.php --filter=aktivasi`
Expected: FAIL ("Masih ada ... barang yang selisih").

- [ ] **Step 3: Implementasikan sesuai Interfaces**

Urutan di dalam transaksi `aktifkan`, setelah pemeriksaan yang sudah ada (saklar, sudah aktif, stok negatif diizinkan) dan penguncian `stok`:

1. Bila `minus` tidak kosong, lempar `LokasiException`: `Stok sistem minus: {sku, maksimal 20}. Bereskan lewat Stock Opname.` Tidak ada yang diubah.
2. `dikurangi` bukan rak: hapus semua lotnya di gudang itu.
3. `dikurangi` rak: kurangi `-selisih` dari lot dengan urutan `tanggal_fifo`, kode lokasi, `created_at`, `id`. Lot yang habis dihapus. Kunci baris lot.
4. `masuk`: `tambahKeRcv(..., catatMutasi: false)`.
5. Seperti sekarang: `areaPenerimaan`, set `pakai_lokasi_rak`, `catatSemuaLot`.

Pemeriksaan lama "bukan lagi kategori rak" dan "Masih ada barang yang selisih" dihapus.

- [ ] **Step 4: Jalankan seluruh tes file**

Run: `php artisan test tests/Feature/Lokasi/SaldoAwalLokasiTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add docs/superpowers/specs/2026-12-16-aktivasi-rak-satu-langkah-design.md docs/superpowers/plans/2026-12-16-aktivasi-rak-satu-langkah.md
git add app/Services/Lokasi/SaldoAwalLokasiService.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "feat(lokasi-rak): aktivasi memasukkan selisih ke RCV dalam satu langkah"
```

---

### Task 2: Halaman gudang dan controller

**Files:**
- Modify: `app/Http/Controllers/GudangLokasiController.php`, `resources/views/gudang/lokasi.blade.php`, `app/Services/Lokasi/SaldoAwalLokasiService.php`
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Consumes: `rencanaAktivasi`, `aktifkan` (Task 1).
- Produces:
  - `show` mengirim `$rencana` (hasil `rencanaAktivasi($selisih)`) ke view.
  - `POST gudang.lokasi.aktifkan` menerima `tanggal_fifo` (`required|date_format:Y-m-d|before_or_equal:today`).
  - `isiSelisihKeRcv` hanya untuk gudang aktif dan mengembalikan `array{lot: int, total: float}`.

- [ ] **Step 1: Tulis tes yang gagal**

```php
public function test_halaman_menampilkan_ringkasan_dan_aktifkan_lewat_form(): void
{
    $this->stok(12);

    $this->get(route('gudang.lokasi.show', $this->pusat))
        ->assertSee('1 barang masuk RCV, 0 barang lotnya dikurangi')
        ->assertSee('name="tanggal_fifo"', false)
        ->assertDontSee('Masukkan selisih ke RCV');

    $this->post(route('gudang.lokasi.aktifkan', $this->pusat), ['tanggal_fifo' => now()->addDay()->toDateString()])
        ->assertSessionHasErrors('tanggal_fifo');

    $this->post(route('gudang.lokasi.aktifkan', $this->pusat), ['tanggal_fifo' => now()->toDateString()])
        ->assertSessionHas('success', 'Lokasi rak diaktifkan. 1 barang masuk RCV, 0 barang lotnya dikurangi.');
}

public function test_tanpa_izin_aktivasi_hanya_melihat_keterangan(): void
{
    $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

    $this->get(route('gudang.lokasi.show', $this->pusat))
        ->assertSee('Aktivasi butuh izin Aktivasi Lokasi Rak')
        ->assertDontSee('name="tanggal_fifo"', false);
}

public function test_isi_rcv_ditolak_di_gudang_belum_aktif(): void
{
    $this->stok(5);

    $this->assertStringContainsString('belum aktif', $this->ditolakIsi());
    $this->assertSame(0, StokLokasi::count());
}
```

Sesuaikan tes lama: yang memakai `isiSelisihKeRcv` atau tombolnya memanggil `$this->aktif()` lebih dulu dan tidak lagi mengharapkan kunci `desimal`. Hapus `test_isi_rcv_melewati_selisih_desimal_minus_dan_bukan_barang_rak`, ganti dengan tes yang di gudang aktif melewati selisih minus dan barang bukan rak. Di `test_selisih_lebih_masuk_ke_rcv_tanpa_mengubah_stok`, hapus pemanggilan `aktifkan` di akhir.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/SaldoAwalLokasiTest.php`
Expected: FAIL pada tiga tes baru.

- [ ] **Step 3: Implementasikan**

- Service: `isiSelisihKeRcv` melempar `ValidationException` kunci `selisih`, pesan `Lokasi rak belum aktif. Tekan Aktifkan; selisih masuk RCV otomatis.` Cabang desimal dihapus. Memakai `tambahKeRcv(..., catatMutasi: true)`.
- Controller: pesan sukses `aktifkan` seperti di tes, juga disimpan ke `ringkasan_saldo`. `isiRcv` tidak lagi membaca `desimal`.
- View:
  - Subjudul: `Aktifkan lokasi rak. Muat saldo awal bila punya data FIFO per lokasi.`
  - `@can('lokasi.koreksi')` saat belum aktif: form berisi input `Tanggal FIFO` (bawaan hari ini), teks ringkasan, tombol Aktifkan. Tombol mati bila `! $aktivasiDibuka` atau `$rencana['minus']` tidak kosong; bila minus, tampilkan `Stok minus, bereskan lewat Stock Opname: {sku}`.
  - Konfirmasi: `Aktifkan lokasi rak? N barang masuk RCV, M barang lotnya dikurangi. Stok gudang tidak berubah.`
  - `@else`: `Aktivasi butuh izin Aktivasi Lokasi Rak`.
  - Form "Masukkan selisih ke RCV" hanya dirender bila `$gudang->pakai_lokasi_rak`; teks bantuannya `Hanya selisih lebih. Qty desimal ikut masuk RCV.`
  - Judul kartu `Muat Saldo Awal` diberi `(opsional)`.
  - Subjudul Laporan Selisih saat belum aktif: `Stok sistem dibandingkan jumlah per lokasi. Selisih disamakan saat Aktifkan.`
  - Konfirmasi Nonaktifkan: `Nonaktifkan lokasi rak? Isi rak dikosongkan. Saat diaktifkan lagi, semua stok masuk RCV.`

- [ ] **Step 4: Jalankan tes folder Lokasi**

Run: `php artisan test tests/Feature/Lokasi`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app resources tests
git commit -m "feat(lokasi-rak): halaman aktivasi satu tombol dengan ringkasan"
```

---

### Task 3: Kategori dicentang otomatis mengisi RCV

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php`, `app/Http/Controllers/KategoriController.php`, `app/Http/Controllers/ProdukController.php`, `resources/views/kategori/edit.blade.php`, `resources/views/produk/edit.blade.php`
- Test: `tests/Feature/Lokasi/MasterRakTest.php`

**Interfaces:**
- Consumes: `selisih`, `tambahKeRcv` (Task 1).
- Produces:
  - `masukkanOtomatisKeRcv(array $produkIds): string` menggantikan `petunjukRcv`. Per gudang aktif (urut `id`, kunci gudang lalu `stok`), selisih lebih barang rak pada `$produkIds` masuk RCV bertanggal hari ini, dengan log mutasi. Hasil: `''` atau ` {n} barang masuk RCV di {nama gudang, dipisah koma}.` dengan n = jumlah barang berbeda.
  - `stokDiGudangRak(array $produkIds): bool`: ada `stok.qty_saat_ini > 0` di gudang aktif.

- [ ] **Step 1: Tulis tes yang gagal**

Hapus konstanta `PETUNJUK`. Ubah `test_centang_kategori_berstok_diizinkan_dan_memberi_petunjuk_rcv` menjadi:

```php
public function test_centang_kategori_berstok_langsung_masuk_rcv(): void
{
    $produk = $this->barangBelumRak(12.5);

    $this->centang($produk->kategori()->firstOrFail())
        ->assertSessionHas('success', "Kategori produk berhasil diperbarui. 1 barang masuk RCV di {$this->pusat->nama}.");

    $this->assertSame(12.5, $this->saldoRak($produk));
    $this->assertEquals(12.5, app(StokService::class)->saldo($produk->id, $this->pusat->id));
}

public function test_ganti_nama_kategori_rak_tidak_mengisi_rcv(): void
{
    $produk = $this->barangBelumRak(10);
    $kategori = $produk->kategori()->firstOrFail();
    $kategori->update(['dicatat_di_rak' => true]);

    $this->put(route('kategori.update', $kategori), ['nama' => 'Bahan Uji Baru', 'dicatat_di_rak' => '1'])
        ->assertSessionHas('success', 'Kategori produk berhasil diperbarui.');

    $this->assertSame(0.0, $this->saldoRak($produk));
}

public function test_centang_kategori_mengisi_rcv_di_semua_gudang_aktif(): void
{
    $lain = Gudang::where('tipe', 'operasional')->firstOrFail();
    $lain->forceFill(['pakai_lokasi_rak' => true, 'allow_negative_stock' => false])->save();
    $produk = $this->barangBelumRak(10);
    app(StokService::class)->masuk($produk->id, $lain->id, 4, 'mutasi_manual');

    $this->centang($produk->kategori()->firstOrFail());

    $this->assertSame(4.0, (float) StokLokasi::where('gudang_id', $lain->id)->sum('qty_sisa'));
    $this->assertSame(10.0, $this->saldoRak($produk));
}

public function test_halaman_edit_kategori_meminta_konfirmasi_bila_barang_berstok(): void
{
    $produk = $this->barangBelumRak(10);

    $this->get(route('kategori.edit', $produk->kategori_id))->assertSee('tidak bisa dibatalkan', false);
}
```

Penyesuaian tes lama:
- `test_produk_berstok_boleh_dipindah_ke_kategori_rak`: pesan menjadi `Produk berhasil diperbarui. 1 barang masuk RCV di {pusat}.` dan `saldoRak` = 5.0.
- `test_barang_yang_belum_masuk_rcv_tidak_bisa_dikeluarkan`: ganti `$this->centang(...)` dengan `update(['dicatat_di_rak' => true])` pada model.
- `test_salah_centang_bisa_dibatalkan_selama_belum_ada_stok_di_rak`: stok barang ada di gudang tanpa rak (`barangBelumRak(10, $gudangOperasional)`).

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test tests/Feature/Lokasi/MasterRakTest.php`
Expected: FAIL pada pesan dan `saldoRak` 0.

- [ ] **Step 3: Implementasikan**

- Controller memanggil `masukkanOtomatisKeRcv` hanya bila statusnya berubah: kategori dari tidak dicentang menjadi dicentang; produk dari kategori tidak dicentang ke kategori dicentang. Cek lewat query `Kategori`, bukan lazy load. Simpan dan isi RCV dalam satu `DB::transaction`.
- Tidak ada pemeriksaan izin tambahan.
- Teks konfirmasi di kedua form, persis: `Barang berstok di gudang rak akan masuk RCV. Setelah itu tanda Dicatat di rak tidak bisa dibatalkan. Lanjutkan?`
- `kategori/edit`: `onsubmit` bertanya hanya bila kategori belum dicentang, `stokDiGudangRak` true, dan checkbox `dicatat_di_rak` dicentang (`this.querySelector('input[type=checkbox][name=dicatat_di_rak]')`).
- `produk/edit`: `onsubmit` bertanya hanya bila kategori sekarang belum dicentang, `stokDiGudangRak([$produk->id])` true, dan `this.elements.kategori_id.value` termasuk id kategori yang dicentang. Data dikirim dari `edit()` controller.

- [ ] **Step 4: Jalankan tes**

Run: `php artisan test tests/Feature/Lokasi`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app resources tests
git commit -m "feat(lokasi-rak): centang Dicatat di rak langsung mengisi RCV"
```

---

### Task 4: Dokumen dan verifikasi akhir

**Files:**
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (5.12 butir 6 dan 7)

- [ ] **Step 1: Perbarui butir 6 dan 7** sesuai "Aturan" di spec. Urutan lama "Masukkan selisih ke RCV → Aktifkan" dan "centang → ... → Masukkan selisih" diganti.
- [ ] **Step 2: Format dan seluruh tes.** Run: `vendor/bin/pint --dirty && composer test`. Expected: PASS.
- [ ] **Step 3: Cek layar.** Jalankan app lokal, ambil screenshot halaman Saldo Awal & Aktivasi (belum aktif, aktif, user Gudang) pada lebar desktop dan 390px, mode terang dan gelap. Perbaiki yang rusak.
- [ ] **Step 4: Detector.** Run: `/home/admin/.claude/plugins/cache/impeccable/impeccable/4.10.0/skills/impeccable/scripts/impeccable detect --json resources/views/gudang/lokasi.blade.php resources/views/kategori/edit.blade.php resources/views/produk/edit.blade.php`. Perbaiki temuan dari perubahan ini saja.
- [ ] **Step 5: Graph.** Run: `graphify update .`
- [ ] **Step 6: Commit**

```bash
git add DOKUMENTASI_FLOW_BISNIS.md graphify-out app resources tests
git commit -m "docs(lokasi-rak): aktivasi satu langkah"
```
