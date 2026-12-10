# Desain: Rincian Bahan sebagai PDF berformat Surat Jalan

## Maksud

Tombol print "Rincian Bahan" masih membuka halaman HTML lama yang dicetak lewat browser, berbeda dari Surat Jalan. Rincian Bahan dibuat memakai format PDF yang sama dengan Surat Jalan (disetujui user di sesi brainstorming).

## Tujuan

- Route `purchasing.rincian-bahan` menghasilkan PDF (dompdf) memakai `resources/views/pdf/layout.blade.php` beserta kop perusahaan.
- Berlaku untuk kedua tombol yang memakai route itu: kolom Aksi daftar PO dan "Cetak Rincian Bahan" di detail PO.
- Berlaku untuk varian "Rincian Pemesanan Bahan" dan "Rincian Permintaan Bahan".

## Bukan tujuan

- Tidak mengubah "Cetak PO", Surat Jalan, izin, route, atau syarat kapan rincian tersedia.
- Tidak menambah harga, catatan internal PO, atau alamat ke lembar.

## Isi lembar

Judul dan baris keterangan seperti sekarang; No. Ref (`no_po`) dan Tanggal; blok "KEPADA (SUPPLIER)" berisi nama supplier; tabel NO, KODE, NAMA BAHAN, SATUAN, QTY, KETERANGAN (kosong); Total Item; kotak Catatan kosong; tanda tangan "Disiapkan Oleh / Purchasing" (nama user yang mencetak) dan "Dikonfirmasi Oleh / Supplier" (kosong); waktu cetak.

Qty dan satuan memakai satuan beli. Bila berbeda dari satuan dasar, qty dasar tetap dicetak di bawah qty dalam kurung, sehingga informasinya sama dengan lembar lama.

## Pendekatan

1. **PDF dompdf dengan layout Surat Jalan (dipilih).** Seragam dengan dokumen cetak lain.
2. Mempercantik halaman HTML lama. Hasilnya tetap berbeda dari Surat Jalan.
3. Mengarahkan tombol ke "Cetak PO". Dokumen itu memuat harga dan hanya untuk supplier lokal yang sudah disetujui.
