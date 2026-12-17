# Desain: Badge status seragam menurut urgensi

Tanggal: 2026-12-17. Status: menunggu persetujuan.

## Tujuan

Orang yang melihat tabel mana pun langsung tahu baris mana yang harus ditindak, tanpa membaca banyak teks. Satu status tampil sama di semua tabel.

## Kondisi sekarang

- Tiga perender berbeda: `<x-badge>` (putih + titik), `UiTableHelper::statusPill` (pastel), `UiTableHelper::statusDot` serta `tblStatus()` di JavaScript (titik + teks).
- `<span>` tulis tangan di `RoleController`, `UserController`, `SupplierController`, `TransferController` (kolom Jenis), `analisa/index`, `requests/show`, `produk/_form`, dan beberapa halaman master.
- Aturan warna tersebar, sehingga status yang sama bisa berbeda warna antar tabel.

## Cakupan

Termasuk: semua kolom status di tabel (PO, pembayaran, termin, revisi, batch, alokasi, transfer, request, picking list, analisa, stok, HPP, laporan, dashboard, master data). Header halaman detail yang menampilkan status yang sama ikut memakai badge yang sama.

Tidak termasuk: PDF, flow stepper dan progress stepper, tab status, riwayat audit, matriks izin, warna teks angka (sisa tagihan, jatuh tempo).

Anti-tujuan: tabel penuh warna sampai yang mendesak tidak menonjol; mengubah aturan bisnis, database, filter, atau nilai status.

## Urgensi (enam tingkat)

| Tingkat | Arti | Tampilan |
|---|---|---|
| `urgent` | harus ditindak sekarang | merah blok penuh, teks putih |
| `bad` | hasil buruk, tidak ada tindakan mendesak | merah lembut |
| `waiting` | menunggu seseorang | amber lembut |
| `active` | sedang berjalan | biru lembut |
| `done` | beres atau sehat | hijau lembut |
| `idle` | draft, batal, nonaktif, kosong | abu |

Bentuk tunggal: pill, teks 11-12px, tanpa titik, ikon, atau emoji. Label selalu ada, jadi warna bukan satu-satunya penanda. Kontras teks minimal 4.5:1 di mode terang dan gelap.

## Pemetaan

Label maksimal dua kata.

| Domain | Status → label (tingkat) |
|---|---|
| PO | draft → Draft (idle); diajukan → Approval (waiting); disetujui → Disetujui (active); berjalan → Berjalan (active); dikirim_ke_gudang → Dikirim (active); diterima (status lama) → Diterima (done); selesai → Selesai (done); dibatalkan → Batal (idle); revisi tertunda → Revisi (waiting) |
| Pembayaran dan termin | belum_lunas, belum_dibayar → Belum lunas (waiting); parsial → Parsial (waiting); overdue → Overdue (urgent); lunas → Lunas (done); batal → Batal (idle) |
| Revisi PO | menunggu → Approval (waiting); disetujui → Disetujui (done); ditolak → Ditolak (bad); dibatalkan → Batal (idle) |
| Request | draft (idle); diajukan → Diajukan (waiting); disetujui, diproses (active); selesai (done); ditolak (bad); dibatalkan (idle) |
| Batch | rencana → Rencana (waiting); release → Release (active); selesai (done); dibatalkan (idle) |
| Alokasi bahan | aktif (active); dilepas → Dilepas (done); dibatalkan (idle) |
| Transfer | draft (idle); dikirim → Dikirim, menggantikan "In Transit" (active); selesai (done); dibatalkan (idle) |
| Picking list | draft (idle); siap_ambil → Siap ambil (waiting); selesai (done); dibatalkan (idle) |
| Analisa | order, po → Order (urgent); tidak, aman → Aman (done) |
| Stok dan kecukupan | Perlu Order → Order (urgent); Kurang N (urgent); Aman, Cukup, Lengkap (done); Tidak Cukup (urgent) |
| Penerimaan barang | sesuai, baik (done); tidak_sesuai_rugi (bad); kondisi tidak sesuai lain (waiting) |
| Laporan | Terlambat di antrean dashboard (urgent); Telat N hari, Tidak In Full, defect (bad); Tepat Waktu, In Full, VALID (done); DIINVALIDASI, Tanpa ETA (idle) |
| Stok menipis di dashboard | qty ≤ 10 (urgent); di atasnya (waiting), mengikuti ambang yang sudah ada |
| HPP | estimasi (waiting); biaya tidak lengkap → Biaya kurang (bad) |
| Master data | aktif (done); nonaktif, Belum aktif (idle); Terisi, Kosong (idle); 0 Supplier (waiting) |

Status tidak dikenal: label apa adanya, tingkat `idle`.

Kategori bukan status (Jenis transfer, kategori produk, kelas ABC, jumlah supplier, jumlah produk, jumlah pengguna) menjadi tag abu, agar warna hanya berarti urgensi.

## Pendekatan yang dipertimbangkan

1. **Satu peta status dan satu badge (dipilih).** Aturan di satu tempat, model dan database tidak berubah. Kekurangan: semua titik render harus dipindahkan.
2. **Enum per model.** Tipe lebih ketat, tetapi menyentuh model dan query, sehingga perubahan jauh lebih besar.
3. **Ganti warna saja.** Paling cepat, tetapi aturan tetap tersebar.

## Cara membangun

- `App\Support\Status\StatusTone`: enum enam tingkat.
- `App\Support\Status\StatusMap`: `domain + status → label, tingkat`. Menambah status cukup menambah satu baris di sini.
- Satu perender: `<x-status>` untuk Blade dan `StatusBadge::html()` untuk kolom DataTables, menghasilkan markup yang sama. Menerima `domain` + `value`, atau `tone` + `label` untuk kasus hitungan seperti "Kurang 5".
- Kelas CSS `.st`, `.st--{tingkat}` di `resources/css/app.css`, termasuk mode gelap.
- Tabel JavaScript tidak memetakan warna sendiri: server mengirim HTML badge, atau (tabel Alpine di Analisa) peta dari `StatusMap` diteruskan ke JavaScript.
- `statusPill`, `statusDot`, `tblStatus`, dan `.tbl-status` dihapus. `<x-badge>` tinggal untuk label netral bukan status. `UiTableHelper::tag` kehilangan warna titik.

## Pengujian

- Unit: setiap nilai di konstanta `STATUS` tiap model punya entri di `StatusMap`.
- Unit: overdue dan order menghasilkan `st--urgent`; dibatalkan menghasilkan `st--idle`.
- Sesuaikan `UiTableHelperTest`, `DesignSystemComponentsTest`, `JejakBahanBatchTest`.
- `composer test`, `npm run build`, lalu periksa visual tabel PO, transfer, batch, analisa dalam mode terang dan gelap.

## Diserahkan ke pelaksana

Kode warna persis, ukuran pill, dan urutan pemindahan per modul.
