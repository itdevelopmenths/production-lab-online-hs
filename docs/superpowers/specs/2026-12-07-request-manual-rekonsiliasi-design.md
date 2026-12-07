# Request Bahan Tambahan Dibuat Manual

Tanggal: 2026-12-07
Status: disetujui 2026-12-07

Menggantikan aturan Request otomatis pada bagian "Aturan simpan" di [rancangan rekonsiliasi bahan batch](2026-12-07-rekonsiliasi-bahan-batch-design.md). Aturan lain di sana tetap berlaku.

## Tujuan

Request Bahan tambahan dibuat oleh pengguna sendiri lewat tombol **Penyesuaian Bahan**, bukan oleh sistem saat rekonsiliasi disimpan. Validasi tetap berjalan: batch tidak bisa diselesaikan sebelum kekurangannya diminta dan diterima.

## Sasaran

- Simpan Rekonsiliasi tidak membuat Request. Angka tetap tersimpan walau Terpakai + Loss melebihi Total.
- Halaman menyebut kekurangannya per bahan dan mengarahkan ke Penyesuaian Bahan.
- Selesaikan Batch terkunci ("10 ml belum diminta") sampai Request dibuat, disetujui Manajer, dan bahan diterima.
- Penyesuaian Bahan menjadi satu-satunya jalur di halaman batch Release.

## Bukan sasaran

- Tombol Request pada batch berstatus Rencana.
- Alur persetujuan Request dan Transfer.
- Perhitungan Barang Rusak, HPP, dan pergerakan stok.
- Menghapus Request otomatis yang sudah terlanjur dibuat.

## Yang harus dihindari

- Batch bisa diselesaikan padahal kekurangan belum diminta.
- Bahan di luar resep yang kurang tidak punya jalur untuk diminta.

## Pendekatan

| Pendekatan | Untung | Rugi |
|---|---|---|
| **1. Simpan tanpa Request, penyelesaian terkunci** (dipilih) | Pemakaian aktual bisa dicatat dulu, Request menyusul | Kekurangan bisa lama belum diminta |
| 2. Simpan ditolak sampai Request ada | Tidak ada kekurangan yang tertunda | Angka aktual tidak bisa dicatat sebelum minta bahan |

## Keputusan pengguna

- Pendekatan 1.
- Tombol kuning **Buat Request Bahan (Kekurangan Stok)** pada batch Release dihapus.
- Di form Penyesuaian Bahan, qty tetap kosong dan diisi pengguna; di sampingnya tampil "Kurang 10 ml".
- Bahan tambahan di luar resep ikut tampil di form itu.
- Alasan dan keterangan di rekonsiliasi tetap wajib.

## Akibat

Menyimpan rekonsiliasi tidak lagi butuh izin `request.bahan.create`. Pengguna tanpa izin itu bisa menyimpan, lalu rekan yang berizin membuat Request.

## Diserahkan ke pelaksana

Teks pesan, tata letak form, dan susunan test.
