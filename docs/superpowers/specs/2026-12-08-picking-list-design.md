# Desain: Picking List FIFO (bagian D)

Tanggal: 2026-12-08. Sumber: PRD "Lokasi Rak & Picking List" (FR-PCK-01..08, BR-L06..L10, TC-L06..L12, L17, L19) dan keputusan user di bawah. Melanjutkan `2026-12-08-lokasi-rak-design.md` (sudah di `main`).

Tanda **(usulan)** = keputusan penulis desain, bukan permintaan user atau PRD.

## 1. Tujuan

Gudang Bahan Baku Pusat berhenti memakai sheet PICKING LIST. Sistem menunjukkan lot mana yang diambil (FIFO), menahan qty itu supaya tidak dipakai dokumen lain, mencetak daftar ambil, dan memotong rak saat Transfer dikirim. Setelah fitur ini ada, aktivasi lokasi rak dibuka.

Gagal bila: kertas yang dicetak menunjuk stok yang sudah dipakai dokumen lain, atau stok gudang dan stok rak bisa berbeda.

**Di luar cakupan:** opname per bin (opname barang rak tetap ditolak), barcode, kapasitas bin, mengubah daftar barang Transfer, koreksi stok otomatis saat fisik tidak ditemukan, perbaikan dashboard lama.

## 2. Pendekatan

Kapan stok rak dicadangkan:

| Pendekatan | Untung | Rugi |
|---|---|---|
| **1. Saat Transfer disimpan (dipilih)** | Cetakan selalu bisa dipercaya; sesuai PRD | Draft terlupa menahan stok sampai dibatalkan |
| 2. Saat ditandai Siap Ambil | Draft tidak menahan stok | Saran di draft bisa berubah |
| 3. Tidak dicadangkan, potong saat Kirim | Paling kecil | Dua cetakan bisa menunjuk lot yang sama; melanggar BR-L06 |

Keputusan user lain: cetakan memuat **semua barang** Transfer; barang yang tidak dicatat di rak tampil tanpa lokasi.

Cadangan **dihitung** dari baris Picking List yang masih aktif, tidak disimpan sebagai kolom angka terpisah **(usulan)**, sehingga tidak bisa melenceng.

## 3. Kapan Picking List dibuat

- Syarat: gudang asal Transfer sudah aktif berlokasi dan minimal satu barang berkategori "Dicatat di rak". Berlaku untuk semua jenis Transfer, dengan atau tanpa Request.
- Dibuat di dalam transaksi `TransferService::create`. Nomor `PL-YYYYMM-0001`. Status `draft`.
- Transfer tanpa barang rak: tidak ada Picking List, alur seperti sekarang.
- Draft Transfer yang sudah ada sebelum aktivasi: halaman detail menyediakan tombol **Buat Picking List** **(usulan)**.

## 4. Rekomendasi dan cadangan

- Tersedia(lot) = `qty_sisa` − jumlah `qty_ambil` dari Picking List berstatus `draft` atau `siap_ambil` pada lot itu.
- Calon lot: Tersedia > 0, lokasi aktif, bukan tipe karantina. Area Penerimaan ikut.
- Urutan: tanggal FIFO, lalu kode lokasi, lalu waktu lot dibuat.
- Bila kurang: ambil semua yang tersedia; `transfer_items.qty_dikirim` diturunkan ke jumlah itu; status item "Tidak Cukup". Sisanya lewat Request baru (aturan 1 Request = 1 Transfer tetap).
- Kolom baru `transfer_items.qty_diminta` menyimpan qty yang diketik, supaya "Tidak Cukup" tetap terlihat **(usulan)**.
- Item rak tanpa stok sama sekali tetap ada di Transfer dengan `qty_dikirim` 0. Bila semua item Transfer menjadi 0, pembuatan ditolak **(usulan)**.
- Rekomendasi dan pilihan manual hanya mengambil qty bulat, karena penerimaan Transfer menolak desimal. Pecahan di dalam lot tidak diambil, dan muat saldo awal mulai menolak qty desimal **(usulan)**.
- Semua penulis lot mengunci baris `stok_lokasi` (`lockForUpdate`, urut `id`) sebelum menghitung cadangan.

**BR-L06:** pindah lokasi, mutasi manual keluar, dan pengurangan rusak penerimaan PO hanya boleh memakai qty Tersedia. Pesan penolakan menyebut nomor Picking List yang menahan **(usulan)**.

## 5. Status dan tindakan

`draft` → `siap_ambil` → `selesai`; `dibatalkan`.

| Tindakan | Status yang boleh | Aturan |
|---|---|---|
| Pilih PIC | draft, siap_ambil | PIC = user yang punya akses gudang asal atau gudang tujuan |
| Ganti ke NON FIFO per item | draft, siap_ambil | Pilih lot dan qty sendiri dari qty Tersedia; alasan wajib; izin `picking.override`; total ≤ `qty_diminta` |
| Kembali ke FIFO per item | draft, siap_ambil | Rekomendasi item dihitung ulang |
| Turunkan qty ambil (fisik kurang) | draft, siap_ambil | Alasan wajib; `qty_dikirim` mengikuti |
| Tandai Siap Ambil | draft | |
| Cetak | siap_ambil, selesai | Menambah `jumlah_cetak` |
| Kirim Transfer | siap_ambil | Menjadi `selesai` |
| Batal Transfer draft | draft, siap_ambil | Menjadi `dibatalkan`, cadangan lepas |

- Untuk item rak, `qty_dikirim` selalu sama dengan jumlah `qty_ambil`-nya.
- Qty ambil aktual terisi sama dengan rekomendasi; Gudang hanya mengubah yang beda **(usulan)**.
- Bila fisik tidak ditemukan, sistem **tidak** mengoreksi stok. Alasan tersimpan di baris (selisih lokasi untuk ditindaklanjuti), layar mengingatkan untuk koreksi lewat Mutasi Manual. Sebelum dikoreksi, rekomendasi berikutnya masih bisa menunjuk lot itu.

## 6. Kirim, batal, terima

- Kirim ditolak bila Transfer punya barang rak dan Picking List belum `siap_ambil`. Ini juga berlaku untuk aksi "kirim langsung" di form buat Transfer.
- Saat kirim, dalam satu transaksi: Picking List menjadi `selesai` (cadangannya lepas), lalu tiap item keluar dengan `LokasiKonteks::dariLot`. Item ber-`qty_dikirim` 0 dilewati. Transfer yang seluruh itemnya 0 tidak bisa dikirim.
- Batal setelah kirim: lot kembali seperti yang sudah berlaku; Picking List tetap `selesai` **(usulan)**.
- Terima: tidak berubah.
- Surat jalan tidak memuat item ber-qty 0 **(usulan)**.

## 7. Data

`picking_list` dan `picking_list_items` mengikuti PRD 8.5 dan 8.6, dengan dua perbedaan **(usulan)**:

- `picking_list_items.stok_lokasi_id` boleh kosong dan `nullOnDelete` (PRD: restrict). Nonaktifkan dan muat saldo awal menghapus lot; riwayat Picking List harus tetap ada.
- Baris juga menyalin `sumber_tipe` dan `sumber_id` lot, supaya Nomor PO tetap bisa dicetak.

Nonaktifkan lokasi rak gudang ditolak selama masih ada Picking List `draft` atau `siap_ambil`.

## 8. Hak akses

| Permission | Untuk | Default |
|---|---|---|
| `picking.kelola` | Buat, ubah, tandai Siap Ambil | manager, gudang |
| `picking.override` | NON FIFO | manager, gudang |
| `picking.cetak` | Cetak PDF | manager, gudang |

Melihat Picking List: `transfer.view`. Semua tindakan juga mengikuti akses gudang asal. Dibuat lewat migration, ditambah `PermissionSeeder` dan `PermissionCatalogService`.

## 9. Layar

- **Detail Transfer:** panel Picking List (status, PIC, baris per item dengan lokasi, tanggal FIFO, qty, status Cukup/Tidak Cukup) dan tombol sesuai bagian 5.
- **Detail dan daftar Request:** tombol Cetak Picking List bila Transfer aktifnya punya Picking List yang boleh dicetak.
- **Menu Request, tab Picking List:** riwayat dengan filter tanggal, status, PIC, SKU, penanda "ada selisih", dan export CSV.
- **Form Request Bahan:** Gudang Pengirim terisi Gudang Bahan Baku Pusat secara default, dan stok Tersedia per barang tampil sebagai informasi.
- **Stok FIFO:** kolom Dicadangkan dan Tersedia. **Mutasi Manual:** pilihan lot menampilkan qty Tersedia.
- **Beranda / Stok per Rak:** kartu Picking List Siap Ambil.

**Cetakan (PDF, kop yang sama dengan surat jalan):** No. PL, Tanggal, No. Request, No. Transfer, PIC; tabel No, Kode Barang, Nama Barang, Tanggal FIFO, Lokasi, Qty Ambil, Satuan, Nomor PO, Paraf. Baris rak urut kode lokasi; barang non-rak di bawahnya dengan Tanggal FIFO dan Lokasi "-". Barang tanpa stok ditulis sebagai catatan "Tidak tersedia".

## 10. Aktivasi dan pembersihan

- `config/lokasi.php` `aktivasi_dibuka` menjadi `true`. Setelah deploy, manager bisa mengaktifkan gudang di production. Menekan Aktifkan tetap keputusan user, dan data saldo awal harus bersih dulu.
- `SaldoAwalLokasiService::muat` memeriksa ulang status aktif di dalam transaksi (temuan review yang ditunda).
- Perbarui pesan `LokasiException` yang menyebut "menunggu Picking List", bagian 5.12 dokumen alur bisnis, dan `CLAUDE.md`.

## 11. Uji

TC-L06..L12, L17, L19 dari PRD, ditambah: transfer campuran rak dan non-rak; BR-L06 untuk pindah dan mutasi keluar; Nonaktifkan ditolak saat ada Picking List aktif. Test lokasi dijalankan juga di PostgreSQL.

## 12. Diserahkan ke pembangun

Bentuk form edit di panel, nama kelas dan route, indeks tambahan.
