# Desain: Rincian Selisih Penerimaan PO

Tanggal: 2026-12-05. Status: menunggu persetujuan.

## Tujuan

Jejak stok penerimaan PO harus jelas. Dari catatan sistem, orang bisa menjawab: berapa yang dipesan, berapa yang baik, berapa yang rusak atau susut, berapa yang tidak pernah dikirim, dan berapa yang lebih (termasuk barang free).

## Cakupan

Termasuk: pencatatan di unloading (Tahap 7), posting stok (Tahap 8), kartu stok, dan laporan barang rusak.

Tidak termasuk: tagihan, pembayaran, dan retur sebagai dokumen. Rumus HPP tidak berubah; HPP per satuan tetap mengikuti harga PO. Form penerimaan lama untuk PO tanpa tahapan tidak diubah.

## Pendekatan

| Pendekatan | Kelebihan | Kekurangan | Keputusan |
|---|---|---|---|
| A. Tabel baru `barang_datang_rincian` | Semua kondisi di satu tabel, satu barang bisa punya beberapa jenis, tiap jenis punya catatan | Satu tabel dan satu migration baru | **Dipilih** |
| B. Kolom tambahan di `barang_datang_items` | Tanpa tabel baru | Satu catatan per barang, jenis baru butuh migration | Ditolak |
| C. Hanya dicatat di kartu stok | Tanpa perubahan skema | Kurang kirim dan retur tidak pernah masuk stok, jadi hilang | Ditolak |

## Data

Tabel `barang_datang_rincian`: `id` (uuid), `bardat_item_id` (FK ke `barang_datang_items`, cascade), `jenis` (string 20), `qty` (decimal 15,2), `catatan` (text, nullable), timestamps.

| `jenis` | Label | Kelompok | Masuk kartu stok | Masuk Barang Rusak |
|---|---|---|---|---|
| `sesuai` | Sesuai | sesuai | ya | tidak |
| `rusak` | Rusak | rugi | masuk lalu keluar | ya |
| `susut` | Susut / Penguapan | rugi | masuk lalu keluar | ya |
| `reject` | Reject QC | rugi | masuk lalu keluar | ya |
| `kurang_kirim` | Kurang Kirim | rugi | tidak | tidak |
| `free` | Free / Bonus Supplier | untung | ya | tidak |
| `lebih_ditagih` | Lebih Kirim, Ditagih | untung | ya | tidak |
| `toleransi` | Toleransi Kemasan / Timbang | untung | ya | tidak |
| `retur` | Lebih Kirim, Diretur | untung | tidak | tidak |

`lebih_ditagih` hanya label pencatatan. Tagihan PO tidak berubah.

## Aturan angka

`qty_fisik` adalah jumlah barang baik yang dihitung di gudang, sama seperti sekarang. Barang rusak tidak termasuk di dalamnya. Barang lebih yang akan diretur termasuk di dalamnya.

Untuk setiap barang:

1. `total jenis untung − total jenis rugi = qty_fisik − qty PO`. Contoh PO 100: datang baik 190, free 100, rusak 10.
2. Baris `sesuai` dibuat sistem: `qty PO − total jenis rugi`. Hasilnya tidak boleh negatif.
3. `retur` tidak boleh melebihi `qty_fisik`.
4. Catatan wajib untuk setiap baris selain `sesuai`. Qty setiap baris harus lebih dari 0.
5. Barang tanpa selisih tetap boleh punya rincian, misalnya 10 rusak dan 10 free.

Aturan ini divalidasi di server. Pesan tolakan menyebut nama barang dan angka yang belum cocok.

## Form unloading (Tahap 7)

Tiap barang punya Qty Fisik, daftar baris rincian (jenis, qty, catatan), dan tombol "Tambah rincian". Jika ada selisih, form menampilkan sisa yang belum dijelaskan:

```
Alkohol 96% · Order PO: 100 ml          Qty Fisik: [ 90 ]
  [Rusak        v] [ 5 ]  Catatan: [2 botol pecah          ]  Hapus
  [Kurang Kirim v] [ 5 ]  Catatan: [supplier hanya kirim 95]  Hapus
  + Tambah rincian                       Selisih sudah dijelaskan
```

## Posting stok (Tahap 8)

Per barang:

- Satu baris kartu stok **MASUK** (`referensi_tipe = pembelian`): `qty_fisik − retur + rusak + susut + reject`. Catatannya menyebut komposisi, misalnya "Penerimaan PO PO-x (100 PO + 100 free)".
- Satu baris **KELUAR** per jenis `rusak`, `susut`, atau `reject` (`referensi_tipe = rusak_penerimaan_po`), berisi jenis dan catatan.
- `qty_diterima` = `qty_fisik − retur`, yaitu stok bersih yang bertambah.

| Kasus (PO 100) | Kartu stok | Stok bertambah |
|---|---|---|
| Baik 90, rusak 10 | MASUK 100, KELUAR 10 | 90 |
| Baik 90, kurang kirim 10 | MASUK 90 | 90 |
| Baik 200, free 100 | MASUK 200 | 200 |
| Baik 120, retur 20 | MASUK 100 | 100 |
| Baik 0, rusak 100 | MASUK 100, KELUAR 100 | 0 |

Semua baris diposting dalam satu transaksi lewat `StokService`. PO hanya berisi bahan, sehingga lapisan FIFO produk jadi tidak terpengaruh. ADU bahan hanya membaca referensi `batch_produksi`, sehingga baris rusak tidak dihitung sebagai pemakaian.

Baris `pembelian` dan `rusak_penerimaan_po` di kartu stok dibuat bisa diklik ke halaman PO.

## Tampilan dan laporan

- Halaman PO: tabel Verifikasi Tahap 8 dan Riwayat Penerimaan menampilkan satu baris per jenis (Barang, Dipesan, Jenis, Qty, Catatan).
- Kondisi header: Sesuai, Rugi, Untung, atau Rugi & Untung, berdasarkan kelompok baris yang ada.
- Laporan barang rusak, log kerusakan terbaru, dan analitik kerusakan bulanan (ketiganya di `TransferService`) menghitung hanya `rusak`, `susut`, dan `reject`. Satu baris laporan per barang per PO agar pembagi loss rate tidak terhitung dua kali.

## Data lama

- Penerimaan tanpa rincian tetap memakai aturan lama (`selisih < 0` dihitung rusak) dan tampil seperti sekarang.
- PO yang sudah di Tahap 8 saat rilis, tetapi belum punya rincian, diposting dengan cara lama.
- Tidak ada pengisian ulang data lama.

## Pengujian

Test feature untuk setiap baris tabel kasus (kartu stok, saldo, HPP), validasi aturan angka, penerimaan lama tanpa rincian, dan ketiga laporan.

## Keputusan yang saya ambil, mohon dicek

1. Kondisi barang ditentukan dari jenis rinciannya, bukan hanya dari selisih angka.
2. Retur masuk kelompok Untung walaupun barangnya tidak masuk stok.
3. Laporan barang rusak hanya menampilkan rincian dari penerimaan yang sudah diposting, agar angkanya sama dengan kartu stok.
4. `keterangan_selisih` lama diisi ringkasan otomatis dari rincian, agar tampilan lama tetap terbaca.
5. Progres "Penerimaan Fisik" di halaman PO tidak menghitung barang retur.
