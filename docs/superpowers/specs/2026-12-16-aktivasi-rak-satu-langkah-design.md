# Aktivasi Lokasi Rak Satu Langkah

Tanggal: 2026-12-16. Ukuran: perubahan kecil. Status: menunggu persetujuan.

## Masalah dan tujuan

Setelah pembelian, user harus melewati Master Lokasi → Saldo Awal & Aktivasi → Masukkan selisih ke RCV → Aktifkan. Alurnya membingungkan, dan user mengulang "Masukkan selisih" setiap habis pembelian.

Dari kode (belum dicek di data produksi), pengulangan terjadi karena gudang tersangkut di "Belum aktif". Selama belum aktif, penerimaan PO dan barang keluar tidak mengubah lot rak. Aktivasi bisa tertunda karena:

- "Masukkan selisih" bisa ditekan Gudang, tetapi Aktifkan hanya bisa ditekan Manager.
- Aktifkan mati selama ada selisih, sedangkan "Masukkan selisih" sebelum aktif melewati selisih minus dan desimal.
- Barang keluar sebelum aktif membuat lot melebihi stok sistem.

Tujuan: pengguna berizin aktivasi (bawaan: Manager) mengaktifkan gudang dengan satu tindakan, lalu penerimaan PO otomatis masuk RCV.

## Alur baru

```
Halaman gudang (Saldo Awal & Aktivasi)
  → isi Tanggal FIFO (bawaan hari ini)
  → ringkasan: "N barang masuk RCV, M barang lotnya dikurangi"
  → Aktifkan → konfirmasi → aktif
Sesudahnya: Terima PO → otomatis masuk RCV → Pindah Rak
```

## Aturan

1. **Aktifkan** menyamakan lot dengan stok sistem lalu mengaktifkan gudang, dalam satu transaksi:
   - Selisih lebih menjadi lot di RCV dengan Tanggal FIFO yang diisi (tidak boleh di masa depan). Desimal ikut.
   - Bila lot melebihi stok sistem, lot bertanggal FIFO tertua dikurangi lebih dulu.
   - Lot barang yang bukan lagi kategori rak dihapus.
   - Stok gudang tidak berubah.
   - Semua lot hasil akhir tercatat di Log Mutasi Lokasi.
2. Aktivasi tetap ditolak bila: stok sistem suatu barang rak minus (dibereskan lewat Stock Opname; pesan menyebut kode barang), gudang mengizinkan stok negatif, atau `lokasi.aktivasi_dibuka` bernilai false.
3. Angka ringkasan dihitung ulang di dalam transaksi. Pesan sukses menampilkan angka yang benar-benar diproses.
4. Aktifkan tetap memakai izin yang sudah ada, `lokasi.koreksi` ("Aktivasi Lokasi Rak & Koreksi ke Area Penerimaan"). Tidak ada izin baru. Bawaannya hanya Manager; role lain bisa diberi lewat matriks role. Muat CSV tetap `lokasi.kelola`.
5. Sebelum aktif, tombol "Masukkan selisih ke RCV" dihilangkan. Muat CSV tetap ada sebagai pilihan untuk yang punya data FIFO per lokasi.
6. Di gudang aktif, bila kategori baru dicentang "Dicatat di rak", atau barang dipindah ke kategori yang sudah dicentang, selisih lebih **barang yang terdampak saja** otomatis masuk RCV. Sebelum menyimpan, user diminta konfirmasi bahwa centang tidak bisa dibatalkan setelah barang masuk RCV.
7. Di gudang aktif, tombol "Masukkan selisih ke RCV" tetap ada sebagai cadangan.

## Keputusan saya (mohon dicek)

- Aturan 6 berjalan dengan izin ubah kategori atau produk, tanpa butuh `lokasi.kelola`. Alasannya, barang tidak boleh tertinggal tanpa lokasi.
- Tanggal FIFO pada aturan 6 adalah hari penyimpanan.
- User tanpa `lokasi.koreksi` melihat keterangan "Aktivasi butuh izin Aktivasi Lokasi Rak" sebagai ganti tombol, tanpa menyebut nama role.
- Nonaktifkan lalu aktifkan lagi tidak lagi mewajibkan muat saldo awal; semua stok masuk RCV. Teks konfirmasi Nonaktifkan disesuaikan.

## Bukan bagian perubahan ini

- Tombol "Simpan ke Rak" di halaman PO, dan Pindah Rak banyak barang sekaligus.
- Perubahan pada Picking List, Transfer, atau penerimaan PO.

Yang tidak boleh terjadi: aktivasi mengubah angka stok gudang, atau gudang aktif dengan jumlah lot yang berbeda dari stok sistem.

## Kekurangan yang diterima

- Stok lama tanpa CSV mendapat satu tanggal FIFO, sehingga umur aslinya hilang.
- Pengurangan lot otomatis bisa menutupi salah hitung pada CSV.
- Qty desimal masuk RCV, tetapi Picking List hanya mengambil qty bulat. Sisanya dikeluarkan lewat Mutasi Manual.
- Centang kategori yang salah tidak bisa dibatalkan setelah barang masuk RCV.
- Memindahkan dari RCV ke rak tetap satu lot per simpan.

## Pendekatan yang dipertimbangkan

| Pendekatan | Untung | Rugi | Hasil |
|---|---|---|---|
| Aktifkan sekaligus memasukkan selisih | Tidak ada jeda antara dua langkah, jadi pengulangan hilang | Lot disesuaikan otomatis | **Dipilih** |
| Panduan langkah 1-2-3 di halaman | Perubahan paling kecil dan aman | Jeda dan pengulangan tetap ada | Ditolak |
| Aktif otomatis saat bin dibuat | Tanpa klik | Stock Opname langsung ditolak dan Transfer wajib Picking List tanpa disadari user | Ditolak |

## Diserahkan ke pelaksana

- Bentuk konfirmasi (dialog atau modal) dan susunan ringkasan di halaman gudang.
- Pembagian kode di `SaldoAwalLokasiService`; titik pemicu aturan 6 adalah tempat `petunjukRcv` dipanggil sekarang (`KategoriController`, `ProdukController`).
- Tes fitur di `tests/Feature/Lokasi/`, dan pembaruan bagian 5.12 `DOKUMENTASI_FLOW_BISNIS.md`.
