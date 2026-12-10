# Dokumentasi Database SC Online (Heaven Scent)

Dokumen ini menjelaskan struktur database aplikasi SC Online untuk keperluan system analysis.

| Item | Nilai |
|---|---|
| Tanggal snapshot | 2026-12-07 |
| DBMS | PostgreSQL 18.7 (dev/prod). Pengujian otomatis memakai SQLite in-memory |
| Jumlah tabel | 71 (termasuk 8 tabel infrastruktur Laravel) |
| View / CHECK constraint | Tidak ada |
| Sumber | Introspeksi database lokal `sc_online`, dilengkapi pembacaan kode aplikasi |

Satu migrasi belum dijalankan pada database yang diintrospeksi: `2026_12_05_000004_add_report_otif_permission`. Migrasi tersebut hanya menambah data izin, tidak mengubah struktur.

Aturan bisnis dan rumus tidak diulang di sini. Lihat [DOKUMENTASI_FLOW_BISNIS.md](DOKUMENTASI_FLOW_BISNIS.md).

## Daftar Isi

1. Konvensi
2. Peta Domain
3. Diagram Relasi (ERD)
4. Nilai Status dan Enum
5. Alur Data per Proses
6. Relasi Tanpa Foreign Key
7. Temuan Analisis
8. Kamus Data

## 1. Konvensi

- **Primary key.** Master data memakai `bigint` auto increment. Dokumen transaksi (PO, batch, request, transfer, kartu stok) umumnya memakai `uuid`. Pengecualian: `stok` (`produk_id`, `gudang_id`) dan `supplier_lt_summary` (`supplier_id`).
- **Penamaan.** Tabel dan kolom berbahasa Indonesia (`produk`, `gudang`, `stok`).
- **Tipe angka.** Qty umumnya `numeric(15,2)`, uang `numeric(18,2)`, HPP dan lapisan FIFO `numeric(18,4)`.
- **Status.** Disimpan sebagai `varchar`. Nilai yang sah dijaga oleh aplikasi, bukan database.
- **Soft delete.** Tidak dipakai. Penghapusan bersifat permanen dan mengikuti aturan `ON DELETE` pada foreign key.
- **Mutasi stok.** Seluruh perubahan `stok` harus lewat `StokService`, yang sekaligus menulis `kartu_stok`.

## 2. Peta Domain


### Pengguna & Hak Akses

| Tabel | Fungsi |
|---|---|
| `users` | Akun pengguna aplikasi. |
| `divisi` | Master divisi pengguna. |
| `gudang_user` | Gudang yang boleh diakses seorang pengguna (scope baris). |
| `roles` | Peran (Spatie), dapat dikelola dari UI. `is_system` menandai peran bawaan. |
| `permissions` | Daftar izin (Spatie). |
| `role_has_permissions` | Izin milik tiap peran. |
| `model_has_roles` | Peran yang dimiliki model (pengguna). Relasi polimorfik. |
| `model_has_permissions` | Izin langsung milik model. Relasi polimorfik. |

### Master Data

| Tabel | Fungsi |
|---|---|
| `produk` | Master barang: bahan baku, kemasan, dan produk jadi dalam satu tabel (dibedakan `tipe`). |
| `kategori` | Kategori produk. |
| `varian` | Varian di bawah sebuah kategori. |
| `uom` | Satuan ukur beserta konversi ke satuan dasar. |
| `klasifikasi_abc` | Klasifikasi ABC beserta tambahan hari buffer. |
| `supplier` | Master supplier. |
| `produk_supplier` | Relasi banyak-ke-banyak produk dan supplier. |
| `gudang` | Master gudang / lokasi stok. Dapat berhierarki lewat `parent_gudang_id`. |
| `bom` | Bill of Material: komposisi bahan per satu unit produk jadi. |

### Stok & Biaya

| Tabel | Fungsi |
|---|---|
| `stok` | Saldo stok terkini per produk per gudang. |
| `kartu_stok` | Buku besar mutasi stok. Satu baris per mutasi masuk/keluar. |
| `stok_lapisan` | Lapisan biaya FIFO produk jadi per gudang. |
| `stok_lapisan_pemakaian` | Pemakaian lapisan FIFO oleh mutasi keluar. |

### Purchasing

| Tabel | Fungsi |
|---|---|
| `purchase_orders` | Header Purchase Order. |
| `purchase_order_items` | Baris barang pada PO. |
| `po_stage` | Riwayat tahapan PO beserta durasinya. |
| `po_pengiriman` | Data pengiriman PO (satu per PO). |
| `purchase_order_termins` | Jadwal tagihan / termin pembayaran PO. |
| `payments` | Realisasi pembayaran PO. |
| `barang_datang` | Header penerimaan barang. |
| `barang_datang_items` | Baris penerimaan per item PO. |
| `barang_datang_rincian` | Rincian selisih penerimaan (rusak, susut, bonus, dan lain-lain). |
| `po_revisi` | Pengajuan revisi PO. Fitur sudah tidak terhubung ke route. |
| `po_log_perubahan` | Log perubahan field PO. Hanya ditulis oleh layanan revisi yang sudah tidak terhubung. |

### Lead Time Supplier (hasil realisasi PO)

| Tabel | Fungsi |
|---|---|
| `po_lead_time` | Lead time realisasi per PO. |
| `supplier_lt_summary` | Ringkasan lead time per supplier. |
| `supplier_lt_stage_summary` | Ringkasan lead time per supplier per tahap. |
| `supplier_produk_lt_summary` | Ringkasan lead time per supplier per produk. |
| `supplier_produk_lt_stage_summary` | Ringkasan lead time per supplier, produk, dan tahap. |
| `supplier_lt_history` | Jejak perubahan angka ringkasan lead time. |

### Produksi

| Tabel | Fungsi |
|---|---|
| `batch_produksi` | Header batch produksi. |
| `batch_produksi_outputs` | Produk hasil sebuah batch (bisa lebih dari satu). |
| `alokasi_bahan` | Bahan yang dialokasikan ke batch. |
| `stock_opname` | Selisih pemakaian bahan teoritis dan aktual per batch. |

### Request & Transfer

| Tabel | Fungsi |
|---|---|
| `requests` | Permintaan barang antar gudang. |
| `request_items` | Baris permintaan. |
| `transfers` | Pengiriman fisik barang antar gudang. |
| `transfer_items` | Baris pengiriman beserta hasil QC penerimaan. |
| `request_transfers` | **Legacy.** Modul gabungan lama, sudah dipecah menjadi `requests` dan `transfers`. |
| `request_transfer_items` | **Legacy.** Baris dari `request_transfers`. |

### Analisa Stok

| Tabel | Fungsi |
|---|---|
| `analisa_lokal` | Hasil analisa bahan lokal terakhir per produk. |
| `analisa_lokal_input` | Input analisa bahan lokal per produk. |
| `rekomendasi_order_lokal` | Rekomendasi order bahan lokal terakhir per produk. |
| `analisa_impor` | Hasil analisa bahan impor terakhir per produk. |
| `analisa_impor_meta` | Parameter/input analisa impor per produk. |
| `analisa_fulfillment_input` | Input analisa produk jadi per gudang fulfillment. |
| `riwayat_analisa` | Snapshot hasil analisa (histori). |
| `analisa_setting` | Pengaturan analisa berbentuk key-value. |
| `lead_time_lokal` | Total lead time bahan lokal per produk. |
| `lead_time_lokal_stage` | Lead time bahan lokal per tahap, skenario average/max. |
| `lead_time_impor` | Total lead time bahan impor per produk. |
| `lead_time_impor_stage` | Lead time bahan impor per tahap, skenario average/max. |
| `lead_time_stage` | **Legacy.** Format lead time lama, masih dibaca sebagai fallback. |

### Audit

| Tabel | Fungsi |
|---|---|
| `operational_audits` | Jejak audit dokumen operasional (PO, batch, request, transfer). |
| `master_data_audits` | Jejak audit perubahan master data. |

### Infrastruktur Laravel

| Tabel | Fungsi |
|---|---|
| `sessions` | Sesi login (driver database). |
| `password_reset_tokens` | Token reset password. |
| `cache` | Cache (driver database). |
| `cache_locks` | Lock cache. |
| `jobs` | Antrian job. |
| `job_batches` | Batch job. |
| `failed_jobs` | Job gagal. |
| `migrations` | Riwayat migrasi. |

## 3. Diagram Relasi (ERD)

Diagram dibangun dari foreign key yang ada di database. Relasi ke `users` (pembuat, penyetuju, pencatat) tidak digambar agar terbaca; relasi tersebut tercantum di kamus data. Tabel dari domain lain muncul sebagai induk bila direferensikan.


### 3.1 Pengguna & Hak Akses

```mermaid
erDiagram
    divisi |o--o{ users : "divisi_id"
    gudang ||--o{ gudang_user : "gudang_id"
    permissions ||--o{ model_has_permissions : "permission_id"
    permissions ||--o{ role_has_permissions : "permission_id"
    roles ||--o{ model_has_roles : "role_id"
    roles ||--o{ role_has_permissions : "role_id"
    users ||--o{ gudang_user : "user_id"
```

### 3.2 Master Data

```mermaid
erDiagram
    gudang |o--o{ gudang : "parent_gudang_id"
    kategori |o--o{ produk : "kategori_id"
    kategori ||--o{ varian : "kategori_id"
    klasifikasi_abc |o--o{ produk : "klasifikasi_abc_id"
    produk ||--o{ bom : "bahan_id"
    produk ||--o{ bom : "produk_jadi_id"
    produk ||--o{ produk_supplier : "produk_id"
    supplier |o--o{ produk : "supplier_id"
    supplier ||--o{ produk_supplier : "supplier_id"
    varian |o--o{ produk : "varian_id"
```

### 3.3 Stok & Biaya

```mermaid
erDiagram
    batch_produksi |o--o{ stok_lapisan : "batch_id"
    gudang ||--o{ kartu_stok : "gudang_id"
    gudang ||--o{ stok : "gudang_id"
    gudang ||--o{ stok_lapisan : "gudang_id"
    kartu_stok ||--o{ stok_lapisan_pemakaian : "kartu_stok_id"
    produk ||--o{ kartu_stok : "produk_id"
    produk ||--o{ stok : "produk_id"
    produk ||--o{ stok_lapisan : "produk_id"
    stok_lapisan |o--o{ stok_lapisan_pemakaian : "lapisan_id"
    transfer_items |o--o{ stok_lapisan_pemakaian : "transfer_item_id"
```

### 3.4 Purchasing

```mermaid
erDiagram
    barang_datang ||--o{ barang_datang_items : "bardat_id"
    barang_datang_items ||--o{ barang_datang_rincian : "bardat_item_id"
    gudang |o--o{ purchase_orders : "gudang_id"
    produk ||--o{ purchase_order_items : "produk_id"
    purchase_order_items ||--o{ barang_datang_items : "po_item_id"
    purchase_orders ||--o{ barang_datang : "po_id"
    purchase_orders ||--o{ payments : "po_id"
    purchase_orders ||--o{ po_log_perubahan : "po_id"
    purchase_orders ||--o{ po_revisi : "po_id"
    purchase_orders ||--o{ po_stage : "po_id"
    purchase_orders ||--o{ purchase_order_items : "po_id"
    purchase_orders ||--o{ purchase_order_termins : "po_id"
    purchase_orders ||--o| po_pengiriman : "po_id"
    supplier ||--o{ purchase_orders : "supplier_id"
```

### 3.5 Lead Time Supplier (hasil realisasi PO)

```mermaid
erDiagram
    produk |o--o{ supplier_lt_history : "produk_id"
    produk ||--o{ supplier_produk_lt_stage_summary : "produk_id"
    produk ||--o{ supplier_produk_lt_summary : "produk_id"
    purchase_orders ||--o{ supplier_lt_history : "po_id"
    purchase_orders ||--o| po_lead_time : "po_id"
    supplier ||--o{ po_lead_time : "supplier_id"
    supplier ||--o{ supplier_lt_history : "supplier_id"
    supplier ||--o{ supplier_lt_stage_summary : "supplier_id"
    supplier ||--o{ supplier_produk_lt_stage_summary : "supplier_id"
    supplier ||--o{ supplier_produk_lt_summary : "supplier_id"
    supplier ||--o| supplier_lt_summary : "supplier_id"
```

### 3.6 Produksi

```mermaid
erDiagram
    batch_produksi ||--o{ alokasi_bahan : "batch_id"
    batch_produksi ||--o{ batch_produksi_outputs : "batch_id"
    batch_produksi ||--o{ stock_opname : "batch_id"
    gudang |o--o{ batch_produksi : "gudang_operasional_id"
    gudang |o--o{ batch_produksi : "gudang_tujuan_rencana_id"
    gudang |o--o{ batch_produksi_outputs : "gudang_tujuan_rencana_id"
    produk |o--o{ batch_produksi : "produk_id"
    produk ||--o{ alokasi_bahan : "bahan_id"
    produk ||--o{ batch_produksi_outputs : "produk_id"
    produk ||--o{ stock_opname : "bahan_id"
```

### 3.7 Request & Transfer

```mermaid
erDiagram
    batch_produksi |o--o{ request_transfers : "referensi_batch_id"
    batch_produksi |o--o{ requests : "referensi_batch_id"
    batch_produksi |o--o{ transfers : "referensi_batch_id"
    gudang |o--o{ request_transfers : "gudang_asal_id"
    gudang |o--o{ request_transfers : "gudang_tujuan_id"
    gudang |o--o{ transfers : "gudang_asal_id"
    gudang ||--o{ requests : "gudang_asal_id"
    gudang ||--o{ requests : "gudang_tujuan_id"
    gudang ||--o{ transfers : "gudang_tujuan_id"
    produk ||--o{ request_items : "produk_id"
    produk ||--o{ request_transfer_items : "produk_id"
    produk ||--o{ transfer_items : "produk_id"
    request_items |o--o{ transfer_items : "request_item_id"
    request_transfers ||--o{ request_transfer_items : "request_transfer_id"
    requests |o--o| transfers : "request_id"
    requests ||--o{ request_items : "request_id"
    transfers ||--o{ transfer_items : "transfer_id"
```

### 3.8 Analisa Stok

```mermaid
erDiagram
    gudang ||--o{ analisa_fulfillment_input : "gudang_id"
    klasifikasi_abc |o--o{ analisa_impor : "klasifikasi_abc_id"
    klasifikasi_abc |o--o{ analisa_impor_meta : "klasifikasi_abc_id"
    produk ||--o{ analisa_fulfillment_input : "produk_id"
    produk ||--o{ lead_time_impor_stage : "produk_id"
    produk ||--o{ lead_time_lokal_stage : "produk_id"
    produk ||--o{ lead_time_stage : "produk_id"
    produk ||--o| analisa_impor : "produk_id"
    produk ||--o| analisa_impor_meta : "produk_id"
    produk ||--o| analisa_lokal : "produk_id"
    produk ||--o| analisa_lokal_input : "produk_id"
    produk ||--o| lead_time_impor : "produk_id"
    produk ||--o| lead_time_lokal : "produk_id"
    produk ||--o| rekomendasi_order_lokal : "produk_id"
    supplier |o--o{ analisa_impor : "supplier_terpilih_id"
    supplier |o--o{ analisa_lokal : "supplier_terpilih_id"
    supplier |o--o{ riwayat_analisa : "supplier_id"
```

## 4. Nilai Status dan Enum

| Tabel.kolom | Nilai |
|---|---|
| `produk.tipe` | `bahan`, `kemas`, `produk_jadi` |
| `gudang.tipe` | `bahan_baku`, `operasional`, `fulfillment`, `fulfillment_pusat`, `fulfillment_cabang` |
| `gudang.status`, `produk_supplier.status` | `aktif`, `nonaktif` |
| `supplier.kategori` | `lokal`, `impor` |
| `supplier.termin_default` | `tempo`, `termin`, `pelunasan` |
| `users.warehouse_access_type` | `global`, `restricted` |
| `kartu_stok.tipe` | `in`, `out` |
| `kartu_stok.referensi_tipe` | `purchase_order`, `rusak_penerimaan_po`, `batch_produksi`, `transfer`, `mutasi_manual` |
| `stok_lapisan.sumber` | `batch`, `transfer`, `saldo_awal`, `penyesuaian` |
| `purchase_orders.status` | `draft`, `berjalan`, `diajukan`, `disetujui`, `dikirim_ke_gudang`, `selesai`, `dibatalkan` |
| `purchase_orders.status_pembayaran` | `belum_lunas`, `lunas`, `overdue`, `batal` |
| `purchase_orders.skema_bayar` | `cash`, `tempo`, `termin`, `pelunasan` |
| `purchase_order_termins.status` | `belum_lunas`, `lunas`, `overdue` (`parsial` masih ada di konstanta model, datanya sudah digabung ke `belum_lunas`) |
| `po_stage.stage` | Lihat urutan di bawah |
| `po_stage.status` | `berjalan`, `selesai`, `dikembalikan`, `dibatalkan` |
| `po_pengiriman.moda` | `darat`, `laut`, `udara` |
| `po_revisi.status` | `menunggu`, `disetujui`, `ditolak`, `dibatalkan` |
| `barang_datang.status_posting` | `belum`, `diposting` |
| `barang_datang.kondisi` | `sesuai`, `tidak_sesuai_rugi`, `tidak_sesuai_untung`, `campuran`; nilai lama `baik`, `rusak_sebagian` |
| `barang_datang_rincian.jenis` | `sesuai`; kelompok rugi: `rusak`, `susut`, `reject`, `kurang_kirim`; kelompok untung: `free`, `lebih_ditagih`, `toleransi` |
| `supplier_lt_history.jenis_event` | `transaksi_baru`, `invalidasi`, `koreksi` |
| `batch_produksi.status` | `rencana`, `release`, `selesai`, `dibatalkan` |
| `alokasi_bahan.status` | `aktif`, `dilepas`, `dibatalkan` |
| `stock_opname.alasan` | `penguapan`, `tumpah`, `susut`, `rusak`, `lainnya` |
| `requests.jenis` | `request_bahan`, `request_produk_jadi` |
| `requests.status` | `draft`, `diajukan`, `disetujui`, `diproses`, `selesai`, `ditolak`, `dibatalkan` |
| `transfers.jenis` | `pemenuhan_request_bahan`, `retur_bahan`, `kirim_produk_jadi`, `antar_fulfillment`, `retur_produk_jadi` |
| `transfers.status` | `draft`, `dikirim`, `selesai`, `dibatalkan` |
| `riwayat_analisa.tipe` | `bahan_lokal`, `bahan_impor`, `produk_jadi_produksi`, `produk_jadi_fulfillment` |
| `lead_time_*_stage.skenario` | `average`, `max` |

**Urutan tahap PO:** `perencanaan` → `konfirmasi_supplier` → `approval` → `pembayaran` → `po_terbit` → `pengiriman` → `unloading` → `input_sistem`. Tahap `pengemasan` hanya ada pada PO arsip. Nama konstanta `PoStage::STAGE_n` tidak mencerminkan urutan eksekusi; gunakan `PoStage::STAGES`.

## 5. Alur Data per Proses

### 5.1 Purchasing

| Langkah | Tabel yang ditulis |
|---|---|
| Buat PO | `purchase_orders`, `purchase_order_items`, `po_stage` |
| Konfirmasi supplier | `purchase_order_items` (`qty_konfirmasi`, `harga_konfirmasi`), `po_stage` |
| Approval ditolak | `po_stage` (kembali ke konfirmasi supplier, `putaran` bertambah) |
| Pembayaran | `payments`, `purchase_order_termins`, `purchase_orders.status_pembayaran` |
| Pengiriman | `po_pengiriman`, `po_stage` |
| Unloading | `barang_datang` (`status_posting = belum`), `barang_datang_items.qty_fisik`, `barang_datang_rincian` |
| Input sistem | `stok`, `kartu_stok`, `barang_datang_items.qty_diterima`, `barang_datang.status_posting = diposting` |
| Pencatatan lead time | `po_lead_time` dan tabel ringkasan `supplier_*lt*` |

Route `purchasing/{purchaseOrder}/receive` adalah jalur penerimaan kedua, yang langsung menambah stok dan menutup PO.

### 5.2 Produksi

1. Rencana: `batch_produksi`, `batch_produksi_outputs`.
2. Release: `alokasi_bahan`, termasuk pembekuan `hpp_satuan`.
3. Pemakaian bahan: `stok` dan `kartu_stok` (`referensi_tipe = batch_produksi`).
4. Selesai: stok hasil masuk, biaya batch dan `hpp_snapshot` disimpan, `stok_lapisan` baru terbentuk.

### 5.3 Request dan Transfer

1. Permintaan: `requests`, `request_items`. Belum ada pergerakan stok.
2. Kirim: `transfers`, `transfer_items`, stok gudang asal berkurang. Untuk produk jadi, lapisan FIFO dikonsumsi ke `stok_lapisan_pemakaian`.
3. Terima: QC (`qty_baik`, `qty_rusak`), stok gudang tujuan bertambah, lapisan baru terbentuk di tujuan.

### 5.4 Analisa

Tabel input dan lead time diolah `AnalisaService` menjadi `analisa_lokal`, `rekomendasi_order_lokal`, dan `analisa_impor`. Tabel hasil bersifat unik per produk, sehingga hanya menyimpan hasil terakhir. Histori disimpan di `riwayat_analisa`.

### 5.5 Invarian Data

- `stok.qty_saat_ini` harus konsisten dengan mutasi di `kartu_stok`.
- Untuk produk jadi dengan saldo >= 0, jumlah `stok_lapisan.qty_sisa` per gudang sama dengan saldo `stok`. Periksa dengan `php artisan stok:rekonsiliasi-lapisan`.
- `stok_lapisan` dan `stok_lapisan_pemakaian` hanya ditulis oleh `LapisanBiayaService` (kecuali backfill saldo awal).
- PO hanya dapat diubah pada tahap `perencanaan` dan `konfirmasi_supplier`, kecuali tanggal, ETA, nomor invoice, dan pembayaran.

## 6. Relasi Tanpa Foreign Key

Relasi berikut hanya dijaga aplikasi. Integritasnya tidak dijamin database.

| Kolom | Merujuk ke |
|---|---|
| `kartu_stok.referensi_id` + `referensi_tipe` | PO, batch, atau transfer |
| `operational_audits.auditable_id` + `auditable_type` | Dokumen operasional |
| `master_data_audits.auditable_id` + `auditable_type` | Record master data |
| `model_has_roles.model_id`, `model_has_permissions.model_id` | `users.id` |
| `sessions.user_id` | `users.id` |
| `produk.satuan`, `purchase_order_items.satuan_beli` | Kode satuan (`uom.kode`) |

## 7. Temuan Analisis

Temuan berasal dari pembacaan skema dan kode. Skenario penghapusan **belum diuji dengan eksekusi**.

### 7.1 Risiko tinggi: penghapusan berantai

| Aksi | Dampak menurut foreign key | Pengaman di aplikasi |
|---|---|---|
| Hapus produk (`DELETE produk/{produk}`) | Ikut menghapus `stok`, `kartu_stok`, `purchase_order_items`, `bom`, `request_items`, `transfer_items`, `alokasi_bahan`, batch terkait, dan data analisa | Hanya pemeriksaan izin; tidak ditemukan pemeriksaan keterpakaian |
| Hapus pengguna (`DELETE users/{user}`) | Ikut menghapus `purchase_orders`, `batch_produksi`, `requests`, `transfers`, `riwayat_analisa` yang dibuat pengguna itu | Hanya mencegah hapus akun sendiri |
| Hapus supplier | Ikut menghapus `purchase_orders` beserta turunannya, serta data lead time | Hanya menolak bila ada PO aktif; PO `selesai` dan `dibatalkan` tetap terhapus |
| Hapus gudang | Cascade serupa | Sudah dijaga `GudangController::deletionBlocker` |

Rekomendasi: ubah FK pada data transaksi menjadi `RESTRICT`, atau gunakan soft delete / nonaktifkan (`is_active`) untuk produk, pengguna, dan supplier.

### 7.2 Integritas dan duplikasi

- Tidak ada CHECK constraint. Nilai status dan qty negatif hanya dicegah oleh aplikasi.
- Data ganda: `users.divisi` dan `users.divisi_id`; `produk.supplier_id` dan `produk_supplier`; `analisa_impor.klasifikasi_abc` dan `klasifikasi_abc_id`.
- `payments` tidak menyimpan termin yang dibayar. Alokasi hanya tercermin pada `purchase_order_termins.nominal_dibayar`.
- `stok` hanya punya `updated_at`.

### 7.3 Sisa struktur lama

- `request_transfers` dan `request_transfer_items`: datanya sudah disalin ke `requests` dan `transfers` oleh migrasi `2026_11_04_000005`. `DashboardController` masih menghitung dari tabel lama, sehingga angka dashboard perlu diverifikasi.
- `lead_time_stage`: masih dibaca `AnalisaService` sebagai fallback.
- `po_revisi`, `po_log_perubahan`: fitur revisi PO tidak lagi terhubung ke route.
- Model `AnalisaImporVarian` masih ada, padahal tabel `analisa_impor_varian` sudah dihapus.

## 8. Kamus Data

Keterangan: **PK** primary key, **FK** foreign key, **UQ** unik. Kolom `created_at` dan `updated_at` adalah timestamp standar Laravel.


### 8.1 Pengguna & Hak Akses

#### `users`

Akun pengguna aplikasi.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `name` | varchar(255) | tidak |  |  |  |
| `email` | varchar(255) | tidak |  | UQ |  |
| `email_verified_at` | timestamp | ya |  |  |  |
| `password` | varchar(255) | tidak |  |  |  |
| `remember_token` | varchar(100) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `divisi` | varchar(100) | ya |  |  | Nama divisi versi teks (kolom lama) |
| `warehouse_access_type` | varchar(20) | tidak | `'global'` |  | Cakupan gudang: `global` atau `restricted` |
| `divisi_id` | bigint | ya |  | FK `divisi.id` (set null) | Divisi versi relasi |

- Index: (divisi)
- Index: (warehouse_access_type)

#### `divisi`

Master divisi pengguna.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `kode` | varchar(50) | tidak |  | UQ |  |
| `nama` | varchar(100) | tidak |  |  |  |
| `deskripsi` | text | ya |  |  |  |
| `color` | varchar(30) | tidak | `'slate'` |  |  |
| `is_active` | boolean | tidak | `true` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `gudang_user`

Gudang yang boleh diakses seorang pengguna (scope baris).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `user_id` | bigint | tidak |  | FK `users.id` (cascade) |  |
| `gudang_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `is_primary` | boolean | tidak | `false` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (user_id, gudang_id)

#### `roles`

Peran (Spatie), dapat dikelola dari UI. `is_system` menandai peran bawaan.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `name` | varchar(255) | tidak |  |  |  |
| `guard_name` | varchar(255) | tidak |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `display_name` | varchar(255) | ya |  |  |  |
| `description` | text | ya |  |  |  |
| `is_system` | boolean | tidak | `false` |  |  |

- UQ gabungan: (name, guard_name)

#### `permissions`

Daftar izin (Spatie).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `name` | varchar(255) | tidak |  |  |  |
| `guard_name` | varchar(255) | tidak |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (name, guard_name)

#### `role_has_permissions`

Izin milik tiap peran.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `permission_id` | bigint | tidak |  | PK, FK `permissions.id` (cascade) |  |
| `role_id` | bigint | tidak |  | PK, FK `roles.id` (cascade) |  |

#### `model_has_roles`

Peran yang dimiliki model (pengguna). Relasi polimorfik.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `role_id` | bigint | tidak |  | PK, FK `roles.id` (cascade) |  |
| `model_type` | varchar(255) | tidak |  | PK |  |
| `model_id` | bigint | tidak |  | PK |  |

- Index: (model_id, model_type)

#### `model_has_permissions`

Izin langsung milik model. Relasi polimorfik.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `permission_id` | bigint | tidak |  | PK, FK `permissions.id` (cascade) |  |
| `model_type` | varchar(255) | tidak |  | PK |  |
| `model_id` | bigint | tidak |  | PK |  |

- Index: (model_id, model_type)

### 8.2 Master Data

#### `produk`

Master barang: bahan baku, kemasan, dan produk jadi dalam satu tabel (dibedakan `tipe`).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `sku` | varchar(30) | tidak |  | UQ |  |
| `nama` | varchar(150) | tidak |  |  | Nama tampilan; diisi otomatis dari `nama_produk` + varian |
| `tipe` | varchar(20) | tidak |  |  | Lihat bagian 4 |
| `satuan` | varchar(10) | tidak |  |  | Satuan dasar stok |
| `satuan_order_moq` | numeric(15,2) | tidak | `'1'` |  | Kelipatan order minimum |
| `profil_analisa` | varchar(20) | ya |  |  | Profil analisa lokal/impor |
| `is_active` | boolean | tidak | `true` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `harga_hpp` | numeric(18,4) | tidak | `'0'` |  | HPP master; rata-rata dari PO yang sudah diterima |
| `kategori_id` | bigint | ya |  | FK `kategori.id` (set null) |  |
| `varian_id` | bigint | ya |  | FK `varian.id` (set null) |  |
| `nama_produk` | varchar(150) | ya |  |  |  |
| `faktor_konversi` | numeric(15,4) | tidak | `'1'` |  | Konversi satuan beli ke satuan dasar |
| `supplier_id` | bigint | ya |  | FK `supplier.id` (set null) | Supplier utama (kolom lama, disalin ke `produk_supplier`) |
| `klasifikasi_abc_id` | bigint | ya |  | FK `klasifikasi_abc.id` (set null) |  |

- Index: (kategori_id, varian_id)
- Index: (klasifikasi_abc_id)
- Index: (supplier_id)
- Index: (tipe)

#### `kategori`

Kategori produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `nama` | varchar(50) | tidak |  | UQ |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `varian`

Varian di bawah sebuah kategori.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `kategori_id` | bigint | tidak |  | FK `kategori.id` (cascade) |  |
| `nama` | varchar(50) | tidak |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (kategori_id, nama)

#### `uom`

Satuan ukur beserta konversi ke satuan dasar.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `kode` | varchar(15) | tidak |  | UQ |  |
| `nama` | varchar(100) | tidak |  |  |  |
| `kategori` | varchar(50) | ya |  |  |  |
| `deskripsi` | text | ya |  |  |  |
| `is_active` | boolean | tidak | `true` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `satuan_dasar` | varchar(15) | ya |  |  |  |
| `faktor_konversi` | numeric(12,4) | ya | `'1'` |  |  |

- Index: (is_active)

#### `klasifikasi_abc`

Klasifikasi ABC beserta tambahan hari buffer.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `kode` | varchar(20) | tidak |  | UQ |  |
| `nama` | varchar(100) | tidak |  |  |  |
| `tambahan_buffer_hari` | integer | tidak | `0` |  |  |
| `deskripsi` | text | ya |  |  |  |
| `warna_badge` | varchar(30) | tidak | `'gray'` |  |  |
| `is_active` | boolean | tidak | `true` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `supplier`

Master supplier.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `nama` | varchar(150) | tidak |  |  |  |
| `kategori` | varchar(10) | tidak |  |  |  |
| `kontak` | varchar(100) | ya |  |  |  |
| `alamat` | text | ya |  |  |  |
| `termin_default` | varchar(15) | ya |  |  |  |
| `is_active` | boolean | tidak | `true` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `produk_supplier`

Relasi banyak-ke-banyak produk dan supplier.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `status` | varchar(10) | tidak | `'aktif'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (produk_id, supplier_id)
- Index: (supplier_id, status)

#### `gudang`

Master gudang / lokasi stok. Dapat berhierarki lewat `parent_gudang_id`.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `kode` | varchar(20) | tidak |  | UQ |  |
| `nama` | varchar(150) | tidak |  |  |  |
| `tipe` | varchar(30) | tidak |  |  |  |
| `parent_gudang_id` | bigint | ya |  | FK `gudang.id` (set null) | Gudang induk |
| `status` | varchar(10) | tidak | `'aktif'` |  |  |
| `allow_negative_stock` | boolean | tidak | `false` |  | Izinkan saldo negatif |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `is_pusat` | boolean | tidak | `false` |  | Penanda gudang pusat |

- Index: (tipe)
- Index: (tipe, is_pusat)

#### `bom`

Bill of Material: komposisi bahan per satu unit produk jadi.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_jadi_id` | bigint | tidak |  | FK `produk.id` (cascade) | Produk hasil |
| `bahan_id` | bigint | tidak |  | FK `produk.id` (cascade) | Bahan / kemasan |
| `qty_per_unit` | numeric(15,4) | tidak |  |  | Kebutuhan per 1 unit produk jadi |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (produk_jadi_id, bahan_id)

### 8.3 Stok & Biaya

#### `stok`

Saldo stok terkini per produk per gudang.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `produk_id` | bigint | tidak |  | PK, FK `produk.id` (cascade) |  |
| `gudang_id` | bigint | tidak |  | PK, FK `gudang.id` (cascade) |  |
| `qty_saat_ini` | numeric(15,2) | tidak | `'0'` |  | Saldo terkini |
| `updated_at` | timestamp | ya |  |  |  |

#### `kartu_stok`

Buku besar mutasi stok. Satu baris per mutasi masuk/keluar.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `tanggal` | date | tidak |  |  |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `gudang_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `tipe` | varchar(5) | tidak |  |  | `in` atau `out` |
| `qty` | numeric(15,2) | tidak |  |  | Qty mutasi (selalu positif) |
| `saldo_setelah` | numeric(15,2) | tidak |  |  | Saldo gudang setelah mutasi |
| `referensi_tipe` | varchar(30) | tidak |  |  | Jenis dokumen sumber |
| `referensi_id` | varchar(36) | ya |  |  | ID dokumen sumber (tanpa FK) |
| `catatan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `created_by` | bigint | ya |  | FK `users.id` (set null) | Pembuat |

- Index: (created_at)
- Index: (produk_id, gudang_id)
- Index: (referensi_tipe, referensi_id)
- Index: (tanggal, created_at)
- Index: (tipe)
- Index: (created_by)

#### `stok_lapisan`

Lapisan biaya FIFO produk jadi per gudang.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `gudang_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `batch_id` | uuid | ya |  | FK `batch_produksi.id` (set null) | Batch asal, kosong untuk lapisan tanpa batch |
| `sumber` | varchar(20) | tidak |  |  | Asal lapisan |
| `tanggal_produksi` | date | tidak |  |  | Kunci urutan FIFO |
| `qty_awal` | numeric(18,4) | tidak |  |  |  |
| `qty_sisa` | numeric(18,4) | tidak |  |  | Sisa yang belum terpakai |
| `hpp_satuan` | numeric(18,4) | tidak |  |  | HPP per satuan lapisan |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (batch_id)
- Index: (produk_id, gudang_id, tanggal_produksi)

#### `stok_lapisan_pemakaian`

Pemakaian lapisan FIFO oleh mutasi keluar.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `lapisan_id` | bigint | ya |  | FK `stok_lapisan.id` (set null) | Kosong bila keluar melebihi total lapisan (defisit) |
| `kartu_stok_id` | uuid | tidak |  | FK `kartu_stok.id` (cascade) |  |
| `qty` | numeric(18,4) | tidak |  |  |  |
| `hpp_satuan` | numeric(18,4) | ya |  |  |  |
| `transfer_item_id` | uuid | ya |  | FK `transfer_items.id` (set null) | Item transfer yang memakai |
| `dipulihkan_pada` | timestamp | ya |  |  | Diisi bila transfer dibatalkan dan qty dikembalikan |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (kartu_stok_id)
- Index: (lapisan_id)
- Index: (transfer_item_id)

### 8.4 Purchasing

#### `purchase_orders`

Header Purchase Order.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `no_po` | varchar(30) | tidak |  | UQ | Format `PO-<tahun>-<urut 4 digit>` |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `tanggal` | date | tidak |  |  |  |
| `eta` | date | ya |  |  | Perkiraan tiba |
| `sumber_dana` | varchar(50) | ya |  |  |  |
| `status` | varchar(25) | tidak | `'draft'` |  | Status dokumen |
| `dari_analisa` | boolean | tidak | `false` |  | PO dibuat dari rekomendasi analisa |
| `created_by` | bigint | tidak |  | FK `users.id` (cascade) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `no_invoice` | varchar(50) | ya |  |  |  |
| `gudang_id` | bigint | ya |  | FK `gudang.id` (set null) | Gudang tujuan penerimaan |
| `skema_bayar` | varchar(20) | tidak | `'cash'` |  |  |
| `subtotal_produk` | numeric(18,2) | tidak | `'0'` |  |  |
| `diskon_total` | numeric(18,2) | tidak | `'0'` |  |  |
| `ppn_nominal` | numeric(18,2) | tidak | `'0'` |  |  |
| `ongkos_kirim` | numeric(18,2) | tidak | `'0'` |  |  |
| `adjustment` | numeric(18,2) | tidak | `'0'` |  |  |
| `grand_total` | numeric(18,2) | tidak | `'0'` |  |  |
| `status_pembayaran` | varchar(20) | tidak | `'belum_lunas'` |  | Status bayar |
| `tanggal_tempo` | date | ya |  |  |  |
| `catatan` | text | ya |  |  |  |
| `stage_aktif` | varchar(20) | tidak | `'perencanaan'` |  | Tahap yang sedang berjalan |
| `eta_supplier` | date | ya |  |  | ETA versi supplier |
| `no_referensi_supplier` | varchar(50) | ya |  |  |  |
| `revisi_ke` | smallint | tidak | `'0'` |  | Nomor revisi |
| `alasan_batal` | varchar(255) | ya |  |  |  |
| `dibatalkan_oleh` | bigint | ya |  | FK `users.id` (set null) | Pengguna yang membatalkan |

- Index: (created_at)
- Index: (gudang_id)
- Index: (status)
- Index: (supplier_id)
- Index: (tanggal)
- Index: (no_invoice)
- Index: (stage_aktif)
- Index: (status_pembayaran)
- Index: (tanggal_tempo)

#### `purchase_order_items`

Baris barang pada PO.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `qty` | numeric(15,2) | tidak |  |  | Qty dalam satuan dasar |
| `harga_total` | numeric(18,2) | tidak |  |  | Total harga baris |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `diskon` | numeric(18,2) | tidak | `'0'` |  |  |
| `ppn` | numeric(18,2) | tidak | `'0'` |  |  |
| `ongkir` | numeric(18,2) | tidak | `'0'` |  |  |
| `adjustment` | numeric(18,2) | tidak | `'0'` |  |  |
| `hpp_per_satuan` | numeric(18,4) | tidak | `'0'` |  | HPP per satuan dasar |
| `qty_satuan_beli` | numeric(15,2) | ya |  |  | Qty dalam satuan beli |
| `satuan_beli` | varchar(20) | ya |  |  |  |
| `faktor_konversi` | numeric(15,4) | tidak | `'1'` |  | `qty` = `qty_satuan_beli` x faktor |
| `qty_konfirmasi` | numeric(15,2) | ya |  |  | Qty hasil konfirmasi supplier |
| `harga_konfirmasi` | numeric(18,2) | ya |  |  | Harga hasil konfirmasi supplier |

- Index: (po_id)
- Index: (produk_id)

#### `po_stage`

Riwayat tahapan PO beserta durasinya.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `stage` | varchar(20) | tidak |  |  |  |
| `urutan` | smallint | tidak |  |  | Urutan tahap |
| `putaran` | smallint | tidak | `'1'` |  | Bertambah bila approval ditolak dan tahap diulang |
| `status` | varchar(15) | tidak | `'berjalan'` |  |  |
| `waktu_mulai` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |
| `waktu_selesai` | timestamp | ya |  |  |  |
| `durasi_menit` | integer | ya |  |  | Lama tahap |
| `pic_user_id` | bigint | ya |  | FK `users.id` (set null) | Penanggung jawab |
| `dicatat_oleh` | bigint | ya |  | FK `users.id` (set null) | Pencatat |
| `dicatat_pada` | timestamp | ya |  |  |  |
| `catatan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (po_id, stage, putaran)
- Index: (po_id, stage)
- Index: (po_id, status)

#### `po_pengiriman`

Data pengiriman PO (satu per PO).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `po_id` | uuid | tidak |  | UQ, FK `purchase_orders.id` (cascade) |  |
| `jumlah_koli` | integer | ya |  |  |  |
| `berat_kg` | numeric(12,2) | ya |  |  |  |
| `catatan_pengemasan` | varchar(255) | ya |  |  |  |
| `moda` | varchar(10) | ya |  |  |  |
| `no_resi` | varchar(60) | ya |  |  |  |
| `no_kontainer` | varchar(30) | ya |  |  |  |
| `eta_tiba` | timestamp | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `purchase_order_termins`

Jadwal tagihan / termin pembayaran PO.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `termin_ke` | smallint | tidak |  |  |  |
| `tanggal_tempo` | date | tidak |  |  |  |
| `nominal_tagihan` | numeric(18,2) | tidak |  |  |  |
| `nominal_dibayar` | numeric(18,2) | tidak | `'0'` |  |  |
| `status` | varchar(20) | tidak | `'belum_lunas'` |  |  |
| `keterangan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (po_id, termin_ke)
- Index: (status)
- Index: (tanggal_tempo)

#### `payments`

Realisasi pembayaran PO.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `skema` | varchar(15) | tidak |  |  | Skema pembayaran |
| `tanggal_bayar` | date | tidak |  |  |  |
| `nominal` | numeric(18,2) | tidak |  |  |  |
| `bukti_file` | varchar(255) | ya |  |  | Path file bukti bayar |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (po_id)
- Index: (tanggal_bayar)

#### `barang_datang`

Header penerimaan barang.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `tanggal_terima` | date | tidak |  |  |  |
| `kondisi` | varchar(20) | tidak | `'baik'` |  | Ringkasan kondisi penerimaan |
| `created_by` | bigint | ya |  | FK `users.id` (set null) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `waktu_tiba` | timestamp | ya |  |  | Waktu barang tiba |
| `status_posting` | varchar(15) | tidak | `'belum'` |  | `diposting` berarti stok sudah masuk |
| `diposting_oleh` | bigint | ya |  | FK `users.id` (set null) |  |
| `diposting_pada` | timestamp | ya |  |  |  |

- Index: (po_id)
- Index: (tanggal_terima)

#### `barang_datang_items`

Baris penerimaan per item PO.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `bardat_id` | uuid | tidak |  | FK `barang_datang.id` (cascade) |  |
| `po_item_id` | uuid | tidak |  | FK `purchase_order_items.id` (cascade) |  |
| `qty_diterima` | numeric(15,2) | ya |  |  | Qty final yang masuk stok; kosong sebelum posting |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `selisih` | numeric(15,2) | tidak | `'0'` |  | Selisih terhadap pesanan |
| `keterangan_selisih` | text | ya |  |  |  |
| `qty_fisik` | numeric(15,2) | tidak | `'0'` |  | Qty hitung fisik saat unloading |

- Index: (bardat_id)
- Index: (po_item_id)

#### `barang_datang_rincian`

Rincian selisih penerimaan (rusak, susut, bonus, dan lain-lain).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `bardat_item_id` | uuid | tidak |  | FK `barang_datang_items.id` (cascade) |  |
| `jenis` | varchar(20) | tidak |  |  | Jenis selisih, lihat bagian 4 |
| `qty` | numeric(15,2) | tidak |  |  |  |
| `catatan` | text | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (bardat_item_id)

#### `po_revisi`

Pengajuan revisi PO. Fitur sudah tidak terhubung ke route.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `revisi_ke` | smallint | tidak |  |  |  |
| `stage_saat_ajukan` | varchar(20) | tidak |  |  |  |
| `status` | varchar(15) | tidak | `'menunggu'` |  |  |
| `alasan` | varchar(255) | tidak |  |  |  |
| `data_lama` | json | tidak |  |  |  |
| `data_usulan` | json | tidak |  |  |  |
| `diajukan_oleh` | bigint | tidak |  | FK `users.id` (cascade) |  |
| `diajukan_pada` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |
| `diputuskan_oleh` | bigint | ya |  | FK `users.id` (set null) |  |
| `diputuskan_pada` | timestamp | ya |  |  |  |
| `catatan_keputusan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (po_id, status)

#### `po_log_perubahan`

Log perubahan field PO. Hanya ditulis oleh layanan revisi yang sudah tidak terhubung.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `nama_field` | varchar(50) | tidak |  |  |  |
| `nilai_lama` | varchar(255) | ya |  |  |  |
| `nilai_baru` | varchar(255) | ya |  |  |  |
| `diubah_oleh` | bigint | tidak |  | FK `users.id` (cascade) |  |
| `diubah_pada` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (po_id, diubah_pada)

### 8.5 Lead Time Supplier (hasil realisasi PO)

#### `po_lead_time`

Lead time realisasi per PO.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `po_id` | uuid | tidak |  | UQ, FK `purchase_orders.id` (cascade) |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `waktu_mulai` | timestamp | tidak |  |  |  |
| `waktu_selesai` | timestamp | tidak |  |  |  |
| `total_lt_menit` | integer | tidak |  |  |  |
| `total_lt_hari` | numeric(10,1) | tidak |  |  |  |
| `lt_internal_menit` | integer | tidak | `0` |  | Porsi internal |
| `lt_supplier_menit` | integer | tidak | `0` |  | Porsi supplier |
| `lt_logistik_menit` | integer | tidak | `0` |  | Porsi logistik |
| `is_valid` | boolean | tidak | `true` |  | Dipakai dalam perhitungan ringkasan atau tidak |
| `alasan_tidak_valid` | varchar(255) | ya |  |  |  |
| `divalidasi_oleh` | bigint | ya |  | FK `users.id` (set null) |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (supplier_id, is_valid)

#### `supplier_lt_summary`

Ringkasan lead time per supplier.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `supplier_id` | bigint | tidak |  | PK, FK `supplier.id` (cascade) |  |
| `jumlah_transaksi` | integer | tidak | `0` |  |  |
| `total_lt_menit` | bigint | tidak | `'0'` |  |  |
| `average_lt_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_lt_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `diperbarui_pada` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |

#### `supplier_lt_stage_summary`

Ringkasan lead time per supplier per tahap.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `stage` | varchar(20) | tidak |  |  |  |
| `jumlah_transaksi` | integer | tidak | `0` |  |  |
| `total_menit` | bigint | tidak | `'0'` |  |  |
| `average_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (supplier_id, stage)

#### `supplier_produk_lt_summary`

Ringkasan lead time per supplier per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `jumlah_transaksi` | integer | tidak | `0` |  |  |
| `total_lt_menit` | bigint | tidak | `'0'` |  |  |
| `average_lt_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_lt_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `diperbarui_pada` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |

- UQ gabungan: (supplier_id, produk_id)

#### `supplier_produk_lt_stage_summary`

Ringkasan lead time per supplier, produk, dan tahap.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `stage` | varchar(20) | tidak |  |  |  |
| `jumlah_transaksi` | integer | tidak | `0` |  |  |
| `total_menit` | bigint | tidak | `'0'` |  |  |
| `average_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (supplier_id, produk_id, stage)

#### `supplier_lt_history`

Jejak perubahan angka ringkasan lead time.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `supplier_id` | bigint | tidak |  | FK `supplier.id` (cascade) |  |
| `produk_id` | bigint | ya |  | FK `produk.id` (cascade) |  |
| `po_id` | uuid | tidak |  | FK `purchase_orders.id` (cascade) |  |
| `jenis_event` | varchar(20) | tidak |  |  |  |
| `jumlah_sebelum` | integer | tidak | `0` |  |  |
| `jumlah_sesudah` | integer | tidak | `0` |  |  |
| `total_menit_sebelum` | bigint | tidak | `'0'` |  |  |
| `total_menit_sesudah` | bigint | tidak | `'0'` |  |  |
| `average_sebelum` | numeric(10,1) | tidak | `'0'` |  |  |
| `average_sesudah` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_sebelum` | numeric(10,1) | tidak | `'0'` |  |  |
| `max_sesudah` | numeric(10,1) | tidak | `'0'` |  |  |
| `dicatat_oleh` | bigint | ya |  | FK `users.id` (set null) | Pencatat |
| `dicatat_pada` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (supplier_id, produk_id, jenis_event)

### 8.6 Produksi

#### `batch_produksi`

Header batch produksi.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `no_batch` | varchar(30) | tidak |  | UQ |  |
| `produk_id` | bigint | ya |  | FK `produk.id` (cascade) | Produk tunggal (pola lama); output ada di `batch_produksi_outputs` |
| `qty_rencana` | numeric(15,2) | ya |  |  |  |
| `qty_baik` | numeric(15,2) | ya |  |  |  |
| `qty_rusak` | numeric(15,2) | ya |  |  |  |
| `gudang_operasional_id` | bigint | ya |  | FK `gudang.id` (set null) | Gudang tempat produksi |
| `gudang_tujuan_rencana_id` | bigint | ya |  | FK `gudang.id` (set null) |  |
| `status` | varchar(15) | tidak | `'rencana'` |  |  |
| `tanggal` | date | tidak |  |  |  |
| `created_by` | bigint | tidak |  | FK `users.id` (cascade) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `waktu_selesai` | timestamp | ya |  |  |  |
| `biaya_bahan_resep` | numeric(18,4) | ya |  |  | Biaya bahan sesuai alokasi |
| `biaya_bahan_tambahan` | numeric(18,4) | ya |  |  | Biaya bahan susulan |
| `biaya_lengkap` | boolean | ya |  |  | `false` bila ada bahan ber-HPP 0 |
| `biaya_estimasi` | boolean | tidak | `false` |  | HPP bukan snapshot saat release |

- Index: (created_at)
- Index: (produk_id)
- Index: (status)
- Index: (tanggal)

#### `batch_produksi_outputs`

Produk hasil sebuah batch (bisa lebih dari satu).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `batch_id` | uuid | tidak |  | FK `batch_produksi.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `qty_rencana` | numeric(15,2) | tidak |  |  |  |
| `qty_baik` | numeric(15,2) | ya |  |  |  |
| `qty_rusak` | numeric(15,2) | ya |  |  |  |
| `catatan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `gudang_tujuan_rencana_id` | bigint | ya |  | FK `gudang.id` (set null) |  |
| `hpp_snapshot` | numeric(18,4) | ya |  |  | HPP per unit, dibekukan saat batch selesai |

- UQ gabungan: (batch_id, produk_id)
- Index: (batch_id, produk_id)

#### `alokasi_bahan`

Bahan yang dialokasikan ke batch.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `batch_id` | uuid | tidak |  | FK `batch_produksi.id` (cascade) |  |
| `bahan_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `qty_dialokasikan` | numeric(15,2) | tidak |  |  |  |
| `status` | varchar(15) | tidak | `'aktif'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `hpp_satuan` | numeric(18,4) | ya |  |  | HPP bahan yang dibekukan saat release |

- UQ gabungan: (batch_id, bahan_id)
- Index: (bahan_id)
- Index: (batch_id, status)

#### `stock_opname`

Selisih pemakaian bahan teoritis dan aktual per batch.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `batch_id` | uuid | tidak |  | FK `batch_produksi.id` (cascade) |  |
| `bahan_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `pemakaian_teoritis` | numeric(15,2) | tidak |  |  |  |
| `pemakaian_aktual` | numeric(15,2) | tidak |  |  |  |
| `keterangan` | varchar(255) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `alasan` | varchar(20) | ya |  |  | Alasan selisih |
| `ditemukan_pada` | timestamp | ya |  |  | Waktu selisih ditemukan |

### 8.7 Request & Transfer

#### `requests`

Permintaan barang antar gudang.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `no_request` | varchar(30) | tidak |  | UQ | Format `REQ-<tahunbulan>-<urut>` |
| `jenis` | varchar(20) | tidak |  |  |  |
| `referensi_batch_id` | uuid | ya |  | FK `batch_produksi.id` (set null) | Batch terkait |
| `gudang_asal_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `gudang_tujuan_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `status` | varchar(20) | tidak | `'draft'` |  |  |
| `catatan` | text | ya |  |  |  |
| `alasan_tolak` | varchar(255) | ya |  |  |  |
| `alasan_batal` | varchar(255) | ya |  |  |  |
| `disetujui_oleh` | bigint | ya |  | FK `users.id` (set null) |  |
| `disetujui_pada` | timestamp | ya |  |  |  |
| `created_by` | bigint | tidak |  | FK `users.id` (cascade) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `is_bahan_tambahan` | boolean | tidak | `false` |  | Permintaan bahan susulan untuk batch |
| `evidence_path` | varchar(255) | ya |  |  | Path file bukti |

- Index: (referensi_batch_id)
- Index: (jenis, status)

#### `request_items`

Baris permintaan.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `request_id` | uuid | tidak |  | FK `requests.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `qty_diminta` | numeric(15,2) | tidak |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `evidence_path` | varchar(255) | ya |  |  |  |

- Index: (request_id, produk_id)

#### `transfers`

Pengiriman fisik barang antar gudang.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `no_transaksi` | varchar(30) | tidak |  | UQ | Format `TRF-<tahunbulan>-<urut>` |
| `jenis` | varchar(30) | tidak |  |  |  |
| `gudang_asal_id` | bigint | ya |  | FK `gudang.id` (set null) |  |
| `gudang_tujuan_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `request_id` | uuid | ya |  | UQ, FK `requests.id` (set null) | Request yang dipenuhi (unik: 1 request maksimal 1 transfer) |
| `referensi_batch_id` | uuid | ya |  | FK `batch_produksi.id` (set null) |  |
| `waktu_dikirim` | timestamp | ya |  |  |  |
| `waktu_diterima` | timestamp | ya |  |  |  |
| `diterima_oleh` | bigint | ya |  | FK `users.id` (set null) |  |
| `status` | varchar(20) | tidak | `'draft'` |  |  |
| `catatan` | text | ya |  |  |  |
| `alasan_batal` | varchar(255) | ya |  |  |  |
| `created_by` | bigint | tidak |  | FK `users.id` (cascade) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (status, gudang_tujuan_id, waktu_diterima)
- Index: (jenis, status)

#### `transfer_items`

Baris pengiriman beserta hasil QC penerimaan.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `transfer_id` | uuid | tidak |  | FK `transfers.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `request_item_id` | uuid | ya |  | FK `request_items.id` (set null) | Baris request asal |
| `qty_dikirim` | numeric(15,2) | tidak |  |  |  |
| `qty_diterima` | numeric(15,2) | ya |  |  |  |
| `qty_baik` | numeric(15,2) | ya |  |  | Lolos QC penerimaan |
| `qty_rusak` | numeric(15,2) | tidak | `'0'` |  | Rusak saat penerimaan |
| `keterangan_rusak` | text | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (transfer_id, produk_id)

#### `request_transfers`

**Legacy.** Modul gabungan lama, sudah dipecah menjadi `requests` dan `transfers`.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `no_transaksi` | varchar(30) | tidak |  | UQ |  |
| `jenis` | varchar(30) | tidak |  |  |  |
| `gudang_asal_id` | bigint | ya |  | FK `gudang.id` (set null) |  |
| `gudang_tujuan_id` | bigint | ya |  | FK `gudang.id` (set null) |  |
| `referensi_batch_id` | uuid | ya |  | FK `batch_produksi.id` (set null) |  |
| `status` | varchar(20) | tidak | `'draft'` |  |  |
| `catatan` | text | ya |  |  |  |
| `created_by` | bigint | tidak |  | FK `users.id` (cascade) | Pembuat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `alasan_batal` | text | ya |  |  |  |

- Index: (created_at)
- Index: (gudang_asal_id)
- Index: (gudang_tujuan_id)
- Index: (jenis, status)

#### `request_transfer_items`

**Legacy.** Baris dari `request_transfers`.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `request_transfer_id` | uuid | tidak |  | FK `request_transfers.id` (cascade) |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `qty_diminta` | numeric(15,2) | tidak |  |  |  |
| `qty_dikirim` | numeric(15,2) | ya |  |  |  |
| `qty_diterima` | numeric(15,2) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `qty_baik` | numeric(15,2) | ya |  |  |  |
| `qty_rusak` | numeric(15,2) | ya |  |  |  |
| `keterangan_rusak` | text | ya |  |  |  |

- Index: (produk_id)
- Index: (request_transfer_id)

### 8.8 Analisa Stok

#### `analisa_lokal`

Hasil analisa bahan lokal terakhir per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `total_average_lead_time` | numeric(10,1) | tidak | `'0'` |  |  |
| `safety_stock` | numeric(10,1) | tidak | `'0'` |  |  |
| `terjual_rata_rata_4bulan` | numeric(15,2) | tidak | `'0'` |  |  |
| `adu` | numeric(15,4) | tidak | `'0'` |  |  |
| `review_period` | integer | tidak | `15` |  |  |
| `batas_minimum` | numeric(15,2) | tidak | `'0'` |  |  |
| `target_stock` | numeric(15,2) | tidak | `'0'` |  |  |
| `generated_at` | timestamp | ya |  |  | Waktu perhitungan |
| `generated_by` | bigint | ya |  | FK `users.id` (set null) | Pengguna yang menjalankan perhitungan |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `supplier_terpilih_id` | bigint | ya |  | FK `supplier.id` (set null) |  |
| `sumber_lt` | varchar(15) | tidak | `'manual'` |  |  |

#### `analisa_lokal_input`

Input analisa bahan lokal per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `terjual_rata_rata_4bulan` | numeric(15,2) | tidak | `'0'` |  |  |
| `review_period` | integer | tidak | `0` |  |  |
| `stok_saat_ini` | numeric(15,2) | tidak | `'0'` |  |  |
| `akan_datang` | numeric(15,2) | tidak | `'0'` |  |  |
| `harga_per_satuan` | numeric(15,2) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `rekomendasi_order_lokal`

Rekomendasi order bahan lokal terakhir per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `batas_minimum` | numeric(15,2) | tidak | `'0'` |  |  |
| `target_stock` | numeric(15,2) | tidak | `'0'` |  |  |
| `stok_saat_ini` | numeric(15,2) | tidak | `'0'` |  |  |
| `akan_datang` | numeric(15,2) | tidak | `'0'` |  |  |
| `selisih` | numeric(15,2) | tidak | `'0'` |  |  |
| `rumus_moq` | numeric(15,2) | tidak | `'0'` |  |  |
| `status` | varchar(10) | tidak | `'tidak'` |  |  |
| `rekomendasi_order` | numeric(15,2) | tidak | `'0'` |  |  |
| `harga_ml_pcs` | numeric(15,2) | tidak | `'0'` |  |  |
| `total_nominal_order` | numeric(18,2) | tidak | `'0'` |  |  |
| `generated_at` | timestamp | ya |  |  | Waktu perhitungan |
| `generated_by` | bigint | ya |  | FK `users.id` (set null) | Pengguna yang menjalankan perhitungan |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `analisa_impor`

Hasil analisa bahan impor terakhir per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `out` | numeric(15,2) | tidak | `'0'` |  |  |
| `adu_base` | numeric(15,4) | tidak | `'0'` |  |  |
| `adu_eta` | numeric(15,4) | tidak | `'0'` |  |  |
| `lead_time` | numeric(10,1) | tidak | `'0'` |  |  |
| `review_period` | integer | tidak | `30` |  |  |
| `klasifikasi_abc` | varchar(10) | tidak | `'c'` |  |  |
| `tambahan_buffer_hari` | integer | tidak | `0` |  |  |
| `buffer_days` | numeric(10,1) | tidak | `'0'` |  |  |
| `safety_stock` | numeric(10,1) | tidak | `'0'` |  |  |
| `minimum_stock` | numeric(15,2) | tidak | `'0'` |  |  |
| `target_stock` | numeric(15,2) | tidak | `'0'` |  |  |
| `stok_saat_ini` | numeric(15,2) | tidak | `'0'` |  |  |
| `inbound_before_eta` | numeric(15,2) | tidak | `'0'` |  |  |
| `proyeksi` | numeric(15,2) | tidak | `'0'` |  |  |
| `qty_order` | numeric(15,2) | tidak | `'0'` |  |  |
| `po` | numeric(15,2) | tidak | `'0'` |  |  |
| `status` | varchar(10) | tidak | `'tidak'` |  |  |
| `harga_per_satuan` | numeric(15,2) | tidak | `'0'` |  |  |
| `total_nominal_order` | numeric(18,2) | tidak | `'0'` |  |  |
| `generated_at` | timestamp | ya |  |  | Waktu perhitungan |
| `generated_by` | bigint | ya |  | FK `users.id` (set null) | Pengguna yang menjalankan perhitungan |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `periode_mulai` | date | ya |  |  |  |
| `periode_akhir` | date | ya |  |  |  |
| `jumlah_hari_periode` | integer | tidak | `122` |  |  |
| `klasifikasi_abc_id` | bigint | ya |  | FK `klasifikasi_abc.id` (set null) |  |
| `supplier_terpilih_id` | bigint | ya |  | FK `supplier.id` (set null) |  |
| `sumber_lt` | varchar(15) | tidak | `'manual'` |  |  |
| `grup_pivot` | varchar(50) | ya |  |  |  |
| `persentase_pivot` | numeric(8,4) | ya |  |  |  |
| `adu_pivot` | numeric(15,4) | tidak | `'0'` |  |  |

#### `analisa_impor_meta`

Parameter/input analisa impor per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `out_total_4bulan` | numeric(15,2) | tidak | `'0'` |  |  |
| `lead_time_average` | numeric(10,2) | tidak | `'0'` |  |  |
| `lead_time_max` | numeric(10,2) | tidak | `'0'` |  |  |
| `klasifikasi_abc` | varchar(10) | tidak | `'c'` |  |  |
| `review_period` | integer | tidak | `0` |  |  |
| `harga_per_satuan` | numeric(15,2) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `periode_mulai` | date | ya |  |  |  |
| `periode_akhir` | date | ya |  |  |  |
| `jumlah_hari_periode` | integer | tidak | `122` |  |  |
| `klasifikasi_abc_id` | bigint | ya |  | FK `klasifikasi_abc.id` (set null) |  |

#### `analisa_fulfillment_input`

Input analisa produk jadi per gudang fulfillment.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `gudang_id` | bigint | tidak |  | FK `gudang.id` (cascade) |  |
| `terjual_rata_rata_4bulan` | numeric(15,2) | tidak | `'0'` |  |  |
| `lead_time_distribusi` | integer | tidak | `0` |  |  |
| `buffer_distribusi` | integer | tidak | `0` |  |  |
| `review_period` | integer | tidak | `0` |  |  |
| `stok_saat_ini` | numeric(15,2) | tidak | `'0'` |  |  |
| `akan_datang` | numeric(15,2) | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (produk_id, gudang_id)

#### `riwayat_analisa`

Snapshot hasil analisa (histori).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | uuid | tidak |  | PK |  |
| `tanggal` | date | tidak |  |  |  |
| `tipe` | varchar(30) | tidak |  |  |  |
| `item_label` | varchar(100) | tidak |  |  | Nama item saat snapshot (teks, bukan FK) |
| `batas_minimum` | numeric(15,2) | tidak | `'0'` |  |  |
| `target_stock` | numeric(15,2) | tidak | `'0'` |  |  |
| `status` | varchar(10) | tidak |  |  |  |
| `qty_order` | numeric(15,2) | ya |  |  |  |
| `dicatat_oleh` | bigint | tidak |  | FK `users.id` (cascade) | Pencatat |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |
| `session_id` | varchar(50) | ya |  |  | Pengelompok satu sesi simpan |
| `is_locked` | boolean | tidak | `true` |  |  |
| `detail_payload` | jsonb | ya |  |  | Rincian perhitungan (JSON) |
| `supplier_id` | bigint | ya |  | FK `supplier.id` (set null) |  |
| `average_lt_dipakai` | numeric(10,1) | ya |  |  |  |
| `max_lt_dipakai` | numeric(10,1) | ya |  |  |  |
| `sumber_lt` | varchar(15) | tidak | `'manual'` |  | Sumber lead time yang dipakai |

- Index: (tipe, tanggal)
- Index: (session_id)

#### `analisa_setting`

Pengaturan analisa berbentuk key-value.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `key` | varchar(100) | tidak |  | UQ |  |
| `value` | text | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `lead_time_lokal`

Total lead time bahan lokal per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `total_average_lead_time` | numeric(10,1) | tidak | `'0'` |  |  |
| `total_max_lead_time` | numeric(10,1) | tidak | `'0'` |  |  |
| `tambahan_buffer_hari` | numeric(10,1) | tidak | `'0'` |  |  |
| `safety_stock` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `lead_time_lokal_stage`

Lead time bahan lokal per tahap, skenario average/max.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `skenario` | varchar(10) | tidak |  |  |  |
| `perencanaan` | numeric(10,1) | tidak | `'0'` |  |  |
| `approval` | numeric(10,1) | tidak | `'0'` |  |  |
| `supplier_confirm` | numeric(10,1) | tidak | `'0'` |  |  |
| `payment` | numeric(10,1) | tidak | `'0'` |  |  |
| `po` | numeric(10,1) | tidak | `'0'` |  |  |
| `pengiriman` | numeric(10,1) | tidak | `'0'` |  |  |
| `unloading` | numeric(10,1) | tidak | `'0'` |  |  |
| `input` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (produk_id, skenario)

#### `lead_time_impor`

Total lead time bahan impor per produk.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | UQ, FK `produk.id` (cascade) |  |
| `lead_time_average` | numeric(10,1) | tidak | `'0'` |  |  |
| `lead_time_max` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

#### `lead_time_impor_stage`

Lead time bahan impor per tahap, skenario average/max.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `skenario` | varchar(10) | tidak |  |  |  |
| `perencanaan` | numeric(10,1) | tidak | `'0'` |  |  |
| `supplier_confirm` | numeric(10,1) | tidak | `'0'` |  |  |
| `approval` | numeric(10,1) | tidak | `'0'` |  |  |
| `payment` | numeric(10,1) | tidak | `'0'` |  |  |
| `po` | numeric(10,1) | tidak | `'0'` |  |  |
| `pengiriman` | numeric(10,1) | tidak | `'0'` |  |  |
| `unloading` | numeric(10,1) | tidak | `'0'` |  |  |
| `input` | numeric(10,1) | tidak | `'0'` |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- UQ gabungan: (produk_id, skenario)

#### `lead_time_stage`

**Legacy.** Format lead time lama, masih dibaca sebagai fallback.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `produk_id` | bigint | tidak |  | FK `produk.id` (cascade) |  |
| `skenario` | varchar(10) | tidak |  |  |  |
| `tahap` | varchar(20) | tidak |  |  |  |
| `jumlah_hari` | integer | tidak | `0` |  |  |
| `tambahan_buffer_hari` | integer | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (produk_id, skenario)

### 8.9 Audit

#### `operational_audits`

Jejak audit dokumen operasional (PO, batch, request, transfer).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `auditable_type` | varchar(100) | tidak |  |  | Kelas model |
| `auditable_id` | varchar(64) | tidak |  |  | ID dokumen (UUID sebagai teks) |
| `module` | varchar(30) | tidak |  |  | Modul |
| `nomor_referensi` | varchar(100) | tidak |  |  | Nomor dokumen |
| `event` | varchar(50) | tidak |  |  |  |
| `action_title` | varchar(255) | tidak |  |  |  |
| `user_id` | bigint | ya |  | FK `users.id` (set null) |  |
| `user_name` | varchar(150) | ya |  |  |  |
| `user_role` | varchar(100) | ya |  |  |  |
| `old_values` | json | ya |  |  |  |
| `new_values` | json | ya |  |  |  |
| `changed_fields` | json | ya |  |  |  |
| `metadata` | json | ya |  |  |  |
| `ip_address` | varchar(45) | ya |  |  |  |
| `user_agent` | text | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (auditable_id)
- Index: (auditable_type, auditable_id)
- Index: (auditable_type)
- Index: (event)
- Index: (module, created_at)
- Index: (module)
- Index: (nomor_referensi)

#### `master_data_audits`

Jejak audit perubahan master data.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `auditable_type` | varchar(100) | tidak |  |  | Kelas model |
| `auditable_id` | bigint | ya |  |  | ID record master |
| `user_id` | bigint | ya |  | FK `users.id` (set null) |  |
| `user_name` | varchar(150) | ya |  |  |  |
| `item_name` | varchar(255) | ya |  |  |  |
| `event` | varchar(50) | tidak |  |  |  |
| `old_values` | json | ya |  |  |  |
| `new_values` | json | ya |  |  |  |
| `changed_fields` | json | ya |  |  |  |
| `ip_address` | varchar(45) | ya |  |  |  |
| `user_agent` | text | ya |  |  |  |
| `created_at` | timestamp | ya |  |  |  |
| `updated_at` | timestamp | ya |  |  |  |

- Index: (auditable_id)
- Index: (auditable_type, created_at)
- Index: (auditable_type)
- Index: (event)

### 8.10 Infrastruktur Laravel

#### `sessions`

Sesi login (driver database).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | varchar(255) | tidak |  | PK |  |
| `user_id` | bigint | ya |  |  |  |
| `ip_address` | varchar(45) | ya |  |  |  |
| `user_agent` | text | ya |  |  |  |
| `payload` | text | tidak |  |  |  |
| `last_activity` | integer | tidak |  |  |  |

- Index: (last_activity)
- Index: (user_id)

#### `password_reset_tokens`

Token reset password.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `email` | varchar(255) | tidak |  | PK |  |
| `token` | varchar(255) | tidak |  |  |  |
| `created_at` | timestamp | ya |  |  |  |

#### `cache`

Cache (driver database).

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `key` | varchar(255) | tidak |  | PK |  |
| `value` | text | tidak |  |  |  |
| `expiration` | bigint | tidak |  |  |  |

- Index: (expiration)

#### `cache_locks`

Lock cache.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `key` | varchar(255) | tidak |  | PK |  |
| `owner` | varchar(255) | tidak |  |  |  |
| `expiration` | bigint | tidak |  |  |  |

- Index: (expiration)

#### `jobs`

Antrian job.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `queue` | varchar(255) | tidak |  |  |  |
| `payload` | text | tidak |  |  |  |
| `attempts` | smallint | tidak |  |  |  |
| `reserved_at` | integer | ya |  |  |  |
| `available_at` | integer | tidak |  |  |  |
| `created_at` | integer | tidak |  |  |  |

- Index: (queue)

#### `job_batches`

Batch job.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | varchar(255) | tidak |  | PK |  |
| `name` | varchar(255) | tidak |  |  |  |
| `total_jobs` | integer | tidak |  |  |  |
| `pending_jobs` | integer | tidak |  |  |  |
| `failed_jobs` | integer | tidak |  |  |  |
| `failed_job_ids` | text | tidak |  |  |  |
| `options` | text | ya |  |  |  |
| `cancelled_at` | integer | ya |  |  |  |
| `created_at` | integer | tidak |  |  |  |
| `finished_at` | integer | ya |  |  |  |

#### `failed_jobs`

Job gagal.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | bigint | tidak | auto increment | PK |  |
| `uuid` | varchar(255) | tidak |  | UQ |  |
| `connection` | varchar(255) | tidak |  |  |  |
| `queue` | varchar(255) | tidak |  |  |  |
| `payload` | text | tidak |  |  |  |
| `exception` | text | tidak |  |  |  |
| `failed_at` | timestamp | tidak | `CURRENT_TIMESTAMP` |  |  |

- Index: (connection, queue, failed_at)

#### `migrations`

Riwayat migrasi.

| Kolom | Tipe | Null | Default | Kunci | Keterangan |
|---|---|---|---|---|---|
| `id` | integer | tidak | auto increment | PK |  |
| `migration` | varchar(255) | tidak |  |  |  |
| `batch` | integer | tidak |  |  |  |
