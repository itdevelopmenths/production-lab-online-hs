<?php

namespace App\Services\Purchasing;

use Illuminate\Validation\ValidationException;

class PurchasingCostCalculator
{
    /**
     * Hitung total bersih (Net Total) per item setelah komponen diskon, PPN, ongkir, dan adjustment.
     */
    public function calculateItemNet(
        float $hargaTotal,
        float $diskon = 0,
        float $ppn = 0,
        float $ongkir = 0,
        float $adjustment = 0
    ): float {
        $net = $hargaTotal - $diskon + $ppn + $ongkir + $adjustment;

        return max(0, round($net, 2));
    }

    /**
     * Hitung HPP per satuan produk.
     */
    public function calculateHppPerSatuan(float $netTotal, float $qty): float
    {
        if ($qty <= 0) {
            return 0.0;
        }

        return round($netTotal / $qty, 4);
    }

    /**
     * Hitung dan alokasikan total biaya PO dan baris-baris item pengadaan.
     *
     * @param  array<int, array{
     *     produk_id: int|string,
     *     qty: float|int,
     *     harga_total: float|int,
     *     diskon?: float|int,
     *     ppn?: float|int,
     *     ongkir?: float|int,
     *     adjustment?: float|int
     * }>  $items
     * @return array{
     *     subtotal_produk: float,
     *     diskon_total: float,
     *     ppn_nominal: float,
     *     ongkos_kirim: float,
     *     adjustment: float,
     *     grand_total: float,
     *     items: array<int, array{
     *         produk_id: int|string,
     *         qty: float,
     *         harga_total: float,
     *         diskon: float,
     *         ppn: float,
     *         ongkir: float,
     *         adjustment: float,
     *         net_total: float,
     *         hpp_per_satuan: float
     *     }>
     * }
     */
    public function calculatePoTotals(
        array $items,
        float $headerDiskon = 0,
        float $headerPpn = 0,
        float $headerOngkir = 0,
        float $headerAdjustment = 0
    ): array {
        $subtotalProduk = 0.0;
        $itemDiskonSum = 0.0;
        $itemPpnSum = 0.0;
        $itemOngkirSum = 0.0;
        $itemAdjSum = 0.0;

        foreach ($items as $item) {
            $subtotalProduk += (float) ($item['harga_total'] ?? 0);
            $itemDiskonSum += (float) ($item['diskon'] ?? 0);
            $itemPpnSum += (float) ($item['ppn'] ?? 0);
            $itemOngkirSum += (float) ($item['ongkir'] ?? 0);
            $itemAdjSum += (float) ($item['adjustment'] ?? 0);
        }

        $totalDiskon = round($itemDiskonSum + $headerDiskon, 2);
        $totalPpn = round($itemPpnSum + $headerPpn, 2);
        $totalOngkir = round($itemOngkirSum + $headerOngkir, 2);
        $totalAdj = round($itemAdjSum + $headerAdjustment, 2);

        $processedItems = [];

        // Alokasi header prorata; item terakhir menanggung sisa pembulatan agar jumlah alokasi sama persis dengan header.
        $weights = array_map(fn ($item) => (float) ($item['harga_total'] ?? 0), $items);
        $allocDiskon = $this->allocateProrata($headerDiskon, $weights);
        $allocPpn = $this->allocateProrata($headerPpn, $weights);
        $allocOngkir = $this->allocateProrata($headerOngkir, $weights);
        $allocAdj = $this->allocateProrata($headerAdjustment, $weights);

        foreach ($items as $index => $item) {
            $faktor = (float) ($item['faktor_konversi'] ?? 1.0000);
            if ($faktor <= 0) {
                $faktor = 1.0000;
            }

            $qtySatuanBeli = isset($item['qty_satuan_beli']) && $item['qty_satuan_beli'] !== null && $item['qty_satuan_beli'] !== ''
                ? (float) $item['qty_satuan_beli']
                : null;

            // Jika qty_satuan_beli diisi, kuantitas dasar adalah qty_satuan_beli * faktor
            // Jika tidak, gunakan item['qty']
            if ($qtySatuanBeli !== null) {
                $qty = round($qtySatuanBeli * $faktor, 2);
            } else {
                $qty = (float) ($item['qty'] ?? 0);
            }

            $hargaTotal = (float) ($item['harga_total'] ?? 0);

            // Item-level components
            $d = (float) ($item['diskon'] ?? 0);
            $p = (float) ($item['ppn'] ?? 0);
            $o = (float) ($item['ongkir'] ?? 0);
            $a = (float) ($item['adjustment'] ?? 0);

            $d += $allocDiskon[$index] ?? 0.0;
            $p += $allocPpn[$index] ?? 0.0;
            $o += $allocOngkir[$index] ?? 0.0;
            $a += $allocAdj[$index] ?? 0.0;

            $rawNet = round($hargaTotal - $d + $p + $o + $a, 2);
            if ($rawNet < 0) {
                throw ValidationException::withMessages([
                    'items' => 'Total bersih item ke-'.(((int) $index) + 1).' bernilai negatif (diskon/adjustment melebihi nilai barang). Perbaiki diskon atau adjustment item tersebut.',
                ]);
            }

            $netTotal = $this->calculateItemNet($hargaTotal, $d, $p, $o, $a);
            $hpp = $this->calculateHppPerSatuan($netTotal, $qty);

            $processedItems[] = [
                'produk_id' => $item['produk_id'],
                'qty' => $qty,
                'qty_satuan_beli' => $qtySatuanBeli,
                'satuan_beli' => $item['satuan_beli'] ?? null,
                'faktor_konversi' => $faktor,
                'harga_total' => round($hargaTotal, 2),
                'harga_satuan_valas' => $item['harga_satuan_valas'] ?? null,
                'harga_total_valas' => $item['harga_total_valas'] ?? null,
                'diskon' => round($d, 2),
                'ppn' => round($p, 2),
                'ongkir' => round($o, 2),
                'adjustment' => round($a, 2),
                'net_total' => $netTotal,
                'hpp_per_satuan' => $hpp,
            ];
        }

        $rawGrandTotal = round($subtotalProduk - $totalDiskon + $totalPpn + $totalOngkir + $totalAdj, 2);
        $grandTotal = max(0, $rawGrandTotal);

        return [
            'subtotal_produk' => round($subtotalProduk, 2),
            'diskon_total' => $totalDiskon,
            'ppn_nominal' => $totalPpn,
            'ongkos_kirim' => $totalOngkir,
            'adjustment' => $totalAdj,
            'raw_grand_total' => $rawGrandTotal,
            'grand_total' => $grandTotal,
            'items' => $processedItems,
        ];
    }

    /**
     * Bagi $total ke tiap bobot secara prorata (pembulatan 2 desimal).
     * Entri terakhir mengambil sisa, sehingga jumlah hasil selalu sama persis dengan $total.
     *
     * @param  array<int|string, float>  $weights
     * @return array<int|string, float>
     */
    private function allocateProrata(float $total, array $weights): array
    {
        $keys = array_keys($weights);
        $n = count($keys);
        if ($n === 0) {
            return [];
        }

        $sum = array_sum($weights);
        $out = [];
        $acc = 0.0;
        foreach ($keys as $pos => $key) {
            if ($pos === $n - 1) {
                $share = round($total - $acc, 2);
            } else {
                $share = round($sum > 0 ? $total * ($weights[$key] / $sum) : $total / $n, 2);
            }
            $acc = round($acc + $share, 2);
            $out[$key] = $share;
        }

        return $out;
    }
}
