# Desain: Barang Free di Stok & Mutasi, dan Filter Tanggal

Status: menunggu persetujuan.

## Tujuan

1. Barang free tidak pernah dinilai dengan HPP. HPP tetap penuh sesuai harga pembelian.
2. Barang masuk membedakan pembelian dan free.
3. Halaman Stok & Mutasi bisa difilter berdasarkan tanggal pergerakan ledger.

**Bukan tujuan:** saldo free terpisah, memilih free atau pembelian saat barang keluar, mengubah laporan HPP produk jadi (lapisan FIFO), dan mengubah halaman detail PO (input "Free / Bonus Supplier" sudah ada).

## Pendekatan yang dipertimbangkan

Stok hanya satu saldo per barang per gudang, jadi sistem tidak tahu unit mana yang sudah terpakai.

| Cara | Isi | Untung / rugi |
|---|---|---|
| **A. Proporsional (dipilih)** | Sisa stok dianggap campuran beli dan free dengan porsi yang sama seperti saat masuk | Sederhana dan tetap benar setelah transfer antar gudang |
| B. Free dipakai dulu | Pemakaian menghabiskan free lebih dulu | Perlu menghitung ulang urutan semua pemakaian |
| C. Free dipakai terakhir | Sisa stok dianggap free selama mungkin | Dicoret: free menumpuk antar PO sampai seluruh stok bernilai Rp0 |

## Nilai Stok dan HPP

Contoh: beli 100 @ Rp500 dan free 100. Nilai 200 unit = Rp50.000. Setelah terpakai 50, nilai 150 unit = Rp37.500.

```
Nilai Stok = saldo × HPP × porsi_bayar
porsi_bayar = masuk_bayar / (masuk_bayar + masuk_free)
```

Dihitung per barang, sama untuk semua gudang, dari seluruh riwayat.

- `masuk_free`: rincian "Free / Bonus Supplier" pada penerimaan PO, seluruh qty diterima dari baris PO berharga Rp0, dan Mutasi Manual "Masuk – Free".
- `masuk_bayar`: qty diterima dari PO dikurangi bagian free, ditambah Mutasi Manual dan opname masuk biasa. Mutasi biasa ikut dihitung agar stok awal tidak menjadi Rp0 hanya karena ada sedikit free manual.
- Transfer, retur, dan sisa produksi tidak dihitung, karena hanya memindahkan barang yang sudah dimiliki.
- Penerimaan PO mengikuti aturan HPP rata-rata yang sudah ada (dokumen `diposting` atau PO `selesai`, PO batal dikecualikan).
- Tanpa barang free, porsi_bayar = 1 dan angkanya sama seperti sekarang.
- "Lebih Kirim, Ditagih" dan "Toleransi Kemasan / Timbang" tetap dihitung sebagai pembelian.

**HPP rata-rata berubah:** bobotnya hanya qty yang dibayar. Qty free dan baris berharga Rp0 keluar dari pembilang dan penyebut. Contoh PO 100 @ Rp500 dan baris bonus 100 @ Rp0: HPP sekarang Rp250, menjadi Rp500. Ini juga memengaruhi tempat lain yang memakai HPP (biaya batch, pembuatan PO, analisa, master produk). Test `test_item_gratis_menurunkan_rata_rata...` di `AverageHppTest` diubah mengikuti aturan baru.

## Pencatatan masuk

- Posting penerimaan PO yang berisi free menulis dua baris: **IN Pembelian** dan **IN Free**. Total stok yang bertambah tetap sama. Baris PO berharga Rp0 tercatat sebagai IN Free.
- Mutasi Manual mendapat tipe **Masuk (IN) – Free** di samping Masuk (IN) dan Keluar (OUT).
- Kartu Stok menampilkan labelnya di kolom Tipe.
- Baris kartu stok lama tidak diubah. Nilai Stok tetap memperhitungkan free lama dari PO, karena dibaca dari rincian penerimaan.

## Filter tanggal

Di halaman index, di samping filter gudang dan kategori: **Dari** dan **Sampai**.

- Kosong: halaman sama seperti sekarang.
- Terisi: hanya tampil barang per gudang yang punya pergerakan ledger pada rentang itu, ditambah kolom **Masuk**, **Masuk Free**, dan **Keluar** berisi total dalam rentang. "Masuk" mencakup semua barang masuk selain free, termasuk transfer.
- Boleh diisi satu saja (sejak tanggal itu, atau sampai tanggal itu). Rentangnya inklusif.
- Stok Aktual, Status, dan Nilai Stok tetap posisi hari ini.
- Tombol Kartu Stok membawa rentang yang sama. Halaman Kartu Stok mendapat filter tanggal yang sama.
- Filter ikut tersimpan saat kembali dari Kartu Stok, seperti filter yang ada.

Tampilan mengikuti komponen dan gaya halaman yang sudah ada.

## Diserahkan ke pengerjaan

- Penanda free di `kartu_stok` diusulkan berupa kolom baru `is_free`, agar `referensi_tipe` dan tautan yang bergantung padanya tidak berubah.
- Untuk barang rak, dua baris masuk tidak boleh mengganggu pengambilan barang rusak dari lot penerimaan yang sama.
- Query harus jalan di PostgreSQL dan SQLite.
- Perbarui `DOKUMENTASI_FLOW_BISNIS.md` (rincian selisih penerimaan dan nilai stok).
