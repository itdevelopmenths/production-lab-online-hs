# Desain: Saldo Awal Lengkap (Lokasi Rak)

## Tujuan

Aplikasi belum dipakai di produksi. Saat mulai nanti, barang di spreadsheet belum ada di sistem dan stok gudang masih kosong. Satu kali upload saldo awal harus cukup untuk membuat barang, mengisi stok gudang, dan mengisi rak, sehingga gudang bisa langsung diaktifkan.

## Sasaran dan batasan

- Upload tetap memakai CSV format sheet STOK FIFO: `Kode Barang`, `Tanggal FIFO`, `Nama Barang`, `Lokasi`, `Sisa Stok FIFO`.
- Bukan bagian pekerjaan ini: impor Master Produk tersendiri, membaca sheet MUTASI BARANG, dukungan rak untuk batch produksi, harga pokok barang baru.
- Tidak boleh terjadi: stok atau barang tersimpan sebagian saat file ditolak.

## Pendekatan

| Pendekatan | Untung rugi |
| --- | --- |
| **1. Format STOK FIFO (dipilih user)** | Perubahan kecil. Baris yang lupa ditambahkan ke file tidak terdeteksi otomatis. |
| 2. Upload sheet MUTASI BARANG, sistem menghitung sisa | Lot tanpa tanggal otomatis ikut. Kode lebih banyak, dan hasil bisa berbeda dari sheet STOK FIFO. |

18 lot (196.772 pcs) tanpa tanggal FIFO tidak muncul di sheet STOK FIFO. Orang gudang menambahkannya ke file sebelum upload.

## Keputusan user

- Barang yang belum ada dibuat otomatis, SKU = kode spreadsheet.
- Stok gudang diisi dari file.
- Ada isian "Tanggal untuk lot tanpa tanggal". Bila dikosongkan, baris tanpa tanggal tetap ditolak.

## Rancangan (usulan saya)

Kartu **Muat Saldo Awal** mendapat tiga isian baru:

```
File CSV: [ pilih file ]
Tanggal untuk lot tanpa tanggal: [ dd/mm/yyyy ]   (opsional)
[ ] Buat barang baru dan isi stok gudang dari file
    Kategori barang baru: [ pilih kategori ]
[ Muat ]
```

**Tanggal untuk lot tanpa tanggal** berlaku dengan atau tanpa centang. Hanya mengisi sel tanggal yang kosong. Tanggal yang tidak terbaca tetap ditolak. Tidak boleh di masa depan.

**Tanpa centang:** perilaku lain sama seperti sekarang.

**Dengan centang:**

- Kode yang belum dikenal dibuat sebagai barang: SKU = kode, nama = `Nama Barang` (baris pertama yang terisi), tipe `kemas`, satuan `pcs`, kategori sesuai pilihan.
- Pilihan kategori hanya berisi kategori "Dicatat di rak", dan wajib diisi bila ada barang baru.
- Barang baru ditolak bila namanya kosong, kodenya lebih dari 30 karakter, atau namanya lebih dari 150 karakter.
- Stok gudang setiap barang di file disamakan dengan jumlah di rak lewat `StokService::setAbsolut`, sehingga tercatat di kartu stok. Barang yang stoknya sudah sama tidak dicatat lagi.
- Barang rak yang tidak ada di file (atau hanya punya baris qty 0) tidak diubah, dan tetap muncul di Laporan Selisih.
- Butuh izin `produk.bahan.create` dan `stok.opname` di samping `lokasi.kelola`. Tanpa keduanya, centang tidak tampil dan permintaan ditolak.

**Pesan sukses** menyebut jumlah lot, total pcs (untuk dicocokkan dengan spreadsheet), jumlah lot yang memakai tanggal pengganti, dan kode barang baru.

**Tetap ditolak:** qty minus atau pecahan, lokasi tak dikenal atau nonaktif, barang lama yang bukan kategori rak, gudang yang raknya sudah aktif. Semua perubahan dalam satu transaksi.

## Akibat yang perlu diketahui

- Kode yang salah ketik menjadi barang baru. Muat ulang tidak menghapus barang maupun stoknya, sehingga aktivasi tertahan oleh selisih. Nolkan dulu stoknya lewat Stock Opname, baru nonaktifkan lewat Master Produk.
- Bila barang yang sama sudah ada dengan SKU lain (misalnya `KEM-...`), hasilnya dua barang.
- Lot bertanggal pengganti hanya seakurat tanggal yang diisi.

## Diserahkan ke pelaksana

Susunan tampilan form, susunan kalimat pesan, dan pembaruan bagian 5.12 `DOKUMENTASI_FLOW_BISNIS.md`.
