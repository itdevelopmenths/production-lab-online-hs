<?php

namespace App\Services\Lokasi;

use App\Models\LokasiRak;
use App\Models\PickingList;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Qty lot yang dicadangkan Picking List aktif. Selalu dihitung dari barisnya,
 * tidak disimpan sebagai kolom, supaya tidak bisa melenceng dari dokumen.
 */
class CadanganService
{
    /** @return array<int, float> [stok_lokasi_id => qty], hanya lot yang dicadangkan. */
    public function perLot(array $lotIds): array
    {
        return $this->barisAktif()
            ->whereIn('picking_list_items.stok_lokasi_id', $lotIds)
            ->groupBy('picking_list_items.stok_lokasi_id')
            ->selectRaw('picking_list_items.stok_lokasi_id as lot_id, sum(picking_list_items.qty_ambil) as qty')
            ->pluck('qty', 'lot_id')
            ->map(fn ($qty) => round((float) $qty, 2))
            ->filter()
            ->all();
    }

    /** Nomor Picking List yang sedang menahan lot-lot ini, untuk pesan penolakan. */
    public function nomorPenahan(array $lotIds): string
    {
        return $this->barisAktif()
            ->whereIn('picking_list_items.stok_lokasi_id', $lotIds)
            ->where('picking_list_items.qty_ambil', '>', 0)
            ->distinct()
            ->orderBy('picking_list.no_picking')
            ->pluck('picking_list.no_picking')
            ->implode(', ');
    }

    /**
     * Stok yang masih bisa diminta dari satu gudang. Barang rak: isi lot di lokasi aktif
     * bukan karantina dikurangi cadangan. Barang lain: stok gudang.
     *
     * @return array<int, float> [produk_id => qty]
     */
    public function tersediaPerProduk(int $gudangId): array
    {
        $tersedia = DB::table('stok')->where('gudang_id', $gudangId)
            ->pluck('qty_saat_ini', 'produk_id')
            ->map(fn ($qty) => (float) $qty)
            ->all();

        if (! DB::table('gudang')->where('id', $gudangId)->where('pakai_lokasi_rak', true)->exists()) {
            return $tersedia;
        }

        $barangRak = DB::table('produk')
            ->join('kategori', 'kategori.id', '=', 'produk.kategori_id')
            ->where('kategori.dicatat_di_rak', true)
            ->pluck('produk.id');

        foreach ($barangRak as $produkId) {
            $tersedia[$produkId] = 0.0;
        }

        $lots = DB::table('stok_lokasi')
            ->join('lokasi_rak', 'lokasi_rak.id', '=', 'stok_lokasi.lokasi_id')
            ->where('stok_lokasi.gudang_id', $gudangId)
            ->where('stok_lokasi.qty_sisa', '>', 0)
            ->whereIn('stok_lokasi.produk_id', $barangRak)
            ->where('lokasi_rak.is_active', true)
            ->where('lokasi_rak.tipe', '<>', LokasiRak::TIPE_KARANTINA)
            ->get(['stok_lokasi.id', 'stok_lokasi.produk_id', 'stok_lokasi.qty_sisa']);

        $dicadangkan = $this->perLot($lots->pluck('id')->all());

        foreach ($lots as $lot) {
            $tersedia[$lot->produk_id] = round($tersedia[$lot->produk_id] + $lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0), 2);
        }

        return $tersedia;
    }

    /** Subquery (stok_lokasi_id, dicadangkan) untuk di-join ke daftar lot. */
    public function subPerLot(): Builder
    {
        return $this->barisAktif()
            ->whereNotNull('picking_list_items.stok_lokasi_id')
            ->groupBy('picking_list_items.stok_lokasi_id')
            ->selectRaw('picking_list_items.stok_lokasi_id, sum(picking_list_items.qty_ambil) as dicadangkan');
    }

    private function barisAktif(): Builder
    {
        return DB::table('picking_list_items')
            ->join('picking_list', 'picking_list.id', '=', 'picking_list_items.picking_list_id')
            ->whereIn('picking_list.status', PickingList::AKTIF);
    }
}
