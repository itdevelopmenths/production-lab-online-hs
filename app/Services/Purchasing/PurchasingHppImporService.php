<?php

namespace App\Services\Purchasing;

use App\Models\PurchaseOrder;

/**
 * HPP final PO impor: dikunci sekali saat stok masuk, dari kurs yang benar-benar dibayar.
 * Bagian yang belum terbayar dinilai dengan kurs pembayaran terakhir (atau kurs PO bila belum ada pembayaran).
 */
class PurchasingHppImporService
{
    public function __construct(private readonly PurchasingCostCalculator $calculator) {}

    /** Kurs efektif Rupiah per 1 unit mata uang PO, 4 desimal. */
    public function kursEfektif(PurchaseOrder $po): float
    {
        $payments = $po->payments()->whereNotNull('nominal_valas')->orderBy('tanggal_bayar')->orderBy('created_at')->get();
        $kursTerakhir = (float) ($payments->last()?->kurs_valas ?? $po->kurs_valas);

        $rupiahTerbayar = (float) $payments->sum('nominal');
        $nilaiSisa = $po->sisaValas() * $kursTerakhir;

        return round(($rupiahTerbayar + $nilaiSisa) / (float) $po->grand_total_valas, 4);
    }

    /** Idempoten: PO yang kurs HPP-nya sudah terkunci, atau bukan PO impor ber-valas, tidak diubah. */
    public function kunci(PurchaseOrder $po): void
    {
        if (! $po->hitungDalamValas() || $po->kurs_hpp !== null || (float) $po->grand_total_valas <= 0) {
            return;
        }

        $kurs = $this->kursEfektif($po);
        $items = $po->items()->orderBy('id')->get();

        $calcItems = $items->map(fn ($item) => [
            'produk_id' => $item->produk_id,
            'qty' => (float) $item->qty,
            'qty_satuan_beli' => $item->qty_satuan_beli,
            'satuan_beli' => $item->satuan_beli,
            'faktor_konversi' => (float) $item->faktor_konversi,
            'harga_total' => PurchasingImporService::keRupiah($item->totalValas(), $kurs),
            'diskon' => (float) $item->diskon,
            'ppn' => (float) $item->ppn,
            'ongkir' => 0,
            'adjustment' => (float) $item->adjustment,
        ])->all();

        $totals = $this->calculator->calculatePoTotals(
            $calcItems,
            PurchasingImporService::keRupiah((float) $po->diskon_valas, $kurs),
            PurchasingImporService::keRupiah((float) $po->ppn_valas, $kurs),
            PurchasingImporService::keRupiah((float) $po->ongkir_valas, $kurs),
            PurchasingImporService::keRupiah((float) $po->adjustment_valas, $kurs),
        );

        foreach ($items as $index => $item) {
            $item->update(['hpp_per_satuan' => $totals['items'][$index]['hpp_per_satuan']]);
        }

        $po->update(['kurs_hpp' => $kurs]);

        $po->recordAudit(
            event: 'hpp_dikunci',
            actionTitle: 'HPP final PO '.$po->no_po.' dikunci dengan kurs Rp '.number_format($kurs, 4, ',', '.').' / '.$po->mataUang()->value,
            customChanges: ['kurs_hpp' => [null, $kurs]],
            metadata: ['kurs_po' => (float) $po->kurs_valas, 'kurs_hpp' => $kurs],
        );
    }
}
