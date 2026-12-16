# Desain: Mata Uang PO Impor (USD/EUR) dan Input Total Harga

Tanggal: 2026-12-16. Status: menunggu persetujuan.

## Maksud

PO impor saat ini hanya mengenal USD. Pengguna mengisi **harga satuan** USD per baris, lalu total USD dan Rupiah dihitung dari situ. Dua hal diubah:

1. Pengguna mengisi **total harga** per baris dalam mata uang supplier. Input "Harga USD / satuan" dihapus.
2. Tiap PO impor punya mata uang sendiri, USD atau EUR, dan semua angka uang mengikutinya.

HPP tetap Rupiah, ditambah pratinjau dalam mata uang PO.

## Tujuan, bukan tujuan, anti-tujuan

Tujuan:

- Dropdown mata uang (USD/EUR) di form PO impor: buat, edit, dan draft dari Analisa.
- Total harga per baris bisa diketik langsung.
- Semua nilai uang PO impor tampil dalam mata uang PO: form, detail PO, daftar PO, Buku Tagihan, pembayaran, dan PDF PO impor.
- Kolom dan kode bernama `*_usd` menjadi `*_valas`.

Bukan tujuan:

- Mata uang kedua dalam satu PO. Barang, ongkir, diskon, PPN, adjustment, termin, dan pembayaran memakai satu mata uang (keputusan pengguna).
- Mata uang selain USD dan EUR.
- Mengambil kurs otomatis dari sumber luar.
- Konversi laporan atau dasbor yang menjumlah `grand_total` Rupiah.
- PO lokal dan PO impor lama tanpa kurs tidak berubah.

Anti-tujuan: PO EUR tidak boleh menampilkan `$` atau tulisan "USD" di mana pun. Data PO USD yang sudah ada tidak boleh berubah nilainya.

## Pendekatan yang dipertimbangkan

Satu mata uang per PO atau ongkir boleh berbeda: pengguna memilih **satu mata uang per PO**. Ongkir terpisah butuh kurs kedua dan memperumit termin serta pembayaran.

Penamaan penyimpanan:

1. Tambah `mata_uang`, nama `*_usd` dipertahankan. Migrasi kecil dan logika bayar tidak disentuh, tetapi nama menyesatkan karena isinya bisa EUR.
2. **Ganti semua `*_usd` menjadi `*_valas` (dipilih pengguna).** Nama sesuai isi. Biayanya perubahan luas, termasuk rename kolom di data produksi.

## Desain

### Data

Satu migrasi baru (setelah `2026_12_16_000003`). Migrasi lama tidak diedit.

| Tabel | Perubahan |
| --- | --- |
| `purchase_orders` | rename `kurs_usd`, `diskon_usd`, `ppn_usd`, `ongkir_usd`, `adjustment_usd`, `grand_total_usd` menjadi `*_valas`; tambah `mata_uang` (string 3, nullable) |
| `purchase_order_items` | rename `harga_satuan_usd` menjadi `harga_satuan_valas`; tambah `harga_total_valas` (decimal 15,2, nullable) |
| `purchase_order_termins` | rename `nominal_usd`, `nominal_dibayar_usd` menjadi `*_valas` |
| `payments` | rename `nominal_usd`, `kurs_usd` menjadi `*_valas` |

Isi data lama:

- `mata_uang = 'USD'` untuk PO dengan kurs lebih dari 0. PO lain tetap null.
- `harga_total_valas = round(qty_beli * harga_satuan_valas, 2)`, sama persis dengan `totalUsd()` sekarang, sehingga angka yang tampil tidak berubah.

`down()` membalik rename dan menghapus dua kolom baru. Rollback setelah ada PO EUR akan menghilangkan informasi mata uangnya, jadi rollback hanya aman sebelum PO EUR pertama.

`kurs_valas` berarti Rupiah per 1 unit mata uang PO. `kurs_hpp` tidak berubah nama.

### Harga per baris

`harga_total_valas` menjadi sumber kebenaran. `harga_satuan_valas` diturunkan server: `round(total / qty_beli, 4)`, hanya untuk PDF. Alasannya: bila satuan yang disimpan lalu dikali lagi, total $1,000.00 untuk 30.000 pcs menjadi $999.00.

Rupiah baris = `keRupiah(harga_total_valas, kurs_valas)`. Mengubah qty tidak mengubah total, sama seperti PO lokal.

### Mata uang

Daftar mata uang (kode, simbol, label) didefinisikan di satu tempat, dipakai PHP dan JavaScript. Pilihan saya: enum PHP di `app/Support` atau `app/Enums`.

- `mata_uang` wajib untuk supplier impor (`USD` atau `EUR`), dan selalu null untuk supplier lokal. Server tidak menebak nilai default; dropdown di form awalnya terpilih `USD` (pilihan saya).
- Nama field request mengikuti nama kolom, misalnya `items.*.harga_total_valas`, `kurs_valas`, `nominal_valas`.
- Terkunci bersama PO mulai approval, seperti harga lain.
- Format angka sama dengan sekarang: `$1,000.00` dan `€1,000.00` (pilihan saya, bukan format Eropa `1.000,00`).
- Jalur "pakai mata uang asing" tetap ditentukan oleh kurs lebih dari 0 (`pakaiUsd()` menjadi `pakaiValas()`).

### Form (buat, edit, draft dari Analisa)

```text
Data PO Impor
Mata uang [EUR ▾]   Kurs EUR (Rp per 1 EUR) [17.500]

Qty         Total Harga (EUR)     HPP / pcs
1.000 pcs   [ €250.00 ]           Rp 4.375
            = Rp 4.375.000        Net: Rp 4.375.000
                                  ≈ €0.25
```

- Untuk supplier impor, kolom "Total Harga" menerima angka desimal dalam mata uang PO. Di bawahnya pratinjau Rupiah. Baris "Harga USD / satuan" dan "Total: $" dihapus.
- Kolom HPP tetap Rupiah, ditambah pratinjau `HPP / kurs` dalam mata uang PO, sampai 4 desimal untuk nilai kecil.
- Kartu biaya global dan kartu rekapitulasi (subtotal, diskon, PPN, ongkir, grand total) menampilkan mata uang PO sebagai angka utama dengan Rupiah sebagai keterangan.
- Jadwal termin, pesan validasi, dan label memakai mata uang PO.
- Mengganti mata uang tidak mengonversi angka yang sudah diketik, tetapi mengosongkan kurs agar kurs mata uang lama tidak terpakai (pilihan saya).
- Draf browser lama yang memakai kunci `usd` tidak perlu dimigrasikan (pilihan saya).
- "HPP Lama" tetap Rupiah.

### Detail PO, daftar, Buku Tagihan, pembayaran

- Semua `$` dan tulisan "USD" diambil dari mata uang PO. Ini termasuk ringkasan tagihan, tabel item, rincian biaya, termin, form bayar, riwayat bayar, modal Invoice & ETA, pesan validasi, dan judul audit.
- Tabel item di detail: HPP tetap Rupiah dengan pratinjau `HPP / (kurs_hpp ?: kurs_valas)` dalam mata uang PO.
- Rupiah tetap tampil untuk: HPP, kurs, Rupiah aktual pembayaran, dan selisih kurs.
- Daftar PO dan Buku Tagihan boleh mencampur mata uang per baris, tanpa penjumlahan lintas mata uang.

### PDF PO impor

Judul kolom, simbol, dan baris total memakai mata uang PO. Kolom Unit Price tetap ada, diisi harga turunan sampai 4 desimal. Kolom Total Amount adalah angka yang mengikat.

Keterbatasan: bila total tidak habis dibagi qty, `qty x unit price` bisa berbeda beberapa sen dari Total Amount.

### Aturan yang tidak berubah

Lunas ditentukan dalam mata uang PO. Kurs dicatat per pembayaran. HPP dikunci sekali saat stok masuk. Selisih pembulatan termin diserap termin terakhir. Rumusnya sama dengan sekarang, hanya nama dan simbolnya yang berubah.

### Deploy

Rename kolom membuat kode lama tidak bisa membaca skema baru. Alur deploy sekarang menjalankan `artisan down` sebelum container diganti dan `migrate` setelahnya, jadi itu cukup. Cadangkan database sebelum deploy.

## Pengujian

- Test PO impor yang ada disesuaikan dengan nama baru dan input total.
- Test baru:
  - PO EUR dari simpan sampai lunas: `€` di detail, daftar, dan PDF, tanpa `$`.
  - Total yang tidak habis dibagi (1000 untuk 30000) tersimpan utuh.
  - Mata uang kosong atau di luar USD/EUR ditolak untuk supplier impor.
  - Migrasi data lama mengisi `mata_uang` dan `harga_total_valas` dengan benar.
- Migrasi harus jalan di PostgreSQL dan SQLite.

## Dokumentasi

Perbarui bagian 5.5 `DOKUMENTASI_FLOW_BISNIS.md` dan paragraf Purchasing di `CLAUDE.md`.

## Diserahkan ke pembangun

Tata letak rinci dropdown dan pratinjau mengikuti komponen yang sudah ada (`x-form-field`, `x-input`). Nama method dan variabel JavaScript mengikuti pola `*Valas`.
