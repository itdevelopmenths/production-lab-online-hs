# Desain: Centang "Dicatat di rak" untuk barang yang sudah punya stok

Tanggal: 2026-12-10. Ukuran: perubahan kecil.

## Maksud

Centang "Dicatat di rak" pada kategori Bahan Baku ditolak karena stoknya sudah ada di gudang berlokasi rak. Pengguna ingin tetap bisa mencentang, lalu menata stok itu ke rak sendiri, tanpa mengosongkan stok atau menonaktifkan rak.

**Tujuan:** centang dulu, tekan tombol untuk memasukkan stok lama ke `RCV`, lalu Pindah Rak.

**Bukan tujuan:** mematikan centang saat masih ada stok (tetap ditolak), rak untuk Batch Produksi, Picking List qty desimal.

**Yang harus dihindari:** angka stok gudang berubah, atau draft Transfer menjadi tidak bisa dikirim.

## Pendekatan

- **A. Otomatis saat dicentang.** Satu langkah, stok tidak pernah tanpa lot. Salah centang langsung memindahkan semua barang kategori itu ke `RCV`.
- **B. Centang, lalu tekan tombol (dipilih pengguna).** Pengguna melihat apa yang terjadi. Sebelum tombol ditekan, barang itu tidak bisa dikeluarkan atau dikirim.

## Perilaku

1. **Centang kategori** diizinkan walau ada stok (`Kategori::booted`). Pesan sukses menyebut gudang yang stoknya belum punya lot dan mengarahkan ke tombol.
2. **Tombol "Masukkan selisih ke RCV"** (layar lokasi gudang) tampil juga setelah rak aktif, bila ada selisih lebih. Izin tetap `lokasi.kelola` dan akses gudang. Stok gudang tidak berubah. Pengguna mengisi satu tanggal FIFO (bawaan hari ini, tidak boleh di masa depan). Lot bersumber `saldo_awal`.
3. **Setelah rak aktif,** tombol menulis `mutasi_lokasi` jenis `masuk` per lot, supaya muncul di Log Mutasi Lokasi. Sebelum aktif, perilaku tetap seperti sekarang.
4. Stok lalu ditata lewat **Pindah Rak**.

## Keputusan dari saya (mohon dicek)

- **Pindah produk ke kategori rak** (`Produk::booted`) juga diizinkan, karena kasusnya sama dan tombolnya sama.
- **Draft Transfer tidak memblokir centang.** Picking List yang sudah ada belum memuat lot barang itu, sehingga kirim ditolak sampai Gudang menekan **Hitung ulang FIFO** pada barang tersebut (sesudah stoknya masuk `RCV`). Perbaikan yang wajib ikut: `isiFifo` dan `nonFifo` harus mengisi `qty_diminta` dari `qty_dikirim` bila masih kosong. Tanpa itu, Hitung ulang FIFO sebelum ada lot membuat qty menjadi 0 dan qty semula hilang, dan NON FIFO selalu ditolak.
- **Desimal:** setelah rak aktif, qty desimal ikut masuk `RCV`. Stock Opname menolak barang rak, jadi tanpa ini pecahan tertinggal tanpa lot selamanya. Picking List tetap hanya mengambil bagian bulat.
- Tombol memasukkan **semua** selisih lebih di gudang itu, bukan per kategori. Selisih dari sebab lain ikut masuk `RCV`.

## Tambahan sesudah review (disetujui pengguna)

- Aturan rak boleh dimatikan selama belum ada lot barang itu di gudang berlokasi rak, walau stoknya ada. Ini menggantikan "mematikan centang saat masih ada stok tetap ditolak" di atas: yang ditolak hanya bila sudah ada lot.
- Transfer baru dan Hitung ulang FIFO ditolak bila lot tidak cukup sementara masih ada stok tanpa lokasi.

## Batasan yang diterima

- Semua stok lama mendapat tanggal FIFO yang sama.
- Selama tombol belum ditekan, `stok:rekonsiliasi-lokasi` melaporkan selisih.

## Pembuktian

- Tes: centang dengan stok berhasil, matikan centang dengan stok tetap ditolak, tombol pada gudang aktif membuat lot `RCV` dan log tanpa mengubah stok (termasuk desimal), draft Transfer ber-Picking List bisa dikirim sesudah Hitung ulang FIFO, dan qty semula tidak hilang bila ditekan sebelum lot ada.
- Tes lama yang mengharapkan penolakan centang atau tombol tersembunyi disesuaikan.
- `DOKUMENTASI_FLOW_BISNIS.md` bagian 5.12 diperbarui.
