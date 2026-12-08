<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\PickingList;
use App\Models\StokLokasi;
use App\Models\Transfer;
use Illuminate\Support\Str;

trait SiapkanPicking
{
    use SiapkanRak;

    protected function ops(): Gudang
    {
        return Gudang::where('tipe', 'operasional')->firstOrFail();
    }

    /** Picking List minimal yang mencadangkan satu lot, ditulis langsung tanpa service. */
    protected function cadangkan(StokLokasi $lot, float $qty, string $status = 'draft'): PickingList
    {
        $transfer = Transfer::create([
            'no_transaksi' => 'TRF-UJI-'.Str::random(6),
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $this->ops()->id,
            'status' => 'draft',
            'created_by' => auth()->id(),
        ]);
        $item = $transfer->items()->create(['produk_id' => $lot->produk_id, 'qty_dikirim' => $qty, 'qty_diminta' => $qty, 'qty_rusak' => 0]);
        $picking = PickingList::create([
            'no_picking' => 'PL-UJI-'.Str::random(6),
            'transfer_id' => $transfer->id,
            'gudang_id' => $this->pusat->id,
            'status' => $status,
            'created_by' => auth()->id(),
        ]);
        $picking->items()->create([
            'transfer_item_id' => $item->id,
            'produk_id' => $lot->produk_id,
            'stok_lokasi_id' => $lot->id,
            'lokasi_id' => $lot->lokasi_id,
            'tanggal_fifo' => $lot->tanggal_fifo->toDateString(),
            'sumber_tipe' => $lot->sumber_tipe,
            'sumber_id' => $lot->sumber_id,
            'urutan' => 1,
            'metode' => 'fifo',
            'qty_rekomendasi' => $qty,
            'qty_ambil' => $qty,
        ]);

        return $picking;
    }
}
