# Rekonsiliasi Bahan Baku: Terpakai Mengikuti BOM

Tanggal: 2026-12-15
Status: disetujui 2026-12-15
Mengganti sebagian: `2026-12-07-rekonsiliasi-bahan-batch-design.md` (rumus, isian, stok bahan tambahan, HPP)

## Tujuan

User bingung dengan kolom Terpakai, Lebih, dan Tambahan: Terpakai dikira angka resep, padahal isian awalnya Total dikurangi Loss. Terpakai harus mengikuti BOM, dan Loss menambah pemakaian sebesar yang hilang.

## Rumus

Per bahan per batch:

- `Terpakai = Resep − Koreksi + Loss`
- `Kembali = maks(0, maks(0, Diterima − Resep) + Koreksi − Loss)`
- **Diterima** = qty baik dari semua transfer selesai untuk batch itu, termasuk transfer bahan tambahan.

```
Bahan     Resep  Koreksi  Loss  Terpakai  Diterima  Kembali
Alkohol      60      [0]  [10]        70        80       10
Fixative     60      [2]  [10]        68        80       12
```

Isian hanya Koreksi dan Loss (`[ ]`). Kolom Lebih, Tambahan, Total, dan Selisih dihapus.

## Pendekatan

| Pendekatan | Untung | Rugi |
|---|---|---|
| **1. Loss diambil dari stok Gudang Operasional** (dipilih) | Sesuai contoh; Request hanya saat stok kurang | Mengubah aturan stok, HPP, dan validasi |
| 2. Hanya tampilan dan isian awal | Kecil | Loss di atas resep tetap memaksa Request walaupun sisa ada di gudang |

## Keputusan pengguna

- Terpakai mengikuti BOM; boleh diturunkan lewat Koreksi beralasan.
- Loss menambah Terpakai.
- Loss diambil dari stok Gudang Operasional (pendekatan 1).

## Rancangan (usulan penulis, mohon diperiksa)

### Isian

- Koreksi: bilangan bulat, 0 sampai Resep. Keterangan wajib bila Koreksi > 0.
- Loss: bilangan bulat, minimal 0. Alasan dan keterangan wajib bila Loss > 0.
- Bahan tambahan di luar resep tetap punya baris (Resep 0, tanpa Koreksi).

### Stok

- Release tidak berubah (memotong sebesar resep).
- Simpan rekonsiliasi tidak menggerakkan stok.
- Selesaikan Batch: stok masuk sebesar Koreksi, lalu stok keluar sebesar Loss. Bahan tambahan yang diterima **tidak lagi** dipotong seluruhnya; yang dipotong hanya Loss.
- Sisa tidak dikunci untuk batch. Yang dicek adalah stok nyata Gudang Operasional.

### Kunci penyelesaian

- Ditolak bila rekonsiliasi belum disimpan.
- Ditolak bila stok + Koreksi lebih kecil dari Loss (kecuali gudang mengizinkan stok minus). Pesan menyebut bahan dan kekurangannya; user membuat Request lewat Penyesuaian Bahan.
- Request bahan tambahan yang masih menunggu **tidak lagi** mengunci batch bila stok sudah cukup.

### HPP dan laporan

- HPP = `(Resep − Koreksi)` × harga saat Release. Loss dan bahan tambahan tidak masuk HPP.
- Barang Rusak tetap membaca Loss. Pembagi Loss Rate = Resep + Loss.

### Data lama

- Satu kolom penanda (nullable) membedakan baris rekonsiliasi aturan baru.
- Batch Selesai yang lama tampil dan dihitung seperti sekarang.
- Batch Release yang sedang berjalan harus menyimpan rekonsiliasi sekali lagi. Loss tersimpan terisi otomatis, Koreksi 0.

## Bukan sasaran

- Retur ke Gudang Bahan Baku Pusat.
- Mengoreksi angka, stok, atau HPP batch yang sudah Selesai.

## Diserahkan ke pelaksana

Nama kolom, tata letak, teks bantuan, bukti opname per bahan, tabel alokasi batch Selesai, laporan selisih opname, test, dan `DOKUMENTASI_FLOW_BISNIS.md`.
