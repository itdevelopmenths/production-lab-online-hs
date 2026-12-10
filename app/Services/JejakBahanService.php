<?php

namespace App\Services;

use App\Models\BatchProduksi;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\Transfer;
use App\Models\TransferItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bukti opname bahan per batch (baca saja): transfer yang masuk untuk batch, asal PO/supplier,
 * dan mutasi Kartu Stok milik batch.
 */
class JejakBahanService
{
    public function __construct(private readonly BahanTambahanService $bahanTambahan) {}

    /**
     * `diterima` hanya transfer awal (bukan bahan tambahan, karena tambahan sudah masuk Total rekonsiliasi).
     * `lebih` = diterima di atas resep; fisiknya tetap di stok Gudang Operasional.
     *
     * @param  Collection<int, object{bahan_id:int, resep:float}>  $baris  hasil RekonsiliasiBahanService::baris()
     * @return Collection<int, object{diterima:float, lebih:float, supplier_master:?string, transfers:Collection, mutasi:Collection}> keyed by bahan_id
     */
    public function perBahan(BatchProduksi $batch, Collection $baris): Collection
    {
        $ids = $baris->pluck('bahan_id')->all();
        $transfers = $this->transfers($batch, $ids);
        $supplierMaster = Produk::with('supplier:id,nama')->whereIn('id', $ids)->get(['id', 'supplier_id'])
            ->mapWithKeys(fn (Produk $p) => [$p->id => $p->supplier?->nama]);
        $mutasi = KartuStok::with(['gudang:id,nama', 'creator:id,name'])
            ->where('referensi_tipe', 'batch_produksi')
            ->where('referensi_id', $batch->id)
            ->whereIn('produk_id', $ids)
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get()
            ->groupBy('produk_id');

        return $baris->mapWithKeys(function (object $b) use ($transfers, $supplierMaster, $mutasi) {
            $kiriman = $transfers->get($b->bahan_id, collect());
            $diterima = (float) $kiriman->where('status', 'selesai')->where('tambahan', false)->sum('qty_masuk');

            return [$b->bahan_id => (object) [
                'diterima' => $diterima,
                'lebih' => max(0.0, round($diterima - $b->resep, 4)),
                'supplier_master' => $supplierMaster->get($b->bahan_id),
                'transfers' => $kiriman->values(),
                'mutasi' => $mutasi->get($b->bahan_id, collect())->values(),
            ]];
        });
    }

    /** @return Collection<int, Collection<int, object>> keyed by bahan_id */
    private function transfers(BatchProduksi $batch, array $bahanIds): Collection
    {
        $tambahanIds = $this->bahanTambahan->requestIds($batch);
        $transfers = Transfer::with(['items', 'stockRequest.items', 'receiver:id,name'])
            ->where('jenis', 'pemenuhan_request_bahan')
            ->where('status', '!=', 'dibatalkan')
            ->where(fn ($q) => $q->where('referensi_batch_id', $batch->id)
                ->orWhereHas('stockRequest', fn ($r) => $r->where('referensi_batch_id', $batch->id)))
            ->orderBy('created_at')
            ->orderBy('no_transaksi')
            ->get();
        $asal = $this->asal($transfers->whereIn('status', ['dikirim', 'selesai'])->flatMap->items->pluck('id')->all());

        return $transfers->flatMap(fn (Transfer $t) => $t->items
            ->whereIn('produk_id', $bahanIds)
            ->map(function (TransferItem $item) use ($t, $tambahanIds, $asal) {
                $req = $t->stockRequest;
                $baris = $req?->items->where('produk_id', $item->produk_id) ?? collect();

                return (object) [
                    'produk_id' => (int) $item->produk_id,
                    'transfer_id' => $t->id,
                    'no_transaksi' => $t->no_transaksi,
                    'status' => $t->status,
                    'request_id' => $req?->id,
                    'no_request' => $req?->no_request,
                    'tambahan' => in_array($t->request_id, $tambahanIds, true),
                    'waktu_dikirim' => $t->waktu_dikirim,
                    'waktu_diterima' => $t->waktu_diterima,
                    'penerima' => $t->receiver?->name,
                    // Bukan transfer_items.qty_diminta: kolom itu diisi qty kirim saat Transfer dibuat.
                    'qty_diminta' => $baris->isEmpty() ? null : (float) $baris->sum('qty_diminta'),
                    'qty_dikirim' => (float) $item->qty_dikirim,
                    'qty_masuk' => (float) ($item->qty_baik ?? $item->qty_diterima ?? 0),
                    'qty_rusak' => (float) $item->qty_rusak,
                    'keterangan_rusak' => $item->keterangan_rusak,
                    'evidence' => collect([$req?->evidence_path])
                        ->merge($baris->pluck('evidence_path'))
                        ->filter()->unique()->values(),
                    'asal' => $asal->get($item->id, collect()),
                ];
            }))
            ->groupBy('produk_id');
    }

    /**
     * PO dan supplier asli dari lot rak yang diambil lewat Picking List.
     * Barang non-rak atau lot saldo awal tidak punya jejak ini.
     *
     * @return Collection<string, Collection<int, object{po_id:string, no_po:string, supplier:?string, qty:float}>> keyed by transfer_item_id
     */
    private function asal(array $transferItemIds): Collection
    {
        return DB::table('picking_list_items as pli')
            ->join('picking_list as pl', 'pl.id', '=', 'pli.picking_list_id')
            ->join('barang_datang_items as bdi', fn ($j) => $j->on(DB::raw('CAST(bdi.id AS VARCHAR(36))'), '=', 'pli.sumber_id'))
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->leftJoin('supplier as s', 's.id', '=', 'po.supplier_id')
            ->whereIn('pli.transfer_item_id', $transferItemIds)
            ->where('pli.sumber_tipe', 'barang_datang_item')
            ->where('pl.status', '!=', 'dibatalkan')
            ->where('pli.qty_ambil', '>', 0)
            ->groupBy('pli.transfer_item_id', 'po.id', 'po.no_po', 's.nama')
            ->select('pli.transfer_item_id', 'po.id as po_id', 'po.no_po', 's.nama as supplier', DB::raw('SUM(pli.qty_ambil) as qty'))
            ->get()
            ->map(function (object $r) {
                $r->qty = (float) $r->qty;

                return $r;
            })
            ->groupBy('transfer_item_id');
    }
}
