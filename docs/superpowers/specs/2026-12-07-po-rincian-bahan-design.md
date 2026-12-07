# Desain: Lembar Rincian Bahan PO untuk Supplier

Tanggal: 07/12/2026. Ukuran: perubahan kecil.

## Tujuan

Purchasing menyerahkan dokumen ke supplier berisi rincian bahan yang dipesan beserta qty-nya.

## Cakupan

Dibangun:

- Halaman cetak A4 "Rincian Bahan" per PO, bergaya surat jalan transfer ([surat-jalan.blade.php](../../../resources/views/transfers/surat-jalan.blade.php)).
- Tombol di panel stage Konfirmasi Supplier pada halaman detail PO.
- Tombol di kolom aksi daftar Purchasing setelah PO disetujui Manager.

Tidak dibangun:

- Unduh PDF langsung, Excel, atau pengiriman otomatis ke supplier.
- Perubahan alur stage atau form konfirmasi supplier.

Yang membuat fitur ini gagal: lembar menampilkan harga, atau lembar sebelum persetujuan terbaca sebagai PO resmi.

## Pendekatan

| Pendekatan | Untung | Rugi |
|---|---|---|
| **A. Halaman cetak, lalu "Save as PDF" (dipilih)** | Tanpa library baru, konsisten dengan surat jalan | Simpan PDF butuh satu klik tambahan |
| B. Unduh PDF langsung (dompdf) | Sekali klik jadi file | Library baru, layout ditulis terpisah |
| C. Excel | Supplier bisa mengubah isi | Bentuknya bukan dokumen |

## Kapan tombol muncul

| Kondisi PO | Panel di detail PO | Daftar Purchasing | Kepala lembar |
|---|---|---|---|
| Perencanaan | tidak | tidak | tidak tersedia |
| Konfirmasi Supplier | **ada** | tidak | "RINCIAN PERMINTAAN BAHAN", "Bukan PO resmi, menunggu konfirmasi" |
| Menunggu approval | tidak | tidak | tidak tersedia |
| Disetujui Manager, termasuk selesai | tidak | **ada** | "RINCIAN PEMESANAN BAHAN", "Disetujui <nama>, <tanggal>" |
| Dibatalkan | tidak | tidak | tidak tersedia |

PO yang ditolak Manager kembali ke Konfirmasi Supplier, sehingga mengikuti baris stage tersebut.

"Disetujui Manager" memakai `PurchaseOrder::isApprovedForPayment()`. Nama dan tanggal diambil dari baris stage `approval` berstatus `selesai` pada putaran terakhir (`picUser`, `waktu_selesai`). PO alur lama tanpa data tersebut menampilkan "Disetujui Manager" saja.

Aturan yang sama ditegakkan di server. Membuka URL lembar di luar kondisi di atas ditolak, bukan hanya tombolnya yang disembunyikan.

## Isi lembar

- Kepala: judul sesuai status, No. Ref (`no_po`), tanggal PO.
- Kepada: nama supplier.
- Tabel: No, Kode (SKU), Nama Bahan, Qty, Keterangan (kosong, untuk ditulis tangan).
- Qty memakai `PurchaseOrderItem::displayQtyPurchased()`, misalnya "2 drum (400 L)".
- Kotak Catatan kosong.
- "Disiapkan oleh": nama user yang membuka lembar.
- Toolbar di layar (tidak ikut tercetak): Kembali dan Cetak.

## Keputusan saya (mohon dicek)

- Hanya user dengan izin `purchasing.edit` yang melihat tombol dan bisa membuka lembar. Tidak ada izin baru.
- Selama menunggu approval tidak ada tombol.
- Setelah disetujui, tombol hanya ada di daftar Purchasing, tidak di halaman detail.
- Catatan internal PO tidak dicetak, supaya tidak ikut terkirim ke supplier.
- Tanpa kolom tanda tangan.

## Diserahkan ke pembuat

- Nama route, method controller, dan file view.
- Detail visual lembar (dikerjakan dengan skill `impeccable`).
- Feature test untuk tabel kondisi di atas, izin, dan tidak adanya harga.

## Batasan

- Query harus jalan di PostgreSQL dan SQLite.
- `preventLazyLoading` aktif, jadi relasi harus di-eager-load.
