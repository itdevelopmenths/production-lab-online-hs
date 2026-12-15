<?php

namespace App\Services;

use App\Helpers\NumberHelper;
use App\Models\BatchProduksi;
use App\Models\Produk;
use App\Models\StockOpname;
use Illuminate\Support\Collection;

/** Rekonsiliasi bahan batch: Total (resep + tambahan diterima) = Terpakai + Loss + Kembali. */
class RekonsiliasiBahanService
{
    private const EPS = 0.0001;

    public function __construct(private readonly BahanTambahanService $bahanTambahan) {}

    /**
     * Satu baris per bahan resep, lalu bahan tambahan diterima yang tidak ada di resep.
     *
     * @return Collection<int, object{bahan_id:int, bahan:Produk, resep:float, tambahan:float, total:float, opname:?StockOpname, selisih:?float}> keyed by bahan_id
     */
    public function baris(BatchProduksi $batch): Collection
    {
        $resep = [];
        foreach ($batch->alokasi()->where('status', '!=', 'dibatalkan')->get() as $alok) {
            $id = (int) $alok->bahan_id;
            $resep[$id] = ($resep[$id] ?? 0.0) + (float) $alok->qty_dialokasikan;
        }

        $tambahan = $this->bahanTambahan->diterima($batch);
        $ids = array_unique(array_merge(array_keys($resep), array_keys($tambahan)));
        $bahan = Produk::whereIn('id', $ids)->get(['id', 'sku', 'nama', 'satuan'])->keyBy('id');
        $opname = $batch->opname()->get()->keyBy('bahan_id');

        return collect($ids)->mapWithKeys(function (int $id) use ($resep, $tambahan, $bahan, $opname) {
            $total = ($resep[$id] ?? 0.0) + ($tambahan[$id] ?? 0.0);
            $op = $opname->get($id);

            return [$id => (object) [
                'bahan_id' => $id,
                'bahan' => $bahan->get($id),
                'resep' => (float) ($resep[$id] ?? 0.0),
                'tambahan' => (float) ($tambahan[$id] ?? 0.0),
                'total' => (float) $total,
                'opname' => $op,
                'selisih' => $op?->formatBaru()
                    ? $this->selisih($total, (float) $op->pemakaian_aktual, (float) $op->qty_loss, (float) $op->qty_kembali)
                    : null,
            ]];
        });
    }

    /** Kembali = sisa kiriman batch ini di Gudang Operasional; tidak pernah negatif. */
    public function sisa(float $resep, float $diterima, float $koreksi, float $loss): float
    {
        return round(max(0.0, max(0.0, $diterima - $resep) + $koreksi - $loss), 4);
    }

    public function selisih(float $total, float $terpakai, float $loss, float $kembali): float
    {
        $selisih = round($total - $terpakai - $loss - $kembali, 4);
        // Qty input wajib bulat, jadi total pecahan (data lama) tidak mungkin pas persis.
        $totalPecahan = abs($total - round($total)) > self::EPS;

        return abs($selisih) < ($totalPecahan ? 1 : self::EPS) ? 0.0 : $selisih;
    }

    /**
     * Alasan batch belum boleh diselesaikan, satu kalimat per bahan. Kosong = seimbang.
     *
     * @return array<int,string> keyed by bahan_id
     */
    public function belumSeimbang(BatchProduksi $batch): array
    {
        return $this->baris($batch)
            ->filter(fn (object $b) => $b->selisih !== 0.0)
            ->map(fn (object $b) => ($b->bahan?->nama ?? '-').': '.($b->selisih === null
                ? 'belum direkonsiliasi'
                : 'selisih '.NumberHelper::formatQty($b->selisih).' '.($b->bahan?->satuan ?? '')))
            ->all();
    }

    /** @return array<int,float> qty yang kembali ke gudang, keyed by bahan_id */
    public function kembali(BatchProduksi $batch): array
    {
        return $this->jumlahPerBahan($batch, fn (StockOpname $o) => (float) $o->qty_kembali);
    }

    /** @return array<int,float> qty yang tidak masuk produk (loss + kembali), keyed by bahan_id */
    public function tidakTerpakai(BatchProduksi $batch): array
    {
        return $this->jumlahPerBahan($batch, fn (StockOpname $o) => (float) $o->qty_loss + (float) $o->qty_kembali);
    }

    /** @return array<int,float> */
    private function jumlahPerBahan(BatchProduksi $batch, callable $qty): array
    {
        return $batch->opname()->get()
            ->mapWithKeys(fn (StockOpname $o) => [(int) $o->bahan_id => (float) $qty($o)])
            ->filter(fn (float $q) => $q > self::EPS)
            ->all();
    }
}
