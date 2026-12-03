<?php

namespace App\Services\Stok;

/**
 * Hasil perhitungan biaya batch produksi.
 *
 * `$hppSnapshotPerOutput` berkunci id output (UUID); null untuk output tanpa qty baik
 * (atau semua output bila Σ qty baik = 0). Pada jalur single-output lama tanpa baris output,
 * kuncinya adalah id batch.
 */
final readonly class HasilBiayaBatch
{
    /**
     * @param  array<string,float|null>  $hppSnapshotPerOutput
     */
    public function __construct(
        public float $biayaBahanResep,
        public float $biayaBahanTambahan,
        public bool $lengkap,
        public bool $estimasi,
        public array $hppSnapshotPerOutput,
    ) {}

    public function total(): float
    {
        return round($this->biayaBahanResep + $this->biayaBahanTambahan, 4);
    }
}
