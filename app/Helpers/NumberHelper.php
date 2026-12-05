<?php

namespace App\Helpers;

class NumberHelper
{
    /**
     * Format kuantitas sebagai bilangan bulat (misal: 20 atau 1.500).
     * Qty stok tidak memakai angka di belakang koma.
     */
    public static function formatQty(float|int|string|null $qty, ?string $nullPlaceholder = null): string
    {
        if ($qty === null) {
            return $nullPlaceholder ?? '0';
        }

        return number_format((float) $qty, 0, ',', '.');
    }

    /**
     * Format mata uang Rupiah standar.
     */
    public static function formatRupiah(float|int|string|null $amount): string
    {
        if ($amount === null) {
            return 'Rp 0';
        }

        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }
}
