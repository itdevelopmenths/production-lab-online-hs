# Desain: Modul Lokasi Rak (bagian C)

Tanggal: 2026-12-08. Status: disetujui user.

Sumber: PRD "Modul Lokasi Penyimpanan Rak & Picking List FIFO" v1.0 (selanjutnya "PRD") dan lima CSV spreadsheet "Monitoring Rak Gudang". Dokumen ini hanya mengatur bagian C. Picking List (bagian D) punya desain sendiri sesudahnya.

Tanda **(usulan)** berarti keputusan yang saya isi sendiri karena PRD tidak mengaturnya atau saya menyimpang darinya.

## 1. Tujuan

Gudang Bahan Baku Pusat hanya tahu stok per gudang. Posisi rak dan urutan FIFO dikelola di spreadsheet. Modul ini memindahkan pencatatan rak ke SC Online, sehingga angka rak selalu sama dengan stok gudang.

**Berhasil bila:** untuk setiap barang rak di gudang berlokasi, jumlah semua lot sama dengan `stok.qty_saat_ini`, dan spreadsheet tidak diperlukan lagi untuk posisi barang.

**Gagal bila:** angka rak bisa selisih dari stok gudang, atau barang yang tidak memakai rak (oil, alkohol) ikut berubah perilakunya.

**Di luar cakupan:** Picking List, qty dicadangkan, pengisian otomatis gudang pada Request Bahan (semua bagian D); kapasitas bin; stock opname per bin; barcode; HPP; perbaikan kartu Dashboard lama yang membaca `request_transfers`.

## 2. Keputusan user

1. Rak hanya untuk barang yang memang ditaruh di rak, ditandai per kategori. Ini menyimpang dari PRD BR-L01, yang mewajibkan semua SKU.
2. Pencatatan rak menempel pada pencatatan stok. Barang rak yang keluar tanpa info lokasi ditolak.
3. C dikerjakan dulu, D menyusul.

## 3. Pendekatan

| Pendekatan | Untung | Rugi | Hasil |
|---|---|---|---|
| A. `LokasiService` dipanggil dari `StokService::post`; barang keluar wajib membawa lokasi | Angka rak tidak bisa selisih | Aktivasi menunggu Picking List | **Dipilih** |
| B. Sama, tetapi sistem memilih lot terlama sendiri | Bisa aktif lebih cepat | Pengambilan non-FIFO membuat angka rak meleset | Ditolak |
| C. Catatan rak terpisah dari stok | Paling cepat dibuat | Selisih terus muncul, melanggar PRD BR-L02 | Tidak diajukan sebagai pilihan |

## 4. Kapan aturan rak berlaku

Aturan berlaku hanya bila **dua** syarat terpenuhi:

- `gudang.pakai_lokasi_rak = true`, dan
- kategori barang punya `kategori.dicatat_di_rak = true`. Barang tanpa kategori tidak memakai rak.

Selain itu, `StokService` berjalan persis seperti sekarang.

Bila berlaku, `StokService::post` memanggil `LokasiService` dalam transaksi dan kunci yang sama, mengikuti pola `LapisanBiayaService`. Pemanggil menyertakan `LokasiKonteks`. Tanpa konteks, lempar turunan `App\Exceptions\DomainException`. Qty lot dibulatkan 2 desimal. Baris `stok_lokasi` dikunci `lockForUpdate`. Lot tidak boleh negatif.

### Perlakuan per jalur stok

| Jalur | Perlakuan untuk barang rak |
|---|---|
| Input sistem PO (`PurchasingStageService`) | Lot baru di `RCV`; tanggal FIFO = `barang_datang.tanggal_terima`; sumber = baris barang datang |
| Rusak penerimaan PO (stok keluar) | Dikurangi dari lot yang baru dibuat baris itu |
| Penerimaan PO jalur lama (`purchasing/{po}/receive`) | Sama dengan Input sistem PO **(usulan)** |
| Terima transfer masuk | `qty_baik` jadi lot baru di `RCV`; tanggal FIFO = tanggal diterima |
| Batal transfer yang sudah dikirim | Kembali ke lot dan lokasi asal menurut `mutasi_lokasi`. Bila lokasi nonaktif, ke `RCV` dengan tanggal FIFO dan sumber lot asal. Bila transfer dikirim sebelum aktivasi (tidak ada lot asal), ke `RCV` dengan tanggal FIFO hari itu |
| Kirim transfer keluar | Ditolak sampai bagian D menyediakan lokasi dari Picking List |
| Mutasi manual masuk | Pilih lokasi (default `RCV`) dan tanggal FIFO (default hari ini) |
| Mutasi manual keluar | Pilih lokasi. Lot di lokasi itu dipakai FIFO, atau dipilih sendiri dengan alasan |
| Stock Opname (`setAbsolut`) | Ditolak dengan pesan untuk memakai mutasi manual per lokasi **(usulan)** |

Batch produksi memakai Gudang Operasional, jadi tidak berubah. `kartu_stok`, Analisa, dan Alert Stock tidak berubah.

## 5. Data

Perubahan tabel lama: `gudang.pakai_lokasi_rak` dan `kategori.dicatat_di_rak`, keduanya boolean default false.

Tabel baru mengikuti PRD Bab 8.2 sampai 8.4: `lokasi_rak`, `stok_lokasi`, `mutasi_lokasi` (hanya bertambah). Tiga penyesuaian:

- `stok_lokasi.sumber_id` tidak nullable, diisi string kosong bila tanpa sumber, agar unique index bekerja di PostgreSQL dan SQLite.
- `CHECK qty_sisa >= 0` pada `stok_lokasi` bila bisa dibuat portabel; bila tidak, cukup dijaga `LokasiService`.
- FK ke produk, gudang, dan lokasi memakai RESTRICT.

Tabel `picking_list` dan `picking_list_items` dibuat di bagian D.

## 6. Menjaga master tetap konsisten

- Centang kategori hanya boleh berubah bila semua barang di kategori itu berstok nol di gudang berlokasi **(usulan)**. Aturan yang sama berlaku saat sebuah produk dipindah antara kategori rak dan non-rak. Pasang di level model agar importer ikut terjaga.
- Gudang berlokasi wajib `allow_negative_stock = false`.
- Produk atau gudang yang punya lot atau riwayat lokasi tidak dapat dihapus; tampilkan pesan, bukan error database.
- Lokasi yang berisi stok tidak dapat dinonaktifkan. Lokasi yang pernah dipakai hanya dapat dinonaktifkan. `RCV` tidak dapat dihapus atau dinonaktifkan.

## 7. Layar

**Master Data > Lokasi Rak.** CRUD per gudang (Rak, Level, Bin, tipe `simpan` atau `karantina`, aktif). Kode dibentuk `Rak-Level-Bin` dan unik per gudang. Saat import, kode yang sudah ada dilewati; kode ganda di dalam file atau kode yang tidak sama dengan gabungan tiga kolomnya ditolak. Import CSV dengan kolom `Kode Lokasi, Rak, Level, Bin`; kolom lain diabaikan, sehingga export sheet MASTER LOKASI bisa langsung dipakai. `RCV` dibuat otomatis.

**Master Data > Kategori.** Centang "Dicatat di rak".

**Master Data > Gudang.** Bagian "Lokasi Rak": muat saldo awal, laporan selisih, tombol Aktifkan dan Nonaktifkan.

**Stok & Mutasi.**
- Buku Saldo: untuk barang rak ditambah Belum Ditempatkan, Jumlah Lokasi, FIFO Tertua, dan rincian per lokasi.
- Tab Stok per Lokasi, Stok FIFO (tanpa kolom Dicadangkan sampai D), dan Log Mutasi Lokasi, kolom sesuai FR-STL-02 sampai 04.
- Pindah Lokasi: satu lot dapat dipecah ke beberapa tujuan dalam satu simpan. Tidak mengubah stok gudang, tanggal FIFO, atau sumber lot.
- Daftar Belum Ditempatkan dengan tombol Tempatkan.
- Export setiap tab ke **CSV (usulan)**; PRD menyebut Excel, tetapi proyek tidak punya pustaka Excel dan CSV terbuka di Excel.

**Ringkasan** (Stok & Mutasi dan Beranda): Bin Terisi / Total, Bin Kosong, Jenis Barang, SKU Belum Ditempatkan, total stok per satuan, dan barang di `RCV` lebih dari 1 hari.

Pembatasan gudang per user mengikuti `LocationScopeService`.

## 8. Saldo awal dan aktivasi

1. Muat CSV dengan kolom `Kode Barang, Tanggal FIFO, Lokasi, Sisa Stok FIFO` (bentuk sheet STOK FIFO). Baris kosong bernilai nol diabaikan. Qty memakai titik sebagai pemisah ribuan. Tanggal menerima `12 November 2026` atau `12/11/2026`.
2. Seluruh file ditolak, dengan nomor baris, bila ada: kode barang atau lokasi tidak dikenal, barang bukan kategori rak, qty negatif, atau tanggal FIFO kosong **(usulan: tanggal wajib)**.
3. Isi file disimpan di `stok_lokasi` dengan `sumber_tipe = saldo_awal`; baris dengan lokasi, barang, dan tanggal yang sama dijumlahkan. Selama belum aktif, file boleh dimuat ulang dan mengganti isi sebelumnya. Tab dan ringkasan lokasi hanya menampilkan gudang yang sudah aktif.
4. Laporan selisih membandingkan jumlah per barang dengan stok gudang, termasuk barang rak yang berstok di sistem tetapi tidak ada di file. Gudang membereskan lewat Stock Opname biasa, yang masih terbuka sebelum aktivasi.
5. Aktivasi hanya bila selisih nol dan semua barang di saldo awal masih berkategori rak. Pemeriksaan diulang di dalam transaksi aktivasi dengan baris `stok` terkunci. Saat itu ditulis `mutasi_lokasi` dengan `jenis = masuk` dan `referensi_tipe = saldo_awal`.
6. Nonaktifkan tersedia sebagai jalan keluar bila ada masalah **(usulan)**. Riwayat disimpan; mengaktifkan lagi wajib memuat saldo awal baru.

**Tombol Aktifkan dikunci sampai bagian D selesai (usulan)**, lewat satu nilai config. Tanpa Picking List, semua pengiriman barang rak dari gudang itu akan ditolak.

Data spreadsheet yang harus dibereskan gudang sebelum aktivasi: 18 lot (196.772 pcs) tanpa tanggal FIFO; lot T38 bernilai -1.944 di `RB03-L02-B07`; `RB01-L03-B05` yang tercatat beda antar sheet; tahun tanggal B5 dan B14. Kecocokan kode barang spreadsheet dengan `produk.sku` belum diperiksa.

## 9. Hak akses

Permission baru, ditambahkan ke `PermissionCatalogService`, `PermissionSeeder`, dan satu migration yang sekaligus memberikannya ke role (manager tidak otomatis lolos):

| Permission | Isi | Role awal |
|---|---|---|
| `lokasi.kelola` | Master lokasi, import, muat saldo awal | manager, gudang |
| `lokasi.mutasi` | Pindah lokasi dan penempatan | manager, gudang |
| `lokasi.koreksi` **(usulan)** | Aktifkan, nonaktifkan, pindah balik ke `RCV` | manager |

Melihat tab lokasi cukup `stok.view`. Mutasi manual tetap `stok.mutasi`.

## 10. Pemeriksaan dan uji

- `php artisan stok:rekonsiliasi-lokasi`: baca saja, exit 1 bila selisih, dijadwalkan harian.
- Skenario PRD untuk C: TC-L02 sampai L05, L12 (diuji di level service), L13 sampai L16, L18.
- Tambahan: barang non-rak di gudang berlokasi berperilaku seperti sekarang; gudang tidak berlokasi tidak berubah; kirim transfer barang rak ditolak; aktivasi ditolak saat masih selisih; perubahan kategori ditolak saat stok tidak nol.
- Catat modul di `DOKUMENTASI_FLOW_BISNIS.md` dan `CLAUDE.md`.

## 11. Diserahkan ke pembuat

Struktur controller, view, dan nama method; tata letak layar mengikuti komponen yang ada; pemecahan rencana menjadi tugas.
