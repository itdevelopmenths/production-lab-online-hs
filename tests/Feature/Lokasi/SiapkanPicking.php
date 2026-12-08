<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\PickingList;
use App\Models\StokLokasi;
use App\Models\Transfer;
use App\Services\TransferService;
use Illuminate\Support\Str;

trait SiapkanPicking
{
    use SiapkanRak;

    protected function ops(): Gudang
    {
        return Gudang::where('tipe', 'operasional')->firstOrFail();
    }

    /** @param array<int, array{0: int, 1: float}> $items [produk_id, qty] */
    protected function transfer(array $items, array $data = []): Transfer
    {
        return app(TransferService::class)->create($data + [
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $this->ops()->id,
            'items' => array_map(fn (array $i) => ['produk_id' => $i[0], 'qty_dikirim' => $i[1]], $items),
        ], auth()->user())->fresh(['items', 'pickingList.items.lokasi']);
    }

    /** Lot contoh PRD 7.3. @return array<int, StokLokasi> */
    protected function contohPrd(): array
    {
        return [
            $this->isi($this->binA, 4000, '2026-11-02'),
            $this->isi($this->binB, 5000, '2026-11-20'),
            $this->isi($this->rcv, 990, '2026-12-05'),
        ];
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
