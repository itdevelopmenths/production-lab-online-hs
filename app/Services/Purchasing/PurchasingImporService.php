<?php

namespace App\Services\Purchasing;

use App\Models\Supplier;
use Illuminate\Validation\ValidationException;

/**
 * PO impor: semua biaya diinput dalam USD, lalu dikonversi ke Rupiah (dibulatkan ke rupiah)
 * sebelum dihitung, sehingga total, HPP, dan termin memakai Rupiah. Nilai USD asli disimpan untuk PDF.
 * Rumus yang sama dipakai di form (purchasing/partials/impor-js.blade.php).
 */
class PurchasingImporService
{
    /** Kolom USD header => kolom Rupiah yang diisinya. */
    private const BIAYA_HEADER = [
        'diskon_usd' => 'diskon_total',
        'ppn_usd' => 'ppn_nominal',
        'ongkir_usd' => 'ongkos_kirim',
        'adjustment_usd' => 'adjustment',
    ];

    public const RULES = [
        'kurs_usd' => ['nullable', 'numeric', 'gt:0'],
        'items.*.harga_satuan_usd' => ['nullable', 'numeric', 'min:0'],
        'diskon_usd' => ['nullable', 'numeric', 'min:0'],
        'ppn_usd' => ['nullable', 'numeric', 'min:0'],
        'ongkir_usd' => ['nullable', 'numeric', 'min:0'],
        'adjustment_usd' => ['nullable', 'numeric'],
        'termins.*.nominal_usd' => ['nullable', 'numeric', 'gt:0'],
    ];

    /** Dibulatkan ke sen dulu agar sisa float tidak menggeser setengah rupiah; sama dengan keRupiah() di form. */
    public static function keRupiah(float $usd, float $kurs): float
    {
        return round(round($usd * $kurs, 2));
    }

    /**
     * Supplier lokal: semua data USD dikosongkan. Supplier impor: kurs dan harga USD wajib,
     * dan nilai Rupiah kiriman browser diganti hasil konversi.
     *
     * @param  array<string, mixed>  $data  data request yang sudah divalidasi
     * @return array<string, mixed>
     */
    public function terapkanKurs(array $data): array
    {
        $impor = Supplier::whereKey($data['supplier_id'])->value('kategori') === 'impor';
        $kurs = $impor ? (float) ($data['kurs_usd'] ?? 0) : 0.0;

        if ($impor && $kurs <= 0) {
            throw ValidationException::withMessages(['kurs_usd' => 'Kurs USD wajib diisi untuk PO impor.']);
        }

        $data['kurs_usd'] = $impor ? $kurs : null;
        $keRupiah = fn (float $usd): float => self::keRupiah($usd, $kurs);
        $totalUsd = 0.0;

        foreach ($data['items'] as $i => $item) {
            $usd = $impor ? ($item['harga_satuan_usd'] ?? null) : null;
            $data['items'][$i]['harga_satuan_usd'] = $usd;

            if (! $impor) {
                continue;
            }

            if ($usd === null) {
                throw ValidationException::withMessages(["items.{$i}.harga_satuan_usd" => 'Harga USD wajib diisi untuk setiap item PO impor.']);
            }

            $qtyBeli = (float) (($item['qty_satuan_beli'] ?? null) ?: $item['qty']);
            $data['items'][$i]['harga_total'] = $keRupiah($qtyBeli * (float) $usd);
            $totalUsd += round($qtyBeli * (float) $usd, 2);

            // Biaya per item tidak punya isian di form; bila dikirim, dianggap USD juga.
            foreach (['diskon', 'ppn', 'ongkir', 'adjustment'] as $kolom) {
                if (isset($item[$kolom])) {
                    $data['items'][$i][$kolom] = $keRupiah((float) $item[$kolom]);
                    $totalUsd += ($kolom === 'diskon' ? -1 : 1) * (float) $item[$kolom];
                }
            }
        }

        foreach (self::BIAYA_HEADER as $kolomUsd => $kolomRupiah) {
            $data[$kolomUsd] = $impor ? (float) ($data[$kolomUsd] ?? 0) : null;

            if ($impor) {
                $data[$kolomRupiah] = $keRupiah($data[$kolomUsd]);
            }
        }

        if ($impor) {
            $data['grand_total_usd'] = round(
                $totalUsd - $data['diskon_usd'] + $data['ppn_usd'] + $data['ongkir_usd'] + $data['adjustment_usd'],
                2
            );
        }

        $termin = ($data['skema_bayar'] ?? '') === 'termin';

        foreach ($data['termins'] ?? [] as $i => $baris) {
            $usd = $impor ? ($baris['nominal_usd'] ?? null) : null;
            $data['termins'][$i]['nominal_usd'] = $usd;

            if (! $impor || ! $termin) {
                continue;
            }

            if ($usd === null) {
                throw ValidationException::withMessages(["termins.{$i}.nominal_usd" => 'Nominal termin (USD) wajib diisi untuk PO impor.']);
            }

            $data['termins'][$i]['nominal_tagihan'] = $keRupiah((float) $usd);
        }

        return $data;
    }

    /**
     * Jadwal termin PO impor dicocokkan dalam USD. Selisih pembulatan rupiah diserap termin terakhir,
     * sehingga jumlah termin sama persis dengan Grand Total.
     *
     * @param  array<string, mixed>  $data  hasil terapkanKurs()
     * @return array<string, mixed>
     */
    public function sesuaikanTermin(array $data, float $grandTotal): array
    {
        if (empty($data['kurs_usd']) || ($data['skema_bayar'] ?? '') !== 'termin' || empty($data['termins'])) {
            return $data;
        }

        $totalTermin = round(array_sum(array_column($data['termins'], 'nominal_usd')), 2);
        $totalPo = $data['grand_total_usd'];

        if (abs($totalTermin - $totalPo) > 0.001) {
            throw ValidationException::withMessages(['termins' => sprintf(
                'Akumulasi jadwal termin ($%s) %s Grand Total PO ($%s). Sesuaikan nominal termin agar totalnya sama.',
                number_format($totalTermin, 2),
                $totalTermin > $totalPo ? 'melebihi' : 'kurang dari',
                number_format($totalPo, 2)
            )]);
        }

        $akhir = array_key_last($data['termins']);
        $lainnya = array_sum(array_column($data['termins'], 'nominal_tagihan')) - $data['termins'][$akhir]['nominal_tagihan'];
        $data['termins'][$akhir]['nominal_tagihan'] = round($grandTotal - $lainnya, 2);

        return $data;
    }
}
