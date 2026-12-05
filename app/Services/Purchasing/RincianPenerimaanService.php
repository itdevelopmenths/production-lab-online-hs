<?php

namespace App\Services\Purchasing;

use App\Helpers\NumberHelper;
use App\Models\BarangDatangRincian;
use Illuminate\Validation\ValidationException;

/**
 * Aturan angka rincian selisih penerimaan PO (per barang).
 * Parameter $baris berupa array atau model BarangDatangRincian.
 */
class RincianPenerimaanService
{
    private const LABEL_SINGKAT = [
        'free' => 'free',
        'lebih_ditagih' => 'lebih ditagih',
        'toleransi' => 'toleransi',
    ];

    /**
     * Validasi input gudang dan lengkapi dengan baris `sesuai`.
     *
     * @return list<array{jenis: string, qty: float, catatan: ?string}>
     */
    public function susun(float $qtyPo, array $input, string $namaBarang, string $errorKey): array
    {
        $tolak = fn (string $pesan) => throw ValidationException::withMessages([$errorKey => "{$namaBarang}: {$pesan}"]);

        $baris = [];
        $rugi = 0.0;

        foreach ($input as $row) {
            if (! is_array($row)) {
                $tolak('format rincian tidak valid.');
            }

            $jenis = $row['jenis'] ?? '';
            $qty = $row['qty'] ?? '';

            if ($jenis === '' && $qty === '') {
                continue;
            }

            if (! is_string($jenis) || $jenis === 'sesuai' || ! isset(BarangDatangRincian::JENIS[$jenis])) {
                $tolak('jenis rincian tidak dikenal.');
            }

            $qty = is_numeric($qty) ? (float) $qty : 0.0;
            if (fmod($qty, 1) !== 0.0) {
                $tolak('qty rincian harus bilangan bulat.');
            }
            if ($qty <= 0) {
                $tolak('qty rincian harus lebih dari 0.');
            }

            $catatan = $row['catatan'] ?? '';
            $catatan = is_string($catatan) ? trim($catatan) : '';
            if ($catatan === '') {
                $tolak('catatan rincian wajib diisi.');
            }
            if (mb_strlen($catatan) > 500) {
                $tolak('catatan rincian maksimal 500 karakter.');
            }

            if (BarangDatangRincian::JENIS[$jenis]['kelompok'] === 'rugi') {
                $rugi += $qty;
            }

            $baris[] = ['jenis' => $jenis, 'qty' => $qty, 'catatan' => $catatan];
        }

        // Tidak negatif juga menjamin qty retur tidak melebihi qty fisik.
        $sesuai = round(round($qtyPo, 2) - $rugi, 2);
        if ($sesuai < 0) {
            $tolak('total rincian rugi melebihi qty PO.');
        }

        if ($sesuai > 0) {
            array_unshift($baris, ['jenis' => 'sesuai', 'qty' => $sesuai, 'catatan' => null]);
        }

        return $baris;
    }

    /** Qty barang baik: qty PO ditambah rincian untung, dikurangi rincian rugi. */
    public function qtyFisik(float $qtyPo, iterable $baris): float
    {
        $selisih = 0.0;
        foreach ($baris as $b) {
            $selisih += match (BarangDatangRincian::JENIS[$b['jenis']]['kelompok']) {
                'untung' => (float) $b['qty'],
                'rugi' => -(float) $b['qty'],
                default => 0.0,
            };
        }

        return round($qtyPo + $selisih, 2);
    }

    /**
     * `bersih` = stok yang bertambah; `masuk` = qty kartu stok MASUK (termasuk yang lalu dikeluarkan sebagai rusak).
     *
     * @return array{masuk: float, bersih: float}
     */
    public function hitungStok(float $qtyFisik, iterable $baris): array
    {
        $bersih = round($qtyFisik - $this->total($baris, ['retur']), 2);

        return [
            'masuk' => round($bersih + $this->total($baris, BarangDatangRincian::JENIS_LOSS), 2),
            'bersih' => $bersih,
        ];
    }

    public function ringkasan(iterable $baris): ?string
    {
        $teks = [];
        foreach ($baris as $b) {
            if ($b['jenis'] !== 'sesuai') {
                $teks[] = BarangDatangRincian::JENIS[$b['jenis']]['label'].' '.NumberHelper::formatQty($b['qty']).': '.$b['catatan'];
            }
        }

        return $teks ? implode('; ', $teks) : null;
    }

    public function catatanMasuk(string $noPo, iterable $baris): string
    {
        $tambahan = [];
        foreach (self::LABEL_SINGKAT as $jenis => $label) {
            $qty = $this->total($baris, [$jenis]);
            if ($qty > 0) {
                $tambahan[] = NumberHelper::formatQty($qty).' '.$label;
            }
        }

        $catatan = "Penerimaan PO {$noPo}";
        if ($tambahan) {
            $qtyPo = $this->total($baris, ['sesuai', ...BarangDatangRincian::JENIS_LOSS]);
            $catatan .= ' ('.NumberHelper::formatQty($qtyPo).' PO + '.implode(' + ', $tambahan).')';
        }

        return $catatan;
    }

    /** @param  array<string>  $jenis */
    private function total(iterable $baris, array $jenis): float
    {
        $total = 0.0;
        foreach ($baris as $b) {
            if (in_array($b['jenis'], $jenis, true)) {
                $total += (float) $b['qty'];
            }
        }

        return round($total, 2);
    }
}
