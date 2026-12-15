<?php

namespace Tests\Support;

use App\Models\BatchProduksi;
use App\Services\RekonsiliasiBahanService;

trait MerekonsiliasiBatch
{
    /** Rekonsiliasi paling sederhana agar batch bisa diselesaikan: semua bahan terpakai habis. */
    protected function rekonsiliasiPas(BatchProduksi $batch): void
    {
        $batch->opname()->delete();

        foreach (app(RekonsiliasiBahanService::class)->baris($batch) as $baris) {
            $batch->opname()->create([
                'bahan_id' => $baris->bahan_id,
                'pemakaian_teoritis' => $baris->resep,
                'pemakaian_aktual' => $baris->resep,
                'qty_loss' => 0,
                'qty_kembali' => 0,
                'ikut_bom' => true,
            ]);
        }
    }
}
