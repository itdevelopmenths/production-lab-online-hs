<?php

namespace App\Services\Purchasing;

use App\Models\BarangDatangItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * On Time / In Full / OTIF per supplier, dihitung langsung dari penerimaan PO yang sudah diposting.
 * Hanya membaca data. Aturan: bagian 5.11 DOKUMENTASI_FLOW_BISNIS.md.
 */
class SupplierOtifService
{
    /**
     * Satu elemen per PO, urut tanggal terima terbaru.
     * `on_time`, `hari_telat`, dan `otif` bernilai null untuk PO tanpa ETA.
     *
     * @param  array<int>|null  $gudangIds  null = semua gudang
     */
    public function transaksi(CarbonInterface $dari, CarbonInterface $sampai, ?int $supplierId = null, ?array $gudangIds = null): Collection
    {
        $diposting = fn ($q) => $q->where('status_posting', 'diposting');

        return PurchaseOrder::query()
            ->where('status', '!=', 'dibatalkan')
            ->whereHas('barangDatang', fn ($q) => $diposting($q)
                ->whereDate('tanggal_terima', '>=', $dari->toDateString())
                ->whereDate('tanggal_terima', '<=', $sampai->toDateString()))
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('gudang_id', $gudangIds))
            ->with([
                'supplier:id,nama',
                'items.produk:id,nama,satuan',
                'barangDatang' => $diposting,
                'barangDatang.items.rincian',
            ])
            ->get()
            ->map(fn (PurchaseOrder $po) => $this->nilaiPo($po))
            ->sortByDesc(fn (array $t) => [$t['tanggal_terima']->toDateString(), $t['po']->no_po])
            ->values();
    }

    /**
     * Satu elemen per supplier: OTIF tertinggi, lalu In Full, jumlah PO, dan nama.
     * Supplier tanpa PO yang bisa dinilai OTIF-nya berada paling bawah.
     */
    public function ranking(Collection $transaksi): Collection
    {
        return $transaksi->groupBy('supplier_id')
            ->map(fn (Collection $milik, $supplierId) => [
                'supplier_id' => (int) $supplierId,
                'supplier_nama' => $milik->first()['supplier_nama'],
                'jumlah_po' => $milik->count(),
                'transaksi' => $milik->values(),
                'on_time' => $this->rate($milik, 'on_time'),
                'in_full' => $this->rate($milik, 'in_full'),
                'otif' => $this->rate($milik, 'otif'),
            ])
            ->sort(fn (array $a, array $b) => [$b['otif']['rate'] ?? -1, $b['in_full']['rate'], $b['jumlah_po'], mb_strtolower($a['supplier_nama'])]
                <=> [$a['otif']['rate'] ?? -1, $a['in_full']['rate'], $a['jumlah_po'], mb_strtolower($b['supplier_nama'])])
            ->values();
    }

    private function nilaiPo(PurchaseOrder $po): array
    {
        $tanggalTerima = $po->barangDatang->max('tanggal_terima');
        $diterima = $po->barangDatang->flatMap->items->groupBy('po_item_id');

        $inFull = true;
        $items = [];
        foreach ($po->items as $poItem) {
            $baris = $diterima->get($poItem->id, collect());
            $rincian = $this->rincianSelisih($poItem, $baris);
            $inFull = $inFull && ! in_array('rugi', array_column($rincian, 'kelompok'), true);

            $items[] = [
                'nama' => $poItem->produk?->nama ?? '—',
                'satuan' => $poItem->produk?->satuan ?? '',
                'qty_po' => (float) $poItem->qty,
                'qty_stok' => (float) $baris->sum(fn (BarangDatangItem $b) => $b->qtyStok()),
                'rincian' => $rincian,
            ];
        }

        $onTime = $po->eta ? $tanggalTerima->lte($po->eta) : null;

        return [
            'po' => $po,
            'supplier_id' => $po->supplier_id,
            'supplier_nama' => $po->supplier?->nama ?? '—',
            'tanggal_terima' => $tanggalTerima,
            'on_time' => $onTime,
            'hari_telat' => match ($onTime) {
                null => null,
                true => 0,
                false => (int) $po->eta->diffInDays($tanggalTerima),
            },
            'in_full' => $inFull,
            'otif' => $onTime === null ? null : $onTime && $inFull,
            'items' => $items,
        ];
    }

    /**
     * Baris selisih satu bahan, tanpa baris `sesuai`.
     *
     * @param  Collection<int, BarangDatangItem>  $diterima
     * @return list<array{label: string, kelompok: string, qty: float, catatan: ?string}>
     */
    private function rincianSelisih(PurchaseOrderItem $poItem, Collection $diterima): array
    {
        if ($diterima->isEmpty()) {
            return [['label' => 'Tidak tercatat di penerimaan', 'kelompok' => 'rugi', 'qty' => (float) $poItem->qty, 'catatan' => null]];
        }

        return $diterima->flatMap(function (BarangDatangItem $item) {
            if ($item->rincian->isNotEmpty()) {
                return $item->barisRincian()->where('kelompok', '!=', 'sesuai')->values();
            }

            // Penerimaan lama tanpa rincian: hanya angka selisih yang tersedia.
            $selisih = (float) $item->selisih;
            if ($selisih === 0.0) {
                return [];
            }

            return [[
                'label' => $selisih < 0 ? 'Kurang/Rusak (data lama)' : 'Lebih (data lama)',
                'kelompok' => $selisih < 0 ? 'rugi' : 'untung',
                'qty' => abs($selisih),
                'catatan' => $item->keterangan_selisih,
            ]];
        })->values()->all();
    }

    /** @return array{memenuhi: int, dinilai: int, rate: ?float} */
    private function rate(Collection $transaksi, string $ukuran): array
    {
        $dinilai = $transaksi->whereNotNull($ukuran);
        $memenuhi = $dinilai->where($ukuran, true)->count();

        return [
            'memenuhi' => $memenuhi,
            'dinilai' => $dinilai->count(),
            'rate' => $dinilai->isEmpty() ? null : round($memenuhi / $dinilai->count() * 100, 1),
        ];
    }
}
