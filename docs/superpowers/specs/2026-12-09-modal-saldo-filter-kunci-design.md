# Desain: Empat Perbaikan Lokasi Rak

## Tujuan

Menutup empat keterbatasan sebelum lokasi rak dipakai: modal yang tertutup saat ditolak, stok sisa dari muat saldo awal sebelumnya, kode lokasi yang tidak bisa dibedakan, dan error saat disimpan bersamaan.

Bukan bagian pekerjaan ini: rak untuk batch produksi, AJAX untuk form, penomoran dokumen selain Transfer dan Picking List.

## 1. Modal tetap terbuka saat ditolak

Modal Pindah/Tempatkan, NON FIFO, Tambah/Edit Lokasi, dan Import lokasi: setelah ditolak, halaman memuat ulang, modal terbuka lagi, isian tetap ada, pesan tampil di dalam modal. File Import harus dipilih ulang (batasan browser).

Pendekatan: server mengembalikan isian, halaman membuka modal lagi. AJAX ditolak karena jalur sukses tiap form harus ditulis ulang.

## 2. Muat ulang menolkan stok yang dihapus dari file

Hanya pada mode lengkap. Stok sebuah barang dinolkan bila ketiganya benar:

- barang itu ada di muat sebelumnya (punya lot saldo awal),
- tidak ada lagi di file baru,
- catatan kartu stok terakhirnya di gudang itu berasal dari saldo awal.

Tercatat di kartu stok; pesan sukses menyebut kodenya. Barang salah ketik tetap ada dengan stok 0. Aturan ini menggantikan "barang yang tidak ada di file tidak diubah" pada desain saldo awal lengkap, khusus untuk barang yang stoknya berasal dari saldo awal.

Pendekatan lain yang ditolak: menolkan semua barang rak yang tidak ada di file, karena bisa menghapus stok asli yang tidak pernah dimuat dari file.

## 3. Filter "Semua Gudang"

Bila belum memilih gudang dan gudang berlokasi rak lebih dari satu: kolom Gudang di empat tab dan export, dan nama gudang di pilihan Lokasi. Pilihan Rak mengikuti gudang yang dipilih.

## 4. Simpan bersamaan

- Nomor Transfer dan Picking List dibuat antre (kunci advisory PostgreSQL; SQLite sudah menulis satu per satu).
- Buat Transfer, buat Picking List, dan Kirim diulang otomatis sampai 3 kali saat deadlock. Deadlock tetap bisa terjadi di database, tetapi pengguna tidak melihat error kecuali gagal tiga kali.

Pendekatan lain yang ditolak: mengunci lot lebih dulu saat Kirim, karena urutannya berlawanan dengan `StokService` dan membuat deadlock lebih sering.
