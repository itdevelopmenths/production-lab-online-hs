<?php

namespace App\Services;

use App\Models\BatchProduksi;
use App\Models\Produk;
use App\Models\StockOpname;
use Illuminate\Support\Collection;

/**
 * Rekonsiliasi bahan batch: Terpakai = Resep - Koreksi + Loss.
 * Koreksi masuk lagi ke stok Gudang Operasional dan Loss dipotong darinya saat batch diselesaikan.
 */
class RekonsiliasiBahanService
{
    private const EPS = 0.0001;

    public function __construct(private readonly BahanTambahanService $bahanTambahan) {}

    /**
     * Satu baris per bahan resep, lalu bahan tambahan diterima yang tidak ada di resep (resep 0).
     *
     * @return Collection<int, object{bahan_id:int, bahan:Produk, resep:float, opname:?StockOpname}> keyed by bahan_id
     */
    public function baris(BatchProduksi $batch): Collection
    {
        $resep = [];
        foreach ($batch->alokasi()->where('status', '!=', 'dibatalkan')->get() as $alok) {
            $id = (int) $alok->bahan_id;
            $resep[$id] = ($resep[$id] ?? 0.0) + (float) $alok->qty_dialokasikan;
        }

        $ids = array_unique(array_merge(array_keys($resep), array_keys($this->bahanTambahan->diterima($batch))));
        $bahan = Produk::whereIn('id', $ids)->get(['id', 'sku', 'nama', 'satuan'])->keyBy('id');
        $opname = $batch->opname()->get()->keyBy('bahan_id');

        return collect($ids)->mapWithKeys(fn (int $id) => [$id => (object) [
            'bahan_id' => $id,
            'bahan' => $bahan->get($id),
            'resep' => (float) ($resep[$id] ?? 0.0),
            'opname' => $opname->get($id),
        ]]);
    }

    /** Kembali = sisa kiriman batch ini di Gudang Operasional; tidak pernah negatif. */
    public function sisa(float $resep, float $diterima, float $koreksi, float $loss): float
    {
        return round(max(0.0, max(0.0, $diterima - $resep) + $koreksi - $loss), 4);
    }

    /**
     * Alasan batch belum boleh diselesaikan, satu kalimat per bahan yang belum direkonsiliasi.
     *
     * @return array<int,string> keyed by bahan_id
     */
    public function belumSeimbang(BatchProduksi $batch): array
    {
        return $this->baris($batch)
            ->reject(fn (object $b) => (bool) $b->opname?->ikutBom())
            ->map(fn (object $b) => ($b->bahan?->nama ?? '-').': belum direkonsiliasi')
            ->all();
    }

    /** @return array<int,float> Koreksi yang masuk lagi ke stok, keyed by bahan_id */
    public function kembali(BatchProduksi $batch): array
    {
        return $batch->opname()->get()
            ->mapWithKeys(fn (StockOpname $o) => [(int) $o->bahan_id => (float) $o->qty_kembali])
            ->filter(fn (float $q) => $q > self::EPS)
            ->all();
    }
}
