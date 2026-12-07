# Rekonsiliasi Bahan Baku per Batch

Tanggal: 2026-12-07
Status: disetujui 2026-12-07

## Tujuan

Setiap bahan yang keluar untuk satu batch produksi harus jelas ujungnya: masuk produk, hilang, atau kembali ke gudang. Fokusnya pergerakan stok yang bisa dipantau, dan bahan yang hilang tercatat beserta alasannya di menu Barang Rusak.

Masalah sekarang: Release memotong stok sebesar resep (BOM). Bila pemakaian lebih kecil dari resep, opname hanya mencatat angka dan sisanya hilang dari stok sistem walaupun fisiknya ada.

## Sasaran

- Per bahan per batch berlaku: `Total bahan (resep + tambahan diterima) = Terpakai + Loss + Kembali`.
- Loss punya alasan dan muncul di Barang Rusak, sekalipun total pemakaian masih di bawah resep.
- Sisa yang dikembalikan masuk stok Gudang Operasional dan tercatat di Kartu Stok dengan nomor batch.
- Batch tidak bisa diselesaikan selama ada selisih.

## Bukan sasaran

- Retur ke Gudang Bahan Baku Pusat (tetap lewat Transfer Retur Bahan yang sudah ada).
- Produk jadi rusak (Qty Baik / Qty Rusak) dan analitik defect dashboard.
- Mengoreksi batch lama yang sudah Selesai.

## Yang harus dihindari

- Loss terhitung dua kali di Barang Rusak.
- Angka Barang Rusak historis berubah.
- Sisa bahan menambah stok tanpa pernah dipotong.

## Pendekatan

| Pendekatan | Untung | Rugi |
|---|---|---|
| **1. Stok bergerak sekali saat batch diselesaikan** (dipilih) | Kartu Stok bersih, tanpa baris koreksi | Sisa belum bisa dipakai batch lain sebelum batch selesai |
| 2. Stok bergerak setiap opname disimpan | Stok selalu terkini | Setiap salah ketik menambah baris koreksi |
| 3. Catatan per kejadian, tidak bisa diedit | Jejak paling lengkap | Pengerjaan paling besar |

## Keputusan pengguna

- Rumus di atas, dengan selisih wajib 0.
- Sisa bagus kembali ke Gudang Operasional (pilihan A).
- Pendekatan 1.
- Biaya batch (HPP) hanya menanggung bahan Terpakai. Loss dan Kembali tidak masuk HPP; Loss hanya dicatat di halaman batch dan menu Barang Rusak.
- Setelah batch Selesai, angka rekonsiliasi terkunci.

## Rancangan

Bagian ini berisi usulan penulis, kecuali yang sudah disebut di "Keputusan pengguna".

### Data

Tabel `stock_opname` ditambah dua kolom nullable: `qty_loss` dan `qty_kembali`.

- `pemakaian_aktual` berarti **Terpakai** (yang masuk produk, tidak termasuk loss).
- `qty_loss` NULL menandai baris format lama (aktual sudah termasuk loss). Baris baru selalu terisi, minimal 0.
- `variance()` menjadi `pemakaian_aktual + qty_loss − pemakaian_teoritis`. Baris lama tidak berubah hasilnya.

### Kartu di halaman batch

"Stock Opname Pemakaian Bahan" menjadi "Rekonsiliasi Bahan Baku", dipindah ke atas form Selesaikan Batch.

```
Bahan    Resep  Tambahan  Total  Terpakai  Loss  Kembali  Selisih  Alasan  Keterangan
Alkohol  1.000  -         1.000  950       20    30       0        Tumpah  Botol jatuh
```

- Baris = bahan resep ditambah bahan tambahan diterima yang tidak ada di resep (Total = tambahan saja).
- Isian awal: Terpakai = Total, Loss = 0, Kembali = 0. Selisih dihitung langsung di layar.
- Bila batch sudah punya loss yang tampil di Barang Rusak (Penyesuaian Bahan atau opname lama), Loss, alasan, dan keterangan terisi dari situ dan Terpakai dikurangi sebesar itu, supaya menyimpan tidak menghapusnya.
- Alasan dipilih **per baris** (daftar `BahanTambahanService::ALASAN`), menggantikan satu dropdown untuk semua.
- Alasan dan keterangan wajib bila Loss > 0, atau bila Terpakai + Loss melebihi Total.
- Qty bilangan bulat (`QtyBulat`). Bila Total pecahan (data lama), selisih di bawah 1 dianggap 0.

### Aturan simpan (status Release)

Simpan tidak menggerakkan stok. Angka boleh belum seimbang (selisih positif), kecuali:

- Terpakai + Loss + Kembali tidak boleh melebihi Total bila Kembali > 0.
- Terpakai + Loss > Total dengan Kembali 0: perilaku sekarang tetap, kekurangannya otomatis menjadi Request Bahan dan batch terkunci sampai diterima. Alasan Request diambil dari baris pertama yang kurang.

Route opname hanya menerima batch Release. Batch Selesai tampil baca saja.

### Selesaikan Batch

Ditolak bila ada bahan yang belum punya baris rekonsiliasi format baru, atau selisihnya bukan 0. Pesan menyebut semua bahan bermasalah (subclass `DomainException`). Kunci bahan tambahan yang sekarang tetap berlaku.

Dalam satu transaksi, urutannya:

1. Stok masuk Gudang Operasional sebesar Kembali, catatan `Sisa dikembalikan {no_batch}`, referensi `batch_produksi`.
2. Potong bahan tambahan seperti sekarang. Urutan ini penting agar sisa yang kembali ikut tersedia untuk dipotong.
3. Hitung biaya batch dan masukkan produk jadi seperti sekarang. Biaya dihitung dari data, jadi urutannya terhadap langkah 1 dan 2 bebas.

Audit `complete` mencatat stok sebelum dan sesudah per bahan yang dikembalikan.

Form Selesaikan membaca angka yang **tersimpan**. Bila tabel rekonsiliasi diubah tetapi belum disimpan, halaman memperingatkan sebelum submit.

### Biaya batch (`BatchBiayaService::hitung`)

Qty Loss + Kembali mengurangi biaya bahan tambahan lebih dulu (harga tambahan), sisanya mengurangi biaya resep (`hpp_satuan` alokasi).

### Barang Rusak

- Batch yang punya baris format baru: sumbernya **hanya** `qty_loss` (> 0), dengan alasan, keterangan, dan `ditemukan_pada`. Baris dari Penyesuaian Bahan / Request tambahan batch itu tidak dihitung.
- Batch tanpa baris format baru: perhitungan lama tidak berubah.
- Loss muncul sejak rekonsiliasi disimpan, tidak menunggu batch selesai.
- Pembagi Loss Rate = Total bahan (resep + tambahan diterima), agar bahan di luar resep tidak berpembagi 0.
- `ditemukan_pada` dipertahankan selama `qty_loss` baris itu tidak berubah.
- Pemakaian di atas resep yang masuk produk (Terpakai) **tidak** masuk Barang Rusak.

### Laporan lain

- ADU (`DemandAduService::pemakaianProduksi`) dan laporan pemakaian bahan (`ReportController::material`) mengurangi mutasi keluar dengan mutasi masuk batch untuk bahan (bukan produk jadi), hasilnya tidak kurang dari 0.
- Laporan selisih opname (`reports/low-stock`) mendapat kolom Loss dan Kembali.
- Tabel alokasi pada batch Selesai menampilkan Terpakai, Loss, dan Kembali menggantikan "Aktual Opname".

### Batch yang sedang berjalan saat deploy

Batch Release harus menyimpan rekonsiliasi sekali dalam format baru sebelum bisa diselesaikan. Baris lamanya mengisi kolom Terpakai sebagai saran.

## Batasan

- Semua mutasi stok lewat `StokService`.
- Migrasi dan query jalan di PostgreSQL dan SQLite.
- `preventLazyLoading` aktif.
- Permission tidak berubah (`batch.opname`, `batch.complete`). Peran yang hanya punya `batch.complete` perlu rekan yang menyimpan rekonsiliasi.

## Pengujian

- Contoh 1.000 = 950 + 20 + 30: stok GD-OPS bertambah 30, Barang Rusak 20, biaya batch dikurangi 50 (Kembali 30 + Loss 20).
- Selesaikan ditolak saat selisih bukan 0 atau belum direkonsiliasi.
- Penyesuaian Bahan + Loss pada batch yang sama hanya terhitung sekali.
- Batch lama: angka Barang Rusak sama seperti sebelumnya.
- Opname pada batch Selesai ditolak.
- Test yang ada dan bergantung pada perilaku lama (selesaikan tanpa opname, opname batch Selesai) disesuaikan.

`DOKUMENTASI_FLOW_BISNIS.md` (alur produksi, 5.7, sumber data Barang Rusak) diperbarui.

## Diserahkan ke pelaksana

Tata letak detail tabel, teks bantuan, nama kelas exception, dan susunan test.
