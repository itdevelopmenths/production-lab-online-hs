# Menu Lokasi Rak

Ukuran: perubahan kecil.

## Maksud

Semua urusan rak berada di satu menu supaya gampang dicari tim gudang. Sekarang layarnya terpisah di Stok & Mutasi (Stok per Rak) dan Master Data (Lokasi Rak).

## Tujuan dan batas

- **Tujuan:** satu grup menu "Lokasi Rak" berisi semua layar rak.
- **Bukan tujuan:** mengubah isi halaman, URL, nama route, controller, izin, atau letak file view.
- **Gagal bila:** ada orang kehilangan akses ke layar yang sebelumnya bisa dibuka, atau dua grup menu tersorot sekaligus.
- Picking List tetap di Permintaan Barang.

## Cara yang dipertimbangkan

| Cara | Untung rugi | |
|---|---|---|
| A. Grup menu baru, halaman tetap | Perubahan paling kecil | **Dipilih** |
| B. Satu halaman dengan tab | Satu klik, tetapi enam tab dan filter gudang bentrok | Ditolak |
| C. A ditambah memindah URL dan file view | Kode lebih rapi, tampilan sama dengan A, bookmark lama putus | Ditolak |

A dipilih karena tujuannya kemudahan mencari, dan itu selesai di menu.

## Rancangan

Grup baru di bagian "Inventori & Sistem", tepat setelah Stok & Mutasi:

```
Lokasi Rak
  Stok per Rak     izin stok.view      route stok.lokasi.index
  Master Lokasi    izin lokasi.kelola  route lokasi-rak.index
```

1. Grup tampil bila pengguna punya `stok.view` atau `lokasi.kelola`.
2. "Stok per Rak" dihapus dari Stok & Mutasi. "Lokasi Rak" dihapus dari Master Data, termasuk `lokasi.kelola` pada syarat tampil grup itu.
3. Saldo Awal & Aktivasi (`gudang.lokasi.*`) tidak punya item menu. Layar itu tetap dibuka dari Master Lokasi dan menyorot item "Master Lokasi".
4. Sorotan: grup baru aktif untuk `stok.lokasi.*`, `lokasi-rak.*`, dan `gudang.lokasi.*`. Pola `stok.*` (Stok & Mutasi) dan `gudang.*` (Master Data) harus mengecualikan route tersebut.
5. Pencarian menu: kata "rak", "lokasi", "bin", "fifo", "penempatan", "saldo awal" menemukan grup baru.
6. Breadcrumb:
   - Stok per Rak: Lokasi Rak / Stok per Rak
   - Master Lokasi: Lokasi Rak / Master Lokasi
   - Saldo Awal: Lokasi Rak / Master Lokasi / nama gudang
7. `DOKUMENTASI_FLOW_BISNIS.md` bagian 5.12 butir "Layar" menyebut letak menu yang baru.

## Kendala

`resources/views/gudang/lokasi.blade.php` sedang punya perubahan yang belum di-commit. Ubah baris breadcrumb saja, dan jangan ikutkan perubahan lain ke commit pekerjaan ini.

## Pemeriksaan

Satu feature test: peran gudang melihat kedua item, pengguna tanpa `lokasi.kelola` tidak melihat "Master Lokasi", dan hanya grup Lokasi Rak yang aktif di ketiga layar. Test di `tests/Feature/Lokasi` tetap lulus.

## Diserahkan ke pembuat

Ikon grup dan cara menulis pengecualian sorotan.
