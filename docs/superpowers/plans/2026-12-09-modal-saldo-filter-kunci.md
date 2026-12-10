# Empat Perbaikan Lokasi Rak Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Modal tetap terbuka saat ditolak, muat ulang saldo awal membersihkan stok sisanya, lokasi bisa dibedakan antar gudang, dan simpan bersamaan tidak memunculkan error.

**Architecture:** Empat perbaikan terpisah. Modal dibuka ulang dari `old('_modal')`; saldo awal menolkan lewat `StokService::setAbsolut`; kolom Gudang ditambahkan bersyarat; kunci advisory untuk nomor dan `DB::transaction(..., 3)` di transaksi terluar.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + Alpine, yajra DataTables, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-09-modal-saldo-filter-kunci-design.md`

## Global Constraints

- Teks UI dan identifier berbahasa Indonesia.
- Kode harus jalan di PostgreSQL dan SQLite. `Model::preventLazyLoading` aktif.
- Stok hanya diubah lewat `StokService`.
- Jangan mengunci lot lebih dulu di `TransferService::ship()`.
- Commit tanpa trailer `Co-Authored-By` atau atribusi lain. Jangan commit `DOKUMENTASI_DATABASE.md`. Jangan push.
- Kerja di branch `fix/modal-saldo-filter-kunci`.
- Full suite: `php -d memory_limit=1G vendor/bin/phpunit`; 3 gagal lama (`DesignSystemComponentsTest`, `RequestAndTransferHttpTest`, `TransferMonthlyWarehouseDefectDashboardTest`).
- Test khusus PostgreSQL dijalankan di server sementara: `initdb` di scratchpad, `pg_ctl` port 54329, lalu `DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=54329 DB_DATABASE=uji DB_USERNAME=postgres DB_PASSWORD= DB_URL=` di environment.

## Review Focus

- Kirim yang diulang setelah deadlock harus tetap menyimpan status `dikirim` dan memotong stok tepat sekali (Task 4).
- Stok yang sudah diubah opname atau transaksi lain setelah muat tidak boleh dinolkan (Task 2).
- Lot yang sudah habis atau di gudang tanpa akses saat modal Pindah dibuka ulang: halaman tetap tampil, tanpa modal (Task 1).
- Isian dari satu modal tidak boleh muncul di form lain yang memakai nama field sama, misalnya `alasan` (Task 1).
- `rak` atau `lokasi_id` milik gudang lain tertinggal di URL setelah ganti gudang: diabaikan, tabel tidak kosong (Task 3).

---

### Task 1: Modal tetap terbuka saat ditolak

**Files:**
- Create: `resources/views/partials/modal-error.blade.php`
- Modify: `bootstrap/app.php` (handler `DomainException`)
- Modify: `app/Http/Controllers/StokLokasiController.php` (`index`, `tombolPindah`)
- Modify: `app/Http/Controllers/LokasiRakController.php` (`data`: detail memuat `id`)
- Modify: `resources/views/stok/lokasi/index.blade.php`, `resources/views/transfers/_picking.blade.php`, `resources/views/lokasi-rak/index.blade.php`
- Test: `tests/Feature/Lokasi/ModalDitolakTest.php` (baru, `RefreshDatabase` + `SiapkanPicking`, `setUp` memanggil `siapkanRak()`)

**Interfaces:**
- Produces: field tersembunyi `_modal` bernilai `pindah`, `nonfifo-{transfer_item_id}`, `lokasi`, `import-lokasi`; `lokasi` juga mengirim `_lokasi_id` (kosong saat tambah). Elemen pesan bertanda `data-modal-error`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_modal_pindah_terbuka_lagi_dengan_isian_dan_pesan(): void
{
    $lot = $this->isi($this->binA, 10);
    $url = route('stok.lokasi.index', ['tab' => 'fifo']);

    $this->get($url)->assertSee('pindahOpen: false', false)->assertDontSee('data-modal-error', false);

    $this->followingRedirects()->from($url)->post(route('stok.lokasi.pindah'), [
        '_modal' => 'pindah',
        'stok_lokasi_id' => $lot->id,
        'tujuan' => [['lokasi_id' => $this->binB->id, 'qty' => 999]],
        'catatan' => 'catatan uji pindah',
    ])->assertSee('pindahOpen: true', false)
        ->assertSee('data-modal-error', false)
        ->assertSee('value="catatan uji pindah"', false);
}

public function test_lot_habis_tidak_membuka_modal(): void
{
    $lot = $this->isi($this->binA, 10);
    $lot->update(['qty_sisa' => 0]);

    $this->withSession(['_old_input' => ['_modal' => 'pindah', 'stok_lokasi_id' => $lot->id]])
        ->get(route('stok.lokasi.index', ['tab' => 'fifo']))
        ->assertOk()->assertSee('pindahOpen: false', false);
}

public function test_modal_non_fifo_terbuka_lagi_hanya_untuk_itemnya(): void
{
    $lot = $this->isi($this->binA, 10);
    $transfer = $this->transfer([[$this->botol->id, 5]]);
    $item = $transfer->items->first();
    $url = route('transfers.show', $transfer);

    $respons = $this->followingRedirects()->from($url)->put(route('transfers.picking.item', [$transfer, $item]), [
        '_modal' => "nonfifo-{$item->id}",
        'metode' => 'non_fifo',
        'ambil' => [$lot->id => 999],
        'alasan' => 'alasan uji non fifo',
    ]);

    $respons->assertSee('buka: true', false)
        ->assertSee('data-modal-error', false)
        ->assertSee('value="999"', false);
    // Form Simpan Qty juga punya field `alasan`; isiannya tidak boleh ikut terisi.
    $this->assertSame(1, substr_count($respons->getContent(), 'value="alasan uji non fifo"'));
}

public function test_modal_lokasi_dan_import_terbuka_lagi(): void
{
    $url = route('lokasi-rak.index', ['gudang_id' => $this->pusat->id]);

    // Kode RB01-L01-B01 sudah dipakai binA.
    $this->followingRedirects()->from($url)->post(route('lokasi-rak.store'), [
        '_modal' => 'lokasi', 'gudang_id' => $this->pusat->id,
        'rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan',
    ])->assertSee('formOpen: true', false)->assertSee('data-modal-error', false);

    $this->followingRedirects()->from($url)->post(route('lokasi-rak.import'), [
        '_modal' => 'import-lokasi', 'gudang_id' => $this->pusat->id,
        'file' => UploadedFile::fake()->createWithContent('lokasi.csv', "salah\nx\n"),
    ])->assertSee('importOpen: true', false)->assertSee('data-modal-error', false);
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=ModalDitolakTest`
Expected: FAIL (string `pindahOpen: true`, `buka: true`, `formOpen: true` tidak ada).

- [ ] **Step 3: Implementasi**

- Handler `DomainException`: `back()->withInput($request->except(['password', 'password_confirmation', 'current_password']))->with(...)`.
- `partials/modal-error.blade.php`: kotak `role="alert" data-modal-error` berisi `$errors->all()` dan `session('error')`; tidak dirender bila kosong. Di-`@include` hanya di dalam modal yang dibuka ulang.
- Setiap `old()` dibaca hanya bila `old('_modal')` cocok.
- Pindah: ekstrak `detailLot(StokLokasi $lot): array` dari `tombolPindah`. `index` mengirim `lotLama` = lot dari `$this->query->stokFifo($ids)->where('stok_lokasi.id', old('stok_lokasi_id'))->first()` (null bila habis atau tanpa akses). x-data: `pindahOpen: @js((bool) $lotLama)`, `lot`, `tujuan` dari `old('tujuan')`. Opsi lokasi tujuan diberi `:selected="l.id == baris.lokasi_id"` karena opsinya dirender setelah `x-model`.
- NON FIFO: `x-data="{ buka: @js($dibuka) }"`; `ambil[...]` dan `alasan` memakai `old()` bila `$dibuka`.
- Lokasi: `formOpen: @js(old('_modal') === 'lokasi')`, `importOpen` serupa. `form` awal diisi dari `old()` bila dibuka ulang, `url` = `route('lokasi-rak.update', (int) old('_lokasi_id'))` bila `_lokasi_id` terisi. Kirim `<input type="hidden" name="_lokasi_id" :value="form.id">`; tombol Tambah harus mengosongkan `id`.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test --filter=ModalDitolakTest` lalu `php artisan test --filter=Lokasi`
Expected: PASS.

- [ ] **Step 5: Cek di browser**

Jalankan aplikasi sementara (`php artisan serve --no-reload` dengan SQLite file sementara di scratchpad, port selain 8000) dan Chrome headless. Tolak sekali modal Pindah (qty melebihi lot dicadangkan atau lokasi tujuan nonaktif): modal terbuka, lokasi tujuan dan qty terisi kembali, tombol Batal menutupnya. Ulangi untuk Edit Lokasi.
Expected: tidak ada error di console. Jika Chrome tidak tersedia, catat sebagai belum diverifikasi.

- [ ] **Step 6: Commit**

```bash
vendor/bin/pint bootstrap/app.php app/Http/Controllers/StokLokasiController.php app/Http/Controllers/LokasiRakController.php tests/Feature/Lokasi/ModalDitolakTest.php
git add bootstrap/app.php app/Http/Controllers/StokLokasiController.php app/Http/Controllers/LokasiRakController.php resources/views/partials/modal-error.blade.php resources/views/stok/lokasi/index.blade.php resources/views/transfers/_picking.blade.php resources/views/lokasi-rak/index.blade.php tests/Feature/Lokasi/ModalDitolakTest.php
git commit -m "fix: reopen rack modals with input and message after rejection"
```

---

### Task 2: Muat ulang menolkan stok yang dihapus dari file

**Files:**
- Modify: `app/Services/Lokasi/SaldoAwalLokasiService.php`, `app/Http/Controllers/GudangLokasiController.php`, `resources/views/gudang/lokasi.blade.php`, `DOKUMENTASI_FLOW_BISNIS.md` (5.12 butir 6)
- Test: `tests/Feature/Lokasi/SaldoAwalLokasiTest.php`

**Interfaces:**
- Produces: hasil `muat()` mendapat kunci `dinolkan: array<int, string>` (SKU, urut).

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_muat_ulang_lengkap_menolkan_stok_yang_dihapus_dari_file(): void
{
    $this->muatLengkap("B-1O,01/11/2026,Salah,RB01-L01-B01,10\n");

    $hasil = $this->muatLengkap("B-10,01/11/2026,Benar,RB01-L01-B01,10\n");

    $this->assertSame(['B-1O'], $hasil['dinolkan']);
    $salah = Produk::where('sku', 'B-1O')->firstOrFail();
    $this->assertEquals(0, app(StokService::class)->saldo($salah->id, $this->pusat->id));
    $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
}

public function test_stok_yang_diubah_transaksi_lain_tidak_dinolkan(): void
{
    $this->muatLengkap("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB10,01/11/2026,Botol,RB01-L01-B02,5\n");
    $this->stok(12);

    $this->assertSame([], $this->muatLengkap("B10,01/11/2026,Botol,RB01-L01-B02,5\n")['dinolkan']);
    $this->assertEquals(12, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
}

public function test_stok_yang_tidak_berasal_dari_saldo_awal_tidak_dinolkan(): void
{
    $this->stok(10);
    $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");

    $this->assertSame([], $this->muatLengkap("B10,01/11/2026,Botol,RB01-L01-B01,5\n")['dinolkan']);
    // Muat tanpa mode lengkap tidak pernah mengubah stok.
    $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
    $this->assertEquals(5, app(StokService::class)->saldo(Produk::where('sku', 'B10')->value('id'), $this->pusat->id));
    $this->assertEquals(10, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
}
```

Ubah juga: harapan array di `test_tanggal_pengganti_hanya_mengisi_sel_tanggal_yang_kosong` mendapat `'dinolkan' => []`; `test_halaman_menjelaskan_...` mengharapkan `Muat ulang menolkan stok barang` menggantikan kalimat lama tentang Stock Opname.

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: FAIL (kunci `dinolkan` tidak ada, teks halaman lama).

- [ ] **Step 3: Implementasi**

- Konstanta `CATATAN_STOK = 'Saldo awal lokasi rak'`.
- Dalam transaksi, sebelum lot lama dihapus: ambil `produk_id` unik dari lot gudang itu dengan `sumber_tipe = 'saldo_awal'`.
- Mode lengkap: untuk yang tidak ada di file baru (urut id), periksa `KartuStok` terakhir barang itu di gudang itu (`orderByDesc('created_at')->orderByDesc('id')`); bila `catatan` sama dengan konstanta dan saldo bukan 0, `setAbsolut(..., 0, self::CATATAN_STOK)` dan catat SKU.
- Pesan sukses ditambah ` Stok {n} barang yang tidak ada lagi di file dinolkan: {SKU, SKU}.`
- Paragraf petunjuk di view: `Muat ulang menolkan stok barang yang sudah tidak ada di file, bila stoknya terakhir diubah oleh saldo awal. Barang yang salah ketik tetap ada; nonaktifkan di Master Produk.` Perbarui 5.12 dengan aturan yang sama.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test --filter=SaldoAwalLokasiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Services/Lokasi/SaldoAwalLokasiService.php app/Http/Controllers/GudangLokasiController.php tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git add app/Services/Lokasi/SaldoAwalLokasiService.php app/Http/Controllers/GudangLokasiController.php resources/views/gudang/lokasi.blade.php DOKUMENTASI_FLOW_BISNIS.md tests/Feature/Lokasi/SaldoAwalLokasiTest.php
git commit -m "fix: zero stock left by an earlier opening balance load"
```

---

### Task 3: Gudang terlihat pada "Semua Gudang"

**Files:**
- Modify: `app/Services/Lokasi/LokasiQuery.php` (tiga query memilih `gudang.nama as nama_gudang`; `stokPerLokasi` juga `groupBy`), `app/Http/Controllers/StokLokasiController.php`, `resources/views/stok/lokasi/index.blade.php`
- Test: `tests/Feature/Lokasi/SemuaGudangTest.php` (baru, `RefreshDatabase` + `SiapkanRak`)

**Interfaces:**
- Produces: `StokLokasiController::kolom(string $tab, Request $request): array` = `KOLOM[$tab]`, diawali `'gudang' => 'Gudang'` bila `gudang_id` kosong dan gudang berlokasi rak yang bisa diakses lebih dari satu. Dipakai `index`, `data`, `export`.

- [ ] **Step 1: Tulis test yang gagal**

```php
public function test_semua_gudang_menampilkan_gudang(): void
{
    $lain = Gudang::where('kode', '!=', 'GD-PUSAT')->firstOrFail();
    $lain->forceFill(['pakai_lokasi_rak' => true])->save();
    LokasiRak::create(['gudang_id' => $lain->id, 'kode' => 'RB09-L01-B01', 'rak' => 'RB09', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => true]);
    $this->isi($this->binA, 10);
    $this->isi($this->rcv, 3);

    foreach (['lokasi', 'fifo', 'belum', 'mutasi'] as $tab) {
        $baris = collect($this->getJson(route('stok.lokasi.data', ['tab' => $tab]))->assertOk()->json('data'));
        $this->assertTrue($baris->contains('gudang', $this->pusat->nama), $tab);
    }

    $this->get(route('stok.lokasi.index'))->assertSee('RB01-L01-B01 — '.$this->pusat->nama);
    $this->assertStringContainsString('Gudang;', $this->get(route('stok.lokasi.export', ['tab' => 'fifo']))->streamedContent());

    $pusat = ['tab' => 'fifo', 'gudang_id' => $this->pusat->id];
    $this->assertArrayNotHasKey('gudang', $this->getJson(route('stok.lokasi.data', $pusat))->json('data.0'));
    $this->get(route('stok.lokasi.index', $pusat))->assertDontSee('<option value="RB09"', false);
    // Rak milik gudang lain yang tertinggal di URL diabaikan.
    $this->assertNotEmpty($this->getJson(route('stok.lokasi.data', $pusat + ['rak' => 'RB09']))->json('data'));
}

public function test_satu_gudang_rak_tanpa_kolom_gudang(): void
{
    $this->isi($this->binA, 10);

    $this->assertArrayNotHasKey('gudang', $this->getJson(route('stok.lokasi.data', ['tab' => 'fifo']))->json('data.0'));
}
```

- [ ] **Step 2: Jalankan, pastikan gagal**

Run: `php artisan test --filter=SemuaGudangTest`
Expected: test pertama FAIL; test kedua sudah lulus (penjaga).

- [ ] **Step 3: Implementasi**

- `nilai()`: `'gudang' => (string) $baris->nama_gudang`.
- `filter()`: `rak` diabaikan bila `gudang_id` terisi dan gudang itu tidak punya rak tersebut (pola yang sama dengan `lokasi_id`).
- View: pilihan Rak dari lokasi gudang terpilih; pilihan Lokasi berlabel `{kode} — {nama gudang}` hanya pada kondisi kolom Gudang.

- [ ] **Step 4: Jalankan, pastikan lulus**

Run: `php artisan test --filter=Lokasi`
Expected: PASS. Ulangi `--filter=SemuaGudangTest` di PostgreSQL (groupBy). Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Services/Lokasi/LokasiQuery.php app/Http/Controllers/StokLokasiController.php tests/Feature/Lokasi/SemuaGudangTest.php
git add app/Services/Lokasi/LokasiQuery.php app/Http/Controllers/StokLokasiController.php resources/views/stok/lokasi/index.blade.php tests/Feature/Lokasi/SemuaGudangTest.php
git commit -m "fix: show warehouse when rack screens list all warehouses"
```

---

### Task 4: Nomor antre dan ulang saat deadlock

**Files:**
- Create: `app/Support/KunciNomor.php`
- Modify: `app/Services/TransferService.php` (`nextNoTransaksi`, `create`, `ship`), `app/Services/Picking/PickingListService.php` (`buat`, `nomorBerikut`), `app/Http/Controllers/TransferController.php` (`store`), `app/Http/Controllers/BatchController.php` (transaksi kirim hasil batch, sekitar baris 1038)
- Test: `tests/Feature/Lokasi/SimpanBersamaanTest.php` (baru; `DatabaseMigrations` + `SiapkanPicking`, `setUp` dilewati di luar PostgreSQL seperti `KunciGudangPickingTest`)

**Interfaces:**
- Produces: `App\Support\KunciNomor::ambil(string $awalan): void` — `pg_advisory_xact_lock(hashtext(?))` bila driver `pgsql`, selain itu tidak berbuat apa-apa. Dipanggil di dalam transaksi sebelum membaca nomor terakhir.

- [ ] **Step 1: Tulis test yang gagal**

```php
/** Meniru deadlock PostgreSQL pada penyimpanan pertama. */
private function deadlockSekali(string $model): void
{
    $sudah = false;
    $model::creating(function () use (&$sudah) {
        if (! $sudah) {
            $sudah = true;
            throw new \PDOException('SQLSTATE[40P01]: deadlock detected');
        }
    });
}

public function test_nomor_transfer_dan_picking_diantrekan(): void
{
    $this->siapkanRak();
    $this->isi($this->binA, 10);
    config(['database.connections.kedua' => config('database.connections.pgsql')]);

    DB::beginTransaction();
    try {
        $this->transfer([[$this->botol->id, 5]]);

        foreach (['TRF-', 'PL-'] as $jenis) {
            $hasil = DB::connection('kedua')->selectOne('select pg_try_advisory_xact_lock(hashtext(?)) as bebas', [$jenis.date('Ym').'-']);
            $this->assertFalse((bool) $hasil->bebas, $jenis);
        }
    } finally {
        DB::rollBack();
        DB::purge('kedua');
    }
}

public function test_kirim_diulang_tanpa_memotong_stok_dua_kali(): void
{
    $this->siapkanRak();
    $this->isi($this->binA, 10);
    $transfer = $this->transfer([[$this->botol->id, 5]]);
    app(PickingListService::class)->siapAmbil($transfer->pickingList);
    $this->deadlockSekali(KartuStok::class);

    app(TransferService::class)->ship($transfer, auth()->user());

    $this->assertSame('dikirim', $transfer->status);
    $this->assertSame('dikirim', $transfer->fresh()->status);
    $this->assertEquals(5, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    $this->assertSame(1, KartuStok::where('referensi_tipe', 'transfer')->count());
}

public function test_buat_picking_diulang(): void
{
    $this->siapkanRak();
    $this->isi($this->binA, 10);
    $transfer = $this->transfer([[$this->botol->id, 5]]);
    $transfer->pickingList->items()->delete();
    $transfer->pickingList->delete();
    $this->deadlockSekali(PickingList::class);

    $this->assertNotNull(app(PickingListService::class)->buat($transfer));
    $this->assertSame(1, PickingList::count());
}

public function test_simpan_transfer_dari_form_diulang(): void
{
    $this->siapkanRak();
    $this->isi($this->binA, 10);
    $this->deadlockSekali(PickingList::class);

    $this->post(route('transfers.store'), [
        'jenis' => 'pemenuhan_request_bahan',
        'gudang_asal_id' => $this->pusat->id,
        'gudang_tujuan_id' => $this->ops()->id,
        'action' => 'save_draft',
        'items' => [['produk_id' => $this->botol->id, 'qty_dikirim' => 5]],
    ])->assertSessionHas('success');

    $this->assertSame([1, 1], [Transfer::count(), PickingList::count()]);
}
```

- [ ] **Step 2: Jalankan di PostgreSQL, pastikan gagal**

Run: `php -d memory_limit=1G vendor/bin/phpunit --filter=SimpanBersamaanTest` dengan environment PostgreSQL (Global Constraints).
Expected: FAIL — kunci nomor bebas, dan `deadlock detected` tidak diulang.

- [ ] **Step 3: Implementasi**

- `KunciNomor::ambil` dipanggil di `nextNoTransaksi()` dan `nomorBerikut()` dengan awalan masing-masing.
- Percobaan 3 kali di transaksi **terluar**: `ship()` dan `PickingListService::buat()` (`DB::transaction(..., 3)`), `create()` sama; `TransferController::store` mengganti `beginTransaction/commit/rollBack` dengan `DB::transaction(closure, 3)` dan mempertahankan perilaku dua blok `catch`; `BatchController` menambah argumen `3`.
- `ship()` harus meng-`update` model `$locked`, bukan `$transfer` milik pemanggil: setelah rollback, model pemanggil masih menganggap statusnya `dikirim` dan percobaan kedua tidak menyimpannya. Setelah transaksi, `$transfer->setRawAttributes($locked->getAttributes(), true)`.
- Periksa setiap closure yang diulang: tidak boleh mengubah model di luar closure atau menambah ke array luar.

- [ ] **Step 4: Jalankan semua pemeriksaan**

Run: `--filter=SimpanBersamaanTest` dan `--filter=Lokasi` di PostgreSQL.
Expected: PASS semua.

Run: `php -d memory_limit=1G vendor/bin/phpunit`
Expected: hanya 3 gagal lama; `SimpanBersamaanTest` dan `KunciGudangPickingTest` skip.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint app/Support/KunciNomor.php app/Services/Picking/PickingListService.php tests/Feature/Lokasi/SimpanBersamaanTest.php
git add app/Support/KunciNomor.php app/Services/TransferService.php app/Services/Picking/PickingListService.php app/Http/Controllers/TransferController.php app/Http/Controllers/BatchController.php tests/Feature/Lokasi/SimpanBersamaanTest.php
git commit -m "fix: queue document numbers and retry transfer saves on deadlock"
graphify update .
```
