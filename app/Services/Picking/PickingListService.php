<?php

namespace App\Services\Picking;

use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\PickingListItem;
use App\Models\StokLokasi;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\Authorization\LocationScopeService;
use App\Services\Lokasi\CadanganService;
use App\Services\Lokasi\LokasiService;
use App\Support\KunciNomor;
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
        private readonly LocationScopeService $akses,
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

            // Menahan nonaktifkan rak sampai cadangan tersimpan. Harus kunci bersama: penyisipan Transfer sudah
            // memegang kunci foreign key ke gudang, sehingga dua lockForUpdate bersamaan akan saling mengunci mati.
            Gudang::whereKey($transfer->gudang_asal_id)->sharedLock()->first(['id']);

            if (! $this->perlu($transfer)) {
                return null;
            }

            // Kunci semua lot sekaligus, urut id, agar urutan barang di Transfer tidak menentukan urutan kunci.
            StokLokasi::where('gudang_id', $transfer->gudang_asal_id)
                ->whereIn('produk_id', $transfer->items->pluck('produk_id'))
                ->orderBy('id')->lockForUpdate()->get(['id']);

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
        }, 3);
    }

    /**
     * SKU barang rak yang akan dikirim tetapi tidak punya lot di Picking List,
     * yaitu barang yang baru dicatat di rak setelah Picking List dibuat.
     *
     * @return array<int, string>
     */
    public function skuTanpaLot(PickingList $picking, Transfer $transfer): array
    {
        $punyaLot = $picking->items->pluck('transfer_item_id')->flip();

        $produkIds = $transfer->items
            ->filter(fn (TransferItem $item) => (float) $item->qty_dikirim > 0
                && ! $punyaLot->has($item->id)
                && $this->lokasiRak->berlaku((int) $item->produk_id, (int) $picking->gudang_id))
            ->pluck('produk_id');

        return DB::table('produk')->whereIn('id', $produkIds)->orderBy('sku')->pluck('sku')->all();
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

            // Kurang karena stoknya belum berlokasi, bukan habis: jangan diam-diam mengurangi qty kirim.
            if ($sisa > 0 && $this->punyaStokTanpaLokasi((int) $picking->gudang_id, (int) $item->produk_id)) {
                $sku = DB::table('produk')->where('id', $item->produk_id)->value('sku');

                throw ValidationException::withMessages(['items' => "Stok {$sku} di gudang ini belum semuanya punya lokasi. Tekan \"Masukkan selisih ke RCV\" di Lokasi Rak → Master Lokasi dulu."]);
            }

            $item->qty_dikirim = $total;
            $item->save();
        });
    }

    private function punyaStokTanpaLokasi(int $gudangId, int $produkId): bool
    {
        $stok = (float) DB::table('stok')->where('gudang_id', $gudangId)->where('produk_id', $produkId)->value('qty_saat_ini');
        $berlokasi = (float) StokLokasi::where('gudang_id', $gudangId)->where('produk_id', $produkId)->sum('qty_sisa');

        return round($stok - $berlokasi, 2) > 0;
    }

    public function pilihPic(PickingList $picking, ?int $userId): void
    {
        $this->ubah($picking, function (PickingList $picking) use ($userId) {
            if ($userId !== null) {
                $orang = User::find($userId);

                if (! $orang || ! $this->bolehJadiPic($orang, $picking->loadMissing('transfer'))) {
                    throw ValidationException::withMessages(['pic_user_id' => 'PIC harus user yang punya akses ke gudang asal atau gudang tujuan.']);
                }
            }

            $picking->update(['pic_user_id' => $userId]);
        });
    }

    /** @param array<int|string, float|int|string> $ambil [stok_lokasi_id => qty] */
    public function nonFifo(PickingList $picking, TransferItem $item, array $ambil, string $alasan): void
    {
        $this->ubah($picking, function (PickingList $picking) use ($item, $ambil, $alasan) {
            $item = $this->itemMilik($picking, $item);
            $alasan = trim($alasan);
            $ambil = array_filter($ambil, fn ($qty) => (float) $qty != 0);

            if ($alasan === '') {
                throw ValidationException::withMessages(['alasan' => 'Alasan wajib diisi untuk pengambilan NON FIFO.']);
            }
            if ($ambil === []) {
                throw ValidationException::withMessages(['ambil' => 'Isi qty pada minimal satu lot.']);
            }
            foreach ($ambil as $lotId => $qty) {
                // Kunci seperti '05' menunjuk lot yang sama dengan 5 dan lolos pemeriksaan per baris.
                if ((string) (int) $lotId !== (string) $lotId) {
                    throw ValidationException::withMessages(['ambil' => 'Lot tidak dikenal.']);
                }
                $this->pastikanBulat((float) $qty, 'ambil');
            }
            if (array_sum($ambil) > (float) $item->qty_diminta) {
                throw ValidationException::withMessages(['ambil' => 'Total qty melebihi qty yang diminta.']);
            }

            // Baris lama dilepas dulu agar qty-nya ikut terhitung bebas.
            $picking->items()->where('transfer_item_id', $item->id)->delete();

            $lots = $this->lotCalon((int) $picking->gudang_id, (int) $item->produk_id)->keyBy('id');
            $dicadangkan = $this->cadangan->perLot($lots->keys()->all());
            $urutan = 0;

            foreach ($ambil as $lotId => $qty) {
                $lot = $lots->get((int) $lotId);

                if (! $lot || (float) $qty > round($lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0), 2)) {
                    throw ValidationException::withMessages(['ambil' => 'Qty melebihi yang tersedia di lot, atau lot bukan milik barang ini.']);
                }

                $this->tulisBaris($picking, $item, $lot, ++$urutan, 'non_fifo', (float) $qty, $alasan);
            }

            $item->qty_dikirim = array_sum($ambil);
            $item->save();
        });
    }

    public function kembaliFifo(PickingList $picking, TransferItem $item): void
    {
        $this->ubah($picking, fn (PickingList $picking) => $this->isiFifo($picking, $this->itemMilik($picking, $item)));
    }

    /**
     * Qty ambil aktual. Hanya baris yang berubah yang disentuh; di bawah rekomendasi wajib beralasan.
     *
     * @param  array<string, float|int|string>  $qty  [picking_list_item_id => qty]
     */
    public function ubahQty(PickingList $picking, array $qty, ?string $alasan): void
    {
        $this->ubah($picking, function (PickingList $picking) use ($qty, $alasan) {
            $alasan = trim((string) $alasan);
            $baris = $picking->items()->get()->keyBy('id');
            $disentuh = [];

            foreach ($qty as $barisId => $jumlah) {
                $ini = $baris->get($barisId)
                    ?? throw ValidationException::withMessages(['qty' => 'Baris tidak ada di Picking List ini.']);
                $jumlah = (float) $jumlah;

                if ($jumlah == $ini->qty_ambil) {
                    continue;
                }

                $this->pastikanBulat($jumlah, 'qty');

                if ($jumlah > $ini->qty_rekomendasi) {
                    throw ValidationException::withMessages(['qty' => 'Qty ambil tidak boleh melebihi rekomendasi.']);
                }
                if ($jumlah < $ini->qty_rekomendasi && $alasan === '') {
                    throw ValidationException::withMessages(['alasan' => 'Alasan wajib diisi bila qty ambil di bawah rekomendasi.']);
                }
                if ($jumlah > $ini->qty_ambil) {
                    $lot = StokLokasi::lockForUpdate()->find($ini->stok_lokasi_id);
                    $dipakaiLain = ($this->cadangan->perLot([$ini->stok_lokasi_id])[$ini->stok_lokasi_id] ?? 0) - $ini->qty_ambil;

                    if (! $lot || $jumlah > round($lot->qty_sisa - $dipakaiLain, 2)) {
                        throw ValidationException::withMessages(['qty' => 'Qty di lot sudah dipakai dokumen lain.']);
                    }
                }

                $ini->qty_ambil = $jumlah;
                $ini->alasan_qty = $jumlah < $ini->qty_rekomendasi ? $alasan : null;
                $ini->save();
                $disentuh[$ini->transfer_item_id] = true;
            }

            foreach (array_keys($disentuh) as $transferItemId) {
                TransferItem::whereKey($transferItemId)->update([
                    'qty_dikirim' => $picking->items()->where('transfer_item_id', $transferItemId)->sum('qty_ambil'),
                ]);
            }
        });
    }

    public function siapAmbil(PickingList $picking): void
    {
        $this->ubah($picking, function (PickingList $picking) {
            if ($picking->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Picking List ini sudah ditandai Siap Ambil.']);
            }

            $picking->update(['status' => 'siap_ambil']);
        });
    }

    /** Lembar milik Transfer batal tidak dicetak lagi: lotnya bisa sudah dipakai dokumen lain. */
    public function bisaDicetakOleh(PickingList $picking, Transfer $transfer, User $user): bool
    {
        return $transfer->status !== 'dibatalkan'
            && $picking->bisaDicetak()
            && $user->can('picking.cetak')
            && $this->akses->canAccessWarehouse($user, (int) $picking->gudang_id);
    }

    /**
     * Isi cetakan: baris rak urut kode lokasi, barang tanpa lot (bukan barang rak), dan barang yang tidak terkirim.
     *
     * @return array{baris: Collection, nonRak: Collection, tidakTersedia: Collection}
     */
    public function dataCetak(PickingList $picking): array
    {
        $baris = $picking->items()->with(['produk', 'lokasi'])->get();
        $items = TransferItem::with('produk')->where('transfer_id', $picking->transfer_id)->orderBy('id')->get();

        $noPo = DB::table('barang_datang_items as bdi')
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->whereIn('bdi.id', $baris->where('sumber_tipe', 'barang_datang_item')->pluck('sumber_id')->all())
            ->pluck('po.no_po', 'bdi.id');

        $barang = fn (TransferItem $item) => [
            'sku' => $item->produk->sku,
            'nama' => $item->produk->nama,
            'qty' => (float) $item->qty_dikirim,
            'satuan' => $item->produk->satuan,
        ];
        $punyaLot = $baris->pluck('transfer_item_id')->flip();

        return [
            'baris' => $baris->filter(fn (PickingListItem $b) => (float) $b->qty_ambil > 0)
                ->sortBy(fn (PickingListItem $b) => [$b->lokasi->kode, $b->produk->sku, (string) $b->tanggal_fifo?->toDateString()])
                ->map(fn (PickingListItem $b) => [
                    'sku' => $b->produk->sku,
                    'nama' => $b->produk->nama,
                    'tanggal_fifo' => $b->tanggal_fifo?->format('d/m/Y'),
                    'kode_lokasi' => $b->lokasi->kode,
                    'qty' => (float) $b->qty_ambil,
                    'satuan' => $b->produk->satuan,
                    'no_po' => $b->sumber_tipe === 'barang_datang_item' ? $noPo->get($b->sumber_id) : null,
                ])
                ->values(),
            'nonRak' => $items->filter(fn (TransferItem $i) => (float) $i->qty_dikirim > 0 && ! $punyaLot->has($i->id))->map($barang)->values(),
            'tidakTersedia' => $items->filter(fn (TransferItem $i) => (float) $i->qty_dikirim <= 0)->map($barang)->values(),
        ];
    }

    /** Kunci Transfer lalu Picking List (urutan yang sama dengan kirim), dan tolak form yang sudah basi. */
    private function ubah(PickingList $picking, callable $aksi): void
    {
        DB::transaction(function () use ($picking, $aksi) {
            $transfer = Transfer::lockForUpdate()->findOrFail($picking->transfer_id);
            $terkunci = PickingList::lockForUpdate()->findOrFail($picking->id);

            if ($transfer->status !== 'draft' || ! $terkunci->bisaDiubah()) {
                throw ValidationException::withMessages(['status' => 'Picking List ini sudah tidak dapat diubah.']);
            }

            $aksi($terkunci);
        });
    }

    private function itemMilik(PickingList $picking, TransferItem $item): TransferItem
    {
        $milik = TransferItem::where('transfer_id', $picking->transfer_id)->find($item->id);

        if (! $milik || ! $this->lokasiRak->berlaku((int) $milik->produk_id, (int) $picking->gudang_id)) {
            throw ValidationException::withMessages(['items' => 'Barang ini tidak ada di Picking List tersebut.']);
        }

        // Draft lama menyimpan qty_diminta kosong; tanpa ini hitung ulang saat lot belum ada menghapus permintaannya.
        $milik->qty_diminta ??= $milik->qty_dikirim;

        return $milik;
    }

    private function pastikanBulat(float $qty, string $kunci): void
    {
        if ($qty < 0 || floor($qty) != $qty) {
            throw ValidationException::withMessages([$kunci => 'Qty harus bilangan bulat dan tidak negatif.']);
        }
    }

    /**
     * Data panel di detail Transfer: satu baris per barang rak beserta lot yang diambil.
     *
     * @return Collection<int, array{item: TransferItem, baris: Collection, cukup: bool}>
     */
    public function rincian(Transfer $transfer, PickingList $picking): Collection
    {
        $baris = $picking->items->groupBy('transfer_item_id');

        return $transfer->items
            ->filter(fn (TransferItem $item) => $baris->has($item->id) || $this->lokasiRak->berlaku((int) $item->produk_id, (int) $picking->gudang_id))
            ->map(fn (TransferItem $item) => [
                'item' => $item,
                'baris' => $baris->get($item->id, collect())->sortBy('urutan')->values(),
                'cukup' => (float) $item->qty_dikirim >= (float) ($item->qty_diminta ?? $item->qty_dikirim),
            ])
            ->values();
    }

    /**
     * Lot yang bisa dipilih untuk NON FIFO. Cadangan milik item ini sendiri dihitung bebas.
     *
     * @return Collection<int, array{id: int, kode: string, tanggal_fifo: string, bebas: float, dipilih: float}>
     */
    public function lotPilihan(PickingList $picking, TransferItem $item): Collection
    {
        $lots = $this->lotCalon((int) $picking->gudang_id, (int) $item->produk_id, kunci: false);
        $dicadangkan = $this->cadangan->perLot($lots->pluck('id')->all());
        $milik = $picking->items()->where('transfer_item_id', $item->id)->pluck('qty_ambil', 'stok_lokasi_id');

        return $lots->map(function (StokLokasi $lot) use ($dicadangkan, $milik) {
            $dipilih = (float) ($milik[$lot->id] ?? 0);

            return [
                'id' => $lot->id,
                'kode' => $lot->lokasi->kode,
                'tanggal_fifo' => $lot->tanggal_fifo->format('d/m/Y'),
                'bebas' => (float) floor(round($lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0) + $dipilih, 2)),
                'dipilih' => $dipilih,
            ];
        })->filter(fn (array $lot) => $lot['bebas'] > 0)->values();
    }

    /** @return Collection<int, User> user yang boleh menjadi PIC Picking List ini */
    public function calonPic(PickingList $picking): Collection
    {
        $picking->loadMissing('transfer');

        return User::with(['roles.permissions', 'permissions'])->orderBy('name')->get()
            ->filter(fn (User $orang) => $this->bolehJadiPic($orang, $picking))
            ->values();
    }

    private function bolehJadiPic(User $orang, PickingList $picking): bool
    {
        return $this->akses->canAccessWarehouse($orang, (int) $picking->gudang_id)
            || $this->akses->canAccessWarehouse($orang, (int) $picking->transfer->gudang_tujuan_id);
    }

    /**
     * Lot yang boleh diambil, terkunci, urut tanggal FIFO, kode lokasi, lalu waktu lot dibuat.
     *
     * @return Collection<int, StokLokasi>
     */
    private function lotCalon(int $gudangId, int $produkId, bool $kunci = true): Collection
    {
        return StokLokasi::with('lokasi')
            ->where('gudang_id', $gudangId)
            ->where('produk_id', $produkId)
            ->where('qty_sisa', '>', 0)
            ->whereHas('lokasi', fn ($q) => $q->where('is_active', true)->where('tipe', '<>', LokasiRak::TIPE_KARANTINA))
            ->orderBy('id')
            ->when($kunci, fn ($q) => $q->lockForUpdate())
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
        KunciNomor::ambil($awalan);
        $terakhir = PickingList::where('no_picking', 'like', $awalan.'%')->orderByDesc('no_picking')->value('no_picking');
        $urut = $terakhir ? (int) substr($terakhir, strlen($awalan)) + 1 : 1;

        return $awalan.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }
}
