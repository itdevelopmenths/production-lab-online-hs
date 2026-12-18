# 📖 DOKUMENTASI LENGKAP SISTEM SUPPLY CHAIN ONLINE (SC ONLINE)
**CV. Heaven Scent — Divisi Manufaktur & Rantai Pasok**  
*Panduan Lengkap Tujuan Sistem, Alur Bisnis End-to-End, & Bedah Rumus Perhitungan (Versi 2.4)*

---

## 📌 Daftar Isi
1. [Tujuan & Visi Sistem (Mengapa SC Online Dibuat?)](#1-tujuan--visi-sistem-mengapa-sc-online-dibuat)
2. [Konsep Dasar & Arsitektur Bisnis (Wajib Paham untuk Pengguna Baru)](#2-konsep-dasar--arsitektur-bisnis-wajib-paham-untuk-pengguna-baru)
   - [2.1 Tiga Tipe Barang (SKU)](#21-tiga-tipe-barang-sku)
   - [2.2 Tiga Tipe Gudang & Hierarki Lokasi](#22-tiga-tipe-gudang--hierarki-lokasi)
   - [2.3 Lima Peran Pengguna & Pembagian Wewenang](#23-lima-peran-pengguna--pembagian-wewenang)
3. [Alur Penggunaan End-to-End (Gambaran Besar)](#3-alur-penggunaan-end-to-end-gambaran-besar)
4. [Panduan Alur Penggunaan Detail per Modul](#4-panduan-alur-penggunaan-detail-per-modul)
   - [Modul 1: Master Data & Resep BOM (Fondasi Sistem)](#modul-1-master-data--resep-bom-fondasi-sistem)
   - [Modul 2: Analisa Stok, Klasifikasi ABC & Komparasi Multi-Supplier](#modul-2-analisa-stok-klasifikasi-abc--komparasi-multi-supplier)
   - [Modul 3: Purchasing 8-Tahap, Pembayaran Bertahap & Perhitungan Lead Time](#modul-3-purchasing-8-tahap-pembayaran-bertahap--perhitungan-lead-time)
   - [Modul 4: Permintaan Barang (Request) & Pengiriman Fisik (Transfer)](#modul-4-permintaan-barang-request--pengiriman-fisik-transfer)
   - [Modul 5: Produksi Parfum Multi-Produk (Batch & BOM)](#modul-5-produksi-parfum-multi-produk-batch--bom)
   - [Modul 6: Stok, Mutasi, Kartu Stok & Stock Opname](#modul-6-stok-mutasi-kartu-stok--stock-opname)
   - [Modul 7: Beranda (Dashboard) Adaptif & Laporan Analitik](#modul-7-beranda-dashboard-adaptif--laporan-analitik)
5. [Bedah Lengkap Seluruh Rumus & Perhitungan Sistem (Beserta Contoh Nyata)](#5-bedah-lengkap-seluruh-rumus--perhitungan-sistem-beserta-contoh-nyata)
   - [5.1 Rumus Analisa Bahan Lokal](#51-rumus-analisa-bahan-lokal)
   - [5.2 Rumus Analisa Bahan Impor & Klasifikasi ABC](#52-rumus-analisa-bahan-impor--klasifikasi-abc)
   - [5.3 Rumus Analisa Produk Jadi (Fulfillment Multi-Cabang)](#53-rumus-analisa-produk-jadi-fulfillment-multi-cabang)
   - [5.4 Rumus Stok Aktual, Stok Berjalan, Status Peringatan & Hierarki HPP](#54-rumus-stok-aktual-stok-berjalan-status-peringatan--hierarki-hpp)
   - [5.5 Rumus Kalkulasi Biaya PO, Prorata, Konversi Satuan & Alokasi Pembayaran Termin](#55-rumus-kalkulasi-biaya-po-prorata-konversi-satuan--alokasi-pembayaran-termin)
   - [5.6 Rumus Durasi 8-Tahap Purchasing & Rekam Jejak Lead Time Supplier](#56-rumus-durasi-8-tahap-purchasing--rekam-jejak-lead-time-supplier)
   - [5.7 Rumus Batch Produksi (Perhitungan Resep BOM, Kesiapan Bahan, Yield, Defect & Opname)](#57-rumus-batch-produksi-perhitungan-resep-bom-kesiapan-bahan-yield-defect--opname)
   - [5.8 Rumus Validasi QC Transfer & Tingkat Kerusakan (Defect Rate) Gabungan](#58-rumus-validasi-qc-transfer--tingkat-kerusakan-defect-rate-gabungan)
   - [5.9 HPP Produk Jadi: Snapshot per Batch & Lapisan FIFO](#59-hpp-produk-jadi-snapshot-per-batch--lapisan-fifo)
6. [Aturan Keamanan, Anti-Selisih & Pengendalian Operasional](#6-aturan-keamanan-anti-selisih--pengendalian-operasional)
7. [Matriks Hak Akses & Kewenangan per Peran](#7-matriks-hak-akses--kewenangan-per-peran)

---

## 1. Tujuan & Visi Sistem (Mengapa SC Online Dibuat?)

**SC Online (Supply Chain Online) Heaven Scent** adalah sistem perencanaan dan pengelolaan rantai pasok terpadu yang dirancang khusus untuk operasional pengadaan bahan, manufaktur parfum di laboratorium, hingga distribusi produk jadi **CV. Heaven Scent**.

### Masalah Operasional yang Diselesaikan
Sebelum menggunakan SC Online, operasional rantai pasok sering menghadapi 4 kendala utama:
1. **Perhitungan Terpisah-pisah:** Perhitungan kapan harus membeli alkohol, bibit parfum, dan botol kemasan tersebar di berbagai lembar kerja manual sehingga rawan selisih rumus.
2. **Perkiraan Waktu Kirim Supplier yang Tidak Akurat:** Estimasi waktu tunggu (*Lead Time*) kedatangan barang dari supplier hanya menggunakan angka perkiraan kasar, bukan berdasarkan rekam jejak kecepatan pengiriman supplier yang sebenarnya.
3. **Bahan Kurang Saat Akan Produksi:** Bagian laboratorium baru menyadari stok bahan baku atau botol kurang ketika jadwal peracikan sudah akan dimulai.
4. **Selisih Stok & Kerusakan Tanpa Riwayat yang Jelas:** Barang pecah/rusak saat pengiriman antar-gudang atau pemakaian bahan yang tumpah di laboratorium sulit ditelusuri karena belum adanya Kartu Stok terpusat dan pemeriksaan kualitas (QC) yang mengikat.

### Empat Pilar Utama SC Online
> [!IMPORTANT]
> **4 Prinsip Utama Sistem SC Online:**
> 1. **Satu Sumber Acuan Analisa Stok:** Seluruh angka **Batas Minimum (Titik Pesan Ulang)** dan **Target Stok** di seluruh gudang dihitung secara terpusat oleh modul **Analisa Stok**—tidak diinput manual secara terpisah di tabel stok.
> 2. **Rekam Jejak Waktu Kirim Otomatis (8 Tahap PO):** Setiap Purchase Order (PO) dilacak melewati **8 Tahap Berurutan**. Begitu PO selesai di tahap ke-8, durasi nyata pengiriman otomatis memperbarui rata-rata dan maksimum *Lead Time* supplier tersebut di modul Analisa Stok.
> 3. **Kartu Stok Permanen & Transparan:** Tidak ada saldo stok yang bisa berubah tanpa catatan. Setiap penambahan dan pengurangan stok fisik wajib tercatat secara kronologis di dalam **Kartu Stok (Log Pergerakan)**.
> 4. **Pemeriksaan Kualitas (QC) Anti-Selisih & Pemisahan Tugas:** Pengirim barang dilarang mengonfirmasi penerimaan barangnya sendiri. Saat barang diterima atau selesai diproduksi, berlaku rumus wajib: **$\text{Jumlah Baik} + \text{Jumlah Rusak} = \text{Jumlah Dikirim / Rencana}$**.

---

## 2. Konsep Dasar & Arsitektur Bisnis (Wajib Paham untuk Pengguna Baru)

Jika Anda baru pertama kali mempelajari sistem ini, pahami **3 elemen dasar** berikut: **Barang (SKU)**, **Gudang**, dan **Peran Pengguna**.

### 2.1 Tiga Tipe Barang (SKU)
Di dalam sistem, seluruh barang dikelompokkan ke dalam 3 tipe utama:

| Tipe Barang | Nama Bisnis | Contoh Item | Satuan Dasar | Kelompok Analisa | Cara Mendapatkan Stok |
| :--- | :--- | :--- | :---: | :---: | :--- |
| **Bahan Baku** | Bahan Baku Cair | Alkohol 96% (`ALK-01`), Bibit Parfum (`OIL-GOH`) | `ml` | Lokal / Impor | Dibeli dari Supplier melalui **Purchase Order (PO)** |
| **Bahan Kemas** | Bahan Kemasan | Botol 50ml (`BTL-P50`), Tutup Botol (`CAP-01`), Box | `pcs` | Impor / Lokal | Dibeli dari Supplier melalui **Purchase Order (PO)** |
| **Produk Jadi** | Parfum Siap Jual | Parfum GOH 50ml (`GOH-P50`) | `pcs` | Fulfillment | Diproduksi di Lab melalui **Batch Produksi** (menggunakan Bahan Baku + Bahan Kemas sesuai resep **BOM**) |

---

### 2.2 Tiga Tipe Gudang & Hierarki Lokasi
Barang bergerak secara terarah melalui 3 jenis fasilitas gudang:

```mermaid
flowchart LR
    SUP["🏭 Supplier\n(Lokal & Impor)"]
    GDP["🏢 1. Gudang Bahan Baku Pusat\n(GD-PUSAT)"]
    GDO["🧪 2. Gudang Operasional / Lab\n(GD-OPS)"]
    FFP["🏪 3A. Fulfillment Pusat\n(FF-PUSAT)"]
    FFC["🛍️ 3B. Fulfillment Cabang\n(FF-SBY, FF-SOLO, dll.)"]

    SUP -- "Purchase Order (PO)\nTahap 1 s/d 8" --> GDP
    GDP -- "Permintaan Bahan &\nTransfer Pemenuhan" --> GDO
    GDO -- "Batch Produksi\n(Ubah Bahan jadi Parfum)" --> GDO
    GDO -- "Transfer Kirim\nProduk Jadi" --> FFP
    FFP -- "Transfer Antar\nFulfillment" --> FFC
```

1. **Gudang Bahan Baku Pusat (`GD-PUSAT`):**  
   Pintu masuk utama seluruh pembelian bahan baku dan kemasan dari supplier.
2. **Gudang Operasional / Laboratorium (`GD-OPS`):**  
   Gudang di area laboratorium produksi. Menyimpan bahan baku yang diminta dari Gudang Pusat, meraciknya menjadi parfum melalui **Batch Produksi**, dan menyimpan sementara parfum hasil jadi sebelum dikirim ke Fulfillment.
3. **Gudang Fulfillment (`FF-PUSAT`, `FF-SBY`, `FF-SOLO`):**  
   Gudang penyimpanan **Produk Jadi** siap jual. Terdiri dari **Fulfillment Pusat** yang menerima kiriman langsung dari Lab Produksi, serta **Fulfillment Cabang** yang menerima distribusi produk jadi dari Fulfillment Pusat.

---

### 2.3 Lima Peran Pengguna & Pembagian Wewenang
Sistem menerapkan pembagian hak akses berdasarkan **Jabatan (Peran)** dan **Cakupan Lokasi Gudang**:

| Peran | Contoh Pengguna | Cakupan Gudang | Fokus Tugas Harian |
| :--- | :--- | :---: | :--- |
| **Manager** | **Andyka** | Seluruh Gudang | Memantau indikator kinerja seluruh divisi, menyetujui PO, menyetujui Permintaan Barang, mengesampingkan data Lead Time yang tidak wajar, serta mengelola akun & wewenang. |
| **Purchasing** | **Rina** | Seluruh Gudang | Menjalankan **Analisa Stok** (Lokal & Impor), membandingkan kinerja supplier, membuat PO dari hasil analisa, mengawal Tahap 1–7 PO, dan mencatat pembayaran/cicilan tagihan. |
| **Gudang** | **Budi** | Gudang Pusat (`GD-PUSAT`) | Melakukan bongkar muat & cek fisik barang PO datang (**Tahap 7 Unloading**), memposting saldo masuk PO (**Tahap 8 Input Sistem**), serta mengirim bahan baku ke Lab sesuai Permintaan yang disetujui. |
| **Operasional** | **Dedi** | Gudang Operasional (`GD-OPS`) | Mengelola formula **Resep (BOM)**, mengajukan **Permintaan Bahan Baku**, membuat & menjalankan **Batch Produksi** (*Rencana $\rightarrow$ Release $\rightarrow$ Selesai*), mengisi *Opname Batch*, dan mengirim produk jadi ke Fulfillment. |
| **Fulfillment** | **Sari** | Gudang Fulfillment (`FF-PUSAT`, `FF-SBY`, `FF-SOLO`) | Menerima kiriman produk jadi dari Lab, memantau **Analisa Stok Produk Jadi** lintas cabang, mengajukan **Permintaan Produk Jadi**, dan mendistribusikan stok antar-cabang. |

---

## 3. Alur Penggunaan End-to-End (Gambaran Besar)

Bagaimana seluruh divisi bekerja sama dari awal sampai parfum siap dijual di cabang? Ikuti **5 Fase Siklus Rantai Pasok** berikut:

```mermaid
flowchart TD
    subgraph F1["FASE 1: Perencanaan & Analisa Kebutuhan"]
        A1["Data Master & Resep BOM\nsudah terdaftar"] --> A2["Purchasing / Fulfillment:\nBuka Menu Analisa Stok"]
        A2 --> A3{"Apakah Stok Tersedia\n<= Batas Minimum?"}
        A3 -- "Ya (Status: ORDER / PO)" --> A4["Rekomendasi Order otomatis\ndibulatkan ke kelipatan MOQ"]
    end

    subgraph F2["FASE 2: Pengadaan & 8-Tahap Purchasing"]
        A4 -- "Untuk Bahan Lokal / Impor" --> B1["Purchasing: Buat PO\n(Tahap 1: Perencanaan)"]
        B1 --> B2["Purchasing: Konfirmasi Supplier\n(Tahap 2)"]
        B2 --> B2b["Manager: Setujui PO\n(Tahap 3: Approval, PO Terkunci)"]
        B2b --> B3["Purchasing: Bayar/Tempo, PO Terbit, Kirim\n(Tahap 4 - 6)"]
        B3 --> B4["Gudang: Unloading & Cek Fisik\n(Tahap 7: Belum Tambah Stok)"]
        B4 --> B5["Gudang: Input Sistem & Posting\n(Tahap 8: Stok Pusat Bertambah & Catat Lead Time)"]
    end

    subgraph F3["FASE 3: Permintaan & Pengiriman Bahan ke Lab"]
        B5 --> C1["Operasional Lab: Buat Rencana Batch\n(Sistem cek Kesiapan Bahan di Lab)"]
        C1 --> C2{"Stok Bahan di\nLab Cukup?"}
        C2 -- "Kurang (Stok Kurang)" --> C3["Operasional: Buat Permintaan Bahan Baku\n& Ajukan ke Manager"]
        C3 --> C4["Manager: Setujui Permintaan"]
        C4 --> C5["Gudang Pusat: Buat Transfer Pemenuhan\n& Klik 'Kirim Sekarang' (Stok Pusat berkurang)"]
        C5 --> C6["Operasional Lab: Terima & QC Barang\n(Jumlah Baik masuk ke Stok Lab)"]
    end

    subgraph F4["FASE 4: Eksekusi Produksi Parfum (Batch)"]
        C2 -- "Cukup (Siap Rilis)" --> D1["Operasional: Klik 'Release & Issue'\n(Stok Bahan di Lab otomatis dipotong)"]
        C6 --> D1
        D1 --> D2["Proses Peracikan, Maserasi & Pengisian Botol"]
        D2 --> D3["Operasional: Klik 'Selesaikan Batch'\nInput Hasil Baik + Hasil Rusak = Target Rencana"]
        D3 --> D4["Hasil Baik otomatis masuk Stok Produk Jadi\ndi Lab + Hitung Yield (%)"]
        D4 --> D5["Operasional: Input Opname Batch\n(Bandingkan Resep Teoritis vs Pemakaian Aktual)"]
    end

    subgraph F5["FASE 5: Distribusi ke Fulfillment & Cabang"]
        D5 --> E1["Operasional: Klik 'Kirim ke Fulfillment'\n& Kirim Barang (Stok Lab berkurang)"]
        E1 --> E2["Fulfillment Pusat: Terima & QC Produk Jadi\n(Jumlah Baik masuk ke Stok Fulfillment Pusat)"]
        E2 --> E3["Fulfillment: Buat Transfer Antar-Fulfillment\nke Cabang (Surabaya / Solo)"]
    end
```

---

## 4. Panduan Alur Penggunaan Detail per Modul

---

### Modul 1: Master Data & Resep BOM (Fondasi Sistem)

Sebelum transaksi operasional dijalankan, data induk harus disiapkan di kelompok menu **Master Data**:
1. **Satuan (UOM):** Mendefinisikan satuan ukuran seperti `ml`, `liter`, `pcs`, `lusin`, `karton`, `jerigen` beserta faktor konversinya.
2. **Kategori, Varian & Klasifikasi ABC:**
   - **Klasifikasi ABC:** Mengatur kelas prioritas bahan impor beserta tambahan hari pengamannya, yaitu `Wajib A (+4 hari)`, `A (+4 hari)`, `B (+2 hari)`, dan `C (+0 hari)`.
3. **Gudang:** Mendaftarkan lokasi gudang, jenisnya (Bahan Baku Pusat, Operasional, atau Fulfillment), serta pengaturan izin stok negatif.
4. **Supplier:** Mendaftarkan pemasok lokal maupun impor beserta skema pembayaran bawaannya (Termin, Tempo, atau Lunas/Cash).
5. **Produk:**
   - Menentukan kode SKU, Nama Barang, Tipe (`Bahan Baku`, `Bahan Kemas`, `Produk Jadi`), Satuan Dasar, Minimal Pembelian (`MOQ`), Faktor Konversi satuan beli, Harga Pokok (HPP), Kelompok Analisa (`Lokal` / `Impor`), serta daftar Supplier penyedianya.
6. **BOM (Resep Produk Jadi):**
   - Menghubungkan 1 unit **Produk Jadi** dengan daftar komponen **Bahan Baku & Kemasan** beserta takaran per unitnya.
   - *Contoh Resep `Parfum GOH 50ml` (`GOH-P50`):*
     - Alkohol 96% (`ALK-01`) = `40 ml`
     - Bibit Parfum GOH (`OIL-GOH`) = `8 ml`
     - Botol 50ml (`BTL-P50`) = `1 pcs`
     - Tutup Botol (`CAP-01`) = `1 pcs`
   - Tersedia pula menu **Impor BOM** untuk mengunggah file daftar resep secara massal.

---

### Modul 2: Analisa Stok, Klasifikasi ABC & Komparasi Multi-Supplier

Menu **Analisa Stok** adalah pusat perhitungan otomatis. Tab Lokal & Impor **dihitung ulang otomatis setiap dibuka** (hasil < 60 detik dipakai ulang; tombol **Muat Ulang** memaksa hitung ulang), dan **anggota analisa harus didaftarkan eksplisit** lewat **Tambah SKU** atau field *Profil Analisa* di master Produk. Bahan baru tidak otomatis masuk. Tab Produk Jadi (Produksi) otomatis mengikuti daftar Fulfillment. Tab utama:

#### 1. Tab Lokal
Terbagi menjadi 4 tampilan informasi yang saling terhubung:
- **Rekomendasi Order:** Menampilkan status akhir setiap bahan lokal (`ORDER` atau `TIDAK`), kuantitas yang harus dipesan setelah pembulatan MOQ, konversi ke satuan beli, dan total nominal rupiahnya.
- **Analisa Stok:** Menampilkan parameter pemakaian rata-rata 4 bulan, pemakaian harian rata-rata (*ADU*), rata-rata waktu kirim (*Total Average Lead Time*), *Safety Stock*, *Review Period*, *Batas Minimum*, dan *Target Stock*.
- **Ringkasan Lead Time:** Menampilkan perbandingan *Average Lead Time*, *Max Lead Time*, *Tambahan Buffer Hari*, dan asal datanya (otomatis dari riwayat PO selesai atau input manual).
- **Rincian 8 Tahap Lead Time:** Membedah waktu tunggu ke dalam 8 tahapan pengadaan (Skenario Rata-Rata dan Skenario Maksimum).

#### 2. Tab Impor
- Dirancang khusus untuk bahan dan kemasan impor yang memiliki waktu tunggu pengiriman panjang (misal 45–114 hari).
- Memperhitungkan **Klasifikasi ABC** (tambahan hari pengaman otomatis), **ADU Base**, **ADU ETA** (penyesuaian laju konsumsi selama masa tunggu kapal/kargo), dan **Proyeksi Stok saat Kedatangan (ETA)**.

#### 3. Tab Fulfillment (Produk Jadi)
- Menghitung kebutuhan stok produk jadi di setiap gudang cabang (`FF-PUSAT`, `FF-SBY`, `FF-SOLO`) berdasarkan penjualan rata-rata cabang, waktu distribusi, dan cadangan distribusi, lalu menggabungkannya ke tingkat Nasional (`ALL`).
- Jika berstatus `ORDER`, artinya **Laboratorium Operasional perlu menjadwalkan Batch Produksi baru**.

#### 4. Tab Riwayat Snapshot
- Ketika pengguna mengklik tombol **"Finalisasi ke Riwayat"** di tab Lokal, Impor, Produksi, atau Fulfillment, sistem menghitung ulang lalu mengunci angka analisa tab tersebut sebagai arsip permanen (satu **sesi** finalisasi) dan bukti historis mengapa suatu PO/batch dibuat pada tanggal tersebut.
- Riwayat dikelompokkan **Bulan → Sesi finalisasi → Item** (mis. "Analisa November 2026" → sesi 21/11 14:05 oleh Rina, 112 item). Pilih bulan untuk melihat seluruh snapshot bulan itu, lalu klik kartu sesi untuk menyaring itemnya.

#### Fitur Unggulan di Modul Analisa Stok:
- **Perbandingan Multi-Supplier:** Satu bahan baku dapat disuplai oleh beberapa pemasok. Pengguna dapat membuka jendela perbandingan untuk melihat simulasi *Average Lead Time*, *Max Lead Time*, *Batas Minimum*, dan *Target Stock* dari masing-masing pemasok berdasarkan rekam jejak PO nyata, lalu memilih pemasok terbaik.
- **Buat PO Otomatis:** Centang barang yang berstatus `ORDER`/`PO`, klik **"Buat PO"**, dan sistem langsung menyiapkan formulir PO dengan daftar barang dan jumlah rekomendasi yang sudah terisi otomatis.

---

### Modul 3: Purchasing 8-Tahap, Pembayaran Bertahap & Perhitungan Lead Time

Menu **Purchasing** mengelola siklus pesanan pembelian (PO) dari perencanaan hingga stok masuk ke Gudang Pusat dan tagihan lunas.

#### A. Pelacakan 8 Tahap Pengadaan (8-Stage Tracker)
Setiap PO wajib melewati **8 tahap secara berurutan tanpa boleh melompati tahap**. Konfirmasi supplier dilakukan **sebelum** approval Manager:

```mermaid
flowchart LR
    S1["1. Perencanaan\n(Purchasing)"] --> S2["2. Konfirmasi\nSupplier\n(Purchasing)"]
    S2 --> S3{"3. Approval\n(Manager)"}
    S3 -- "Ditolak\n(Putaran Baru)" --> S2
    S3 -- "Disetujui\n(PO Terkunci)" --> S4["4. Pembayaran / DP\natau Lanjut tanpa DP\n(Purchasing)"]
    S4 --> S5["5. PO Terbit\n(Purchasing)"]
    S5 --> S6["6. Pengiriman\n(Purchasing)"]
    S6 --> S7["7. Unloading\ndi Gudang\n(Gudang)"]
    S7 --> S8["8. Input Sistem &\nPosting Stok\n(Gudang)"]
```

| Urutan | Nama Tahap | Penanggung Jawab | Apa yang Terjadi pada Tahap Ini? |
| :---: | :--- | :---: | :--- |
| **1** | **Perencanaan** | Purchasing | Staf Purchasing membuat PO. PO masih dapat diedit penuh. Saat tahap selesai, Konfirmasi Supplier dimulai pada waktu yang sama. |
| **2** | **Konfirmasi Supplier** | Purchasing | Mencatat konfirmasi kesanggupan kuantitas, harga, nomor referensi supplier, dan estimasi kedatangan (ETA). PO masih dapat diedit penuh pada tahap ini. |
| **3** | **Approval** | Manager | Manager memeriksa harga, jumlah, dan termin pembayaran. Jika **Setuju**, PO **terkunci** dan lanjut ke Pembayaran. Jika **Tolak** dengan alasan wajib, dokumen kembali ke **Konfirmasi Supplier** dan sistem membuka **Putaran Baru**. |
| **4** | **Pembayaran** | Purchasing | Dua jalur penyelesaian:<br>1. **Tombol "Dibayarkan":** Wajib sudah mencatat minimal 1 pembayaran (DP/Termin/Pelunasan) dengan nominal $> 0$.<br>2. **Tombol "Lanjut tanpa DP":** Berlaku untuk semua skema bayar (Cash/Termin/Tempo), boleh lanjut tanpa uang muka; pembayaran dicatat menyusul. Pembayaran hanya dapat dicatat setelah PO disetujui Manager. |
| **5** | **PO Terbit** | Purchasing | Dokumen PO resmi dikirimkan kepada supplier sebagai perintah pemenuhan pesanan. |
| **6** | **Pengiriman** | Purchasing | Barang diserahkan ke ekspedisi. Data pengiriman bersifat opsional: moda pengiriman (darat/laut/udara), nomor resi, nomor kontainer, dan perkiraan tanggal tiba. |
| **7** | **Unloading (Bongkar Muat)** | Gudang | Barang tiba di Gudang Pusat. Petugas gudang mengisi rincian per jenis beserta catatannya jika ada selisih; **Qty Fisik** (barang baik) dihitung otomatis (lihat *Rincian Selisih Penerimaan* di bawah). HPP per satuan tetap mengikuti harga PO. **Saldo stok sistem belum bertambah pada tahap ini!** |
| **8** | **Input Sistem (Posting Stok)** | Gudang | Petugas gudang menyelesaikan tahap ini. Secara otomatis:<br>1. Saldo stok **Gudang Pusat** bertambah sebesar Qty Fisik dikurangi barang retur.<br>2. Kartu Stok **Masuk (IN)** tercatat; barang rusak, susut, dan reject juga tercatat **Keluar (OUT)**.<br>3. Status PO menjadi **Selesai**.<br>4. Sistem menghitung durasi menit & hari untuk seluruh tahap dan memperbarui rata-rata serta maksimum *Lead Time* supplier tersebut! |

**Rincian Selisih Penerimaan**

| Jenis | Kelompok | Kartu Stok | Barang Rusak |
|---|---|---|---|
| Sesuai (dibuat sistem) | Sesuai | Masuk | tidak |
| Rusak, Susut / Penguapan, Reject QC | Rugi | Masuk lalu Keluar | ya |
| Kurang Kirim | Rugi | tidak dicatat | tidak |
| Free / Bonus Supplier, Lebih Kirim Ditagih, Toleransi Kemasan / Timbang | Untung | Masuk | tidak |
| Lebih Kirim Diretur | Untung | tidak dicatat | tidak |

Aturan angka per barang: `Qty Fisik = Qty PO + total Untung - total Rugi`, dihitung sistem. Qty tiap rincian bebas. Baris Sesuai = `Qty PO - total Rugi` dan tidak boleh negatif. Catatan wajib untuk setiap baris selain Sesuai. Jenis "Lebih Kirim, Ditagih" hanya label; tagihan PO tidak berubah.

Contoh kartu stok (PO 100):

| Kasus | Kartu Stok | Stok bertambah |
|---|---|---|
| Baik 90, rusak 10 | Masuk 100, Keluar 10 | 90 |
| Baik 90, kurang kirim 10 | Masuk 90 | 90 |
| Baik 200, free 100 | Masuk 100 (Pembelian), Masuk 100 (Free) | 200 |
| Baik 120, retur 20 | Masuk 100 | 100 |
| Baik 0, rusak 100 | Masuk 100, Keluar 100 | 0 |

Barang free dicatat sebagai baris Masuk tersendiri. Seluruh qty diterima dari baris PO berharga Rp0 juga tercatat free. Barang free tidak bernilai dan tidak menurunkan HPP (lihat [5.4](#54-rumus-stok-aktual-stok-berjalan-status-peringatan--hierarki-hpp)).

Penerimaan lama tanpa rincian tetap memakai aturan lama (selisih kurang dihitung rusak).

User Gudang hanya dapat melihat PO mulai tahap PO Terbit; PO pada tahap sebelumnya tidak muncul di daftar dan tidak dapat dibuka lewat tautan langsung.

**Lembar Rincian Bahan untuk Supplier.** Purchasing dapat mencetak daftar bahan dan qty sebuah PO sebagai PDF berformat sama dengan Surat Jalan (kop perusahaan, tabel bahan, kolom tanda tangan). Lembar tidak memuat harga maupun catatan internal PO, dan hanya untuk user dengan izin `purchasing.edit`.

| Kondisi PO | Letak tombol | Judul lembar |
|---|---|---|
| Konfirmasi Supplier (termasuk setelah ditolak Manager) | Panel tahap aktif di detail PO | Rincian Permintaan Bahan, "Bukan PO resmi, menunggu konfirmasi" |
| Sudah disetujui Manager, termasuk selesai | Kolom aksi daftar Purchasing | Rincian Pemesanan Bahan, nama dan tanggal Manager penyetuju |
| Perencanaan, menunggu approval, atau dibatalkan | Tidak ada | Lembar tidak dapat dibuka |

#### B. PO Terkunci Setelah Approval (Tidak Ada Direct Edit maupun Revisi)
- Seluruh data PO (barang, jumlah, harga, diskon, PPN, ongkos kirim, ETA, dan sebagainya) hanya dapat diubah pada tahap **Perencanaan** dan **Konfirmasi Supplier**, yaitu sebelum approval Manager.
- Setelah Manager menyetujui, tidak ada lagi edit data, direct edit, maupun pengajuan revisi komitmen.
- Jika ditemukan kesalahan setelah approval, Manager membatalkan PO (alasan wajib) lalu Purchasing membuat PO baru.
- Pencatatan pembayaran dan termin tetap dapat dilakukan setelah approval.

---

### Modul 4: Permintaan Barang (Request) & Pengiriman Fisik (Transfer)

Sistem memisahkan secara tegas antara **Dokumen Permintaan (`Permintaan Barang`)** dan **Dokumen Pengiriman Fisik (`Transfer Barang`)**.

#### Mengapa Dipisahkan?
- **Permintaan Barang:** Adalah tiket permohonan internal yang membutuhkan persetujuan Manager. **Membuat, menyetujui, atau menolak Permintaan tidak pernah memotong atau menambah stok fisik.**
- **Transfer Barang:** Adalah eksekusi pengiriman fisik keluar-masuk barang antar-gudang yang dilengkapi **Surat Jalan** dan **Pemeriksaan QC Penerimaan**.

#### Alur 1: Siklus Permintaan Barang
1. **Jenis Permintaan:**
   - **Bahan Baku Operasional:** Dibuat oleh Tim Operasional Lab untuk meminta Bahan Baku/Kemasan dari Gudang Pusat (`GD-PUSAT` $\rightarrow$ `GD-OPS`).
   - **Produk Jadi Fulfillment:** Dibuat oleh Tim Fulfillment untuk meminta Produk Jadi.
2. **Siklus Status Permintaan:**
   - **Draft** $\rightarrow$ klik **Ajukan ke Manajer** $\rightarrow$ **Diajukan**.
   - Manager meninjau dokumen: klik **Setujui Permintaan** ($\rightarrow$ **Disetujui**) atau **Tolak** dengan alasan wajib ($\rightarrow$ **Ditolak**).
   - *Aturan Pengaman Revisi:* Jika Permintaan yang sudah **Disetujui** diubah kembali isinya oleh pemohon (selama belum dibuatkan Transfer), statusnya **otomatis kembali menjadi Diajukan** dan wajib disetujui ulang oleh Manager!

#### Alur 2: Siklus Pengiriman Fisik (Transfer Barang)
Terdapat 5 jenis Transfer yang didukung sistem:
1. **Transfer / Pemenuhan Bahan Baku:** Pengiriman bahan baku dari Gudang Pusat ke Lab. Referensi Request bersifat **opsional**: dengan Request, harus Permintaan Bahan yang sudah Disetujui; tanpa Request, gudang tujuan wajib bertipe operasional. Biaya bahan tambahan batch (HPP Produk Jadi) hanya menghitung transfer yang merujuk Request.
2. **Kirim Produk Jadi:** Pengiriman parfum hasil produksi dari Lab ke Fulfillment (merujuk pada Batch Produksi yang sudah Selesai atau Permintaan Produk Jadi yang Disetujui).
3. **Transfer Antar-Fulfillment:** Distribusi produk jadi antar gudang Fulfillment (misal `FF-PUSAT` $\rightarrow$ `FF-SBY`), dapat dibuat langsung tanpa dokumen Permintaan.
4. **Retur Bahan Baku:** Pengembalian bahan baku dari Lab ke Gudang Pusat.
5. **Retur Produk Jadi:** Pengembalian produk jadi antar gudang.

```mermaid
stateDiagram-v2
    [*] --> Draft: Buat Transfer
    Draft --> Dikirim: Pengirim klik "Kirim Sekarang"\n(Stok Gudang Asal langsung BERKURANG)
    Dikirim --> Selesai: Penerima klik "Konfirmasi Penerimaan Barang"\n(Jumlah Baik masuk Stok Tujuan,\nJumlah Rusak masuk Laporan Defect)
    Draft --> Dibatalkan: Batal saat masih Draft\n(Tanpa mutasi stok, Permintaan kembali 'Disetujui')
    Dikirim --> Dibatalkan: Batal saat sedang In-Transit\n(Stok otomatis DIKEMBALIKAN ke Gudang Asal!)
```

> [!TIP]
> **Pengembalian Stok Otomatis Saat Pembatalan In-Transit:**  
> Jika barang sudah telanjur berstatus **In Transit / Dikirim** (saldo gudang pengirim sudah terpotong), namun pengiriman dibatalkan sebelum diterima gudang tujuan, pembatalan Transfer akan **otomatis mengembalikan saldo stok ke Gudang Pengirim** dan mengembalikan status Permintaan terkait menjadi **Disetujui** agar dapat dibuatkan pengiriman pengganti!

---

### Modul 5: Produksi Parfum Multi-Produk (Batch & BOM)

Menu **Produksi** mengelola proses pembuatan parfum di laboratorium. Satu nomor Batch mendukung **Multi-Produk** (meracik beberapa varian parfum sekaligus dalam satu sesi produksi).

```mermaid
flowchart LR
    B1["1. Buat Rencana Batch\n(Status: Rencana)\nHitung Resep BOM Otomatis"] --> B2{"Cek Kesiapan Bahan\ndi Gudang Operasional"}
    B2 -- "Stok Kurang" --> B3["Klik 'Request Bahan yang Kurang'\nke Gudang Pusat"]
    B3 --> B2
    B2 -- "Siap Rilis" --> B4["2. Klik 'Release & Issue'\n(Status: Release)\nPotong Stok Bahan Lab"]
    B4 --> B5["3. Klik 'Selesaikan Batch'\n(Status: Selesai)\nCatat Hasil Baik & Rusak"]
    B5 --> B6["4. Input Opname Batch &\nKirim ke Fulfillment"]
```

#### Tahapan Lengkap Siklus Batch:
1. **Buat Rencana Batch (`Status: Rencana`):**
   - Staf Operasional memilih Gudang Operasional (`GD-OPS`), Gudang Tujuan (`FF-PUSAT`), Tanggal, serta satu atau beberapa **Produk Jadi** beserta **Target Rencana** masing-masing.
   - **Perhitungan Resep Otomatis:** Sistem mengalikan kebutuhan bahan per unit dengan Target Rencana dari seluruh produk yang dipilih, lalu menjumlahkannya per bahan baku ke dalam tabel **Alokasi Bahan Baku**.
   - **Indikator Kesiapan Bahan & Peringatan Dini:** Pada halaman detail batch, sistem otomatis mengecek apakah stok fisik di Gudang Operasional cukup. Jika kurang, muncul peringatan merah **`Stok Kurang`** beserta tombol pintas **`Request Bahan yang Kurang`** untuk langsung membuat Permintaan Bahan ke Gudang Pusat sejumlah kekurangannya saja.
2. **Release & Issue Bahan (`Status: Release`):**
   - Saat bahan di Gudang Operasional sudah lengkap dan proses peracikan siap dimulai, klik **"Release & Issue"**.
   - Sistem memotong saldo stok bahan baku di Gudang Operasional secara otomatis dan mencatatnya di Kartu Stok.
   - *Catatan:* Jika ada satu saja bahan yang saldonya kurang di Gudang Operasional, sistem akan menolak memulai produksi.
   - **Release terkunci** selama ada bahan kurang di Gudang Operasional (kecuali gudang mengizinkan stok minus). Request Bahan terisi otomatis sebesar kekurangannya.
   - **Bahan tambahan setelah Release** hanya diperlukan bila stok Gudang Operasional tidak cukup untuk menutup Loss pada rekonsiliasi. Menyimpan rekonsiliasi **tidak** membuat Request. Pengguna membuat Request Bahan sendiri lewat tombol **Penyesuaian Bahan** (satu-satunya tombol permintaan bahan pada batch Release); form itu menyebut kekurangan per bahan, dan Request langsung diajukan ke Manajer.
   - **Penyelesaian batch terkunci** selama stok Gudang Operasional ditambah Koreksi lebih kecil dari Loss (kecuali gudang mengizinkan stok minus). Request yang masih menunggu tidak mengunci bila stoknya sudah cukup. Bahan tambahan yang diterima tetap menjadi stok; yang dipotong saat batch selesai hanya Loss.
   - **Setelah Release**, kartu Progres Pemenuhan dan isian otomatis Request Bahan hanya menghitung bahan tambahan (resep sudah di-issue). Request Bahan dari form untuk batch Release juga dianggap bahan tambahan.
   - **Jejak audit** mencatat per bahan: stok sebelum/sesudah saat Release dan Selesai, Terpakai, Loss, dan Koreksi lama/baru, serta alasan, catatan, sumber, dan nomor Request setiap penambahan bahan.
3. **Selesaikan Batch & Pemeriksaan Hasil (`Status: Selesai`):**
   - **Penyelesaian terkunci** selama ada bahan yang belum direkonsiliasi atau stok untuk Loss kurang (lihat butir 4).
   - Saat batch selesai, qty **Koreksi** masuk lagi ke stok Gudang Operasional (Kartu Stok: `Sisa dikembalikan {no_batch}`), lalu qty **Loss** dikeluarkan (Kartu Stok: `Loss {no_batch}`). Angka rekonsiliasi terkunci setelah Selesai.
   - Setelah proses pengisian botol dan pengemasan selesai, masukkan hasil akhir untuk setiap produk jadi:
     - **Hasil Baik:** Jumlah parfum lulus QC.
     - **Hasil Rusak:** Jumlah produk gagal/pecah/bocor saat produksi.
   - **Aturan Wajib:** $\text{Hasil Baik} + \text{Hasil Rusak}$ **harus sama persis** dengan $\text{Target Rencana}$!
   - Sistem otomatis menambahkan **Hasil Baik** ke dalam saldo stok produk jadi di Gudang Operasional serta menghitung persentase **Yield (%)** dan **Defect Rate (%)**.
4. **Rekonsiliasi Bahan Baku (diisi selama Release):**
   - Untuk setiap bahan: $\text{Terpakai} = \text{Resep} - \text{Koreksi} + \text{Loss}$. Terpakai mengikuti BOM dan tidak diisi manual.
   - **Koreksi** (diisi) = pengurang resep bila pemakaian lebih sedikit: bilangan bulat 0 sampai Resep, wajib berketerangan. **Loss** (diisi) = yang hilang atau rusak, wajib beralasan dan berketerangan, masuk menu Barang Rusak.
   - **Diterima** = qty baik semua transfer selesai untuk batch itu, termasuk bahan tambahan. **Kembali** (dihitung) $= \max(0, \max(0, \text{Diterima} - \text{Resep}) + \text{Koreksi} - \text{Loss})$, yaitu sisa di Gudang Operasional dari kiriman batch ini.
   - Contoh: resep 60, diterima 80, Loss 10: Terpakai 70, Kembali 10. Dengan Koreksi 2: Terpakai 68, Kembali 12.
   - Sisa tidak dikunci untuk batch itu. Loss diambil dari stok nyata Gudang Operasional.
   - Loss yang sudah tercatat sebelum rekonsiliasi pertama (Penyesuaian Bahan atau opname lama) terisi otomatis di kolom Loss.
   - Menyimpan rekonsiliasi **tidak menggerakkan stok**; stok bergerak sekali saat batch diselesaikan.
   - Batch Selesai yang direkonsiliasi sebelum aturan ini menampilkan angka tersimpan apa adanya. Batch yang masih Release harus menyimpan rekonsiliasi sekali lagi. Bila Terpakai lama tidak sama dengan Resep, halaman menyebut angka lama beserta saran isian Koreksi atau Loss.
   - **Bukti opname per bahan** (di bawah tabel): nomor Transfer dan Request, qty diminta/dikirim/diterima, barang rusak saat terima, file evidence, loss dan pengembalian, serta mutasi Kartu Stok batch. PO dan supplier asli hanya tampil bila bahan diambil lewat Picking List rak; selain itu tampil supplier master.
5. **Kirim Produk Jadi ke Fulfillment:**
   - Klik tombol **"Kirim ke Fulfillment"** untuk membuat dokumen Transfer pengiriman produk jadi berisi seluruh **Hasil Baik** dari batch tersebut menuju Gudang Fulfillment.

---

### Modul 6: Stok, Mutasi, Kartu Stok & Stock Opname

Menu **Stok & Mutasi** adalah pusat pemantauan fisik dan nilai persediaan di seluruh gudang.

1. **Tabel Saldo Stok (`Stok Aktual` vs `Stok Berjalan`):**
   - Dapat disaring per gudang spesifik atau per kelompok jenis gudang (*Bahan Baku*, *Operasional*, *Fulfillment*) serta kategori barang.
   - Filter tanggal **Dari** / **Sampai** (boleh salah satu, inklusif) hanya menampilkan barang yang bergerak di Kartu Stok pada rentang itu, dengan kolom **Masuk**, **Masuk Free**, dan **Keluar**. Stok Aktual, Status, dan Nilai Stok tetap posisi hari ini. Rentang yang sama dibawa ke Kartu Stok.
   - Menampilkan **Batas Min (Analisa)**, **Stok Aktual** (fisik di rak), **Stok Berjalan** (barang yang sedang dalam perjalanan menuju gudang tersebut), **Status** (`ORDER` merah vs `AMAN` hijau), **HPP**, dan **Nilai Stok**.
2. **Kartu Stok & Log Pergerakan:**
   - Menyajikan riwayat kronologis setiap mutasi **MASUK (IN)** dan **KELUAR (OUT)**, lengkap dengan **Saldo Sebelum $\rightarrow$ Saldo Sesudah**, nama petugas, waktu transaksi, dan nomor dokumen sumbernya (PO, Transfer, Batch Produksi, atau Opname).
3. **Mutasi Manual & Opname Fisik:**
   - **Mutasi Manual:** Mencatat penyesuaian masuk/keluar langsung dengan alasan wajib. Tipe **Masuk (IN) – Free** dipakai untuk barang bonus.
   - **Stok Awal** mencatat barang yang sudah ada sebelum masuk sistem; HPP per satuan wajib dan hanya sekali per barang per gudang. **Masuk (IN)** boleh membawa HPP per satuan; bila kosong, rata-rata tidak berubah. Harga yang sudah disimpan tidak bisa diubah, karena itu ada konfirmasi sebelum simpan. Angka memakai format Indonesia (`1.500` = seribu lima ratus, `466,67`).
   - **Opname Fisik:** Pengguna cukup memasukkan **Jumlah Fisik Aktual** hasil perhitungan di rak. Sistem otomatis menghitung selisihnya ($\Delta = \text{Jumlah Fisik Baru} - \text{Saldo Sistem Saat Ini}$) dan mencatat penyesuaian `MASUK` (jika $\Delta > 0$) atau `KELUAR` (jika $\Delta < 0$) di Kartu Stok.
   - Untuk barang yang dicatat per lokasi rak, aturan mutasi dan opname berbeda; lihat [5.12](#512-lokasi-rak).
4. **HPP Produk Jadi (Menu Terpisah):**
   - Menu **HPP Produk Jadi** (grup Stok) menampilkan biaya produksi per batch dan sisa stok per lapisan FIFO. Kolom HPP dan Nilai Stok di layar Stok & Mutasi **tidak berubah** (tetap HPP BOM saat ini). Rumus dan aturannya ada di [5.9](#59-hpp-produk-jadi-snapshot-per-batch--lapisan-fifo).

---

### Modul 7: Beranda (Dashboard) Adaptif & Laporan Analitik

1. **Beranda (Dashboard) Sesuai Jabatan:**
   - Halaman **Beranda** otomatis menyesuaikan indikator utama dan **Antrean Tugas Prioritas** sesuai peran pengguna yang sedang masuk:
     - **Manager:** Antrean PO butuh persetujuan/revisi, Permintaan Barang menunggu persetujuan, total komitmen tagihan PO, tingkat kerusakan gabungan bulan ini, dan peringatan stok kritis.
     - **Purchasing:** Daftar bahan lokal & impor yang perlu dipesan (`ORDER`), PO sedang berjalan, PO terlambat dari jadwal, total komitmen tagihan, dan pemantauan ekspedisi.
     - **Gudang:** Kedatangan PO siap bongkar muat (Tahap 7), PO menunggu posting stok (Tahap 8), draft transfer perlu dikirim, kiriman masuk di jalan, dan catatan kerusakan terbaru.
     - **Operasional:** Rencana batch yang siap rilis vs kurang bahan, batch yang sedang diracik, dan status permintaan bahan ke Gudang Pusat.
     - **Fulfillment:** Total saldo produk jadi di seluruh cabang, kiriman produk jadi dari Lab, transfer antar-cabang, dan produk jadi yang stoknya menipis.
2. **Pusat Laporan:**
   - Menyediakan laporan lengkap yang dapat diunduh ke Excel: **Laporan Stok Rendah**, **Laporan Produksi**, **Pemakaian Bahan**, **Laporan Defect & Kerusakan**, **Laporan Purchasing**, **Laporan Lead Time Supplier (Hari & Jam)**, serta **Laporan Distribusi Fulfillment**.

---

## 5. Bedah Lengkap Seluruh Rumus & Perhitungan Sistem (Beserta Contoh Nyata)

Bagian ini menjelaskan **seluruh rumus perhitungan** yang digunakan oleh sistem beserta simulasi angka nyatanya agar mudah dipahami dan diverifikasi.

---

### 5.0 Sumber ADU Berantai (Fulfillment → Produksi → Gudang Pusat)

ADU (*Average Daily Usage*) dihitung berantai mengikuti alur Excel analisa, dari kebutuhan riil (penjualan dan pemakaian), bukan dari dokumen permintaan antar gudang. Jendela pemakaian **lokal** = **4 bulan terakhir** (bergulir, inklusif). Jendela pemakaian **impor** = **N hari terakhir sampai hari ini** (bergulir, inklusif; standar $N = 122$, rentang $30\text{–}365$), diatur global oleh pemegang permission `analisa.periode_impor` (standar: Manager) di panel *Periode OUT* tab Impor. Jumlah hari impor tetap, tidak bergantung panjang bulan.

| Tingkat | Barang | Sumber ADU | Dipakai untuk |
| :--- | :--- | :--- | :--- |
| **1. Gudang Fulfillment** | Produk jadi | Input **Terjual rata-rata/bulan** per gudang: $\text{ADU}_g = \text{Terjual}_g / 30$ (tanpa pembulatan, sesuai Excel) | Kebutuhan kirim ke fulfillment (5.3) |
| **2. Gudang Produksi** | Produk jadi | $\text{ADU} = \sum_g \text{ADU}_g$ seluruh gudang fulfillment | Rekomendasi produksi (batch) |
| **3. Gudang Pusat** | Bahan baku & kemasan | Pemakaian bahan di **batch produksi** 4 bulan ($P$). Lokal: $\text{ADU} = (P / 4) / 30$ (sesuai Excel "Terjual rata-rata ÷ 30"). Impor: $\text{ADU Base} = P_N / N$, $P_N$ = pemakaian dalam N hari terakhir (standar ÷122) | Analisa Bahan Lokal (5.1) & Impor (5.2) |

- Pemakaian bahan = kartu stok **keluar** ber-referensi `batch_produksi` (tercatat otomatis saat batch di-*release*), untuk produk bertipe bahan/kemas.
- **Bahan tanpa riwayat pemakaian 4 bulan** (mis. varian baru) memakai proyeksi BOM: $\text{ADU}_{\text{bahan}} = \sum_{pj} \text{ADU}_{pj} \times \text{Takaran per Unit}_{pj,\text{bahan}}$. Begitu ada pemakaian riil, angka pemakaian yang dipakai.

#### Analisa Barang Jadi di Gudang Produksi
Untuk setiap produk jadi (gudang produksi = gudang operasional batch terakhir produk tsb; jika belum ada, gudang operasional aktif pertama):
- $\text{ADU} = \sum_g \text{ADU}_g$ dari Analisa Fulfillment.
- **Lead Time Produksi** rata-rata dan maksimum diambil dari batch yang sudah selesai: durasi = waktu rencana batch dibuat sampai batch diselesaikan (hari, 1 desimal).
- $\text{Safety Stock (Hari)} = \max(0, LT_{\text{max}} - LT_{\text{avg}})$
- $\text{Batas Minimum} = \text{ADU} \times (LT_{\text{avg}} + \text{Safety})$, $\text{Target Stock} = \text{ADU} \times (LT_{\text{avg}} + \text{Safety} + 15)$
- Status **ORDER** (perlu produksi) jika $1{,}2 \times \text{Batas Minimum} > \text{Stok Fisik Gudang Produksi}$. Rekomendasi produksi = $\lceil (\text{Target} - \text{Stok Tersedia}) / \text{MOQ} \rceil \times \text{MOQ}$ dengan Stok Tersedia = stok fisik + rencana batch aktif (rencana/release); 0 bila sudah mencapai Target.
- Tombol **Buat Draft Batch** membuka form Rencana Batch dengan produk, qty, dan gudang produksi terisi dari rekomendasi.
- Produk yang belum punya batch selesai memakai lead time 0 (Batas Minimum 0) sampai ada riwayat batch.
- Batas minimum di layar **Stok & Mutasi** kini per gudang: bahan hanya dibandingkan di Gudang Pusat, produk jadi di Gudang Produksi memakai angka di atas, dan di Gudang Fulfillment memakai angka per gudang pada 5.3.

---

### 5.1 Rumus Analisa Bahan Lokal

#### Daftar Variabel Input:
- $T_{\text{4bln}}$ = Ekuivalen pemakaian per bulan, yaitu $\text{ADU} \times 30$, dengan ADU dari pemakaian bahan di batch produksi 4 bulan terakhir (lihat 5.0).
- $RP$ = *Review Period* / periode tinjau ulang stok (standar = $15\text{ hari}$).
- $LT_{\text{avg}}$ = Total Rata-Rata Waktu Kirim (*Average Lead Time*) dari 8 tahap pengadaan (dalam hari, dibulatkan 1 angka di belakang koma).
- $LT_{\text{max}}$ = Total Waktu Kirim Terlama (*Max Lead Time*) dari 8 tahap pengadaan (dalam hari, dibulatkan 1 angka di belakang koma).
- $B_{\text{hari}}$ = Tambahan Hari Pengaman (Buffer Hari) manual.
- $S_{\text{now}}$ = Saldo stok fisik saat ini di **gudang bertipe Bahan Baku** (`GD-PUSAT` dst.). Stok bahan di Gudang Operasional/Lab **tidak** dihitung: sudah dialokasikan untuk produksi, pemakaiannya menjadi sumber ADU, dan kekurangannya diisi lewat Request/Transfer.
- $S_{\text{in}}$ = Akan datang ke Gudang Bahan Baku: qty (satuan dasar) PO yang **sudah disetujui Manager** dan belum diposting (tahap Pembayaran s/d Input Sistem) + transfer berstatus *dikirim* menuju gudang bahan baku (mis. retur bahan dari Lab). PO draft, konfirmasi supplier, dan menunggu approval **tidak** dihitung.
- Koreksi manual Stok Saat Ini / Inbound di modal Input Manual hanya berlaku **sekali hitung**; perhitungan berikutnya kembali membaca data live. Aturan stok yang sama berlaku untuk Analisa Impor (5.2).
- $\text{MOQ}$ = *Minimum Order Quantity* / jumlah minimal pemesanan dalam satuan dasar.
- $F_{\text{konv}}$ = Faktor konversi satuan beli ke satuan dasar (standar = $1$).
- $H$ = Harga beli per satuan dasar.

#### Tahapan Rumus:
1. **Stok Pengaman / Safety Stock (dalam Hari):**
   $$\text{Safety Stock (Hari)} = \max\Big(0,\; \text{pembulatan 1 desimal}\big((LT_{\text{max}} - LT_{\text{avg}}) + B_{\text{hari}}\big)\Big)$$
2. **Pemakaian Harian Rata-Rata (ADU):**
   $$\text{ADU} = \frac{T_{\text{4bln}}}{30}$$
3. **Batas Minimum (Titik Pesan Ulang / Reorder Point):**
   $$\text{Batas Minimum} = \text{ADU} \times \big(LT_{\text{avg}} + \text{Safety Stock (Hari)}\big)$$
4. **Target Stock (Stok Ideal Maksimum):**
   $$\text{Target Stock} = \text{ADU} \times \big(LT_{\text{avg}} + \text{Safety Stock (Hari)} + RP\big)$$
5. **Stok Tersedia & Selisih terhadap Target Stock** (Batas Minimum, Target, dan Selisih memakai desimal penuh, pembulatan hanya pada kelipatan MOQ):
   $$\text{Stok Tersedia} = S_{\text{now}} + S_{\text{in}}$$
   $\text{Selisih} = \text{Stok Tersedia} - \text{Target Stock}$
6. **Penentuan Status Order** (hanya melihat stok fisik, Akan Datang tidak diperhitungkan):
   $$\text{Status} = \begin{cases} \text{\textbf{ORDER}}, & \text{jika } 1{,}2 \times \text{Batas Minimum} > S_{\text{now}} \\ \text{\textbf{TIDAK}}, & \text{jika } 1{,}2 \times \text{Batas Minimum} \le S_{\text{now}} \end{cases}$$
7. **Kuantitas Rekomendasi Order (Pembulatan ke Atas Kelipatan MOQ):**
   $$\text{Rekomendasi MOQ (Satuan Dasar)} = \begin{cases} \left\lceil \dfrac{|\text{Selisih}|}{\text{MOQ}} \right\rceil \times \text{MOQ}, & \text{jika Status} = \text{ORDER dan Selisih} < 0 \\ 0, & \text{selain itu} \end{cases}$$
   - Status ORDER dapat ber-qty **0** bila Stok Tersedia sudah mencapai Target (misalnya tertutup Akan Datang). Item seperti ini tidak dimuat otomatis ke form Draft PO.
8. **Konversi ke Satuan Beli & Total Nominal Order:**
   $$\text{Rekomendasi Order (Satuan Beli)} = \text{pembulatan}\left(\frac{\text{Rekomendasi MOQ}}{F_{\text{konv}}}\right)$$
   $$\text{Total Nominal Order} = \text{pembulatan}\big(\text{Rekomendasi MOQ} \times H\big)$$

> [!NOTE]
> **Contoh Perhitungan Nyata (`ALK-01` — Alkohol 96%):**
> - **Data Awal:** $T_{\text{4bln}} = 39.303,25\text{ ml}$, $RP = 15\text{ hari}$, $LT_{\text{avg}} = 13\text{ hari}$, $LT_{\text{max}} = 22\text{ hari}$, $B_{\text{hari}} = 2\text{ hari}$, $S_{\text{now}} = 8.000\text{ ml}$, $S_{\text{in}} = 0\text{ ml}$, $\text{MOQ} = 5.000\text{ ml}$, $H = \text{Rp } 526/\text{ml}$.
> - **Langkah 1 (Safety Stock Hari):** $(22 - 13) + 2 = 11\text{ hari}$.
> - **Langkah 2 (ADU):** $39.303,25 / 30 = 1.310,1083\text{ ml/hari}$.
> - **Langkah 3 (Batas Minimum):** $1.310,1083 \times (13 + 11) = 1.310,1083 \times 24 = \mathbf{31.442,60\text{ ml}}$.
> - **Langkah 4 (Target Stock):** $1.310,1083 \times (13 + 11 + 15) = 1.310,1083 \times 39 = \mathbf{51.094,22\text{ ml}}$.
> - **Langkah 5 (Status & Selisih):** $1{,}2 \times 31.442,60 = 37.731,12 > 8.000 \implies \text{Status: \textbf{ORDER}}$. $\text{Selisih} = 8.000 - 51.094,22 = \mathbf{-43.094,22\text{ ml}}$.
> - **Langkah 6 (Pembulatan MOQ 5.000 ml):** $\lceil 43.094,22 / 5.000 \rceil \times 5.000 = 9 \times 5.000 = \mathbf{45.000\text{ ml}}$.
> - **Langkah 7 (Total Nominal):** $45.000 \times \text{Rp } 526 = \mathbf{\text{Rp } 23.670.000}$.

---

### 5.2 Rumus Analisa Bahan Impor & Klasifikasi ABC

Bahan impor memiliki karakteristik waktu pengiriman yang panjang, sehingga selama menunggu barang tiba (*ETA*), laju kebutuhan harian disesuaikan menjadi **ADU ETA** dan stok diproyeksikan ke titik saat barang tiba.

#### Daftar Variabel Input:
- $\text{Out}$ = Total pemakaian bahan di batch produksi dalam jendela impor N hari terakhir (lihat 5.0).
- $D_{\text{periode}}$ = $N$, jumlah hari periode impor (standar = $122\text{ hari}$, rentang $30\text{–}365$). Periode = $\text{hari ini} - (N - 1)$ s.d. hari ini.
- $LT_{\text{avg}}$ = Rata-rata waktu kirim (*Lead Time Average*) impor (hari).
- $LT_{\text{max}}$ = Waktu kirim terlama (*Lead Time Max*) impor (hari).
- $RP$ = *Review Period* impor (standar = $30\text{ hari}$).
- $B_{\text{ABC}}$ = Tambahan hari pengaman dari **Klasifikasi ABC**:
  - **Kelas Wajib A** = $+4\text{ hari}$
  - **Kelas A (*Fast Moving*)** = $+4\text{ hari}$
  - **Kelas B (*Medium Moving*)** = $+2\text{ hari}$
  - **Kelas C (*Slow Moving*)** = $+0\text{ hari}$

#### Tahapan Rumus:
1. **Hari Pengaman Impor (Buffer Days):**
   $$\text{Buffer Days} = \text{pembulatan 1 desimal}\Big(\max(0,\; LT_{\text{max}} - LT_{\text{avg}}) + B_{\text{ABC}}\Big)$$
2. **ADU Base & ADU ETA:**
   $$\text{ADU Base} = \frac{\text{Out}}{D_{\text{periode}}}$$
   $\text{ADU Pivot} = \%\text{Komposisi Baru} \times \frac{\sum \text{Out Grup Pivot}}{D_{\text{periode}}}$
   $\text{ADU ETA} = \text{ADU Base} + \text{ADU Pivot} \times \frac{LT_{\text{avg}}}{30}$
   - Mengikuti sheet P50 Excel ("Pivot 3" = komposisi saat ini / ADU Base, "Pivot 4" = komposisi baru). SKU yang diberi **Grup Pivot** yang sama (mis. semua warna botol P50) berbagi total out grup; warna baru tanpa riwayat tetap punya ADU ETA dari porsi komposisi barunya.
   - Diisi di modal Input Manual Impor (Grup Pivot + % Komposisi Baru). Tanpa pivot: $\text{ADU ETA} = \text{ADU Base}$ (rumus Excel non-P50 $\text{ADU} + LT/RP$ tidak dipakai karena satuannya tidak konsisten).
3. **Safety Stock, Minimum Stock & Target Stock Impor:**
   $$\text{Safety Stock (Unit)} = \text{pembulatan}\big(\text{ADU ETA} \times \text{Buffer Days}\big)$$
   $$\text{Minimum Stock (Batas Minimum)} = \text{pembulatan}\big(\text{ADU ETA} \times LT_{\text{avg}}\big)$$
   $$\text{Target Stock} = \Big\lfloor \text{ADU ETA} \times (LT_{\text{avg}} + \text{Buffer Days} + RP) \Big\rfloor$$
4. **Proyeksi Stok Saat Kedatangan (ETA) & Selisih terhadap Target Stock:**
   $$\text{Proyeksi} = \text{pembulatan}\big(\text{Stok Saat Ini} + \text{PO Sedang Berjalan} - \text{Minimum Stock}\big)$$
   $$\text{Selisih} = \text{pembulatan}\big(\text{Proyeksi} - \text{Target Stock}\big)$$
5. **Status PO & Pembulatan MOQ:**
   - Jika $\text{Selisih} < 0 \implies \text{Status: \textbf{PO}}$.
   - $\text{Jumlah Kekurangan} = |\text{Selisih}|$.
   - $\text{Rekomendasi PO (Dibulatkan MOQ)} = \left\lceil \dfrac{\text{Jumlah Kekurangan}}{\text{MOQ}} \right\rceil \times \text{MOQ}$.
   - $\text{Total Nominal Order} = \text{pembulatan}\big(\text{Rekomendasi PO} \times \text{Harga per Satuan}\big)$.

> [!NOTE]
> **Contoh Perhitungan Nyata (`BTL-P50` — Botol 50ml Impor):**
> - **Data Awal:** $\text{Out} = 47.312\text{ pcs}$, $D_{\text{periode}} = 122\text{ hari}$, $LT_{\text{avg}} = 81,8\text{ hari}$, $LT_{\text{max}} = 114\text{ hari}$, Kelas ABC = `A` ($B_{\text{ABC}} = +4\text{ hari}$), $RP = 30\text{ hari}$, $\text{Stok Saat Ini} = 8.000\text{ pcs}$, $\text{PO Berjalan} = 0$, $\text{MOQ} = 1.000\text{ pcs}$, $\text{Harga} = \text{Rp } 1.500$.
> - **Buffer Days:** $(114 - 81,8) + 4 = \mathbf{36,2\text{ hari}}$.
> - **ADU Base:** $47.312 / 122 = 387,8033\text{ pcs/hari}$.
> - **ADU ETA (tanpa pivot):** $\mathbf{387,80\text{ pcs/hari}}$. Contoh dengan pivot (Excel Biru Clear): $19,39 + 3,878 \times 81,75 / 30 = 29,96$.
> - **Minimum Stock:** $\text{pembulatan}(387,8033 \times 81,8) = \mathbf{31.722\text{ pcs}}$.
> - **Target Stock:** $\lfloor 387,8033 \times (81,8 + 36,2 + 30) \rfloor = \lfloor 387,8033 \times 148 \rfloor = \mathbf{57.394\text{ pcs}}$.
> - **Proyeksi:** $8.000 + 0 - 31.722 = \mathbf{-23.722\text{ pcs}}$.
> - **Selisih:** $-23.722 - 57.394 = \mathbf{-81.116\text{ pcs}}$ ($\text{Selisih} < 0 \implies \text{Status: \textbf{PO}}$).
> - **Rekomendasi PO (MOQ 1.000):** $\lceil 81.116 / 1.000 \rceil \times 1.000 = \mathbf{82.000\text{ pcs}}$.

---

### 5.3 Rumus Analisa Produk Jadi (Fulfillment Multi-Cabang)

Untuk setiap gudang Fulfillment $g \in \{\text{Pusat, Surabaya, Solo, ...}\}$:
1. **Perhitungan Tingkat Cabang/Gudang ($g$):**
   $\text{ADU}_g = \frac{\text{Terjual Rata-Rata 4 Bulan}_g}{30} \quad \text{(tanpa pembulatan, sesuai Excel)}$
   $$\text{Batas Minimum}_g = \text{ADU}_g \times (\text{Waktu Distribusi}_g + \text{Buffer Distribusi}_g)$$
   $$\text{Target Stock}_g = \text{ADU}_g \times (\text{Waktu Distribusi}_g + \text{Buffer Distribusi}_g + \text{Review Period}_g)$$
2. **Penggabungan Tingkat Nasional (`ALL`):**
   $$\text{Batas Minimum Total} = \sum_g \text{Batas Minimum}_g, \qquad \text{Target Stock Total} = \sum_g \text{Target Stock}_g$$
   $$\text{Stok Gabungan (All)} = \sum_g \left(\text{Stok Saat Ini}_g + \text{Stok Akan Datang}_g\right)$$
   - **Stok Saat Ini** diambil live dari saldo stok gudang $g$.
   - **Stok Akan Datang** diambil live: transfer berstatus *dikirim* (in-transit) menuju gudang $g$ + rencana batch produksi aktif (*rencana/release*) dengan tujuan gudang $g$.
   - Parameter yang diinput manual per gudang (menu Analisa Stok → tab Produk Jadi (Fulfillment) → **Tambah Produk / Edit**): Terjual Rata-Rata 4 Bulan, Waktu Distribusi, Buffer Distribusi, Review Period.
   $$\text{Selisih} = \text{Stok Gabungan (All)} - \text{Target Stock Total}$$
3. **Keputusan Kebutuhan Produksi:**
   - Jika $1{,}2 \times \text{Batas Minimum Total} > \sum_g \text{Stok Saat Ini}_g \implies \text{Status: \textbf{ORDER}}$ (Stok Akan Datang tidak ikut menentukan status).
   - $\text{Rekomendasi Jumlah Produksi} = \left\lceil \dfrac{|\text{Selisih}|}{\text{MOQ Produk Jadi}} \right\rceil \times \text{MOQ Produk Jadi}$ bila Status ORDER dan $\text{Selisih} < 0$, selain itu 0.

---

### 5.4 Rumus Stok Aktual, Stok Berjalan, Status Peringatan & Hierarki HPP

Pada layar **Stok & Mutasi**, setiap baris barang pada suatu gudang dihitung sebagai berikut:

1. **Stok Aktual:** Saldo fisik saat ini yang ada di rak gudang.
2. **Stok Berjalan:**
   $$\text{Stok Berjalan} = \begin{cases} \text{Pesanan PO Disetujui (belum diposting)} + \text{Transfer Sedang Dikirim (In-Transit)}, & \text{untuk Bahan Baku/Kemas di Gudang Pusat} \\ \text{Transfer Sedang Dikirim (In-Transit)}, & \text{untuk Bahan Baku/Kemas di Gudang Lain} \\ \text{Transfer Sedang Dikirim (In-Transit)} + \text{Target Rencana Batch Aktif}, & \text{untuk Produk Jadi} \end{cases}$$
3. **Status Peringatan Stok (`ORDER` vs `AMAN`):**
   - **Selain bahan impor:**
     $$\text{Status} = \begin{cases} \text{\textbf{ORDER} (Merah)}, & \text{jika } \text{Batas Minimum} > 0 \text{ dan } 1{,}2 \times \text{Batas Minimum} > \text{Stok Aktual} \\ \text{\textbf{AMAN} (Hijau)}, & \text{selain itu} \end{cases}$$
     Stok Berjalan hanya informasi dan tidak ikut menentukan status.
   - **Bahan impor:** **ORDER** jika $\text{Batas Minimum} > 0$ dan $(\text{Stok Aktual} + \text{Stok Berjalan}) - \text{Batas Minimum} \le 0$.
4. **Urutan Penentuan Harga Pokok (HPP) & Nilai Stok:**
   - **Untuk Bahan Baku & Kemasan:** Sistem menentukan HPP menggunakan urutan prioritas otomatis:
     1. **Prioritas 1:** **Average HPP global** dari seluruh PO yang sudah diterima gudang, ditambah **Stok Awal** dan **Mutasi Masuk yang diisi HPP** (hanya bahan dan kemasan; HPP manual produk jadi hanya masuk lapisan FIFO, lihat 5.9). Satu nilai berlaku untuk semua gudang:
        $$\text{HPP Average} = \frac{\sum (\text{HPP per Satuan Dasar}_i \times \text{Qty Dibayar}_i)}{\sum \text{Qty Dibayar}_i}$$
        Contoh: PO 100 @ Rp500 + Stok Awal 100 @ Rp700 = Rp600.
        Qty Dibayar = qty diterima tanpa barang free. Baris PO berharga Rp0 (harga total dikurangi diskon = 0) adalah free dan tidak ikut dihitung. Baris lama yang berharga tetapi HPP per satuannya masih 0 bukan free, hanya tidak ikut rata-rata.
        Setiap kali penerimaan PO diposting, nilai ini juga disimpan ke Master Produk (`harga_hpp`).
     2. **Prioritas 2:** Harga HPP bawaan pada Master Produk.
     3. **Prioritas 3:** Harga per satuan pada Analisa Lokal / Impor.
   - **Untuk Produk Jadi:** Dihitung otomatis dari akumulasi biaya resep (BOM):
     $$\text{HPP Produk Jadi} = \sum_{i \in \text{Resep BOM}} \Big(\text{Takaran per Unit}_i \times \text{HPP Bahan}_i\Big)$$
   - **Nilai Stok Rupiah:**
     $$\text{Nilai Stok} = \text{Stok Aktual} \times \text{HPP} \times \text{Porsi Bayar}$$
     $$\text{Porsi Bayar} = \frac{\text{Masuk Bayar}}{\text{Masuk Bayar} + \text{Masuk Free}}$$
     Dihitung per barang (sama di semua gudang) dari seluruh riwayat. **Masuk Free:** rincian "Free / Bonus Supplier", qty diterima dari baris PO Rp0, dan Mutasi Manual "Masuk – Free". **Masuk Bayar:** qty diterima PO selain free, Stok Awal, Mutasi Manual dan opname masuk, serta hasil batch produk jadi. Transfer, retur, dan sisa produksi tidak dihitung. Tanpa barang free, Porsi Bayar = 1.
     Contoh: beli 100 @ Rp500 + free 100, nilai 200 unit = Rp50.000; setelah terpakai 50, nilai 150 unit = Rp37.500.

---

### 5.5 Rumus Kalkulasi Biaya PO, Prorata, Konversi Satuan & Alokasi Pembayaran Termin

Saat membuat atau merevisi PO, sistem menghitung biaya bersih dan HPP per barang dengan rumus:
1. **Konversi Satuan Beli ke Satuan Dasar:**
   Jika membeli dalam kemasan besar (misal: beli `5 Jerigen` alkohol dengan konversi `1 Jerigen = 20.000 ml`), maka:
   $$\text{Jumlah Satuan Dasar}_i = \text{Jumlah Satuan Beli}_i \times \text{Faktor Konversi}_i$$
2. **Pembagian Proporsional (Prorata) Biaya Tambahan ke Setiap Barang:**
   Apabila PO memiliki Diskon gabungan ($D_{\text{total}}$), PPN gabungan ($P_{\text{total}}$), Ongkos Kirim gabungan ($O_{\text{total}}$), atau Biaya Penyesuaian ($A_{\text{total}}$), serta $\text{Subtotal Produk} = \sum_{i=1}^N \text{Harga Barang}_i$:
   - Proporsi nilai barang ke-$i$:
     $$R_i = \frac{\text{Harga Barang}_i}{\text{Subtotal Produk}}$$
   - Bagian biaya yang dibebankan ke barang ke-$i$:
     $$\text{Diskon}_i = \text{Diskon Item}_i + (D_{\text{total}} \times R_i)$$
     $$\text{PPN}_i = \text{PPN Item}_i + (P_{\text{total}} \times R_i)$$
     $$\text{Ongkir}_i = \text{Ongkir Item}_i + (O_{\text{total}} \times R_i)$$
     $$\text{Penyesuaian}_i = \text{Penyesuaian Item}_i + (A_{\text{total}} \times R_i)$$
3. **Total Bersih per Barang & HPP per Satuan Dasar:**
   $$\text{Total Bersih}_i = \text{Harga Barang}_i - \text{Diskon}_i + \text{PPN}_i + \text{Ongkir}_i + \text{Penyesuaian}_i$$
   $$\text{HPP per Satuan Dasar}_i = \frac{\text{Total Bersih}_i}{\text{Jumlah Satuan Dasar}_i}$$
4. **Grand Total PO & Sisa Tagihan:**
   $$\text{Grand Total} = \text{Subtotal Produk} - \text{Total Diskon} + \text{Total PPN} + \text{Total Ongkir} + \text{Total Penyesuaian}$$
   $$\text{Sisa Tagihan} = \max\Big(0,\; \text{Grand Total} - \sum \text{Nominal Pembayaran}\Big)$$
5. **Alokasi Pembayaran Otomatis ke Jadwal Termin (Berurutan):**
   - Ketika staf mencatat pembayaran sejumlah uang, sistem otomatis melunasi jadwal termin secara berurutan mulai dari **Termin ke-1, Termin ke-2, dan seterusnya** hingga nominal pembayaran teralokasi seluruhnya.
6. **PO Impor: Mata Uang, Kurs per Pembayaran, Selisih Kurs & HPP Final:**
   - Setiap PO impor memilih satu mata uang, **USD** atau **EUR** (`purchase_orders.mata_uang`). Barang, biaya, termin, dan pembayaran memakai mata uang itu (di bawah disebut *valas*).
   - Per baris, user mengisi **total harga** valas (`harga_total_valas`). Rupiah baris = total valas × kurs PO. Harga satuan hanya turunan (total / qty beli, 4 desimal) untuk PDF supplier; bila tidak habis dibagi, qty × harga satuan bisa berbeda beberapa sen dari total, dan total yang mengikat.
   - Kurs di PO (`kurs_valas`, Rupiah per 1 unit valas) hanya estimasi. Setiap pembayaran mencatat valas yang dibayar dan kurs saat transfer (`payments.kurs_valas`), sehingga Rupiah aktual pembayaran = valas dibayar × kurs bayar (dibulatkan ke Rupiah).
   - PO impor lunas ketika total valas yang dibayar mencapai Grand Total valas. Rupiah tidak menentukan lunas atau belum, jadi selisih kurs tidak membuat sisa tagihan tersangkut.
   - **Selisih kurs** per pembayaran = Rupiah aktual − (valas dibayar × kurs PO). Positif berarti Rupiah yang keluar lebih besar dari estimasi.
   - **HPP final** dikunci sekali saat Input Sistem selesai, sebelum stok diposting:
     $$\text{Kurs Efektif} = \frac{\sum \text{Rupiah aktual pembayaran} + \text{Sisa Valas} \times \text{Kurs Pembayaran Terakhir}}{\text{Grand Total Valas}}$$
     Bagian yang belum dibayar dinilai dengan kurs pembayaran terakhir. Jika belum ada pembayaran sama sekali, dipakai kurs PO. HPP per satuan tiap barang dihitung ulang dengan kurs efektif ini (disimpan di `purchase_orders.kurs_hpp`). Pembayaran yang dicatat setelah penguncian tidak mengubah HPP. Grand Total Rupiah di PO tetap sebagai estimasi.
   - HPP selalu Rupiah. Detail dan form PO menampilkan pratinjaunya dalam valas (HPP / `kurs_hpp`, atau kurs PO bila belum dikunci).

---

### 5.6 Rumus Durasi 8-Tahap Purchasing & Rekam Jejak Lead Time Supplier

1. **Durasi Menit per Tahap:**
   Setiap kali satu tahap PO diselesaikan, waktu mulai tahap berikutnya dikunci sama persis dengan waktu selesai tahap sebelumnya:
   $$\text{Durasi Menit}_k = \max\left(0,\; \text{pembulatan}\left(\frac{\text{Waktu Selesai}_k - \text{Waktu Mulai}_k}{60\text{ detik}}\right)\right)$$
2. **Pengelompokan 3 Kategori Waktu Tunggu (Lead Time) PO:**
   - $\text{Lead Time Internal (Menit)} = \text{Perencanaan} + \text{Approval} + \text{Pembayaran} + \text{PO Terbit} + \text{Unloading} + \text{Input Sistem}$
   - $\text{Lead Time Supplier (Menit)} = \text{Konfirmasi Supplier}$ (PO arsip lama: ditambah tahap Pengemasan)
   - $\text{Lead Time Logistik (Menit)} = \text{Pengiriman}$
   - $\text{Total Lead Time (Menit)} = \text{Lead Time Internal} + \text{Lead Time Supplier} + \text{Lead Time Logistik}$
3. **Konversi Menit ke Hari & Jam:**
   $$\text{Total Lead Time (Hari)} = \text{pembulatan 1 desimal}\left(\frac{\text{Total Lead Time (Menit)}}{1.440\text{ menit}}\right)$$
   $$\text{Total Lead Time (Jam)} = \text{pembulatan 2 desimal}\left(\frac{\text{Total Lead Time (Menit)}}{60\text{ menit}}\right)$$
4. **Pembaruan Rata-Rata & Maksimum Lead Time (Saat Tahap 8 Input Sistem Selesai):**
   Baik untuk **Tingkat Supplier** maupun **Tingkat Supplier + Barang**:
   $$\text{Total Transaksi Baru } (N_{\text{baru}}) = N_{\text{lama}} + 1$$
   $$\text{Akumulasi Menit Baru } (M_{\text{baru}}) = M_{\text{lama}} + \text{Total Lead Time (Menit)}$$
   $$\text{Average Lead Time (Hari)} = \text{pembulatan 1 desimal}\left(\frac{M_{\text{baru}} / N_{\text{baru}}}{1.440}\right)$$
   $$\text{Max Lead Time (Hari)} = \max\big(\text{Max Lead Time Lama},\; \text{Total Lead Time (Hari)}\big)$$

---

### 5.7 Rumus Batch Produksi (Perhitungan Resep BOM, Kesiapan Bahan, Yield, Defect & Opname)

1. **Perhitungan Kebutuhan Bahan Multi-Produk (BOM):**
   Jika satu Batch memproduksi daftar produk jadi $P$, maka total kebutuhan untuk setiap bahan baku/kemasan $m$ adalah:
   $$\text{Total Alokasi Bahan}_m = \sum_{p \in P} \Big(\text{Takaran Resep per Unit}_{p, m} \times \text{Target Rencana}_p\Big)$$
2. **Evaluasi Kesiapan Bahan di Gudang Operasional:**
   Untuk setiap bahan $m$:
   - $\text{Kekurangan Fisik}_m = \max\big(0,\; \text{Total Alokasi Batch Ini}_m - \text{Stok Fisik Lab}_m\big)$
   - $\text{Sisa Stok Rencana Lab}_m = \text{Stok Fisik Lab}_m - \sum_{\text{semua rencana batch}} \text{Total Alokasi Aktif}_m$
   - **Status Kesiapan Batch:**
     - Jika ada bahan dengan $\text{Kekurangan Fisik}_m > 0 \implies$ **`Stok Kurang`** (Merah — belum bisa mulai produksi, harus meminta/mengirim bahan dari Gudang Pusat).
     - Jika $\text{Kekurangan Fisik}_m = 0$ namun $\text{Sisa Stok Rencana Lab}_m < 0 \implies$ **`Defisit Rencana`** (Kuning — stok fisik cukup untuk batch ini, tetapi akan kurang jika seluruh rencana batch lain yang antre dijalankan).
     - Jika seluruh bahan cukup $\implies$ **`Siap Rilis`** (Hijau).
3. **Aturan Penyelesaian Batch, Persentase Hasil (Yield %) & Cacat (Defect Rate %):**
   - Syarat wajib penyelesaian per produk jadi:
     $$\text{Hasil Baik} + \text{Hasil Rusak} = \text{Target Rencana}$$
   - Persentase Keberhasilan Produksi (**Yield**):
     $$\text{Yield (\%)} = \frac{\text{Hasil Baik}}{\text{Target Rencana}} \times 100\%$$
   - Persentase Cacat Produksi (**Defect Rate Batch**):
     $$\text{Defect Rate (\%)} = \frac{\text{Hasil Rusak}}{\text{Hasil Baik} + \text{Hasil Rusak}} \times 100\%$$
4. **Rekonsiliasi dan Variance Bahan Batch:**
   $$\text{Terpakai}_m = \text{Resep}_m - \text{Koreksi}_m + \text{Loss}_m$$
   $$\text{Kembali}_m = \max\big(0, \max(0, \text{Diterima}_m - \text{Resep}_m) + \text{Koreksi}_m - \text{Loss}_m\big)$$
   - Batch hanya bisa diselesaikan bila setiap bahan sudah direkonsiliasi dan stok Gudang Operasional + Koreksi tidak lebih kecil dari Loss.
   $$\text{Variance Resep}_m = \text{Loss}_m - \text{Koreksi}_m$$
   - $> 0$: lebih boros dari resep. $< 0$: lebih hemat. $= 0$: sesuai resep.
   - Data lama (sebelum rekonsiliasi) hanya punya Pemakaian Aktual yang sudah termasuk loss.
   - ADU bahan dan laporan pemakaian bahan = mutasi keluar batch (issue dan Loss) dikurangi Koreksi yang kembali.

---

### 5.8 Rumus Validasi QC Transfer & Tingkat Kerusakan (Defect Rate) Gabungan

1. **Validasi QC Penerimaan Transfer Anti-Selisih:**
   Saat gudang tujuan menerima kiriman barang, sistem memastikan untuk setiap barang:
   $$\text{Jumlah Baik} + \text{Jumlah Rusak} = \text{Jumlah Dikirim}$$
   - Jika tidak sama persis, konfirmasi penerimaan ditolak.
   - Hanya **$\text{Jumlah Baik}$** yang masuk menambah saldo stok gudang tujuan.
   - Jika $\text{Jumlah Rusak} > 0$, penerima wajib mengisi alasan kerusakan.
2. **Rumus Tingkat Kerusakan (Defect Rate) Gabungan:**
   Sistem menggabungkan 3 sumber kerusakan fisik (barang rusak saat Transfer antar-gudang, barang kurang/rusak saat bongkar muat PO, dan barang gagal saat Batch Produksi):
   $$\text{Defect Rate Gabungan (\%)} = \text{pembulatan 2 desimal}\left(\frac{\sum \text{Jumlah Rusak}}{\sum \text{Jumlah Total Diperiksa}} \times 100\%\right)$$

---

### Sumber Data Menu Barang Rusak
Menu **Barang Rusak** mengakumulasi per barang per gudang:
- Qty Rusak QC penerimaan Transfer (gudang tujuan) dan selisih kurang penerimaan PO (gudang tujuan PO).
- **Bahan loss saat produksi, semua alasan** (Penguapan, Tumpah, Susut, Bahan rusak, Lainnya), pada gudang operasional batch:
  - **Batch yang sudah direkonsiliasi:** hanya kolom **Loss**, sejak disimpan; tanggal = pertama kali angka itu disimpan; pembagi Loss Rate = resep + Loss (baris rekonsiliasi sebelum aturan BOM: resep + bahan tambahan diterima). Request bahan tambahan batch ini tidak dihitung lagi.
  - **Batch lama (belum pernah direkonsiliasi)**, pembagi Loss Rate = qty bahan di-issue ke batch:
    - Penyesuaian Bahan / Request bahan tambahan batch: qty yang diminta, tanggal penyesuaian. Request ditolak/dibatalkan tidak dihitung.
    - Opname Batch yang melebihi resep tanpa Request: pemakaian aktual − teoritis − seluruh bahan tambahan yang sudah diminta batch itu (hanya bila > 0). Baris tanpa alasan tetap masuk.

Menu ini hanya laporan dan tidak mengubah stok.

### 5.9 HPP Produk Jadi: Snapshot per Batch & Lapisan FIFO

Berlaku hanya untuk barang bertipe **Produk Jadi**. Bahan baku dan kemasan tidak memakai FIFO. Angka ini hanya untuk dilihat di menu **HPP Produk Jadi** sebagai acuan harga jual; penjualan dan penetapan harga ada di sistem lain.

1. **Pembekuan HPP Bahan Saat Release:** Saat batch di-*Release*, HPP tiap bahan alokasi dari `resolveHppMap` disimpan ke `alokasi_bahan.hpp_satuan`. Nilai ini tidak ikut berubah bila harga bahan naik kemudian.
2. **Biaya Batch Saat Selesai:**
   $$\text{Biaya Bahan Resep} = \sum_{m} \big(\text{Qty Dialokasikan}_m - \text{Koreksi}_m\big) \times \text{HPP Satuan Snapshot}_m$$
   - **Loss dan bahan tambahan tidak masuk HPP.** `biaya_bahan_tambahan` batch yang selesai dengan aturan ini selalu 0; batch yang sudah Selesai sebelumnya tidak dihitung ulang.
   - Alokasi berstatus `dibatalkan` tidak dihitung. Bila `hpp_satuan` alokasi masih kosong (data lama), dipakai HPP terkini dan batch ditandai **estimasi**; penyelesaian batch tidak gagal karenanya.
3. **HPP Snapshot per Output:** $\text{Biaya Total} = \text{Biaya Bahan Resep}$, dibagi antar output dengan bobot:
   $$\text{Bobot}_p = \text{Qty Rencana}_p \times \sum_{m \in \text{BOM}_p} \big(\text{Qty per Unit}_{p,m} \times \text{HPP}_m\big)$$
   $$\text{HPP Snapshot}_p = \dfrac{\text{Biaya Total} \times \text{Bobot}_p / \sum \text{Bobot}}{\text{Qty Baik}_p}$$
   - HPP bahan pada bobot memakai HPP snapshot alokasi (bila ada), selain itu HPP terkini. Bila seluruh bobot 0, bobot jatuh ke qty rencana.
   - Output dengan **Qty Baik = 0 tidak mendapat lapisan** dan tidak ikut pembagi; biayanya tertanggung output lain. Biaya barang rusak otomatis ditanggung unit baik.
   - Bila biaya total $\le 0$ padahal ada Qty Baik, batch ditandai **biaya tidak lengkap**.
   - HPP snapshot disimpan 4 desimal dan **tidak diubah** setelah batch Selesai. Pembulatan 2 desimal hanya pada nilai rupiah akhir.
4. **Lapisan FIFO per Gudang:** Setiap penambahan stok produk jadi membentuk satu **lapisan** (`stok_lapisan`: batch asal, tanggal produksi, qty awal, qty sisa, HPP satuan). Perubahan lapisan hanya terjadi bersama mutasi stok (`StokService`) dalam transaksi yang sama.
   - **Presisi qty:** mutasi stok produk jadi dibulatkan 2 desimal (sama dengan saldo stok dan kartu stok) sebelum lapisan diubah; qty yang menjadi 0 tidak menyentuh lapisan. Pembagian antar lapisan saat Transfer terima tetap 4 desimal.
   - **Urutan FIFO:** `tanggal_produksi` terlama dulu, lalu `id` terkecil. Konsumsi hanya dari lapisan di gudang yang bersangkutan.
   - **Hasil batch Selesai:** lapisan baru di gudang operasional tujuan, tanggal produksi = tanggal batch Selesai, HPP = HPP snapshot output.
   - **Keluar (mutasi manual, opname selisih negatif, Transfer kirim):** mengonsumsi lapisan tertua dan mencatat pemakaian (`stok_lapisan_pemakaian`: qty dan HPP lapisan yang terpakai) sebagai riwayat keluar. Barang In Transit tidak berada di lapisan gudang mana pun.
   - **Transfer terima:** membuat lapisan baru di gudang tujuan dari pemakaian item transfer itu, **membawa batch, HPP, dan tanggal produksi asli**. Qty diskalakan $\text{Qty Baik} \div \text{Qty Dikirim}$ per lapisan sumber, sehingga biaya unit rusak hilang bersama unitnya.
   - **Transfer dibatalkan saat In Transit:** qty pemakaian dikembalikan ke lapisan asal di gudang asal (pemakaian ditandai `dipulihkan_pada`, tidak muncul lagi di riwayat keluar).
   - **Masuk manual / opname surplus:** lapisan `penyesuaian` dengan HPP = rata-rata tertimbang sisa lapisan gudang itu; bila gudang kosong, HPP BOM saat ini. Bila Mutasi Masuk diisi HPP, dipakai HPP yang diisi.
   - **Stok Awal (Mutasi Manual):** lapisan `saldo_awal` dengan HPP yang diisi.
   - **Saldo awal:** stok produk jadi yang sudah ada saat fitur dirilis (dan transfer In Transit lama yang tidak punya pemakaian lapisan, saat diterima atau dibatalkan) menjadi lapisan `saldo_awal` bertanggal hari itu dengan HPP BOM saat itu. Bila HPP tidak dapat ditentukan, lapisan tetap dibuat dengan HPP 0 dan dicatat di log untuk dikoreksi manual.
   - **Gudang yang boleh negatif / defisit:** sisa lapisan tidak pernah negatif. Qty keluar yang melebihi total lapisan dicatat sebagai pemakaian tanpa lapisan. Saat stok kembali masuk, qty lebih dulu menutup defisit dan hanya kelebihannya menjadi lapisan. Jadi untuk saldo $\ge 0$ berlaku $\sum \text{Qty Sisa} = \text{Saldo Stok}$, dan untuk saldo negatif $\sum \text{Qty Sisa} = 0$.
5. **HPP Acuan:**
   $$\text{HPP Acuan} = \dfrac{\sum (\text{Qty Sisa} \times \text{HPP Satuan})}{\sum \text{Qty Sisa}}$$
   Rata-rata tertimbang seluruh sisa lapisan satu produk di semua gudang yang **boleh diakses pengguna** (scope gudang sama dengan Stok). Tampil 2 desimal (dibulatkan sekali dari rata-rata mentah, sama di daftar dan detail); kosong bila tidak ada sisa stok.
   - Riwayat Produksi juga menampilkan lapisan hasil transfer yang tidak berbatch dan masih bersisa sebagai baris **Pindahan (tanpa batch)** (Stok Hasil "—").
6. **Penanda Kualitas Biaya:** Batch bertanda **estimasi** (`biaya_estimasi`) bila HPP bahan bukan HPP saat Release sebenarnya (batch Release lama saat fitur dirilis, atau `hpp_satuan` alokasi kosong). Batch bertanda **biaya tidak lengkap** (`biaya_lengkap = false`) bila ada bahan ber-qty > 0 dengan HPP 0. Lapisan tanpa batch (saldo awal, penyesuaian, pindahan) ber-HPP 0 yang masih bersisa juga ditandai **biaya tidak lengkap**. Penanda tampil di detail produk, dan Peringatan (daftar dan detail) menghitung batch bermasalah serta lapisan tanpa HPP yang masih punya sisa stok. HPP snapshot tidak berubah setelah dicatat, sehingga HPP Acuan yang bertanda mungkin di bawah biaya sebenarnya.
7. **Hak Akses:** Menu dan datanya memerlukan permission `stok.hpp_produk_jadi.view`. Default hanya role **Manager** (diberikan lewat migrasi; Manager tidak otomatis bypass, izinnya bisa diubah di matriks peran); role lain diberi lewat matriks peran. Data dibatasi gudang yang boleh diakses pengguna.
8. **Rekonsiliasi:** Perintah `php artisan stok:rekonsiliasi-lapisan` membandingkan, per (produk jadi, gudang), saldo `stok` (saldo negatif dihitung 0) dengan $\sum \text{Qty Sisa}$ lapisan. Sifatnya **hanya melaporkan** (tidak memperbaiki apa pun), toleransi selisih **0,01**, dan menampilkan jumlah kumulatif (riwayat, tidak berkurang) pemakaian tanpa lapisan yang tidak dipulihkan. **Exit code 0** bila semua cocok, **1** bila ada selisih. Jalankan setelah deploy dan secara berkala.

### 5.10 Qty Bilangan Bulat
Qty stok, PO, penerimaan, request, transfer, produksi, resep BOM, opname, penyesuaian stok, dan MOQ wajib bilangan bulat. Server menolak qty desimal (impor BOM melewati barisnya) dan tampilan tidak memakai angka di belakang koma. Harga, HPP, ADU, lead time, dan faktor konversi tetap boleh desimal.

---

### 5.11 Performa Supplier (OTIF)

Menu **Laporan → Performa Supplier (OTIF)** meranking supplier dari penerimaan PO. Hanya PO yang penerimaannya sudah diposting ke stok dan tidak dibatalkan yang dihitung. Satu PO = satu transaksi = satu invoice. Periode memakai tanggal terima (default 12 bulan terakhir).

| Ukuran | Aturan |
| :--- | :--- |
| **On Time** | Tanggal terima sama dengan atau sebelum ETA. Dipakai ETA **terakhir** yang tersimpan di PO. |
| **In Full** | Tidak ada bahan di PO yang punya rincian rusak, susut, reject, atau kurang kirim. |
| **OTIF** | On Time dan In Full. |

- Satu bahan gagal membuat seluruh PO tidak In Full.
- Kelebihan kirim (free, lebih ditagih, toleransi, retur) tetap In Full. Barang free tidak menutupi bahan yang rusak atau kurang.
- PO tanpa ETA tidak ikut On Time dan OTIF, tetapi tetap ikut In Full.
- Penerimaan lama tanpa rincian tidak In Full bila qty yang diterima kurang dari qty PO.
- Bahan PO yang tidak tercatat di penerimaan dianggap tidak In Full.
- Rate = jumlah PO yang memenuhi ÷ jumlah PO yang bisa dinilai × 100%, satu angka desimal.
- Tanggal terima pada PO bertahap adalah tanggal unloading selesai dicatat.

Contoh: dari 10 PO, 8 tepat waktu, 7 lengkap, dan 6 memenuhi keduanya, maka On Time 80%, In Full 70%, OTIF 60%.

Ranking diurutkan dari OTIF tertinggi, lalu In Full, jumlah PO, dan nama. Tidak ada minimum jumlah PO. Klik nama supplier untuk membuka halaman detail berisi ringkasan serta daftar invoice dan bahan per PO.

---

### 5.12 Lokasi Rak

Stok gudang bisa dirinci per lokasi (bin) tanpa mengubah angka stok gudang. **Aturan rak berlaku hanya bila gudang sudah mengaktifkan lokasi rak DAN kategori barang bertanda "Dicatat di rak".** Barang dan gudang lain berjalan seperti biasa.

1. **Master:** Lokasi diberi kode `Rak-Level-Bin` (unik per gudang), tipe **simpan** atau **karantina**, diisi satu per satu atau lewat import CSV (`Kode Lokasi, Rak, Level, Bin`). Setiap gudang berlokasi punya Area Penerimaan `RCV` yang dibuat otomatis. Lokasi berisi stok tidak bisa dinonaktifkan; lokasi yang punya riwayat tidak bisa dihapus atau diganti kodenya.
2. **Lot dan FIFO:** Isi lokasi dicatat per lot (barang, lokasi, tanggal FIFO, sumber). Qty lot tidak pernah negatif, sehingga gudang berlokasi tidak boleh mengizinkan stok negatif.
3. **Barang masuk:** Penerimaan PO dan penerimaan transfer masuk ke `RCV` dengan tanggal FIFO = tanggal terima. Barang rusak saat penerimaan dikurangi dari lot yang sama. Mutasi manual masuk boleh memilih lokasi dan tanggal FIFO.
4. **Barang keluar:** Wajib menyebut lokasi atau lot. Mutasi manual keluar mengambil lot tertua di lokasi; memilih lot tertentu wajib beralasan. **Pengiriman transfer hanya lewat Picking List** (lihat di bawah). **Stock Opname untuk barang rak ditolak.** Pembatalan transfer mengembalikan barang ke lot asalnya. Bila lokasi asal sudah nonaktif, barang masuk ke Area Penerimaan (`RCV`) dengan tanggal FIFO asli.
5. **Pindah / penempatan:** Satu lot bisa dipecah ke beberapa lokasi dalam satu simpan. Stok gudang, tanggal FIFO, dan asal lot tidak berubah. Mengembalikan barang ke `RCV` hanya untuk pemegang `lokasi.koreksi`. Di halaman Stok & Mutasi, baris barang rak punya tombol **Pindah Rak** (khusus **Simpan ke rak** dari `RCV`, atau **Kembalikan ke RCV** dari rak).
6. **Saldo awal dan aktivasi:** Muat CSV sheet STOK FIFO (`Kode Barang, Tanggal FIFO, Nama Barang, Lokasi, Sisa Stok FIFO`; titik = pemisah ribuan; tanggal `12 November 2026` atau `12/11/2026`). Qty harus bulat. Satu baris salah membatalkan seluruh file. Isian "Tanggal untuk lot tanpa tanggal" (opsional, tidak boleh di masa depan) mengisi sel tanggal FIFO yang kosong; bila dikosongkan, baris tanpa tanggal ditolak. Pesan sukses menampilkan jumlah lot dan total pcs untuk dicocokkan dengan spreadsheet. **Mode lengkap** (centang "Buat barang baru dan isi stok gudang dari file"): kode yang belum dikenal dibuat sebagai barang (SKU = kode, nama dari `Nama Barang`, tipe `kemas`, satuan `pcs`, kategori "Dicatat di rak" yang dipilih), dan stok gudang setiap barang di file disamakan dengan jumlah per lokasi (tercatat di kartu stok). Barang rak yang tidak ada di file tidak diubah, kecuali ketiganya benar: barang itu ada di muat sebelumnya, tidak ada lagi di file baru, dan kartu stok terakhirnya berasal dari saldo awal. Barang seperti itu stoknya dinolkan (tercatat di kartu stok dan disebut di pesan sukses). Barang yang salah ketik tidak dihapus; nonaktifkan di Master Produk. Kode atau nama berisi error rumus (`#N/A`, `#REF!`) ditolak. Laporan selisih membandingkan jumlah per lokasi dengan stok sistem. **Aktifkan** (satu langkah, tanpa CSV pun bisa) menyamakan lot dengan stok sistem lalu mengaktifkan gudang dalam satu transaksi: selisih lebih barang rak menjadi lot di `RCV` dengan Tanggal FIFO yang diisi pengguna (bawaan hari ini, tidak boleh di masa depan; desimal ikut), lot yang melebihi stok sistem dikurangi mulai dari FIFO tertua, dan lot barang yang bukan lagi kategori rak dihapus. Stok gudang tidak berubah. Stok lama tanpa CSV mendapat satu tanggal FIFO, jadi urutan FIFO antar stok lama tidak terbaca lagi. Aktivasi ditolak bila stok sistem barang rak minus (bereskan lewat Stock Opname) atau gudang mengizinkan stok negatif. Di gudang aktif, tombol **Masukkan selisih ke RCV** tersedia sebagai cadangan bila ada stok yang belum berlokasi; setiap lot tercatat di Log Mutasi Lokasi. Nonaktifkan mengosongkan isi lokasi (riwayat disimpan). Nonaktifkan ditolak selama masih ada Picking List Draft atau Siap Ambil. Setelah dinonaktifkan, gudang bisa diaktifkan lagi tanpa muat saldo awal (semua stok masuk `RCV`). `config/lokasi.php` (`aktivasi_dibuka`) adalah saklar pengaman untuk mengunci tombol Aktifkan.
7. **Menjadikan barang berstok sebagai barang rak:** Centang "Dicatat di rak" pada kategori (atau pindahkan barang ke kategori yang sudah dicentang) diizinkan walau masih berstok. Di gudang rak aktif, stoknya langsung masuk `RCV` bertanggal hari itu (layar meminta konfirmasi), lalu tinggal **Pindah Rak**. Semua stok lama mendapat satu tanggal FIFO. Di gudang yang belum aktif tidak ada yang dipindahkan sampai Aktifkan ditekan. Draft Transfer yang sudah punya Picking List perlu **Hitung ulang FIFO** pada barang tersebut sebelum bisa dikirim. Centang (atau pindah kategori) bisa dibatalkan selama belum ada stok barang itu di rak mana pun; karena di gudang rak aktif stok langsung masuk `RCV`, centang yang salah pada barang berstok di sana tidak bisa dibatalkan.
8. **Layar:** Lokasi Rak → **Stok per Rak** (Stok per Lokasi, Stok FIFO, Belum Ditempatkan, Log Mutasi Lokasi), masing-masing bisa di-export CSV. Log Mutasi menampilkan gudang dan lokasi asal serta tujuan; baris transfer menyebut kedua gudang, dan pembatalan transfer membalik arahnya. Master bin, saldo awal, dan aktivasi ada di Lokasi Rak → **Master Lokasi**. Ringkasan bin tampil di layar Stok per Rak dan di Beranda.
9. **Hak akses:** `lokasi.kelola` (master, import, saldo awal) dan `lokasi.mutasi` (pindah) untuk Manager dan Gudang; `lokasi.koreksi` (aktifkan, nonaktifkan, pindah balik ke `RCV`) untuk Manager. Mode lengkap saldo awal juga butuh `produk.bahan.create` dan `stok.opname`. Melihat cukup `stok.view`. Data dibatasi gudang yang boleh diakses pengguna.
10. **Rekonsiliasi:** `php artisan stok:rekonsiliasi-lokasi` (hanya melaporkan; exit 1 bila ada selisih) dijadwalkan harian.

#### Picking List

1. **Kapan dibuat:** Otomatis saat Transfer disimpan, bila gudang asal berlokasi rak dan minimal satu barang dicatat di rak (semua jenis Transfer, dengan atau tanpa Request). Nomor `PL-YYYYMM-0001`. Draft Transfer yang dibuat sebelum aktivasi punya tombol **Buat Picking List**.
2. **Rekomendasi FIFO:** Urut tanggal FIFO, kode lokasi, lalu waktu lot dibuat. Lokasi nonaktif dan karantina tidak diambil; `RCV` ikut. Hanya qty bulat.
3. **Cadangan:** Qty yang tertulis di Picking List Draft atau Siap Ambil ditahan sejak Transfer disimpan. **Tersedia = sisa lot - cadangan.** Pindah lokasi, mutasi manual keluar, dan pengurangan rusak penerimaan PO hanya boleh memakai Tersedia. Lokasi yang sedang dicadangkan tidak bisa diubah menjadi karantina. Draft yang tidak jadi dikirim harus dibatalkan agar stoknya lepas.
4. **Stok kurang:** Qty kirim turun ke yang tersedia, barang ditandai **Tidak Cukup**, sisanya lewat Request baru. Bila seluruh barang tidak ada stoknya, Transfer ditolak.
5. **Perubahan oleh Gudang:** Memilih PIC (user dengan akses gudang asal atau gudang tujuan); **NON FIFO** (pilih lot sendiri, alasan wajib, izin `picking.override`, tidak boleh melebihi qty diminta); kembali ke FIFO; menurunkan qty ambil bila fisik kurang (alasan wajib). Sistem **tidak** mengoreksi stok otomatis: selisih fisik dikoreksi lewat Mutasi Manual.
6. **Status:** Draft → Siap Ambil → Selesai, atau Dibatalkan. Transfer hanya bisa dikirim saat **Siap Ambil**; saat dikirim, lot dipotong sesuai Picking List. Batal Transfer draft melepas cadangan; batal setelah kirim mengembalikan barang ke lot asal.
7. **Cetak:** PDF untuk status Siap Ambil atau Selesai: baris rak urut kode lokasi, barang non-rak di bawahnya, barang tanpa stok ditulis "Tidak tersedia". Lembar milik Transfer yang dibatalkan tidak bisa dicetak lagi. Surat Jalan tidak memuat barang ber-qty 0.
8. **Riwayat:** Menu Permintaan → tab **Picking List** (filter tanggal, status, PIC, kode barang, ada selisih; export CSV).
9. **Hak akses:** `picking.kelola`, `picking.override`, `picking.cetak` untuk Manager dan Gudang; melihat cukup `transfer.view`. Semua tindakan dibatasi akses gudang asal.

---

## 6. Aturan Keamanan, Anti-Selisih & Pengendalian Operasional

Untuk menjaga ketertiban stok dan keuangan, sistem menerapkan 7 aturan pengendalian otomatis:

| No | Nama Pengendalian | Aturan & Cara Kerja di Sistem |
| :-: | :--- | :--- |
| **1** | **Urutan 8 Tahap PO Ketat** | PO tidak dapat melompati tahap (misal dari Konfirmasi Supplier langsung ke Pengiriman). Setiap tahap harus diselesaikan secara berurutan dengan waktu yang valid. |
| **2** | **PO Terkunci Setelah Approval Manager** | Konfirmasi supplier dilakukan **sebelum** approval, sehingga setelah Manager menyetujui tidak ada lagi edit data PO, direct edit, maupun revisi komitmen. Jika ada kesalahan, PO harus dibatalkan (alasan wajib) dan dibuat ulang. Edit penuh hanya dapat dilakukan pada tahap Perencanaan dan Konfirmasi Supplier. |
| **3** | **Cegah Lebih Bayar (Anti-Overpayment)** | Pembayaran PO tidak boleh melebihi **Sisa Tagihan**. |
| **4** | **Reset Persetujuan Permintaan Saat Diubah** | Apabila dokumen **Permintaan Barang** yang sudah berstatus **Disetujui** diubah isinya oleh pemohon, statusnya otomatis kembali menjadi **Diajukan** dan wajib disetujui ulang oleh Manager. |
| **5** | **Satu Pengiriman Aktif per Permintaan** | Satu dokumen Permintaan yang disetujui hanya boleh memiliki maksimal **1 dokumen Transfer aktif** (yang tidak dibatalkan) untuk mencegah pengiriman ganda atas tiket permintaan yang sama. |
| **6** | **Pemisahan Petugas Pengirim & Penerima** | Petugas yang mengirim barang pada dokumen **Transfer** **dilarang mengonfirmasi penerimaan** atas kiriman tersebut di gudang tujuan (kecuali Manager). |
| **7** | **Pencegahan Stok Minus** | Gudang menolak pengeluaran stok apabila jumlah fisik yang diminta melebihi saldo yang tersedia di gudang saat itu. |

### Lupa Password & Batas Percobaan Login

1. Di halaman masuk, pilih **Lupa password?** lalu isi email. Jawabannya selalu "Jika email terdaftar, link reset sudah dikirim.", baik email terdaftar maupun tidak.
2. Link di email berlaku **30 menit** dan hanya bisa dipakai sekali. Permintaan baru membatalkan link lama. Satu akun hanya bisa minta satu link per 60 detik.
3. Password baru minimal 8 karakter dan tidak boleh password yang pernah bocor di internet.
4. Setelah password diganti, semua sesi login akun itu keluar dan pemiliknya mendapat email pemberitahuan.
5. User yang sedang login mengganti password lewat menu user di pojok bawah sidebar, pilihan **Ganti password**, yang membuka modal di halaman yang sedang dipakai. Password lama wajib diisi. Bila lupa password lama, tautan "Lupa password lama?" di modal membuka halaman lupa password; tombol Kembali di sana membawa user ke halaman asalnya. Setelah berhasil, sesi di perangkat lain keluar (sesi yang dipakai tetap login) dan user mendapat email pemberitahuan.

| Halaman | Batas |
| :--- | :--- |
| Masuk | 5 kali gagal per email per IP dalam 1 menit, dan 20 percobaan per IP per menit |
| Lupa password | 5 permintaan per IP per menit |
| Buat password baru | 5 percobaan per IP per menit |
| Ganti password (menu user) | 5 permintaan per user per menit |

---

## 7. Matriks Hak Akses & Kewenangan per Peran

| Menu & Aktivitas Operasional | Purchasing | Gudang | Operasional | Fulfillment | Manager |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Melihat Beranda (Dashboard)** | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Master Produk (Tambah / Ubah)** | ✅ | ❌ *(Lihat)* | ❌ *(Lihat)* | ❌ *(Lihat)* | ✅ |
| **Kelola Formula Resep (BOM)** | ❌ *(Lihat)* | ❌ *(Lihat)* | ✅ | ❌ *(Lihat)* | ✅ |
| **Impor File Resep (BOM)** | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Lihat & Jalankan Analisa Stok** | ✅ | ❌ | ❌ | ✅ | ✅ |
| **Kunci Finalisasi Analisa ke Riwayat** | ✅ | ❌ | ❌ | ✅ | ✅ |
| **Buat PO dari Analisa / Manual** | ✅ | ❌ | ❌ | ❌ | ✅ |
| **Lihat Harga Beli, HPP & Tagihan PO** | ✅ | ❌ | ❌ | ❌ | ✅ |
| **Setujui / Tolak PO** | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Bongkar Muat (Tahap 7) & Input Stok PO (Tahap 8)** | ❌ | ✅ | ❌ | ❌ | ✅ |
| **Catat Pembayaran PO** | ✅ | ❌ | ❌ | ❌ | ✅ |
| **Buat Permintaan Bahan Baku & Kemasan** | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Buat Permintaan Produk Jadi** | ❌ | ❌ | ❌ | ✅ | ✅ |
| **Setujui / Tolak Permintaan Barang** | ❌ | ❌ | ❌ | ❌ | ✅ |
| **Transfer Bahan Baku (Buat / Kirim / Terima)** | ❌ | ✅ *(Buat/Kirim/Terima)* | ✅ *(Terima)* | ❌ | ✅ |
| **Transfer Produk Jadi (Buat / Kirim / Terima)** | ❌ | ✅ | ✅ *(Buat/Kirim)* | ✅ *(Buat/Kirim/Terima)* | ✅ |
| **Buat, Rilis, Selesaikan & Opname Batch Produksi** | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Mutasi Stok Manual** | ✅ | ✅ | ❌ | ✅ | ✅ |
| **Opname Fisik Gudang** | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Lihat Kartu Stok & Log Pergerakan** | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Lihat Performa Supplier (OTIF)** | ✅ | ❌ | ❌ | ❌ | ✅ |
| **Lihat Laporan Kerusakan (Defect) & Menu Barang Rusak** | ❌ | ✅ | ✅ | ✅ | ✅ |
| **Kelola Akun Pengguna & Wewenang Jabatan** | ❌ | ❌ | ❌ | ❌ | ✅ |

**Izin per halaman (Role Matrix).** Setiap menu punya izin sendiri yang bisa diatur di halaman Peran & Wewenang:

| Halaman | Izin | Fallback izin lama |
| :--- | :--- | :--- |
| Bahan Baku & Kemasan | `produk.bahan.view/create/edit/delete` | `produk.*` |
| Produk Jadi | `produk.produk_jadi.view/create/edit/delete` | `produk.*` |
| Kategori | `kategori.view/create/edit/delete` | `produk.*` |
| Varian | `varian.view/create/edit/delete` | `produk.*` |
| Klasifikasi ABC | `klasifikasi_abc.view/manage` | `analisa.view/manage` |
| Log Pergerakan Stok | `stok.log.view` | `stok.view` |
| Barang Rusak | `defect.view` (link ke transfer butuh `transfer.view`, ke batch butuh `batch.view`) | — |

Izin lama (`produk.*`, dsb.) tetap berlaku sebagai akses global ke semua menu turunannya, sehingga role kustom yang sudah ada tidak kehilangan akses.

---
*Dokumentasi Resmi Sistem Supply Chain Online (SC Online) — CV. Heaven Scent (Versi 2.4).*