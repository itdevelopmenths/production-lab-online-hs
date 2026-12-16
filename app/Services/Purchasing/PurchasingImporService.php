<?php

namespace App\Services\Purchasing;

use App\Models\Supplier;
use App\Support\MataUang;
use Illuminate\Validation\ValidationException;

/**
 * PO impor: semua biaya diinput dalam mata uang PO (USD/EUR), lalu dikonversi ke Rupiah (dibulatkan ke rupiah)
 * sebelum dihitung, sehingga total, HPP, dan termin memakai Rupiah. Nilai asli (*_valas) disimpan untuk PDF.
 * Rumus yang sama dipakai di form (purchasing/partials/impor-js.blade.php).
 */
class PurchasingImporService
{
    /** Kolom USD header => kolom Rupiah yang diisinya. */
    private const BIAYA_HEADER = [
        'diskon_valas' => 'diskon_total',
        'ppn_valas' => 'ppn_nominal',
        'ongkir_valas' => 'ongkos_kirim',
        'adjustment_valas' => 'adjustment',
    ];

    public const RULES = [
        'mata_uang' => ['nullable', 'string', 'in:USD,EUR'],
        'kurs_valas' => ['nullable', 'numeric', 'gt:0'],
        'items.*.harga_total_valas' => ['nullable', 'numeric', 'min:0'],
        'diskon_valas' => ['nullable', 'numeric', 'min:0'],
        'ppn_valas' => ['nullable', 'numeric', 'min:0'],
        'ongkir_valas' => ['nullable', 'numeric', 'min:0'],
        'adjustment_valas' => ['nullable', 'numeric'],
        'termins.*.nominal_valas' => ['nullable', 'numeric', 'gt:0'],
    ];

    /** Dibulatkan ke sen dulu agar sisa float tidak menggeser setengah rupiah; sama dengan keRupiah() di form. */
    public static function keRupiah(float $valas, float $kurs): float
    {
        return round(round($valas * $kurs, 2));
    }

    /**
     * Supplier lokal: semua data valas dikosongkan. Supplier impor: mata uang, kurs, dan harga wajib,
     * dan nilai Rupiah kiriman browser diganti hasil konversi.
     *
     * @param  array<string, mixed>  $data  data request yang sudah divalidasi
     * @return array<string, mixed>
     */
    public function terapkanKurs(array $data): array
    {
        $impor = Supplier::whereKey($data['supplier_id'])->value('kategori') === 'impor';
        $kurs = $impor ? (float) ($data['kurs_valas'] ?? 0) : 0.0;

        if ($impor && $kurs <= 0) {
            throw ValidationException::withMessages(['kurs_valas' => 'Kurs wajib diisi untuk PO impor.']);
        }

        $data['kurs_valas'] = $impor ? $kurs : null;
        $data['mata_uang'] = $impor ? ($data['mata_uang'] ?? null) : null;

        if ($impor && $data['mata_uang'] === null) {
            throw ValidationException::withMessages(['mata_uang' => 'Mata uang wajib dipilih untuk PO impor.']);
        }

        $keRupiah = fn (float $valas): float => self::keRupiah($valas, $kurs);
        $totalValas = 0.0;

        foreach ($data['items'] as $i => $item) {
            $total = $impor ? ($item['harga_total_valas'] ?? null) : null;
            $data['items'][$i]['harga_total_valas'] = null;
            $data['items'][$i]['harga_satuan_valas'] = null;

            if (! $impor) {
                continue;
            }

            if ($total === null) {
                throw ValidationException::withMessages(["items.{$i}.harga_total_valas" => 'Total harga '.$data['mata_uang'].' wajib diisi untuk setiap item PO impor.']);
            }

            $total = round((float) $total, 2);
            $qtyBeli = (float) (($item['qty_satuan_beli'] ?? null) ?: $item['qty']);

            // Total yang diketik adalah sumber kebenaran; harga satuan diturunkan hanya untuk PDF.
            $data['items'][$i]['harga_total_valas'] = $total;
            $data['items'][$i]['harga_satuan_valas'] = $qtyBeli > 0 ? round($total / $qtyBeli, 4) : null;
            $data['items'][$i]['harga_total'] = $keRupiah($total);
            $totalValas += $total;

            // Biaya per item tidak punya isian di form; bila dikirim, dianggap dalam mata uang PO juga.
            foreach (['diskon', 'ppn', 'ongkir', 'adjustment'] as $kolom) {
                if (isset($item[$kolom])) {
                    $data['items'][$i][$kolom] = $keRupiah((float) $item[$kolom]);
                    $totalValas += ($kolom === 'diskon' ? -1 : 1) * (float) $item[$kolom];
                }
            }
        }

        foreach (self::BIAYA_HEADER as $kolomValas => $kolomRupiah) {
            $data[$kolomValas] = $impor ? (float) ($data[$kolomValas] ?? 0) : null;

            if ($impor) {
                $data[$kolomRupiah] = $keRupiah($data[$kolomValas]);
            }
        }

        if ($impor) {
            $data['grand_total_valas'] = round(
                $totalValas - $data['diskon_valas'] + $data['ppn_valas'] + $data['ongkir_valas'] + $data['adjustment_valas'],
                2
            );
        }

        $termin = ($data['skema_bayar'] ?? '') === 'termin';

        foreach ($data['termins'] ?? [] as $i => $baris) {
            $valas = $impor ? ($baris['nominal_valas'] ?? null) : null;
            $data['termins'][$i]['nominal_valas'] = $valas;

            if (! $impor || ! $termin) {
                continue;
            }

            if ($valas === null) {
                throw ValidationException::withMessages(["termins.{$i}.nominal_valas" => 'Nominal termin ('.$data['mata_uang'].') wajib diisi untuk PO impor.']);
            }

            $data['termins'][$i]['nominal_tagihan'] = $keRupiah((float) $valas);
        }

        return $data;
    }

    /**
     * Jadwal termin PO impor dicocokkan dalam mata uang PO. Selisih pembulatan rupiah diserap termin terakhir,
     * sehingga jumlah termin sama persis dengan Grand Total.
     *
     * @param  array<string, mixed>  $data  hasil terapkanKurs()
     * @return array<string, mixed>
     */
    public function sesuaikanTermin(array $data, float $grandTotal): array
    {
        if (empty($data['kurs_valas']) || ($data['skema_bayar'] ?? '') !== 'termin' || empty($data['termins'])) {
            return $data;
        }

        $totalTermin = round(array_sum(array_column($data['termins'], 'nominal_valas')), 2);
        $totalPo = $data['grand_total_valas'];

        if (abs($totalTermin - $totalPo) > 0.001) {
            throw ValidationException::withMessages(['termins' => sprintf(
                'Akumulasi jadwal termin (%s) %s Grand Total PO (%s). Sesuaikan nominal termin agar totalnya sama.',
                MataUang::from($data['mata_uang'])->format($totalTermin),
                $totalTermin > $totalPo ? 'melebihi' : 'kurang dari',
                MataUang::from($data['mata_uang'])->format($totalPo)
            )]);
        }

        $akhir = array_key_last($data['termins']);
        $lainnya = array_sum(array_column($data['termins'], 'nominal_tagihan')) - $data['termins'][$akhir]['nominal_tagihan'];
        $data['termins'][$akhir]['nominal_tagihan'] = round($grandTotal - $lainnya, 2);

        return $data;
    }
}
