<?php

namespace App\Services\Purchasing;

use App\Models\Produk;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Validasi sisi server untuk input PO yang memengaruhi qty stok dan HPP.
 * Nilai dari request tidak dipercaya begitu saja: faktor konversi dicocokkan ke master,
 * dan adjustment negatif di atas batas pembulatan butuh permission khusus.
 */
class PurchasingInputGuard
{
    /** Permission untuk adjustment negatif di atas toleransi pembulatan (manager lolos lewat Gate::before). */
    public const PERMISSION_ADJUSTMENT_NEGATIF = 'purchasing.adjustment_negatif';

    /** Total adjustment negatif (item + header, dalam Rp) yang masih dianggap pembulatan dan tidak butuh permission. */
    public const TOLERANSI_ADJUSTMENT_NEGATIF = 1000.0;

    private const EPSILON = 0.0001;

    /**
     * Faktor konversi satuan beli harus cocok dengan master:
     *  - satuan beli = satuan dasar produk  -> faktor wajib 1
     *  - satuan beli = kode Uom aktif       -> faktor wajib sama dengan faktor Uom (atau faktor bawaan produk)
     *  - selain itu (kemasan custom, mis. "Jerigen 5L") -> dibiarkan, karena memang fitur kemasan bebas
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public function assertKonversiValid(array $items): void
    {
        $produkIds = collect($items)->pluck('produk_id')->filter()->unique()->all();
        if (empty($produkIds)) {
            return;
        }

        $produkMap = Produk::whereIn('id', $produkIds)->get(['id', 'nama', 'satuan', 'faktor_konversi'])->keyBy('id');
        $uomMap = Uom::active()->get(['kode', 'faktor_konversi'])->keyBy(fn ($u) => mb_strtolower(trim((string) $u->kode)));

        $errors = [];
        foreach ($items as $index => $item) {
            $qtyBeli = $item['qty_satuan_beli'] ?? null;
            if ($qtyBeli === null || $qtyBeli === '') {
                continue; // faktor tidak dipakai: qty dasar diambil apa adanya
            }

            $produk = $produkMap[$item['produk_id'] ?? null] ?? null;
            if (! $produk) {
                continue;
            }

            $satuanDasar = mb_strtolower(trim((string) $produk->satuan));
            $satuanBeli = mb_strtolower(trim((string) ($item['satuan_beli'] ?? $produk->satuan)));
            $faktor = (float) ($item['faktor_konversi'] ?? 1);

            if ($satuanBeli === $satuanDasar) {
                if (abs($faktor - 1.0) > self::EPSILON) {
                    $errors["items.$index.faktor_konversi"] = "Faktor konversi {$produk->nama} harus 1 karena satuan beli sama dengan satuan dasar ({$produk->satuan}).";
                }

                continue;
            }

            if ($uom = $uomMap[$satuanBeli] ?? null) {
                $allowed = [(float) $uom->faktor_konversi];
                // Faktor bawaan produk hanya valid bila > 1 (default 1 bukan faktor satuan beli).
                if ((float) $produk->faktor_konversi > 1) {
                    $allowed[] = (float) $produk->faktor_konversi;
                }
                if (! $this->matchesAny($faktor, $allowed)) {
                    $errors["items.$index.faktor_konversi"] = "Faktor konversi {$produk->nama} tidak sesuai master Uom '{$uom->kode}' (seharusnya ".rtrim(rtrim(number_format($allowed[0], 4, '.', ''), '0'), '.').').';
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Adjustment negatif (potongan tanpa dokumen) di atas toleransi pembulatan wajib punya permission khusus.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    public function assertAdjustmentNegatifDiizinkan(?User $user, array $items, float $headerAdjustment): void
    {
        $negatif = $headerAdjustment < 0 ? abs($headerAdjustment) : 0.0;
        foreach ($items as $item) {
            $adj = (float) ($item['adjustment'] ?? 0);
            if ($adj < 0) {
                $negatif += abs($adj);
            }
        }

        if ($negatif <= self::TOLERANSI_ADJUSTMENT_NEGATIF) {
            return;
        }

        if ($user?->can(self::PERMISSION_ADJUSTMENT_NEGATIF)) {
            return;
        }

        throw ValidationException::withMessages([
            'adjustment' => 'Adjustment negatif Rp '.number_format($negatif, 0, ',', '.').' melebihi batas pembulatan (Rp '
                .number_format(self::TOLERANSI_ADJUSTMENT_NEGATIF, 0, ',', '.').'). Diperlukan izin khusus Manager.',
        ]);
    }

    /** @param  array<int, float>  $allowed */
    private function matchesAny(float $value, array $allowed): bool
    {
        foreach ($allowed as $a) {
            if (abs($value - $a) <= self::EPSILON) {
                return true;
            }
        }

        return false;
    }
}
