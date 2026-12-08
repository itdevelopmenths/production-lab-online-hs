<?php

namespace App\Services\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\KartuStok;
use App\Models\LokasiRak;
use App\Models\MutasiLokasi;
use App\Models\StokLokasi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu-satunya penulis lot saat stok berubah. Dipanggil StokService::post
 * di dalam transaksi yang sama dengan baris stok dan kartu stok.
 */
class LokasiService
{
    public function __construct(private readonly CadanganService $cadangan) {}

    /** Aturan rak berlaku hanya bila gudang berlokasi DAN kategori barang dicatat di rak. */
    public function berlaku(int $produkId, int $gudangId): bool
    {
        return DB::table('gudang')->where('id', $gudangId)->where('pakai_lokasi_rak', true)->exists()
            && DB::table('produk')
                ->join('kategori', 'kategori.id', '=', 'produk.kategori_id')
                ->where('produk.id', $produkId)
                ->where('kategori.dicatat_di_rak', true)
                ->exists();
    }

    public function areaPenerimaan(int $gudangId): LokasiRak
    {
        return LokasiRak::firstOrCreate(
            ['gudang_id' => $gudangId, 'kode' => LokasiRak::KODE_PENERIMAAN],
            ['tipe' => LokasiRak::TIPE_PENERIMAAN, 'is_active' => true],
        );
    }

    public function catat(KartuStok $kartu, ?LokasiKonteks $konteks): void
    {
        $masuk = $kartu->tipe === 'in';

        if (! $konteks || in_array($konteks->jenis, LokasiKonteks::ARAH_MASUK, true) !== $masuk) {
            $sku = DB::table('produk')->where('id', $kartu->produk_id)->value('sku');

            $gudang = DB::table('gudang')->where('id', $kartu->gudang_id)->value('nama');
            $proses = ucwords(str_replace('_', ' ', (string) $kartu->referensi_tipe));

            // Mutasi Manual selalu membawa lokasi; mutasi_manual tanpa lokasi berarti Stock Opname.
            throw new LokasiException(! $konteks && $kartu->referensi_tipe === 'mutasi_manual'
                ? "Barang {$sku} dicatat per rak di {$gudang}, jadi tidak bisa lewat Stock Opname. Pakai Mutasi Manual dan pilih lokasinya."
                : "Barang {$sku} dicatat per rak di {$gudang}. Proses {$proses} belum bisa memilih lokasi rak, jadi stok tidak diubah. Hubungi admin.");
        }

        $qty = round((float) $kartu->qty, 2);

        match ($konteks->jenis) {
            LokasiKonteks::MASUK => $this->masukkan($kartu, $this->lokasiAktif($konteks->lokasiId, (int) $kartu->gudang_id), $konteks->tanggalFifo, $konteks->sumberTipe, $konteks->sumberId, $qty),
            LokasiKonteks::PENERIMAAN => $this->masukkan($kartu, $this->areaPenerimaan((int) $kartu->gudang_id), $konteks->tanggalFifo, $konteks->sumberTipe, $konteks->sumberId, $qty),
            LokasiKonteks::BATAL_TRANSFER => $this->kembalikan($kartu, $konteks, $qty),
            LokasiKonteks::DARI_LOKASI => $this->keluarkanFifo($kartu, $this->lot($kartu)->where('lokasi_id', $konteks->lokasiId), $qty),
            LokasiKonteks::DARI_SUMBER => $this->keluarkanFifo($kartu, $this->lot($kartu)
                ->where('lokasi_id', $this->areaPenerimaan((int) $kartu->gudang_id)->id)
                ->where('sumber_tipe', $konteks->sumberTipe)
                ->where('sumber_id', $konteks->sumberId), $qty),
            LokasiKonteks::DARI_LOT => $this->keluarkanLot($kartu, $konteks->ambil, $qty),
        };
    }

    /**
     * Pindah / penempatan: stok gudang, tanggal FIFO, dan asal lot tidak berubah.
     *
     * @param  array<int, array{lokasi_id: int|string, qty: float|int|string}>  $tujuan
     */
    public function pindah(int $stokLokasiId, array $tujuan, ?string $catatan = null, bool $bolehKeRcv = false): void
    {
        DB::transaction(function () use ($stokLokasiId, $tujuan, $catatan, $bolehKeRcv) {
            $lot = StokLokasi::lockForUpdate()->find($stokLokasiId)
                ?? throw new LokasiException('Lot asal tidak ditemukan.');

            if (! DB::table('gudang')->where('id', $lot->gudang_id)->where('pakai_lokasi_rak', true)->exists()) {
                throw new LokasiException('Gudang ini belum memakai lokasi rak.');
            }

            $qty = array_map(fn (array $baris) => round((float) $baris['qty'], 2), $tujuan);
            $total = round(array_sum($qty), 2);

            if ($qty === [] || min($qty) <= 0) {
                throw new LokasiException('Isi lokasi tujuan dengan qty lebih dari 0.');
            }
            if ($total > $lot->qty_sisa) {
                throw new LokasiException("Qty pindah ({$total}) melebihi isi lot ({$lot->qty_sisa}).");
            }
            $this->pastikanBebas($lot, $total, $this->cadangan->perLot([$lot->id]));

            $kelompok = (string) Str::uuid();
            $tanggalFifo = $lot->tanggal_fifo->toDateString();

            foreach ($tujuan as $i => $baris) {
                $ke = $this->lokasiAktif((int) $baris['lokasi_id'], $lot->gudang_id);

                if ($ke->id === $lot->lokasi_id) {
                    throw new LokasiException('Lokasi tujuan harus berbeda dari lokasi asal.');
                }
                if ($ke->areaPenerimaan() && ! $bolehKeRcv) {
                    throw new LokasiException('Barang tidak dapat dikembalikan ke Area Penerimaan.');
                }

                $this->tambahLot($ke, $lot->produk_id, $tanggalFifo, $lot->sumber_tipe, $lot->sumber_id, $qty[$i]);

                MutasiLokasi::create([
                    'waktu' => now(),
                    'tanggal' => now()->toDateString(),
                    'gudang_id' => $lot->gudang_id,
                    'produk_id' => $lot->produk_id,
                    'jenis' => 'pindah',
                    'dari_lokasi_id' => $lot->lokasi_id,
                    'ke_lokasi_id' => $ke->id,
                    'qty' => $qty[$i],
                    'tanggal_fifo' => $tanggalFifo,
                    'sumber_tipe' => $lot->sumber_tipe,
                    'sumber_id' => $lot->sumber_id,
                    'referensi_tipe' => 'penempatan',
                    'kelompok_id' => $kelompok,
                    'catatan' => $catatan,
                    'created_by' => auth()->id(),
                ]);
            }

            $lot->qty_sisa = round($lot->qty_sisa - $total, 2);
            $lot->save();
        });
    }

    private function lokasiAktif(?int $lokasiId, int $gudangId): LokasiRak
    {
        $lokasi = LokasiRak::where('gudang_id', $gudangId)->where('is_active', true)->find($lokasiId);

        return $lokasi ?? throw new LokasiException('Lokasi tidak ditemukan atau tidak aktif di gudang ini.');
    }

    private function lot(KartuStok $kartu)
    {
        return StokLokasi::where('gudang_id', $kartu->gudang_id)->where('produk_id', $kartu->produk_id);
    }

    private function masukkan(KartuStok $kartu, LokasiRak $lokasi, string $tanggalFifo, string $sumberTipe, string $sumberId, float $qty, ?string $referensiTipe = null): void
    {
        $this->tambahLot($lokasi, (int) $kartu->produk_id, $tanggalFifo, $sumberTipe, $sumberId, $qty);

        $this->tulisMutasi($kartu, 'masuk', null, $lokasi->id, $tanggalFifo, $sumberTipe, $sumberId, $qty, $referensiTipe);
    }

    private function tambahLot(LokasiRak $lokasi, int $produkId, string $tanggalFifo, string $sumberTipe, string $sumberId, float $qty): void
    {
        $identitas = [
            'lokasi_id' => $lokasi->id,
            'produk_id' => $produkId,
            'sumber_tipe' => $sumberTipe,
            'sumber_id' => $sumberId,
        ];

        $lot = StokLokasi::where($identitas)->whereDate('tanggal_fifo', $tanggalFifo)->lockForUpdate()->first()
            ?? new StokLokasi($identitas + ['gudang_id' => $lokasi->gudang_id, 'tanggal_fifo' => $tanggalFifo, 'qty_sisa' => 0]);

        // Lot kosong yang terisi lagi dihitung umurnya dari sekarang, bukan dari pertama kali barisnya dibuat.
        if ($lot->exists && $lot->qty_sisa <= 0) {
            $lot->created_at = now();
        }

        $lot->qty_sisa = round($lot->qty_sisa + $qty, 2);
        $lot->save();
    }

    private function keluarkanFifo(KartuStok $kartu, $query, float $qty): void
    {
        // Dikunci urut id, baru diurutkan FIFO.
        $lots = $query->where('qty_sisa', '>', 0)->orderBy('id')->lockForUpdate()->get()
            ->sortBy(fn (StokLokasi $lot) => [$lot->tanggal_fifo->toDateString(), $lot->id])
            ->values();

        $dicadangkan = $this->cadangan->perLot($lots->pluck('id')->all());

        $sisa = $qty;
        foreach ($lots as $lot) {
            if ($sisa <= 0) {
                break;
            }
            $ambil = min(round($lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0), 2), $sisa);
            if ($ambil <= 0) {
                continue;
            }
            $this->kurangiLot($kartu, $lot, $ambil);
            $sisa = round($sisa - $ambil, 2);
        }

        if ($sisa > 0) {
            $penahan = $dicadangkan ? $this->cadangan->nomorPenahan(array_keys($dicadangkan)) : '';

            throw new LokasiException('Stok di lokasi tidak cukup untuk dikeluarkan.'
                .($penahan ? " Sebagian dicadangkan {$penahan}." : ''));
        }
    }

    /** @param array<int, float> $ambil */
    private function keluarkanLot(KartuStok $kartu, array $ambil, float $qty): void
    {
        if (abs(array_sum($ambil) - $qty) >= 0.005) {
            throw new LokasiException('Jumlah qty yang diambil dari lot tidak sama dengan qty keluar.');
        }

        $lots = $this->lot($kartu)->whereIn('id', array_keys($ambil))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $dicadangkan = $this->cadangan->perLot($lots->keys()->all());

        foreach ($ambil as $lotId => $jumlah) {
            $jumlah = round((float) $jumlah, 2);
            $lot = $lots->get($lotId);

            if (! $lot || $jumlah <= 0 || $jumlah > $lot->qty_sisa) {
                throw new LokasiException('Qty ambil melebihi isi lot, atau lot tidak ditemukan di gudang ini.');
            }
            $this->pastikanBebas($lot, $jumlah, $dicadangkan);

            $this->kurangiLot($kartu, $lot, $jumlah);
        }
    }

    /**
     * Qty yang dicadangkan Picking List tidak boleh dipindah atau diambil dokumen lain.
     *
     * @param  array<int, float>  $dicadangkan
     */
    private function pastikanBebas(StokLokasi $lot, float $qty, array $dicadangkan): void
    {
        $bebas = round($lot->qty_sisa - ($dicadangkan[$lot->id] ?? 0), 2);

        if ($qty > $bebas) {
            throw new LokasiException("Hanya {$bebas} yang bebas di lot ini; sisanya dicadangkan {$this->cadangan->nomorPenahan([$lot->id])}.");
        }
    }

    private function kurangiLot(KartuStok $kartu, StokLokasi $lot, float $qty): void
    {
        $lot->qty_sisa = round($lot->qty_sisa - $qty, 2);
        $lot->save();

        $this->tulisMutasi($kartu, 'keluar', $lot->lokasi_id, null, $lot->tanggal_fifo->toDateString(), $lot->sumber_tipe, $lot->sumber_id, $qty);
    }

    /**
     * Batal transfer: kembalikan ke lot asal menurut mutasi keluar transfer itu.
     * Pengembalian selalu memakan baris keluar berurutan, jadi baris yang sudah
     * dikembalikan (oleh item sebelumnya) cukup dilewati sebesar totalnya.
     */
    private function kembalikan(KartuStok $kartu, LokasiKonteks $konteks, float $qty): void
    {
        $riwayat = fn (string $tipe): Collection => MutasiLokasi::with('dariLokasi')
            ->where('referensi_tipe', $tipe)
            ->where('referensi_id', $kartu->referensi_id)
            ->where('gudang_id', $kartu->gudang_id)
            ->where('produk_id', $kartu->produk_id)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        $sudah = (float) $riwayat('transfer_batal')->sum('qty');
        $sisa = $qty;

        foreach ($riwayat('transfer')->where('jenis', 'keluar') as $baris) {
            if ($sisa <= 0) {
                break;
            }
            if ($sudah >= $baris->qty) {
                $sudah = round($sudah - $baris->qty, 2);

                continue;
            }

            $ambil = min(round($baris->qty - $sudah, 2), $sisa);
            $sudah = 0;
            $lokasi = $baris->dariLokasi->is_active ? $baris->dariLokasi : $this->areaPenerimaan((int) $kartu->gudang_id);

            $this->masukkan($kartu, $lokasi, $baris->tanggal_fifo->toDateString(), $baris->sumber_tipe, (string) $baris->sumber_id, $ambil, 'transfer_batal');
            $sisa = round($sisa - $ambil, 2);
        }

        // Dikirim sebelum gudang memakai rak: tidak ada lot asal.
        if ($sisa > 0) {
            $this->masukkan($kartu, $this->areaPenerimaan((int) $kartu->gudang_id), now()->toDateString(), $konteks->sumberTipe, $konteks->sumberId, $sisa, 'transfer_batal');
        }
    }

    private function tulisMutasi(KartuStok $kartu, string $jenis, ?int $dari, ?int $ke, string $tanggalFifo, string $sumberTipe, string $sumberId, float $qty, ?string $referensiTipe = null): void
    {
        MutasiLokasi::create([
            'waktu' => now(),
            'tanggal' => $kartu->tanggal,
            'gudang_id' => $kartu->gudang_id,
            'produk_id' => $kartu->produk_id,
            'jenis' => $jenis,
            'dari_lokasi_id' => $dari,
            'ke_lokasi_id' => $ke,
            'qty' => $qty,
            'tanggal_fifo' => $tanggalFifo,
            'sumber_tipe' => $sumberTipe,
            'sumber_id' => $sumberId,
            'referensi_tipe' => $referensiTipe ?? $kartu->referensi_tipe,
            'referensi_id' => $kartu->referensi_id,
            'kartu_stok_id' => $kartu->id,
            'catatan' => $kartu->catatan,
            'created_by' => auth()->id(),
        ]);
    }
}
