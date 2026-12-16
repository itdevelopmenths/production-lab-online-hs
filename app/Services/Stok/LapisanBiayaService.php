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
        $didukung = [LapisanKonteks::BATCH, LapisanKonteks::TRANSFER_TERIMA, LapisanKonteks::TRANSFER_BATAL];
        if ($konteks !== null && ! in_array($konteks->jenis, $didukung, true)) {
            throw new LogicException("Konteks lapisan '{$konteks->jenis}' tidak didukung untuk mutasi masuk.");
        }

        $produkId = (int) $kartu->produk_id;
        $gudangId = (int) $kartu->gudang_id;

        $defisit = max(0.0, -$saldoSebelum);
        $qtyLapisan = round($this->qtyKartu($kartu) - $defisit, 4);

        if ($konteks?->jenis === LapisanKonteks::TRANSFER_BATAL) {
            // Pemakaian ditandai dipulihkan walaupun seluruh qty hanya menutup defisit.
            $this->pulihkanTransfer($kartu, $konteks, $qtyLapisan);

            return;
        }

        if ($qtyLapisan <= self::EPS) {
            return;
        }

        if ($konteks?->jenis === LapisanKonteks::TRANSFER_TERIMA) {
            $this->terimaTransfer($kartu, $konteks, $qtyLapisan);

            return;
        }

        if ($konteks !== null) {
            $hpp = (float) $konteks->hppSnapshot;
        } else {
            // Harga yang diisi di Mutasi Manual / Stok Awal didahulukan daripada rata-rata lapisan.
            $hpp = $kartu->hpp_satuan !== null
                ? (float) $kartu->hpp_satuan
                : $this->rataTertimbangGudang($produkId, $gudangId)
                    ?? (float) (app(StokService::class)->resolveHppMap([$produkId])[$produkId] ?? 0.0);
        }

        $sumber = match (true) {
            $konteks !== null => 'batch',
            $kartu->referensi_tipe === 'stok_awal' => 'saldo_awal',
            default => 'penyesuaian',
        };

        StokLapisan::create([
            'produk_id' => $produkId,
            'gudang_id' => $gudangId,
            'batch_id' => $konteks?->batchId,
            'sumber' => $sumber,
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
            throw new LogicException("Konteks lapisan '{$konteks->jenis}' tidak didukung untuk mutasi keluar.");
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

    /**
     * Terima transfer: lapisan baru di gudang tujuan dari pemakaian item itu saat kirim, membawa
     * batch, HPP, dan tanggal produksi asal. Qty diskalakan (qty masuk ÷ qty dikirim) sehingga biaya
     * unit rusak hilang bersama unitnya; lapisan terakhir mengambil sisa pembulatan agar Σ persis
     * $qtyLapisan. Pemakaian tanpa lapisan diabaikan. Tanpa pemakaian berlapis sama sekali (transfer
     * In Transit sebelum rilis, atau kirim tanpa gudang asal): satu lapisan saldo_awal HPP BOM.
     */
    private function terimaTransfer(KartuStok $kartu, LapisanKonteks $konteks, float $qtyLapisan): void
    {
        $pemakaian = StokLapisanPemakaian::query()
            ->with('lapisan')
            ->where('transfer_item_id', $konteks->transferItemId)
            ->whereNull('dipulihkan_pada')
            ->orderBy('id')
            ->get();

        $berlapis = $pemakaian->filter(fn (StokLapisanPemakaian $p) => $p->lapisan !== null)->values();
        if ($berlapis->isEmpty()) {
            $this->buatSaldoAwal($kartu, $qtyLapisan);

            return;
        }

        // 2 desimal, sama dengan qty yang dikeluarkan StokService saat kirim.
        $qtyDikirim = round((float) $konteks->qtyDikirim, 2);
        if ($qtyDikirim <= self::EPS) {
            $qtyDikirim = (float) $pemakaian->sum('qty');
        }
        $faktor = $qtyLapisan / $qtyDikirim;

        $porsi = $berlapis->map(fn (StokLapisanPemakaian $p) => round((float) $p->qty * $faktor, 4))->all();

        // Lapisan terakhir mengambil sisa pembulatan; bila sisa negatif melebihi porsinya, mundur ke sebelumnya.
        $selisih = round($qtyLapisan - array_sum($porsi), 4);
        for ($i = count($porsi) - 1; $i >= 0 && abs($selisih) > self::EPS; $i--) {
            $baru = max(0.0, round($porsi[$i] + $selisih, 4));
            $selisih = round($selisih - ($baru - $porsi[$i]), 4);
            $porsi[$i] = $baru;
        }

        foreach ($berlapis as $i => $p) {
            if ($porsi[$i] <= self::EPS) {
                continue;
            }

            StokLapisan::create([
                'produk_id' => (int) $kartu->produk_id,
                'gudang_id' => (int) $kartu->gudang_id,
                'batch_id' => $p->lapisan->batch_id,
                'sumber' => 'transfer',
                'tanggal_produksi' => $p->lapisan->tanggal_produksi->toDateString(),
                'qty_awal' => $porsi[$i],
                'qty_sisa' => $porsi[$i],
                'hpp_satuan' => round((float) $p->lapisan->hpp_satuan, 4),
            ]);
        }
    }

    /**
     * Batal transfer saat In Transit: kembalikan qty tiap pemakaian ke qty_sisa lapisan asalnya
     * (dikunci), dibatasi $qtyLapisan agar invarian lapisan = saldo terjaga. Pemakaian ditandai
     * `dipulihkan_pada` sehingga tidak dihitung ulang (terima berikutnya, riwayat keluar).
     * Qty yang tidak tertutup pemakaian berlapis menjadi lapisan saldo_awal HPP BOM.
     */
    private function pulihkanTransfer(KartuStok $kartu, LapisanKonteks $konteks, float $qtyLapisan): void
    {
        $pemakaian = StokLapisanPemakaian::query()
            ->where('transfer_item_id', $konteks->transferItemId)
            ->whereNull('dipulihkan_pada')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $lapisanIds = $pemakaian->pluck('lapisan_id')->filter()->unique()->values()->all();
        $lapisanMap = $lapisanIds === []
            ? collect()
            : StokLapisan::query()->whereIn('id', $lapisanIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $sisa = max(0.0, $qtyLapisan);
        foreach ($pemakaian as $p) {
            $lapisan = $p->lapisan_id !== null ? $lapisanMap->get($p->lapisan_id) : null;
            if ($lapisan === null || $sisa <= self::EPS) {
                continue;
            }

            $kembali = round(min((float) $p->qty, $sisa), 4);
            $lapisan->qty_sisa = round((float) $lapisan->qty_sisa + $kembali, 4);
            $lapisan->save();
            $sisa = round($sisa - $kembali, 4);
        }

        if ($pemakaian->isNotEmpty()) {
            StokLapisanPemakaian::query()->whereKey($pemakaian->modelKeys())->update(['dipulihkan_pada' => now()]);
        }

        if ($sisa > self::EPS) {
            $this->buatSaldoAwal($kartu, $sisa);
        }
    }

    /** Lapisan saldo_awal di gudang kartu dengan HPP BOM saat ini (resolveHppMap). */
    private function buatSaldoAwal(KartuStok $kartu, float $qty): void
    {
        $produkId = (int) $kartu->produk_id;
        $hpp = (float) (app(StokService::class)->resolveHppMap([$produkId])[$produkId] ?? 0.0);
        $qty = round($qty, 4);

        StokLapisan::create([
            'produk_id' => $produkId,
            'gudang_id' => (int) $kartu->gudang_id,
            'batch_id' => null,
            'sumber' => 'saldo_awal',
            'tanggal_produksi' => now()->toDateString(),
            'qty_awal' => $qty,
            'qty_sisa' => $qty,
            'hpp_satuan' => round($hpp, 4),
        ]);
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
