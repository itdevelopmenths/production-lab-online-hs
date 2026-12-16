# Stok Awal dan HPP pada Mutasi Manual

Tanggal: 2026-12-16. Status: disetujui.

## Tujuan

Barang yang sudah ada sebelum dicatat di sistem bisa dimasukkan sebagai **Stok Awal** beserta harga modalnya. Mutasi **Masuk (IN)** juga bisa membawa harga. Kedua harga itu ikut membentuk HPP rata-rata, sehingga HPP dan Nilai Stok tidak hanya bergantung pada penerimaan PO.

## Bukan tujuan

- Mengubah HPP produk jadi di layar Stok & Mutasi (tetap dari BOM).
- Harga pada Masuk Free, Keluar, atau Opname Fisik.
- Mengubah atau menghapus mutasi yang sudah disimpan.

## Aturan

1. Tipe mutasi: **Stok Awal**, Masuk (IN), Masuk (IN) – Free, Keluar (OUT).
2. Semua pengguna dengan izin `stok.mutasi` boleh mengisi HPP (keputusan pemilik).
3. HPP diisi per satuan dasar barang. Form menampilkan Total HPP = qty × HPP.
4. **Stok Awal:** HPP wajib dan lebih dari 0. Hanya sekali per barang per gudang (usulan).
5. **Masuk (IN):** HPP boleh kosong. Jika kosong, mutasi tidak ikut rata-rata.
6. Untuk pengguna dengan `purchasing.price.view`, HPP pada Masuk terisi otomatis dengan rata-rata saat ini (bahan dan kemasan saja) dan bisa diubah. Pengguna tanpa izin itu mendapat isian kosong, agar harga tidak terlihat.
7. Sebelum Stok Awal atau Masuk berharga disimpan, tampil konfirmasi berisi qty, HPP, dan Total HPP, karena harga yang salah tidak bisa diubah (usulan).
8. HPP rata-rata, satu nilai untuk semua gudang:

   HPP = Σ(HPP × qty) ÷ Σ qty, dari penerimaan PO (tanpa barang free), Stok Awal, dan Masuk yang berharga.

   Contoh: PO 100 @ Rp500 + Stok Awal 100 @ Rp700 = Rp600.
9. Porsi Bayar menghitung Stok Awal sebagai barang dibayar.
10. Produk jadi: HPP yang diisi menjadi HPP lapisan FIFO (terlihat di menu HPP Produk Jadi). Stok Awal memakai sumber lapisan `saldo_awal`. Masuk tanpa HPP tetap memakai cara sekarang.
11. Mutasi lama tidak punya harga, jadi tidak ikut rata-rata.

## Pendekatan

| Cara | Untung rugi |
|---|---|
| **Kolom HPP di `kartu_stok` (dipilih)** | Harga tersimpan bersama riwayat mutasi, rata-rata bisa dihitung ulang. Perlu satu migrasi. |
| Menimpa `produk.harga_hpp` langsung | Tanpa migrasi, tetapi tertimpa saat PO berikutnya diterima dan tidak ada riwayat. |
| Tabel harga stok masuk tersendiri | Sama hasilnya dengan kolom, tetapi menambah tabel tanpa manfaat. |

## Teknis

- Migrasi: `kartu_stok.hpp_satuan` decimal(15,4) nullable. Harus jalan di PostgreSQL dan SQLite.
- Stok Awal disimpan dengan `referensi_tipe = 'stok_awal'`. Barang rak memakai alur lokasi yang sama dengan Masuk.
- `StokService::masuk` menerima HPP. Rata-rata dan `porsiBayarMap` membaca mutasi baru ini.
- Setelah mutasi berharga, panggil `syncHargaHppAverage` agar Master Produk sama.
- Perbarui section 5.4 dan Modul 6 di `DOKUMENTASI_FLOW_BISNIS.md`, serta tambah test.
- Diserahkan ke pelaksana: nama method dan tata letak isian di modal.
