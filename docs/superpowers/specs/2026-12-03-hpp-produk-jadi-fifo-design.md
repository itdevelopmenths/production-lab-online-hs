# HPP Produk Jadi: snapshot per batch + lapisan FIFO

Tanggal: 2026-12-03 · Ukuran: proyek

## Intent

HPP produk jadi di sistem sekarang tidak tersimpan. Layar Stok & Mutasi
(`StokController`, `StokService::resolveHppMap`) menghitung HPP produk jadi langsung
dari BOM × rata-rata HPP bahan saat ini, dan Nilai Stok = qty × HPP itu. Akibatnya angka
produk jadi berubah setiap ada PO bahan baru, dan tidak ada jawaban atas pertanyaan
"berapa biaya produksi batch ini waktu itu?".

Tujuan: tim punya acuan HPP produk jadi yang **dikunci per batch produksi** (HPP saat
produksi, tidak ikut bergeser), dan stok yang keluar mengurangi batch **tertua dulu (FIFO)**.
Angka ini dipakai sebagai acuan menentukan harga jual. Penjualan dan penetapan harga ada
di sistem lain; untuk sementara angka HPP hanya **dilihat manual** di sistem ini.

## Goals

- Setiap batch yang Selesai menghasilkan HPP snapshot per unit untuk tiap produk jadi
  luarannya. Nilainya tidak berubah setelah dibuat.
- Menu baru "HPP Produk Jadi":
  - Halaman 1: daftar produk jadi dengan total stok (semua gudang) dan **HPP Acuan**
    (rata-rata tertimbang sisa stok, lihat Design).
  - Detail produk: riwayat produksi (tanggal produksi, kode batch, stok hasil produksi,
    sisa, HPP snapshot, gudang) dan riwayat keluar (tanggal, referensi transfer/mutasi, qty,
    batch dan HPP yang terpakai menurut FIFO).
- Stok produk jadi yang keluar dari sebuah gudang mengurangi lapisan batch tertua di
  gudang itu. Lapisan ikut berpindah bersama transfer sehingga HPP dan batch asal terbawa
  ke gudang tujuan.
- Stok produk jadi yang sudah ada saat rilis tetap punya HPP (saldo awal).

## Non-goals

- Modul penjualan, penetapan harga jual, API/ekspor ke sistem harga jual. Struktur data
  dibuat supaya API bisa ditambah nanti, tetapi tidak dibangun sekarang.
- Mengubah layar Stok & Mutasi: kolom HPP dan Nilai Stok produk jadi di sana **tidak
  berubah** (tetap HPP BOM saat ini, 4 desimal dikali qty, bulatkan 2 desimal di akhir).
- FIFO untuk bahan baku dan kemasan. Hanya produk bertipe `produk_jadi`.
- Merekonstruksi riwayat lapisan dari batch lama. Batch yang sudah selesai sebelum rilis
  tidak mendapat snapshot.
- Perubahan di halaman detail batch, laporan, atau dashboard.

## Anti-goals

- Snapshot yang berubah diam-diam (karena harga bahan naik, BOM diedit, atau data dikoreksi
  belakangan).
- Sisa lapisan negatif, atau jumlah sisa lapisan yang menyimpang dari saldo `stok`.
- Biaya yang tampak lengkap padahal ada bahan tanpa harga (hindari biaya 0 yang diam-diam).
- Fitur ini memblokir pergerakan stok yang sebelumnya boleh jalan.

## Constraints

- Semua mutasi stok sudah lewat `StokService::post` dalam transaksi dengan `lockForUpdate`
  pada baris `stok`. Lapisan harus diubah di transaksi dan kunci yang sama.
- Tidak boleh update `stok`/`kartu_stok` langsung (aturan proyek). Lapisan adalah data
  turunan tambahan, bukan pengganti `kartu_stok`.
- Produksi PostgreSQL, test SQLite in-memory: migrasi dan query harus portabel.
- `Model::preventLazyLoading` aktif di test: eager-load semua relasi yang dipakai view.
- Galat bisnis memakai subclass `App\Exceptions\DomainException`.
- Presisi: HPP disimpan 4 desimal, dikali qty tanpa dibulatkan, dibulatkan 2 desimal hanya
  pada nilai rupiah akhir (konsisten dengan keputusan Nilai Stok sebelumnya).
- Hak akses: permission baru dan scope gudang yang sama dengan Stok (`LocationScopeService`).
- Titik masuk stok produk jadi yang ada sekarang: `BatchController::complete` (hasil batch,
  masuk ke gudang operasional), `TransferService::receive` (hanya `qty_baik`),
  `TransferService::executeCancellation` (stok kembali ke gudang asal bila batal saat
  In Transit), `StokController` mutasi manual dan opname (`setAbsolut`). Titik keluar:
  `TransferService::ship`, mutasi manual keluar, opname selisih negatif.

## Approaches

- **A. Tabel lapisan biaya per gudang yang terhubung ke `StokService` (dipilih).**
  `stok_lapisan` (satu baris per batch per gudang) + `stok_lapisan_pemakaian` (riwayat
  keluar). Eksak, bisa diaudit, sesuai posisi fisik barang. Menyentuh jalur stok inti,
  sehingga butuh test ketat dan saldo awal.
- B. Hitung FIFO dari `kartu_stok` saat halaman dibuka. Ditolak: kartu stok tidak mencatat
  batch asal, penelusuran lewat transfer, mutasi manual, dan opname rapuh dan lambat.
- C. Satu sisa stok per batch secara global, tanpa gudang. Ditolak: keluar dari gudang X
  bisa menghabiskan batch yang fisiknya ada di gudang Y.

Angka HPP Acuan yang dipilih pengguna: **rata-rata tertimbang dari sisa stok** (opsi 3),
dibanding HPP batch terakhir atau HPP lapisan tertua yang tersisa.

## Design

### Data

- `batch_produksi_outputs.hpp_snapshot` (decimal 18,4, nullable): HPP per unit hasil baik
  untuk output itu. Diisi saat batch Selesai, tidak pernah diubah sesudahnya.
- `alokasi_bahan.hpp_satuan` (decimal 18,4, nullable): HPP bahan saat Release, diisi pada
  `BatchController::release` dari `StokService::resolveHppMap`.
- `batch_produksi`: `biaya_bahan_resep`, `biaya_bahan_tambahan`, `biaya_lengkap` (boolean,
  false bila ada bahan yang HPP-nya 0 saat dihitung), `biaya_estimasi` (boolean, true bila
  HPP bahan bukan HPP saat Release; lihat Saldo awal dan migrasi). Nama kolom adalah usulan.
- `stok_lapisan`: `seq` (bigIncrements, kunci urutan FIFO), `produk_id`, `gudang_id`,
  `batch_id` (nullable untuk saldo awal/penyesuaian), `sumber` (`batch`, `transfer`,
  `saldo_awal`, `penyesuaian`), `tanggal_produksi`, `qty_awal`, `qty_sisa`, `hpp_satuan`.
  Urutan FIFO: `tanggal_produksi`, lalu `seq`. `qty_sisa` tidak boleh negatif.
- `stok_lapisan_pemakaian`: `lapisan_id`, `kartu_stok_id`, `qty`, `hpp_satuan`; plus
  `transfer_item_id` nullable agar lapisan yang dikonsumsi saat kirim bisa diteruskan saat
  terima atau dikembalikan saat batal.

### Biaya batch dan snapshot

1. **Release:** simpan `alokasi_bahan.hpp_satuan` per bahan resep (HPP bahan saat itu).
2. **Selesai:** hitung
   `biaya_bahan_resep = Σ qty_dialokasikan × hpp_satuan` dan
   `biaya_bahan_tambahan = Σ qty bahan tambahan diterima × HPP bahan saat Selesai`.
   Bahan tambahan = Request Bahan yang dibuat lewat `BatchController::adjustBahan`
   (penguapan, tumpah, susut, dll.), diterima lewat transfer `pemenuhan_request_bahan`
   berstatus `selesai`. Asumsi: seluruh bahan tambahan itu terpakai oleh batch tersebut.
   Request Bahan biasa (menutup kekurangan bahan resep) **tidak** dihitung dua kali.
3. `biaya_total = biaya_bahan_resep + biaya_bahan_tambahan`, dibagi `Σ qty_baik` batch;
   biaya barang rusak otomatis ditanggung unit baik.
4. Batch dengan beberapa output: `biaya_total` dibagi antar output sebanding dengan biaya
   standar BOM-nya (`qty_rencana × Σ qty_per_unit × hpp_satuan bahan`); lalu per output
   `hpp_snapshot = bagian_biaya ÷ qty_baik_output`. Output dengan `qty_baik = 0` tidak
   membuat lapisan, dan bagian biayanya dibebankan ke output lain secara proporsional.
5. Bila ada bahan dengan HPP 0, `biaya_lengkap = false` dan peringatan tampil di menu baru.

### Lapisan dan FIFO (di `StokService::post`, hanya untuk `produk_jadi`)

- **Masuk dari batch** (`referensi_tipe = batch_produksi`): buat lapisan di gudang tujuan
  dengan `hpp_snapshot` output itu.
- **Keluar** (`out`): ambil dari lapisan gudang itu mulai yang tertua (`lockForUpdate`),
  kurangi `qty_sisa`, catat `stok_lapisan_pemakaian`.
- **Transfer kirim:** konsumsi FIFO di gudang asal dan tautkan pemakaian ke item transfer.
  Barang In Transit tidak berada di lapisan gudang mana pun.
- **Transfer terima:** buat lapisan baru di gudang tujuan dari pemakaian item itu, dengan
  batch, HPP, dan `tanggal_produksi` asli (urutan FIFO tetap terjaga setelah berpindah) dan
  `qty` = `qty_baik`, dibagi proporsional komposisi lapisan yang dikonsumsi
  (`qty_baik ÷ qty_dikirim`). Biaya unit rusak hilang bersama unitnya.
- **Transfer batal saat In Transit:** pulihkan `qty_sisa` lapisan asal dari pemakaian itu.
- **Mutasi manual masuk / opname surplus:** lapisan `penyesuaian` dengan HPP = rata-rata
  tertimbang sisa lapisan gudang itu; bila gudang itu kosong, HPP BOM saat ini.
- **Mutasi manual keluar / opname negatif:** FIFO biasa.

Invarian: untuk tiap (produk jadi, gudang), `Σ qty_sisa` = `stok.qty_saat_ini`. Sebuah
perintah rekonsiliasi (`artisan`) melaporkan selisih.

### HPP Acuan dan menu

- `HPP Acuan = Σ(qty_sisa × hpp_satuan) ÷ Σ qty_sisa` untuk satu produk di semua gudang
  yang boleh dilihat pengguna. Tampil 2 desimal, dihitung dari 4 desimal.
- Menu baru di grup Stok pada navigasi. Halaman daftar memakai DataTables server-side
  (route `data` di samping route resource), detail memuat dua tabel: riwayat produksi dan
  riwayat keluar.
- Permission baru (usulan nama `stok.hpp_produk_jadi.view`) didaftarkan di
  `PermissionCatalogService` **dan** `PermissionSeeder`. Default: hanya Manager (bypass lewat
  `Gate::before`); role lain lewat matriks role. Data dibatasi gudang yang boleh diakses
  pengguna.

### Saldo awal dan migrasi

- Migrasi membuat tabel/kolom baru lalu, di migrasi yang sama, membuat satu lapisan
  `saldo_awal` per (produk jadi, gudang) yang saldonya > 0, dengan `hpp_satuan` dari
  `resolveHppMap` (HPP BOM saat migrasi) dan `tanggal_produksi` = hari migrasi. Idempotent.
- Transfer yang sedang In Transit saat rilis tidak punya pemakaian lapisan: saat diterima,
  buat lapisan `saldo_awal` di tujuan dengan HPP BOM saat itu. Bila transfer semacam itu
  **dibatalkan**, stok kembali ke gudang asal sebagai lapisan `saldo_awal` dengan HPP BOM
  saat pembatalan.
- Batch yang sudah berstatus Release saat rilis: migrasi mengisi `alokasi_bahan.hpp_satuan`
  dari `resolveHppMap` saat migrasi dan menandai batch itu `biaya_estimasi = true`, karena
  HPP bahan bukan HPP saat Release sesungguhnya. `BatchController::complete` tidak boleh
  gagal karena `hpp_satuan` kosong: bila masih null (data tak terduga), pakai
  `resolveHppMap` saat Selesai dan tandai `biaya_estimasi = true`. Menu baru menampilkan
  tanda "estimasi" pada batch tersebut.

### Rilis

- Tanpa feature flag runtime. Migrasi (tabel, kolom, saldo awal, backfill batch Release) dan
  hook `StokService` dirilis bersamaan. Logika lapisan berjalan di transaksi yang sama
  dengan mutasi stok, sehingga galat membatalkan stok dan lapisan sekaligus dan invarian
  tetap terjaga. Rollback = deploy ulang image sebelumnya (migrasi `down` menghapus tabel
  lapisan).

## Dibiarkan ke builder

- Nama kolom/tabel final, indeks, dan susunan service (usulan: `LapisanBiayaService` yang
  dipanggil `StokService::post`).
- Cara tepat menandai Request Bahan sebagai "bahan tambahan". Saat ini hanya terlacak lewat
  audit `adjust_bahan` (`metadata.request_id`); disarankan menambah penanda eksplisit pada
  `requests` mulai sekarang dan memakai audit hanya untuk data lama.
- Perilaku gudang `allow_negative_stock = true` ketika keluar melebihi total lapisan:
  jangan memblokir, jangan buat `qty_sisa` negatif, tandai sisa yang tidak bertautan
  lapisan untuk rekonsiliasi.
- Transfer kirim tanpa gudang asal (`gudang_asal_id` null): tentukan sumber lapisan
  (kemungkinan dari snapshot output batch referensi).
- Tampilan, tata letak, dan kolom tambahan di kedua halaman, mengikuti komponen yang ada
  (`x-page-header`, `x-card class="tbl-modern"`, DataTables).
- Strategi test: FIFO multi-lapisan, transfer penuh/sebagian rusak/batal, saldo awal,
  presisi 4 desimal, scope gudang, permission, dan invarian lapisan = saldo.

## Risiko yang sudah diketahui

- Rilis menyentuh jalur stok inti dan tanpa feature flag (lihat Rilis): mitigasinya uji
  berlapis (lihat strategi test), migrasi saldo awal yang atomik dengan hook, dan perintah
  rekonsiliasi yang dijalankan setelah deploy.
- Snapshot bergantung pada kelengkapan HPP bahan saat Release; bahan tanpa harga membuat
  `biaya_lengkap = false` dan angkanya tidak mewakili biaya penuh.
- Asumsi "semua bahan tambahan terpakai batch" bisa melebihkan biaya batch bila ada bahan
  tambahan yang tersisa di gudang operasional.
