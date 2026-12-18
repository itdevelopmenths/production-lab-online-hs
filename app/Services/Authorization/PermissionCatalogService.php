<?php

namespace App\Services\Authorization;

use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionCatalogService
{
    /**
     * Mengembalikan katalog permissions yang dikelompokkan secara terstruktur
     * berdasarkan domain bisnis dan modul aplikasi.
     *
     * @return array<string, array<string, array{label: string, icon?: string, actions: array<string, string>}>>
     */
    public function getGroupedCatalog(): array
    {
        return [
            'Master Data' => [
                'produk' => [
                    'label' => 'Master Produk',
                    'icon' => 'cube',
                    'actions' => [
                        'produk.view' => 'Lihat Semua Produk (Global)',
                        'produk.create' => 'Tambah Semua Jenis Produk (Global)',
                        'produk.edit' => 'Ubah Semua Jenis Produk (Global)',
                        'produk.delete' => 'Hapus Semua Jenis Produk (Global)',
                        'produk.bahan.view' => 'Bahan Baku & Kemasan: Lihat Daftar',
                        'produk.bahan.create' => 'Bahan Baku & Kemasan: Tambah',
                        'produk.bahan.edit' => 'Bahan Baku & Kemasan: Ubah',
                        'produk.bahan.delete' => 'Bahan Baku & Kemasan: Hapus',
                        'produk.produk_jadi.view' => 'Produk Jadi: Lihat Daftar',
                        'produk.produk_jadi.create' => 'Produk Jadi: Tambah',
                        'produk.produk_jadi.edit' => 'Produk Jadi: Ubah',
                        'produk.produk_jadi.delete' => 'Produk Jadi: Hapus',
                    ],
                ],
                'kategori' => [
                    'label' => 'Master Kategori Produk',
                    'icon' => 'tag',
                    'actions' => [
                        'kategori.view' => 'Lihat Daftar Kategori',
                        'kategori.create' => 'Tambah Kategori Baru',
                        'kategori.edit' => 'Ubah Kategori',
                        'kategori.delete' => 'Hapus Kategori',
                    ],
                ],
                'varian' => [
                    'label' => 'Master Varian Produk',
                    'icon' => 'swatch',
                    'actions' => [
                        'varian.view' => 'Lihat Daftar Varian',
                        'varian.create' => 'Tambah Varian Baru',
                        'varian.edit' => 'Ubah Varian',
                        'varian.delete' => 'Hapus Varian',
                    ],
                ],
                'klasifikasi_abc' => [
                    'label' => 'Master Klasifikasi ABC',
                    'icon' => 'chart-bar',
                    'actions' => [
                        'klasifikasi_abc.view' => 'Lihat Klasifikasi ABC',
                        'klasifikasi_abc.manage' => 'Kelola Klasifikasi ABC & Penetapan SKU',
                    ],
                ],
                'gudang' => [
                    'label' => 'Master Fasilitas Gudang',
                    'icon' => 'building-office',
                    'actions' => [
                        'gudang.view' => 'Lihat Daftar Gudang',
                        'gudang.create' => 'Tambah Gudang Baru',
                        'gudang.edit' => 'Ubah Data Gudang',
                        'gudang.delete' => 'Hapus Gudang',
                    ],
                ],
                'supplier' => [
                    'label' => 'Master Supplier / Vendor',
                    'icon' => 'truck',
                    'actions' => [
                        'supplier.view' => 'Lihat Daftar Supplier',
                        'supplier.create' => 'Tambah Supplier Baru',
                        'supplier.edit' => 'Ubah Data Supplier',
                        'supplier.delete' => 'Hapus Data Supplier',
                    ],
                ],
                'uom' => [
                    'label' => 'Master Satuan Ukur (UOM)',
                    'icon' => 'scale',
                    'actions' => [
                        'uom.view' => 'Lihat Daftar Satuan',
                        'uom.create' => 'Tambah Satuan Baru',
                        'uom.edit' => 'Ubah Satuan',
                        'uom.delete' => 'Hapus Satuan',
                    ],
                ],
                'bom' => [
                    'label' => 'Formula Resep (BOM)',
                    'icon' => 'beaker',
                    'actions' => [
                        'bom.view' => 'Lihat Formula Resep Produk',
                        'bom.manage' => 'Atur & Ubah Komposisi BOM',
                        'bom.import' => 'Impor Data BOM (CSV Stamps POS)',
                    ],
                ],
                'divisi' => [
                    'label' => 'Master Divisi / Departemen',
                    'icon' => 'user-group',
                    'actions' => [
                        'divisi.view' => 'Lihat Daftar Divisi',
                        'divisi.create' => 'Tambah Divisi Baru',
                        'divisi.edit' => 'Ubah Data Divisi',
                        'divisi.delete' => 'Hapus Divisi',
                    ],
                ],
            ],

            'Operasional & Logistik' => [
                'purchasing' => [
                    'label' => 'Purchasing & Pengadaan (PO)',
                    'icon' => 'shopping-cart',
                    'actions' => [
                        'purchasing.view' => 'Lihat Riwayat & Dokumen PO',
                        'purchasing.price.view' => 'Lihat Harga Beli & Status Pembayaran AP',
                        'purchasing.create' => 'Buat Draft Pengajuan PO',
                        'purchasing.edit' => 'Ubah Draft PO, No. Invoice & ETA',
                        'purchasing.adjustment_negatif' => 'Input Adjustment Negatif PO di Atas Batas Pembulatan (Rp 1.000)',
                        'purchasing.submit' => 'Ajukan PO ke Manajer',
                        'purchasing.approve' => 'Setujui (Approval) Pesanan PO',
                        'purchasing.receive' => 'Terima Barang Datang (Gudang)',
                        'purchasing.pay' => 'Catat Pembayaran & Pelunasan',
                        'purchasing.cancel' => 'Batalkan Dokumen PO',
                    ],
                ],
                'batch' => [
                    'label' => 'Batch Produksi Lab',
                    'icon' => 'clipboard-document-check',
                    'actions' => [
                        'batch.view' => 'Lihat Rencana Batch Produksi',
                        'batch.create' => 'Buat Rencana Batch Baru',
                        'batch.release' => 'Rilis Bahan (Issue & Potong Stok)',
                        'batch.complete' => 'Selesaikan Batch (Hasil Jadi & QC)',
                        'batch.cancel' => 'Batalkan Rencana Batch',
                        'batch.opname' => 'Stock Opname Selisih Batch',
                    ],
                ],
                'request' => [
                    'label' => 'Permintaan Barang (Request)',
                    'icon' => 'inbox-arrow-down',
                    'actions' => [
                        'request.view' => 'Lihat Dokumen Permintaan Barang',
                        'request.create' => 'Buat Semua Jenis Permintaan Barang (Global)',
                        'request.bahan.create' => 'Buat Request Bahan Baku & Kemasan',
                        'request.produk_jadi.create' => 'Buat Request Produk Jadi',
                        'request.submit' => 'Ajukan Permintaan ke Manajer',
                        'request.approve' => 'Setujui Permintaan Barang',
                        'request.cancel' => 'Batalkan Permintaan Barang',
                    ],
                ],
                'transfer' => [
                    'label' => 'Transfer & Mutasi Fisik',
                    'icon' => 'truck',
                    'actions' => [
                        'transfer.view' => 'Lihat Dokumen Transfer & Surat Jalan',
                        'defect.view' => 'Lihat Menu Barang Rusak, Dashboard & Rekapitulasi Defect',
                        'transfer.create' => 'Buat Semua Jenis Transfer (Global)',
                        'transfer.bahan.create' => 'Bahan Baku: Buat Transfer Keluar / Pemenuhan Request',
                        'transfer.bahan.ship' => 'Bahan Baku: Kirim Transfer (Potong Stok In-Transit)',
                        'transfer.bahan.receive' => 'Bahan Baku: Terima Transfer Masuk di Tujuan',
                        'transfer.produk_jadi.create' => 'Produk Jadi: Buat Transfer / Kirim Hasil Batch ke Fulfillment',
                        'transfer.produk_jadi.ship' => 'Produk Jadi: Kirim Transfer (Potong Stok In-Transit)',
                        'transfer.produk_jadi.receive' => 'Produk Jadi: Terima Transfer Masuk di Tujuan',
                        'transfer.ship' => 'Kirim Semua Jenis Transfer (Global)',
                        'transfer.receive' => 'Terima Semua Jenis Transfer (Global)',
                        'transfer.cancel' => 'Batalkan Dokumen Transfer',
                        'transfer.asal_semua_gudang' => 'Transfer dari Gudang Asal Mana Pun (tanpa izin ini hanya dari gudang milik sendiri)',
                    ],
                ],
                'rt' => [
                    'label' => 'Request & Transfer (Legacy Alias)',
                    'icon' => 'arrows-right-left',
                    'actions' => [
                        'rt.view' => 'Lihat Dokumen Transfer',
                        'rt.create' => 'Buat Permintaan Transfer (RT)',
                        'rt.submit' => 'Ajukan Permintaan ke Manajer',
                        'rt.approve' => 'Setujui Permintaan Transfer',
                        'rt.process' => 'Proses Pengeluaran Barang',
                        'rt.ship' => 'Kirim Barang (Status In Transit)',
                        'rt.receive' => 'Terima Alokasi Barang di Tujuan',
                        'rt.cancel' => 'Batalkan Dokumen Transfer',
                    ],
                ],
            ],

            'Inventori & Analisis' => [
                'stok' => [
                    'label' => 'Stok & Kartu Inventori',
                    'icon' => 'circle-stack',
                    'actions' => [
                        'stok.view' => 'Lihat Saldo Stok & Buffer Alert',
                        'stok.view.all' => 'Akses Seluruh Gudang (Bypass Pembatasan Lokasi)',
                        'stok.mutasi' => 'Eksekusi Mutasi Stok Manual',
                        'stok.opname' => 'Stock Opname Fisik Aktual',
                        'stok.ledger.view' => 'Lihat Kartu Stok (Audit Trail)',
                        'stok.log.view' => 'Lihat Log Pergerakan Stok',
                        'stok.hpp_produk_jadi.view' => 'Lihat HPP Produk Jadi (Snapshot Batch & FIFO)',
                    ],
                ],
                'lokasi' => [
                    'label' => 'Lokasi Rak',
                    'icon' => 'circle-stack',
                    'actions' => [
                        'lokasi.view' => 'Lihat Stok per Rak',
                        'lokasi.master.view' => 'Lihat Master Lokasi Rak',
                        'lokasi.master.create' => 'Tambah & Import Master Lokasi Rak',
                        'lokasi.master.edit' => 'Ubah Master Lokasi Rak',
                        'lokasi.master.delete' => 'Hapus Master Lokasi Rak',
                        'lokasi.kelola' => 'Kelola Saldo Awal Lokasi Rak',
                        'lokasi.mutasi' => 'Penempatan & Pindah Lokasi',
                        'lokasi.koreksi' => 'Aktivasi Lokasi Rak & Koreksi ke Area Penerimaan',
                    ],
                ],
                'picking' => [
                    'label' => 'Picking List',
                    'icon' => 'circle-stack',
                    'actions' => [
                        'picking.kelola' => 'Buat & Ubah Picking List',
                        'picking.override' => 'Pilih Lot di Luar Urutan FIFO',
                        'picking.cetak' => 'Cetak Picking List',
                    ],
                ],
                'analisa' => [
                    'label' => 'Analisa Kebutuhan Stok',
                    'icon' => 'chart-bar',
                    'actions' => [
                        'analisa.view' => 'Lihat Perhitungan Analisa Stok',
                        'analisa.manage' => 'Simpan Konfigurasi Parameter',
                        'analisa.periode_impor' => 'Atur Jumlah Hari Periode Impor',
                        'analisa.lt_safety.view' => 'Tampilkan Kolom LT Rata-rata & Safety Stock',
                        'analisa.snapshot' => 'Simpan Riwayat Snapshot Analisa',
                        'analisa.create_po' => 'Buat PO Otomatis dari Rekomendasi',
                    ],
                ],
                'report' => [
                    'label' => 'Laporan & Audit',
                    'icon' => 'document-chart-bar',
                    'actions' => [
                        'report.view' => 'Lihat Ringkasan & Laporan',
                        'report.otif' => 'Lihat Performa Supplier (OTIF)',
                        'audit.view' => 'Lihat Riwayat Audit Seluruh Modul (PO, Produksi, Request, Transfer, Master Data & Lokasi Rak)',
                        'purchasing.audit' => 'Lihat Riwayat Audit Purchasing (PO)',
                        'batch.audit' => 'Lihat Riwayat Audit Batch Produksi',
                        'rt.audit' => 'Lihat Riwayat Audit Request & Transfer',
                    ],
                ],
            ],

            'Administrasi Sistem' => [
                'user' => [
                    'label' => 'Manajemen Pengguna (User)',
                    'icon' => 'users',
                    'actions' => [
                        'user.manage' => 'Kelola Data Pengguna (CRUD & Akun)',
                    ],
                ],
                'role' => [
                    'label' => 'Peran & Wewenang (Role)',
                    'icon' => 'shield-check',
                    'actions' => [
                        'role.manage' => 'Kelola Peran & Kustomisasi Permissions',
                    ],
                ],
            ],
        ];
    }

    /**
     * Mendapatkan daftar semua permission keys yang valid dalam sistem.
     *
     * @return array<int, string>
     */
    public function getAllPermissionKeys(): array
    {
        $keys = [];
        foreach ($this->getGroupedCatalog() as $modules) {
            foreach ($modules as $moduleData) {
                foreach (array_keys($moduleData['actions']) as $permKey) {
                    $keys[] = $permKey;
                }
            }
        }

        return $keys;
    }

    /**
     * Mengembalikan seluruh permission keys yang sah untuk di-assign (katalog + database existing).
     *
     * @return array<int, string>
     */
    public function getValidAssignablePermissionKeys(): array
    {
        $catalogKeys = $this->getAllPermissionKeys();
        $dbKeys = Permission::query()->pluck('name')->all();

        return array_values(array_unique(array_merge($catalogKeys, $dbKeys)));
    }

    /**
     * Aturan validasi standar untuk tiap item pada array permissions.*.
     * Memvalidasi terhadap katalog sistem agar tidak gagal akibat database belum ter-seed penuh.
     *
     * @return array<int, mixed>
     */
    public function permissionItemRules(): array
    {
        return [
            'string',
            Rule::in($this->getValidAssignablePermissionKeys()),
        ];
    }

    /**
     * Menyinkronkan seluruh permission katalog ke tabel permissions.
     */
    public function syncCatalogToDatabase(): void
    {
        $this->ensurePermissionsExist($this->getAllPermissionKeys());
    }

    /**
     * Memastikan permission katalog yang dipilih sudah tersimpan di tabel permissions.
     *
     * @param  array<int, string>  $permissionNames
     */
    public function ensurePermissionsExist(array $permissionNames): void
    {
        $catalogKeys = $this->getAllPermissionKeys();
        $targetKeys = array_values(array_intersect(array_unique($permissionNames), $catalogKeys));

        if (empty($targetKeys)) {
            return;
        }

        $existingKeys = Permission::query()
            ->whereIn('name', $targetKeys)
            ->pluck('name')
            ->all();

        $missingKeys = array_diff($targetKeys, $existingKeys);
        if (empty($missingKeys)) {
            return;
        }

        foreach ($missingKeys as $key) {
            Permission::firstOrCreate([
                'name' => $key,
                'guard_name' => 'web',
            ]);
        }

        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Mengembalikan styling badge (CSS class) berdasarkan jenis aksi permission.
     */
    public function getActionBadgeStyle(string $permissionKey): array
    {
        $action = last(explode('.', $permissionKey));

        return match ($action) {
            'view' => [
                'bg' => 'bg-slate-100 text-slate-700 border-slate-200',
                'label' => 'READ',
            ],
            'create' => [
                'bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'label' => 'CREATE',
            ],
            'edit', 'manage' => [
                'bg' => 'bg-amber-50 text-amber-700 border-amber-200',
                'label' => 'UPDATE',
            ],
            'delete', 'cancel' => [
                'bg' => 'bg-rose-50 text-rose-700 border-rose-200',
                'label' => 'DELETE',
            ],
            'audit' => [
                'bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                'label' => 'AUDIT',
            ],
            default => [
                'bg' => 'bg-sky-50 text-sky-700 border-sky-200',
                'label' => strtoupper($action),
            ],
        };
    }
}
