# Desain: Performa Supplier (OTIF)

Tanggal: 2026-12-05. Status: menunggu persetujuan.

## Tujuan

Purchasing dan Manager menilai performa supplier dari penerimaan PO: seberapa sering tepat waktu, lengkap, dan keduanya. Supplier ditampilkan sebagai ranking, dan setiap angka bisa ditelusuri sampai ke invoice dan bahannya.

## Cakupan

Termasuk: satu halaman laporan baru yang hanya membaca data, tautan menu, dan satu permission.

Tidak termasuk: input baru, perubahan pada halaman detail PO atau alur penerimaan, tabel ringkasan, ekspor, grafik, dan nilai rupiah.

Bergantung pada fitur rincian selisih penerimaan PO (`barang_datang_rincian`, lihat `2026-12-05-rincian-selisih-penerimaan-po-design.md`).

## Pendekatan

| Pendekatan | Kelebihan | Kekurangan | Keputusan |
|---|---|---|---|
| A. Dihitung saat halaman dibuka, halaman baru | Tanpa tabel dan sinkronisasi; selalu mengikuti data terbaru | Melambat jika data sangat banyak | **Dipilih** |
| B. Tabel ringkasan per supplier | Halaman cepat | Butuh migration, pengisian data lama, dan hitung ulang setiap ETA diubah | Ditolak |
| C. Tab di Laporan Lead Time | Menu tidak bertambah | Halaman sudah padat; sumber data dan aturan validitasnya berbeda | Ditolak |

## Aturan hitung

PO yang dihitung: punya penerimaan dengan `status_posting = diposting` dan PO tidak dibatalkan. Satu PO = satu transaksi = satu invoice.

| Ukuran | Aturan |
|---|---|
| On Time | `tanggal_terima` sama dengan atau sebelum `eta`. Dipakai ETA **terakhir** yang tersimpan di PO. |
| In Full | Semua bahan di PO tidak punya rincian `rusak`, `susut`, `reject`, atau `kurang_kirim`. |
| OTIF | On Time dan In Full. |

- Satu bahan gagal membuat seluruh PO tidak In Full.
- Kelebihan kirim (`free`, `lebih_ditagih`, `toleransi`, `retur`) tetap In Full. Barang free tidak menutupi bahan yang rusak atau kurang.
- PO tanpa ETA tidak ikut On Time dan OTIF, tetapi tetap ikut In Full.
- Penerimaan lama tanpa rincian: tidak In Full jika `selisih < 0`.
- Bahan PO yang tidak tercatat di penerimaan dianggap tidak In Full.
- Rate = jumlah PO yang memenuhi ÷ jumlah PO yang bisa dinilai × 100%, satu angka desimal.

Contoh: 10 PO, 8 tepat waktu, 7 lengkap, 6 keduanya: On Time 80%, In Full 70%, OTIF 60%.

## Tampilan

Menu: Laporan → Performa Supplier (OTIF). Filter: periode berdasarkan tanggal terima (default 12 bulan terakhir) dan supplier.

Ranking:

```
#  Supplier     PO   On Time      In Full      OTIF
1  PT Aroma     10   80% (8/10)   70% (7/10)   60% (6/10)
2  CV Botolindo  4   50% (2/4)    75% (3/4)    25% (1/4)
```

Urutan: OTIF tertinggi, lalu In Full, lalu jumlah PO, lalu nama. Supplier tanpa PO yang bisa dinilai OTIF-nya tampil paling bawah dengan "—".

Klik supplier membuka halaman detail (diubah 2026-12-07, sebelumnya baris yang bisa dibuka): ringkasan jumlah PO, On Time, In Full, dan OTIF, filter periode, lalu daftar PO-nya:

```
INV-0012 · PO-0034   ETA 10/12  Terima 12/12   Telat 2 hari   Tidak In Full
  Bahan        Dipesan   Stok bertambah   Rincian selisih
  Alkohol 96%      100               90   Rusak 10 (botol pecah)
  Botol 50ml       500              520   Free 20 (bonus)
```

`no_invoice` yang kosong tampil "—". Nomor PO menaut ke halaman detail PO.

## Akses

Permission baru khusus laporan ini, diberikan ke role purchasing; manager otomatis lewat. `report.view` tidak dipakai karena semua role memilikinya. Permission didaftarkan di `PermissionCatalogService`, `PermissionSeeder`, dan migration untuk database yang sudah berjalan. Data mengikuti batasan gudang dari `LocationScopeService`.

## Pengujian

Test feature untuk contoh 80% / 70% / 60%, setiap aturan hitung di atas, urutan ranking, filter periode, dan akses per role.

## Dokumentasi

Tambahkan aturan OTIF ke `DOKUMENTASI_FLOW_BISNIS.md`.

## Diserahkan ke pembuat

Nama class, route, dan permission; bentuk interaksi buka daftar PO; pagination.

## Keputusan yang saya ambil, mohon dicek

1. Halaman hanya untuk purchasing dan manager lewat permission baru.
2. Periode default 12 bulan terakhir.
3. Urutan ranking seperti di atas, tanpa minimum jumlah PO. Supplier dengan 1 PO tepat dan lengkap bisa berada di peringkat pertama; kolom PO menunjukkan hal itu.
4. Tanggal tiba = `tanggal_terima`. Untuk PO bertahap, itu tanggal unloading selesai dicatat, bukan saat truk datang.
