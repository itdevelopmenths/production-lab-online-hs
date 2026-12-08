<?php

namespace App\Services\Lokasi;

use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\StokLokasi;

/** Angka ringkas lokasi rak untuk Beranda dan layar Stok per Rak. */
class LokasiRingkasanService
{
    /**
     * @param  array<int>|null  $gudangIds  null = semua gudang
     * @return array{bin_terisi: int, total_bin: int, bin_kosong: int, jenis_barang: int, belum_ditempatkan: int, rcv_lebih_sehari: int, picking_siap_ambil: int, total_per_satuan: array<string, float>}|null
     *                                                                                                                                                                      null bila tidak ada gudang berlokasi aktif
     */
    public function untuk(?array $gudangIds): ?array
    {
        $aktif = Gudang::where('pakai_lokasi_rak', true)
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('id', $gudangIds))
            ->pluck('id');

        if ($aktif->isEmpty()) {
            return null;
        }

        $bin = LokasiRak::whereIn('gudang_id', $aktif)->where('tipe', LokasiRak::TIPE_SIMPAN)->where('is_active', true);
        $total = (clone $bin)->count();
        $terisi = (clone $bin)->whereHas('lot', fn ($q) => $q->where('qty_sisa', '>', 0))->count();

        $lot = StokLokasi::query()->whereIn('stok_lokasi.gudang_id', $aktif)->where('qty_sisa', '>', 0);
        $diRcv = (clone $lot)->whereHas('lokasi', fn ($q) => $q->where('tipe', LokasiRak::TIPE_PENERIMAAN));

        return [
            'bin_terisi' => $terisi,
            'total_bin' => $total,
            'bin_kosong' => $total - $terisi,
            'jenis_barang' => (clone $lot)->distinct()->count('produk_id'),
            'belum_ditempatkan' => (clone $diRcv)->distinct()->count('produk_id'),
            'rcv_lebih_sehari' => (clone $diRcv)->where('stok_lokasi.created_at', '<', now()->subDay())->distinct()->count('produk_id'),
            'picking_siap_ambil' => PickingList::whereIn('gudang_id', $aktif)->where('status', 'siap_ambil')->count(),
            'total_per_satuan' => (clone $lot)
                ->join('produk', 'produk.id', '=', 'stok_lokasi.produk_id')
                ->groupBy('produk.satuan')
                ->selectRaw('produk.satuan as satuan, SUM(stok_lokasi.qty_sisa) as total')
                ->pluck('total', 'satuan')
                ->map(fn ($qty) => (float) $qty)
                ->all(),
        ];
    }
}
