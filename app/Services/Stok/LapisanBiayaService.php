<?php

namespace App\Services\Stok;

use App\Models\KartuStok;
use App\Models\StokLapisan;
use App\Models\StokLapisanPemakaian;
use App\Services\StokService;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Lapisan biaya FIFO produk jadi per gudang (stok_lapisan + stok_lapisan_pemakaian).
 *
 * Dipanggil dari StokService::post di dalam transaksi & kunci baris `stok` yang sama,
 * sehingga galat di sini membatalkan mutasi stok sekaligus. Invarian: Σ qty_sisa lapisan
 * sebuah gudang = saldo `stok` gudang itu (bila saldo ≥ 0), dan qty_sisa tidak pernah negatif.
 */
class LapisanBiayaService
{
    /** Toleransi pembanding qty/hpp (data disimpan 4 desimal). */
    private const EPS = 0.00005;

    /**
     * Catat lapisan untuk mutasi masuk. $saldoSebelum = saldo `stok` sebelum mutasi ini;
     * bila negatif, qty masuk lebih dulu menutup defisit dan hanya kelebihannya menjadi lapisan.
     */
    public function catatMasuk(KartuStok $kartu, float $saldoSebelum, ?LapisanKonteks $konteks = null): void
    {
        if ($konteks !== null && $konteks->jenis !== LapisanKonteks::BATCH) {
            throw new LogicException("Konteks lapisan '{$konteks->jenis}' untuk mutasi masuk belum didukung.");
        }

        $produkId = (int) $kartu->produk_id;
        $gudangId = (int) $kartu->gudang_id;

        $defisit = max(0.0, -$saldoSebelum);
        $qtyLapisan = round($this->qtyKartu($kartu) - $defisit, 4);
        if ($qtyLapisan <= self::EPS) {
            return;
        }

        if ($konteks !== null) {
            $hpp = (float) $konteks->hppSnapshot;
        } else {
            $hpp = $this->rataTertimbangGudang($produkId, $gudangId)
                ?? (float) (app(StokService::class)->resolveHppMap([$produkId])[$produkId] ?? 0.0);
        }

        StokLapisan::create([
            'produk_id' => $produkId,
            'gudang_id' => $gudangId,
            'batch_id' => $konteks?->batchId,
            'sumber' => $konteks !== null ? 'batch' : 'penyesuaian',
            'tanggal_produksi' => $konteks?->tanggalProduksi ?? now()->toDateString(),
            'qty_awal' => $qtyLapisan,
            'qty_sisa' => $qtyLapisan,
            'hpp_satuan' => round($hpp, 4),
        ]);
    }

    /**
     * Konsumsi lapisan gudang secara FIFO untuk mutasi keluar. Qty yang tidak tertutup lapisan
     * (gudang boleh negatif / data lama) dicatat sebagai pemakaian tanpa lapisan untuk rekonsiliasi.
     */
    public function catatKeluar(KartuStok $kartu, ?LapisanKonteks $konteks = null): void
    {
        if ($konteks !== null && $konteks->jenis !== LapisanKonteks::TRANSFER_KIRIM) {
            throw new LogicException("Konteks lapisan '{$konteks->jenis}' untuk mutasi keluar belum didukung.");
        }

        $transferItemId = $konteks?->transferItemId;
        $sisa = $this->qtyKartu($kartu);

        $lapisanList = StokLapisan::query()
            ->where('produk_id', $kartu->produk_id)
            ->where('gudang_id', $kartu->gudang_id)
            ->where('qty_sisa', '>', 0)
            ->fifo()
            ->lockForUpdate()
            ->get();

        foreach ($lapisanList as $lapisan) {
            if ($sisa <= self::EPS) {
                break;
            }

            $tersedia = round((float) $lapisan->qty_sisa, 4);
            $ambil = round(min($sisa, $tersedia), 4);
            if ($ambil <= self::EPS) {
                continue;
            }

            $lapisan->qty_sisa = max(0.0, round($tersedia - $ambil, 4));
            $lapisan->save();

            $this->tulisPemakaian($kartu, $lapisan->id, $ambil, (float) $lapisan->hpp_satuan, $transferItemId);
            $sisa = round($sisa - $ambil, 4);
        }

        if ($sisa > self::EPS) {
            $this->tulisPemakaian($kartu, null, $sisa, null, $transferItemId);
        }
    }

    /**
     * HPP Acuan = rata-rata tertimbang sisa lapisan di gudang terpilih (null = semua gudang).
     * Null bila total sisa 0.
     *
     * @param  array<int>|null  $gudangIds
     */
    public function hppAcuan(int $produkId, ?array $gudangIds): ?float
    {
        $row = $this->querySisa($produkId, $gudangIds)
            ->selectRaw('SUM(qty_sisa * hpp_satuan) as nilai, SUM(qty_sisa) as qty')
            ->first();

        $qty = (float) ($row->qty ?? 0);
        if ($qty <= self::EPS) {
            return null;
        }

        return round((float) $row->nilai / $qty, 4);
    }

    /**
     * Total qty_sisa lapisan produk di gudang terpilih (null = semua gudang).
     *
     * @param  array<int>|null  $gudangIds
     */
    public function totalSisa(int $produkId, ?array $gudangIds): float
    {
        return round((float) $this->querySisa($produkId, $gudangIds)->sum('qty_sisa'), 4);
    }

    public function rataTertimbangGudang(int $produkId, int $gudangId): ?float
    {
        return $this->hppAcuan($produkId, [$gudangId]);
    }

    /**
     * @param  array<int>|null  $gudangIds
     */
    private function querySisa(int $produkId, ?array $gudangIds): Builder
    {
        $query = StokLapisan::query()
            ->where('produk_id', $produkId)
            ->where('qty_sisa', '>', 0);

        if ($gudangIds !== null) {
            $query->whereIn('gudang_id', $gudangIds);
        }

        return $query;
    }

    private function tulisPemakaian(KartuStok $kartu, ?int $lapisanId, float $qty, ?float $hpp, ?string $transferItemId): void
    {
        StokLapisanPemakaian::create([
            'lapisan_id' => $lapisanId,
            'kartu_stok_id' => $kartu->id,
            'qty' => round($qty, 4),
            'hpp_satuan' => $hpp === null ? null : round($hpp, 4),
            'transfer_item_id' => $transferItemId,
        ]);
    }

    /** Qty mentah kartu (cast model `decimal:2` dilewati agar presisi 4 desimal tetap terjaga). */
    private function qtyKartu(KartuStok $kartu): float
    {
        return round((float) $kartu->getAttributes()['qty'], 4);
    }
}
