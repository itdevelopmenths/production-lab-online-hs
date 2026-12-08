<?php

namespace App\Services\Picking;

use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\StokLokasi;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Services\Lokasi\CadanganService;
use App\Services\Lokasi\LokasiService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Picking List: lot mana yang diambil untuk sebuah Transfer. Barisnya sekaligus cadangan.
 * Untuk barang rak, qty_dikirim selalu sama dengan jumlah qty_ambil barisnya.
 */
class PickingListService
{
    public function __construct(
        private readonly CadanganService $cadangan,
        private readonly LokasiService $lokasiRak,
    ) {}

    public function perlu(Transfer $transfer): bool
    {
        if (! $transfer->gudang_asal_id) {
            return false;
        }

        return DB::table('transfer_items')->where('transfer_id', $transfer->id)
            ->distinct()
            ->pluck('produk_id')
            ->contains(fn ($produkId) => $this->lokasiRak->berlaku((int) $produkId, (int) $transfer->gudang_asal_id));
    }

    /** Dipanggil saat Transfer disimpan, dan untuk draft yang dibuat sebelum gudang memakai rak. */
    public function buat(Transfer $transfer): ?PickingList
    {
        return DB::transaction(function () use ($transfer) {
            $transfer = Transfer::with('items')->lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Picking List hanya dapat dibuat untuk Transfer berstatus draft.']);
            }
            if (PickingList::where('transfer_id', $transfer->id)->exists()) {
                throw ValidationException::withMessages(['status' => 'Transfer ini sudah punya Picking List.']);
            }
            if (! $this->perlu($transfer)) {
                return null;
            }

            $picking = PickingList::create([
                'no_picking' => $this->nomorBerikut(),
                'transfer_id' => $transfer->id,
                'request_id' => $transfer->request_id,
                'gudang_id' => $transfer->gudang_asal_id,
                'status' => 'draft',
                'created_by' => auth()->id() ?? $transfer->created_by,
            ]);

            foreach ($transfer->items as $item) {
                if (! $this->lokasiRak->berlaku((int) $item->produk_id, (int) $picking->gudang_id)) {
                    continue;
                }
                $item->qty_diminta ??= $item->qty_dikirim;
                $this->isiFifo($picking, $item);
            }

            if ((float) $transfer->items->sum('qty_dikirim') <= 0) {
                throw ValidationException::withMessages(['items' => 'Tidak ada stok tersedia di rak untuk barang yang diminta.']);
            }

            return $picking;
        });
    }

    /** Ganti baris satu item dengan rekomendasi FIFO dari qty yang diminta. */
    public function isiFifo(PickingList $picking, TransferItem $item): void
    {
        DB::transaction(function () use ($picking, $item) {
            $picking->items()->where('transfer_item_id', $item->id)->delete();

            $lots = $this->lotCalon((int) $picking->gudang_id, (int) $item->produk_id);
            $dicadangkan = $this->cadangan->perLot($lots->pluck('id')->all());

            // Qty bulat saja: penerimaan Transfer menolak desimal.
            $sisa = floor((float) ($item->qty_diminta ?? $item->qty_dikirim));
            $urutan = 0;
            $total = 0.0;

            foreach ($lots as $lot) {
                $ambil = min(floor(round($lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0), 2)), $sisa);
                if ($ambil <= 0) {
                    continue;
                }

                $this->tulisBaris($picking, $item, $lot, ++$urutan, 'fifo', $ambil);
                $total += $ambil;
                $sisa -= $ambil;
            }

            $item->qty_dikirim = $total;
            $item->save();
        });
    }

    /**
     * Lot yang boleh diambil, terkunci, urut tanggal FIFO, kode lokasi, lalu waktu lot dibuat.
     *
     * @return Collection<int, StokLokasi>
     */
    private function lotCalon(int $gudangId, int $produkId): Collection
    {
        return StokLokasi::with('lokasi')
            ->where('gudang_id', $gudangId)
            ->where('produk_id', $produkId)
            ->where('qty_sisa', '>', 0)
            ->whereHas('lokasi', fn ($q) => $q->where('is_active', true)->where('tipe', '<>', LokasiRak::TIPE_KARANTINA))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->sortBy(fn (StokLokasi $lot) => [$lot->tanggal_fifo->toDateString(), $lot->lokasi->kode, (string) $lot->created_at, $lot->id])
            ->values();
    }

    private function tulisBaris(PickingList $picking, TransferItem $item, StokLokasi $lot, int $urutan, string $metode, float $qty, ?string $alasan = null): void
    {
        $picking->items()->create([
            'transfer_item_id' => $item->id,
            'produk_id' => $item->produk_id,
            'stok_lokasi_id' => $lot->id,
            'lokasi_id' => $lot->lokasi_id,
            'tanggal_fifo' => $lot->tanggal_fifo->toDateString(),
            'sumber_tipe' => $lot->sumber_tipe,
            'sumber_id' => $lot->sumber_id,
            'urutan' => $urutan,
            'metode' => $metode,
            'qty_rekomendasi' => $qty,
            'qty_ambil' => $qty,
            'alasan_override' => $alasan,
        ]);
    }

    private function nomorBerikut(): string
    {
        $awalan = 'PL-'.date('Ym').'-';
        $terakhir = PickingList::where('no_picking', 'like', $awalan.'%')->orderByDesc('no_picking')->value('no_picking');
        $urut = $terakhir ? (int) substr($terakhir, strlen($awalan)) + 1 : 1;

        return $awalan.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }
}
