<?php

namespace App\Services\Lokasi;

use App\Models\LokasiRak;
use App\Models\MutasiLokasi;
use App\Models\StokLokasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Query baca untuk layar dan export stok per rak. Hanya gudang yang lokasi raknya aktif.
 * Filter: gudang_id, produk_id, lokasi_id, rak, kategori_id, status_bin (terisi|kosong).
 */
class LokasiQuery
{
    /** Satu baris per lokasi dan barang; bin kosong tetap tampil. */
    public function stokPerLokasi(?array $gudangIds, array $filter = []): Builder
    {
        $query = LokasiRak::query()
            ->join('gudang', 'gudang.id', '=', 'lokasi_rak.gudang_id')
            ->leftJoin('stok_lokasi', fn ($join) => $join->on('stok_lokasi.lokasi_id', '=', 'lokasi_rak.id')->where('stok_lokasi.qty_sisa', '>', 0))
            ->leftJoin('produk', 'produk.id', '=', 'stok_lokasi.produk_id')
            ->groupBy('gudang.nama', 'lokasi_rak.id', 'lokasi_rak.kode', 'lokasi_rak.keterangan', 'produk.id', 'produk.sku', 'produk.nama', 'produk.satuan')
            ->select(
                'gudang.nama as nama_gudang',
                'lokasi_rak.id as lokasi_id',
                'lokasi_rak.gudang_id',
                'lokasi_rak.kode as kode_lokasi',
                'lokasi_rak.keterangan',
                'produk.id as produk_id',
                'produk.sku',
                'produk.nama as nama_barang',
                'produk.satuan',
                DB::raw('COALESCE(SUM(stok_lokasi.qty_sisa), 0) as qty'),
            )
            ->orderBy('lokasi_rak.kode')->orderBy('produk.sku');

        $this->batasi($query, 'lokasi_rak.gudang_id', $gudangIds, $filter);

        return $query
            ->when($filter['lokasi_id'] ?? null, fn ($q, $id) => $q->where('lokasi_rak.id', $id))
            ->when($filter['rak'] ?? null, fn ($q, $rak) => $q->where('lokasi_rak.rak', $rak))
            ->when(($filter['status_bin'] ?? null) === 'terisi', fn ($q) => $q->whereNotNull('stok_lokasi.id'))
            ->when(($filter['status_bin'] ?? null) === 'kosong', fn ($q) => $q->whereNull('stok_lokasi.id'));
    }

    /** Satu baris per lot, urut barang lalu tanggal FIFO. */
    public function stokFifo(?array $gudangIds, array $filter = []): Builder
    {
        $query = StokLokasi::query()
            ->join('gudang', 'gudang.id', '=', 'stok_lokasi.gudang_id')
            ->join('lokasi_rak', 'lokasi_rak.id', '=', 'stok_lokasi.lokasi_id')
            ->join('produk', 'produk.id', '=', 'stok_lokasi.produk_id')
            // CAST agar uuid bisa dibandingkan dengan kolom string di PostgreSQL.
            ->leftJoin('barang_datang_items as bdi', fn ($join) => $join
                ->on(DB::raw('CAST(bdi.id AS VARCHAR(36))'), '=', 'stok_lokasi.sumber_id')
                ->where('stok_lokasi.sumber_tipe', 'barang_datang_item'))
            ->leftJoin('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->leftJoin('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->leftJoinSub(app(CadanganService::class)->subPerLot(), 'cadangan', 'cadangan.stok_lokasi_id', '=', 'stok_lokasi.id')
            ->where('stok_lokasi.qty_sisa', '>', 0)
            ->select(
                'stok_lokasi.*',
                'gudang.nama as nama_gudang',
                'lokasi_rak.kode as kode_lokasi',
                'produk.sku',
                'produk.nama as nama_barang',
                'produk.satuan',
                'po.no_po',
                DB::raw('COALESCE(cadangan.dicadangkan, 0) as dicadangkan'),
                DB::raw('stok_lokasi.qty_sisa - COALESCE(cadangan.dicadangkan, 0) as tersedia'),
            )
            ->orderBy('produk.sku')->orderBy('stok_lokasi.tanggal_fifo')->orderBy('stok_lokasi.id');

        $this->batasi($query, 'stok_lokasi.gudang_id', $gudangIds, $filter);

        return $query
            ->when($filter['lokasi_id'] ?? null, fn ($q, $id) => $q->where('lokasi_rak.id', $id))
            ->when($filter['rak'] ?? null, fn ($q, $rak) => $q->where('lokasi_rak.rak', $rak));
    }

    /** Lot yang masih di Area Penerimaan. */
    public function belumDitempatkan(?array $gudangIds, array $filter = []): Builder
    {
        return $this->stokFifo($gudangIds, $filter)->where('lokasi_rak.tipe', LokasiRak::TIPE_PENERIMAAN);
    }

    public function mutasi(?array $gudangIds, array $filter = []): Builder
    {
        $query = MutasiLokasi::query()
            ->join('gudang', 'gudang.id', '=', 'mutasi_lokasi.gudang_id')
            ->join('produk', 'produk.id', '=', 'mutasi_lokasi.produk_id')
            ->leftJoin('lokasi_rak as dari', 'dari.id', '=', 'mutasi_lokasi.dari_lokasi_id')
            ->leftJoin('lokasi_rak as ke', 'ke.id', '=', 'mutasi_lokasi.ke_lokasi_id')
            ->leftJoin('users', 'users.id', '=', 'mutasi_lokasi.created_by')
            ->leftJoin('purchase_orders as po', fn ($join) => $join
                ->on(DB::raw('CAST(po.id AS VARCHAR(36))'), '=', 'mutasi_lokasi.referensi_id')
                ->whereIn('mutasi_lokasi.referensi_tipe', ['pembelian', 'purchase_order', 'rusak_penerimaan_po']))
            ->leftJoin('transfers as trf', fn ($join) => $join
                ->on(DB::raw('CAST(trf.id AS VARCHAR(36))'), '=', 'mutasi_lokasi.referensi_id')
                ->whereIn('mutasi_lokasi.referensi_tipe', ['transfer', 'transfer_batal']))
            ->leftJoin('gudang as trf_asal', 'trf_asal.id', '=', 'trf.gudang_asal_id')
            ->leftJoin('gudang as trf_tujuan', 'trf_tujuan.id', '=', 'trf.gudang_tujuan_id')
            ->select(
                'mutasi_lokasi.*',
                'trf_asal.nama as nama_gudang_asal_transfer',
                'trf_tujuan.nama as nama_gudang_tujuan_transfer',
                'gudang.nama as nama_gudang',
                'produk.sku',
                'produk.nama as nama_barang',
                'produk.satuan',
                'dari.kode as kode_dari',
                'ke.kode as kode_ke',
                'users.name as nama_pencatat',
                DB::raw('COALESCE(po.no_po, trf.no_transaksi) as no_dokumen'),
            )
            ->orderByDesc('mutasi_lokasi.waktu')->orderByDesc('mutasi_lokasi.id');

        $this->batasi($query, 'mutasi_lokasi.gudang_id', $gudangIds, $filter);

        return $query
            ->when($filter['lokasi_id'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('dari.id', $id)->orWhere('ke.id', $id)))
            ->when($filter['rak'] ?? null, fn ($q, $rak) => $q->where(fn ($q) => $q->where('dari.rak', $rak)->orWhere('ke.rak', $rak)));
    }

    private function batasi(Builder $query, string $kolomGudang, ?array $gudangIds, array $filter): void
    {
        $query->where('gudang.pakai_lokasi_rak', true)
            ->when($gudangIds !== null, fn ($q) => $q->whereIn($kolomGudang, $gudangIds))
            ->when($filter['gudang_id'] ?? null, fn ($q, $id) => $q->where($kolomGudang, $id))
            ->when($filter['produk_id'] ?? null, fn ($q, $id) => $q->where('produk.id', $id))
            ->when($filter['kategori_id'] ?? null, fn ($q, $id) => $q->where('produk.kategori_id', $id));
    }
}
