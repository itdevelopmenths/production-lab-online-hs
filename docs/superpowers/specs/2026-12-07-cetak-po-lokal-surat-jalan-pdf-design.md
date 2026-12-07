# Desain: Cetak PO Lokal dan Surat Jalan sebagai PDF

Tanggal: 7 Desember 2026
Status: menunggu persetujuan
Sumber: `Template.xlsx` (sheet "Template Cetak PO LOKAL") dari tim SC, permintaan user di sesi brainstorming.

## Maksud

Tim SC punya template Excel resmi untuk PO yang dikirim ke supplier lokal, dengan kop PT. Wangi Surganusa Kreasi. Saat ini PO dari SC Online tidak bisa dicetak dalam bentuk itu, jadi dokumen untuk supplier dibuat ulang di Excel. Surat Jalan transfer sudah bisa dicetak, tetapi tampilannya tidak seragam dengan dokumen resmi perusahaan.

Hasil yang diinginkan: dua dokumen PDF yang dihasilkan langsung dari data aplikasi, dengan kop dan gaya tabel template.

1. **Cetak PO Lokal** dari halaman detail PO.
2. **Surat Jalan** dari halaman detail transfer, menggantikan halaman cetak HTML yang ada.

## Tujuan

- PO lokal yang sudah disetujui dapat dicetak sebagai PDF yang isinya sama dengan template, tanpa diketik ulang.
- Surat Jalan memakai kop dan gaya tabel yang sama dengan PO.
- Alamat pengiriman di PO selalu sesuai gudang tujuan PO.

## Bukan tujuan

- Picking list dan modul lokasi rak. Keduanya dikerjakan terpisah, mengikuti PRD Lokasi Rak & Picking List v1.0. Fondasi PDF dari pekerjaan ini dipakai ulang di sana.
- Cetak PO untuk supplier impor.
- Mengubah format nomor PO. Cetakan memakai `no_po` aplikasi apa adanya (`PO-2026-0001`), bukan format `03.082/SUPPLYCHAIN-CVAS/XI/2026` di template.
- Mengubah kop atau Syarat & Ketentuan dari UI.
- Mengirim PDF lewat email atau WA dari aplikasi.

## Anti-tujuan

- Angka di cetakan PO berbeda dari angka PO di aplikasi. Template memakai PPN tetap 11% tanpa diskon dan ongkir. Cetakan harus memakai nilai PO yang tersimpan.
- User tanpa izin lihat harga dapat memperoleh harga beli lewat PDF.
- Cetakan PO tersedia sebelum Manager menyetujui, sehingga kolom "Disetujui Oleh" kosong atau menyesatkan.

## Pendekatan

| Pendekatan | Untung | Rugi |
|---|---|---|
| **PDF dari server dengan dompdf** (dipilih) | File PDF siap kirim ke supplier; hasil sama di semua komputer; dipakai ulang untuk picking list (FR-PCK-05 mewajibkan PDF) | Satu package Composer baru; CSS terbatas (tanpa flex/grid, tanpa Tailwind), jadi tampilan ditulis dengan tabel dan CSS biasa |
| Halaman HTML + `window.print()` (pola sekarang) | Tanpa dependency; Tailwind tetap dipakai | User harus "Save as PDF" sendiri; margin dan header browser membuat hasil berbeda-beda |
| Mengisi file `Template.xlsx` lalu diekspor | Bentuk persis template | Hasilnya Excel, bukan PDF; konversi ke PDF butuh LibreOffice di server |

User memilih dompdf untuk kedua dokumen, supaya semua dokumen cetak konsisten.

## Keputusan user

- Nomor PO memakai `no_po` aplikasi apa adanya.
- Master gudang mendapat kolom alamat pengiriman, PIC, telepon PIC, dan jam operasional bongkar.
- Kedua dokumen dibuat sebagai PDF dari server dengan dompdf.
- Nama penandatangan diambil dari aplikasi (pembuat PO dan Manager yang menyetujui), bukan nama tetap "Yumna Salma" dan "Kevin Attala Putra" di template.
- Kode pos perusahaan **60219**, mengikuti kop. Template memuat dua alamat dengan kode pos berbeda (kop 60219, blok di bawah judul "ID 60217"). Keduanya memakai 60219:
  - Kop: "Jalan Taman Puspa Raya B2 Nomor 17, Kecamatan Sambikerep, Kota Surabaya, Jawa Timur, Kode Pos 60219"
  - Blok perusahaan: "Jl. Taman Puspa Raya B2 No. 17, Sambikerep, Citraland, Surabaya Barat, Jawa Timur 60219"

## Rancangan

### 1. Fondasi PDF

- Tambah `barryvdh/laravel-dompdf` lewat Composer. Image Docker (`php:8.4-fpm-alpine`) sudah memasang `gd` dan `mbstring`, yang dibutuhkan dompdf untuk gambar PNG dan teks.
- Layout bersama `resources/views/pdf/layout.blade.php`: ukuran A4 portrait, CSS biasa di `<style>`, font `DejaVu Sans` untuk isi. Judul kop memakai font serif bawaan dompdf (`Times`), mengikuti template.
- Partial kop `resources/views/pdf/partials/kop.blade.php`: logo di kiri, lalu nama PT tebal, alamat, kode pos, email, dan telepon di tengah, diakhiri garis bawah. Sama dengan baris 1–5 template.
- Logo diambil dari `xl/media/image1.png` di template dan disimpan sebagai `public/images/kop/logo-wsk.png`. dompdf memuatnya lewat `public_path()`, bukan URL.
- Data perusahaan disimpan sebagai konfigurasi tetap di `config/dokumen.php`, tidak diatur dari UI. Isinya nama PT, alamat kop, kode pos, email, telepon, dan tiga baris Syarat & Ketentuan PO.
- PDF dikirim inline (`stream`) ke tab baru, sehingga dapat dicetak atau diunduh dari viewer browser. Nama file tidak boleh memuat `/`.

### 2. Kolom baru di master gudang

Migration menambah kolom nullable pada tabel `gudang`:

| Kolom | Tipe | Isi |
|---|---|---|
| `alamat` | text | Alamat lengkap gudang |
| `pic_nama` | varchar(100) | Nama UP di gudang |
| `pic_telepon` | varchar(30) | Telepon UP |
| `jam_bongkar` | varchar(100) | Teks bebas, misalnya "Senin–Sabtu (08.00–14.00 WIB)" |

- Tambah ke `$fillable` `Gudang`, validasi `GudangController::validated()` (semua `nullable`, panjang maksimum sesuai kolom), dan `resources/views/gudang/_form.blade.php`, dikelompokkan sebagai "Alamat Pengiriman".
- Audit master data berjalan otomatis lewat `AuditableMasterData`.
- Kolom yang kosong tidak menghalangi cetak. Barisnya dihilangkan dari PDF.
- Migration harus portabel PostgreSQL dan SQLite.

### 3. Cetak PO Lokal

**Route.** `GET purchasing/{purchaseOrder}/cetak`, nama `purchasing.cetak`, di dalam grup `can:purchasing.view`, dengan middleware tambahan `can:purchasing.price.view`. Handler di controller kecil baru `PurchasingCetakController`, supaya `PurchasingController` tidak bertambah besar.

**Syarat tersedia.** Semua harus benar. Bila salah satu tidak terpenuhi, respons 403 dengan pesan yang menjelaskan alasannya.

- `supplier.kategori === 'lokal'`.
- PO tidak dibatalkan.
- Ada baris `po_stages` tahap approval (`PoStage::STAGE_2`) berstatus `selesai`. Ambil putaran terbesar, sama seperti `PurchasingController::rincianBahan`.
- User lolos cek visibilitas yang sama dengan halaman detail PO (`isGudangOnly` dan `isVisibleToGudang`).

**Tombol.** "Cetak PO" di header actions [purchasing/show.blade.php](../../../resources/views/purchasing/show.blade.php), `target="_blank"`, tampil hanya bila semua syarat di atas terpenuhi. Logika syarat ditaruh di satu method model, misalnya `PurchaseOrder::bisaDicetakPoLokal()`, ditambah cek permission. Controller dan view memakai method yang sama.

**Eager load.** `supplier`, `gudang`, `items` (urut `created_at`, `id` seperti `rincianBahan`), `items.produk:id,sku,nama,satuan`, `creator:id,name`, `stages.picUser:id,name`. `preventLazyLoading` aktif di test.

**Isi dokumen**, berurutan sesuai template:

| Bagian | Sumber data |
|---|---|
| Kop | `config/dokumen.php` |
| Judul | "PURCHASE ORDER (PO)" |
| Blok kiri: perusahaan | Nama PT, alamat, dan telepon dari config |
| No. PO | `no_po` |
| Tanggal PO | `tanggal`, format `d F Y` bahasa Indonesia, misalnya "07 Desember 2026" (`translatedFormat` dengan locale `id`; `APP_LOCALE` aplikasi `en`) |
| No. Ref PR / Quote | `no_referensi_supplier`, atau "-" bila kosong |
| Term of Payment | `cash` "Cash"; `tempo` "TOP n Hari", n = selisih hari `tanggal` ke `tanggal_tempo`; `termin` "Termin n kali", n = jumlah termin; `pelunasan` "Pelunasan" |
| Kepada (Vendor) | `supplier.nama`; baris "UP" dari `supplier.kontak`; baris "Alamat" dari `supplier.alamat`. Baris kosong dihilangkan. Baris "Telp / Email" tidak dipakai karena supplier hanya punya satu kolom kontak. |
| Alamat Pengiriman (Ship To) | `gudang.nama`; "UP: `pic_nama` / `pic_telepon`"; "Alamat: `alamat`"; "Jam Operasional Bongkar: `jam_bongkar`". Baris kosong dihilangkan. |
| Tabel barang | No, Kode SKU (`produk.sku`), Deskripsi (`produk.nama`), Qty, Satuan, Harga Satuan (Rp), Total Harga (Rp) |
| Total | Subtotal (`subtotal_produk`), Diskon (`diskon_total`, ditulis negatif), PPN (`ppn_nominal`, tanpa label persen), Ongkos Kirim (`ongkos_kirim`), Adjustment (`adjustment`, bertanda), Grand Total (`grand_total`). Subtotal dan Grand Total selalu tampil; baris lain hanya bila nilainya tidak 0. |
| Syarat & Ketentuan | Tiga baris dari config, teks sama dengan template |
| Tanda tangan kiri | "Dibuat Oleh," / "Purchasing" / `creator.name` |
| Tanda tangan kanan | "Disetujui Oleh," / "Manager Supply Chain" / `picUser.name` dari baris approval |

**Qty dan harga per baris** memakai satuan beli, karena itu satuan yang dipesan ke supplier:

- Qty = `qty_satuan_beli` bila terisi, selain itu `qty`.
- Satuan = `satuanBeliLabel()`.
- Harga Satuan = `harga_total / Qty`, dibulatkan ke 2 desimal.
- Total Harga = `harga_total`, nilai kotor sebelum alokasi diskon dan biaya global, sehingga jumlah kolom ini sama dengan Subtotal.

**Format angka.** Format Indonesia, pemisah ribuan titik. Total Harga dan blok total tanpa desimal. Qty dan Harga Satuan sampai 2 desimal dengan nol di belakang koma dibuang, supaya qty pecahan pada PO lama dan harga kecil per ml/gram tidak berubah karena pembulatan.

**Baris kosong.** Tabel diisi baris kosong sampai minimal 5 baris, seperti template.

**Gaya.** Header tabel dan judul blok "KEPADA (VENDOR)" / "ALAMAT PENGIRIMAN (SHIP TO)" berlatar biru tua dengan teks putih. Grand Total berlatar abu-abu muda dan tebal. Mengikuti render template.

### 4. Surat Jalan

- Route `transfers.surat-jalan` tetap, tetapi `TransferController::suratJalan` mengembalikan PDF, bukan halaman HTML. View lama `transfers/surat-jalan.blade.php` diganti view PDF baru. Tombol di detail transfer dan di daftar transfer tetap memakai route yang sama.
- Syarat akses tetap seperti sekarang: `transfer.view`. Tombol tetap hanya muncul untuk status `dikirim` dan `selesai`.
- Isi data sama dengan surat jalan sekarang: No. Transfer, Tanggal, Status, Ref Request, gudang asal dan tujuan, tabel barang (No, Kode, Nama Barang, Satuan, Qty Dikirim, Keterangan termasuk qty rusak), total item, dibuat oleh, dikirim oleh, waktu kirim, catatan, tiga kolom tanda tangan (Pengirim, Driver / Ekspedisi, Penerima), dan cap waktu cetak.
- Tampilan baru: kop yang sama dengan PO, judul "SURAT JALAN" di tengah, blok "DARI (GUDANG ASAL)" dan "KE (GUDANG TUJUAN)" berheader biru tua, tabel barang berheader biru tua.
- Blok gudang asal dan tujuan ikut menampilkan `alamat` gudang bila terisi. *(Keputusan builder: kolom baru dari bagian 2 juga berguna di sini.)*
- Eager load tetap seperti sekarang, ditambah kolom alamat gudang.

### 5. Test

Feature test baru, memakai seeder dan user bawaan:

- PO lokal yang sudah disetujui: `purchasing@` mendapat 200 dengan `Content-Type: application/pdf`.
- 403 untuk: supplier impor; PO yang belum melewati approval; PO dibatalkan; user tanpa `purchasing.price.view` (misalnya `gudang@`).
- Tombol "Cetak PO" tampil di detail PO hanya ketika route mengizinkan.
- Isi PO dicek lewat view yang di-render (bukan mem-parsing PDF): `no_po`, nama dan alamat gudang tujuan, nama approver, Grand Total, dan baris diskon/ongkir hanya bila tidak 0.
- Term of Payment untuk keempat skema bayar.
- Surat Jalan: 200 `application/pdf`; view yang di-render memuat `no_transfer`, gudang asal/tujuan, dan barang.
- Master gudang: simpan dan ubah keempat kolom baru, termasuk validasi panjang maksimum.
- Test lama yang memeriksa HTML surat jalan disesuaikan.

## Diserahkan ke builder

- Nama method, nama view di bawah `resources/views/pdf/`, dan struktur CSS.
- Ukuran font dan lebar kolom, selama hasilnya muat di A4 dan mengikuti tampilan template.
- Apakah logika Term of Payment ditaruh di model atau helper.

## Dampak

- `composer.json` dan `composer.lock` berubah; deploy membangun ulang image.
- Satu migration ke tabel `gudang`.
- Setelah deploy, data alamat, PIC, dan jam bongkar tiap gudang harus diisi dari menu Master Gudang. Sebelum diisi, blok Alamat Pengiriman hanya menampilkan nama gudang.
- Halaman cetak HTML surat jalan hilang; gantinya PDF di URL yang sama.
