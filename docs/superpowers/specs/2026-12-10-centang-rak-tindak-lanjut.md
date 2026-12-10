# Tindak lanjut: centang "Dicatat di rak" untuk barang berstok

Tanggal: 2026-12-10. Catatan untuk melanjutkan pekerjaan di perangkat lain.

## Status

Fitur selesai, sudah di `main`. Tes penuh di branch fitur: 1.244 lulus, 6 dilewati.

- Desain: [2026-12-10-centang-rak-barang-berstok-design.md](2026-12-10-centang-rak-barang-berstok-design.md)
- Rencana: [2026-12-10-centang-rak-barang-berstok.md](../plans/2026-12-10-centang-rak-barang-berstok.md) (sudah dikerjakan semua; checkbox tidak dicentang)
- Aturan bisnis: `DOKUMENTASI_FLOW_BISNIS.md` bagian 5.12

**Belum diverifikasi:** hasil deploy, dan uji coba di layar (browser) belum pernah dilakukan.

Cara pakai: centang "Dicatat di rak" → Lokasi Rak → Master Lokasi → gudang → "Masukkan selisih ke RCV" → Pindah Rak.

## Cek di server sebelum dipakai

Kalau Gudang Operasional berlokasi rak, mencentang Bahan Baku membuat Batch Produksi ditolak, karena `BatchController` memanggil `StokService` tanpa `LokasiKonteks`.

## Temuan kecil yang ditunda

Dari review akhir. Belum ada yang dikerjakan.

| # | Masalah | Lokasi | Usul perbaikan |
|---|---------|--------|----------------|
| 1 | Tanggal FIFO bawaan hari ini. Barang yang diterima setelah centang tetapi sebelum tombol bisa terambil lebih dulu daripada stok lama. | `resources/views/gudang/lokasi.blade.php:114` | Tambah petunjuk "isi tanggal stok tertua", atau jadikan tanggal centang sebagai bawaan. Sementara ini pengguna mengisinya sendiri. |
| 2 | Peluang deadlock di PostgreSQL: baris `stok` satu gudang dikunci tanpa urutan, sekarang berjalan bersamaan dengan kirim/terima. Satu proses berakhir error. | `app/Services/Lokasi/SaldoAwalLokasiService.php:220` | Tambah `orderBy` sebelum `lockForUpdate()` dan `DB::transaction(..., 3)`. |
| 3 | Draft Transfer lama: barang yang belum berlot tercetak di kelompok non-rak atau berlabel "Cukup". "Siap Ambil" juga tidak memeriksanya. | `app/Services/Picking/PickingListService.php` (`siapAmbil` :279, `dataCetak` :336, `rincian` :391) | Panggil `skuTanpaLot` juga di `siapAmbil`. |
| 4 | Petunjuk RCV muncul di setiap simpan kategori/produk, bukan hanya saat dicentang. | `KategoriController.php:82`, `ProdukController.php:335` | Tampilkan hanya bila `dicatat_di_rak` atau `kategori_id` berubah. |
| 5 | Logika cari-atau-buat lot terduplikasi. | `SaldoAwalLokasiService::isiSelisihKeRcv` | Buka `LokasiService::tambahLot` dan pakai ulang. |
| 6 | Mutasi keluar sebelum tombol ditekan hanya berkata "Stok di lokasi tidak cukup untuk dikeluarkan." | `app/Services/Lokasi/LokasiService.php:202` | Sebut tombol "Masukkan selisih ke RCV" bila ada stok tanpa lokasi. |
| 7 | Belum ada tes ujung-ke-ujung: centang, penerimaan PO, lalu tombol RCV (harus hanya menambah stok lama). | `tests/Feature/Lokasi/` | Tambah satu tes. |

Di luar fitur ini: `composer test` kehabisan memori 128M di tes PDF (dompdf), juga sebelum perubahan ini. Jalankan `php -d memory_limit=512M vendor/bin/phpunit`, atau naikkan `memory_limit` di `phpunit.xml`.

## Keputusan yang sudah diambil

- Aturan rak boleh dimatikan selama belum ada lot barang itu (disetujui pengguna).
- Transfer baru dan "Hitung ulang FIFO" ditolak selama lot kurang dan masih ada stok tanpa lokasi. Selisih dari sebab lain ikut memblokir sampai tombol ditekan.
- Tombol memasukkan semua selisih lebih di gudang itu, bukan hanya kategori yang baru dicentang.
- Semua stok lama mendapat satu tanggal FIFO.
- Setelah rak aktif, qty desimal ikut masuk `RCV`; Picking List hanya mengambil bagian bulat.
