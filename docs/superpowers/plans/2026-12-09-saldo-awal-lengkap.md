# Saldo Awal Lengkap Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Satu upload saldo awal bisa membuat barang yang belum ada, mengisi stok gudang, dan mengisi rak.

**Architecture:** `SaldoAwalLokasiService::muat` mendapat tiga argumen opsional (tanggal pengganti, mode lengkap, kategori) dan mengembalikan ringkasan. File tetap dibaca dan divalidasi dulu; barang, lot, dan stok disimpan dalam satu transaksi. Stok diisi lewat `StokService::setAbsolut`.

**Tech Stack:** Laravel 13, PHP 8.3, Blade, PHPUnit (SQLite in-memory).

**Spec:** `docs/superpowers/specs/2026-12-09-saldo-awal-lengkap-design.md`

## Global Constraints

- Teks UI dan nama identifier berbahasa Indonesia.
- Barang baru: SKU = kode spreadsheet, `nama` dan `nama_produk` = `Nama Barang`, `tipe` = `kemas`, `satuan` = `pcs`, `is_active` = true. SKU maksimal 30 karakter, nama maksimal 150.
- Mode lengkap butuh izin `produk.bahan.create` dan `stok.opname`, di samping `lokasi.kelola`.
- Stok hanya diubah lewat `StokService`. File ditolak berarti tidak ada barang, lot, stok, atau kartu stok yang tersimpan.
- Kode harus jalan di PostgreSQL dan SQLite. `Model::preventLazyLoading` aktif.
- Commit tanpa trailer `Co-Authored-By` atau atribusi lain. Jangan commit `DOKUMENTASI_DATABASE.md`. Jangan push.
- Kerja di branch `feat/saldo-awal-lengkap`.

## Review Focus

- Kode baru ditulis beda huruf besar/kecil (`B10`, `b10`) harus menjadi satu barang (Task 2).
- Tombol Muat diklik dua kali, atau file sama dimuat ulang: tidak ada barang atau kartu stok ganda (Task 2).
- CSV Excel bukan UTF-8: ditolak dengan nomor baris, bukan error 500 (Task 2).
- Baris berqty tanpa kode barang: ditolak, tidak membuat barang ber-SKU kosong (Task 2).
- Barang lama non-rak di file mode lengkap: ditolak, stoknya tidak ditimpa (Task 2).

---

### Task 1: Tanggal pengganti dan ringkasan total

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php` (`muat`, `bacaFile`)
- Modify: `app/Http/Controllers/GudangLokasiController.php` (`muat`)
- Modify: `resources/views/gudang/lokasi.blade.php` (kartu "Muat Saldo Awal")
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Produces: `muat(int $gudangId, string $path, ?string $tanggalPengganti = null): array` dengan bentuk `array{lot: int, total: float, lot_tanggal_pengganti: int, barang_baru: array<int, string>}`. `$tanggalPengganti` berformat `Y-m-d`.

- [ ] **Step 1: Tulis test yang gagal**

Helper `muat()` di test diubah menjadi `return $this->saldoAwal->muat(...)['lot'];` agar test lama tetap berlaku. Tambahkan:

```php
public function test_tanggal_pengganti_hanya_mengisi_sel_tanggal_yang_kosong(): void
{
    $hasil = $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL
        ."B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-RAK-1,,x,RB01-L01-B02,5\n"), '2026-10-01');

    $this->assertSame(['lot' => 2, 'total' => 15.0, 'lot_tanggal_pengganti' => 1, 'barang_baru' => []], $hasil);
    $this->assertSame(['2026-10-01', '2026-11-01'], StokLokasi::orderBy('tanggal_fifo')->get()->map(fn ($l) => $l->tanggal_fifo->toDateString())->all());

    $pesan = $this->ditolak(fn () => $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL."B-RAK-1,kemarin,x,RB01-L01-B01,10\n"), '2026-10-01'));
    $this->assertStringContainsString('tidak terbaca', $pesan);
}

public function test_unggah_dengan_tanggal_pengganti_menampilkan_total(): void
{
    $file = fn () => UploadedFile::fake()->createWithContent('saldo.csv', self::JUDUL."B-RAK-1,,x,RB01-L01-B01,3.647\n");

    $this->post(route('gudang.lokasi.muat', $this->pusat), ['file' => $file(), 'tanggal_pengganti' => '2026-10-01'])
        ->assertSessionHas('success', 'Saldo awal dimuat: 1 lot, total 3.647 pcs. 1 lot memakai tanggal 01/10/2026.');

    $this->post(route('gudang.lokasi.muat', $this->pusat), ['file' => $file(), 'tanggal_pengganti' => now()->addDay()->toDateString()])
        ->assertSessionHasErrors('tanggal_pengganti');

    $this->get(route('gudang.lokasi.show', $this->pusat))->assertSee('name="tanggal_pengganti"', false);
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: FAIL pada test baru (dan pada helper `muat` karena hasilnya masih `int`).

- [ ] **Step 3: Implementasi**

- Service: sel tanggal yang kosong memakai `$tanggalPengganti`; sel terisi tetap lewat `parseTanggal`. `lot_tanggal_pengganti` = jumlah lot (setelah digabung) yang memuat minimal satu baris pengganti. `total` = jumlah `qty_sisa`. `barang_baru` = `[]`.
- Controller: validasi `'tanggal_pengganti' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']`. Pesan sukses: `Saldo awal dimuat: {lot} lot, total {total} pcs.`, total diformat `number_format($total, 0, ',', '.')`, ditambah ` {n} lot memakai tanggal {d/m/Y}.` hanya bila `n > 0`.
- View: `<input type="date" name="tanggal_pengganti">` berlabel "Tanggal untuk lot tanpa tanggal (opsional)", `max` hari ini, nilai `old('tanggal_pengganti')`.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Services/Lokasi/SaldoAwalLokasiService.php app/Http/Controllers/GudangLokasiController.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git add app/Services/Lokasi/SaldoAwalLokasiService.php app/Http/Controllers/GudangLokasiController.php resources/views/gudang/lokasi.blade.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "feat: fill empty FIFO dates and report total on opening balance upload"
```

---

### Task 2: Mode lengkap di service

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php`
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Consumes: `muat()` dari Task 1; `StokService::setAbsolut(int $produkId, int $gudangId, float $qtyBaru, ?string $catatan = null)`.
- Produces: `muat(int $gudangId, string $path, ?string $tanggalPengganti = null, bool $lengkap = false, ?int $kategoriId = null): array` (bentuk hasil sama; `barang_baru` = SKU yang dibuat, urut sesuai file).

- [ ] **Step 1: Tulis test yang gagal** (tambah `use App\Models\KartuStok;`)

```php
private function muatLengkap(string $baris): array
{
    return $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL.$baris), null, true, $this->botol->kategori_id);
}

public function test_lengkap_membuat_barang_mengisi_stok_dan_bisa_diaktifkan(): void
{
    $this->stok(3700);

    $hasil = $this->muatLengkap("B-RAK-1,01/11/2026,x,RB01-L01-B01,3.647\nB10,01/11/2026,,RB01-L01-B01,10\nb10,02/11/2026,Botol Hitam,RB01-L01-B02,5\n");

    $this->assertSame(['B10'], $hasil['barang_baru']);
    $baru = Produk::where('sku', 'B10')->firstOrFail();
    $this->assertSame(
        ['Botol Hitam', 'Botol Hitam', 'kemas', 'pcs', $this->botol->kategori_id],
        [$baru->nama, $baru->nama_produk, $baru->tipe, $baru->satuan, $baru->kategori_id],
    );
    $this->assertSame(1, Produk::whereRaw('upper(sku) = ?', ['B10'])->count());
    $this->assertEquals(15, app(StokService::class)->saldo($baru->id, $this->pusat->id));
    $this->assertEquals(3647, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
    $this->saldoAwal->aktifkan($this->pusat->id);
}

public function test_lengkap_dimuat_dua_kali_tidak_menggandakan(): void
{
    $baris = "B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n";
    $this->muatLengkap($baris);
    $kartu = KartuStok::count();

    $this->assertSame([], $this->muatLengkap($baris)['barang_baru']);
    $this->assertSame(1, Produk::where('sku', 'B10')->count());
    $this->assertSame($kartu, KartuStok::count());
    $this->assertEquals(10, StokLokasi::sum('qty_sisa'));
}

public function test_lengkap_ditolak_seluruhnya_tanpa_menyimpan_apa_pun(): void
{
    $tanpaRak = Kategori::create(['nama' => 'Tanpa Rak']);
    Produk::create(['kategori_id' => $tanpaRak->id, 'sku' => 'NR-1', 'nama' => 'Bukan Rak', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
    $sebelum = [Produk::count(), KartuStok::count(), 0];

    $buruk = [
        'B11,01/11/2026,Botol,RB01-L01-B01,-1.944' => 'negatif',
        'B12,01/11/2026,,RB01-L01-B01,10' => 'nama barang kosong',
        str_repeat('K', 31).',01/11/2026,Botol,RB01-L01-B01,10' => '30 karakter',
        'B13,01/11/2026,'.str_repeat('n', 151).',RB01-L01-B01,10' => '150 karakter',
        "B14,01/11/2026,Botol \xE9,RB01-L01-B01,10" => 'UTF-8',
        ',01/11/2026,Botol,RB01-L01-B01,10' => 'kode barang kosong',
        'NR-1,01/11/2026,x,RB01-L01-B01,10' => 'bukan kategori',
    ];

    foreach ($buruk as $baris => $alasan) {
        $pesan = $this->ditolak(fn () => $this->muatLengkap("B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n{$baris}\n"));
        $this->assertStringContainsString('Baris 3', $pesan, $alasan);
        $this->assertStringContainsString($alasan, $pesan);
    }

    $this->assertSame($sebelum, [Produk::count(), KartuStok::count(), StokLokasi::count()]);
}

public function test_lengkap_butuh_kategori_rak_hanya_bila_ada_barang_baru(): void
{
    $tanpaRak = Kategori::create(['nama' => 'Tanpa Rak']);
    $file = $this->csv(self::JUDUL."B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n");

    foreach ([null, $tanpaRak->id] as $kategoriId) {
        $this->assertStringContainsString('kategori', $this->ditolak(fn () => $this->saldoAwal->muat($this->pusat->id, $file, null, true, $kategoriId)));
    }

    $lama = $this->csv(self::JUDUL."B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
    $this->assertSame(1, $this->saldoAwal->muat($this->pusat->id, $lama, null, true)['lot']);
}

// Penjaga perilaku lama: sudah lulus sebelum implementasi.
public function test_tanpa_mode_lengkap_stok_tidak_berubah(): void
{
    $this->stok(12);
    $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");

    $this->assertEquals(12, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: FAIL pada empat test `lengkap_*`; test penjaga lulus.

- [ ] **Step 3: Implementasi**

- Inject `StokService` ke constructor.
- Pembacaan file tetap di luar transaksi (test `memeriksa_ulang_status_aktif` bergantung pada itu). Pembaca tidak menulis apa pun.
- Kode dikelompokkan tanpa membedakan huruf besar/kecil. SKU barang baru = tulisan pada baris pertama kode itu; nama = `Nama Barang` terisi pertama untuk kode itu (kolom boleh tidak ada: `$data['nama barang'] ?? ''`).
- Mode lengkap, kode tak dikenal: alasan tolak baru, sebelum pemeriksaan lokasi/qty/tanggal: `kode barang kosong`; `kode atau nama barang bukan teks UTF-8 (simpan ulang sebagai CSV UTF-8)` (pesan tidak boleh memuat byte mentahnya); `kode barang lebih dari 30 karakter`; `nama barang kosong`; `nama barang lebih dari 150 karakter`.
- Ada barang baru tetapi `$kategoriId` null atau kategorinya tidak `dicatat_di_rak`: `ValidationException` pada `file`: `Pilih kategori barang baru yang "Dicatat di rak".`
- Dalam transaksi, setelah kunci gudang: `Produk::firstOrCreate(['sku' => $sku], [...])` untuk tiap barang baru (kiriman ganda tidak bentrok); `barang_baru` hanya berisi yang `wasRecentlyCreated`. Lalu buat lot.
- Mode lengkap saja: jumlahkan lot per `produk_id`, urutkan menurut id, panggil `setAbsolut($produkId, $gudangId, $jumlah, 'Saldo awal lokasi rak')`.
- Perbarui docblock kelas: stok gudang hanya diubah pada mode lengkap.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Services/Lokasi/SaldoAwalLokasiService.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git add app/Services/Lokasi/SaldoAwalLokasiService.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "feat: create missing items and set warehouse stock from opening balance file"
```

---

### Task 3: Form, izin, dan dokumentasi

**Files:**
- Modify: `app/Http/Controllers/GudangLokasiController.php` (`show`, `muat`)
- Modify: `resources/views/gudang/lokasi.blade.php`
- Modify: `DOKUMENTASI_FLOW_BISNIS.md` (bagian 5.12 butir 6 dan 8)
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Consumes: `muat()` lima argumen dari Task 2.
- Produces: field form `lengkap` (`1`) dan `kategori_id`; variabel view `bolehLengkap: bool`, `kategoriRak: Collection<Kategori>`.

- [ ] **Step 1: Tulis test yang gagal**

```php
private function unggahLengkap(): \Illuminate\Testing\TestResponse
{
    return $this->post(route('gudang.lokasi.muat', $this->pusat), [
        'file' => UploadedFile::fake()->createWithContent('saldo.csv', self::JUDUL."B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n"),
        'lengkap' => '1',
        'kategori_id' => $this->botol->kategori_id,
    ]);
}

public function test_mode_lengkap_lewat_halaman(): void
{
    $this->get(route('gudang.lokasi.show', $this->pusat))->assertSee('name="lengkap"', false)->assertSee('Kemasan Rak');

    $this->unggahLengkap()->assertSessionHas('success', 'Saldo awal dimuat: 1 lot, total 10 pcs. 1 barang baru: B10.');
}

public function test_mode_lengkap_butuh_izin_buat_barang_dan_opname(): void
{
    $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
    $this->actingAs($gudang);

    $this->get(route('gudang.lokasi.show', $this->pusat))->assertOk()->assertDontSee('name="lengkap"', false);
    $this->unggahLengkap()->assertForbidden();

    $gudang->givePermissionTo('stok.opname');
    $this->unggahLengkap()->assertForbidden();

    $this->assertFalse(Produk::where('sku', 'B10')->exists());
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: FAIL pada dua test baru.

- [ ] **Step 3: Implementasi**

- `bolehLengkap` = user `can('produk.bahan.create')` **dan** `can('stok.opname')`.
- `muat`: validasi `'lengkap' => ['nullable', 'boolean']`, `'kategori_id' => ['nullable', 'integer']`; `abort_if($request->boolean('lengkap') && ! bolehLengkap, 403)`. Pesan sukses ditambah ` {n} barang baru: {SKU, SKU}.` bila ada.
- View, hanya bila `$bolehLengkap`: checkbox `name="lengkap" value="1"` berlabel "Buat barang baru dan isi stok gudang dari file", select `name="kategori_id"` berlabel "Kategori barang baru" (opsi dari `$kategoriRak`, kosong di awal). Tanpa kategori rak, tampilkan "Centang \"Dicatat di rak\" pada kategori di Master Kategori dulu." Tanpa JavaScript.
- Subjudul kartu: sebut kolom `Kode Barang, Tanggal FIFO, Nama Barang, Lokasi, Sisa Stok FIFO`.
- Dokumentasi 5.12: butir 6 menjelaskan tanggal pengganti, mode lengkap, dan barang baru yang tidak terhapus saat muat ulang; butir 8 menambah izin mode lengkap.

- [ ] **Step 4: Jalankan semua pemeriksaan**

Run: `php artisan test --filter=Lokasi`
Expected: PASS (boleh 1 skip khusus PostgreSQL).

Run: `composer test`
Expected: hanya 3 gagal lama (`DesignSystemComponentsTest`, `RequestAndTransferHttpTest`, `TransferMonthlyWarehouseDefectDashboardTest`).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Http/Controllers/GudangLokasiController.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git add app/Http/Controllers/GudangLokasiController.php resources/views/gudang/lokasi.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "feat: expose complete opening balance mode on rack activation screen"
graphify update .
```
