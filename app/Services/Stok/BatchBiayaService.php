<?php

namespace App\Services\Stok;

use App\Models\AlokasiBahan;
use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Services\BahanTambahanService;
use App\Services\RekonsiliasiBahanService;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;

/**
 * Biaya batch produksi: HPP bahan dibekukan saat Release (alokasi_bahan.hpp_satuan),
 * lalu saat Selesai dijumlahkan dengan bahan tambahan dan dibagi ke output menjadi hpp_snapshot.
 */
class BatchBiayaService
{
    private const EPS = 0.00005;

    public function __construct(
        private readonly StokService $stok,
        private readonly BahanTambahanService $bahanTambahan,
        private readonly RekonsiliasiBahanService $rekonsiliasi,
    ) {}

    /** Bekukan HPP bahan tiap alokasi aktif (satu panggilan resolveHppMap). */
    public function simpanHppBahanSaatRelease(BatchProduksi $batch): void
    {
        $alokasi = $batch->alokasi()->where('status', 'aktif')->get();
        if ($alokasi->isEmpty()) {
            return;
        }

        $hppMap = $this->stok->resolveHppMap($alokasi->pluck('bahan_id')->map(fn ($id) => (int) $id)->unique()->values()->all());

        foreach ($alokasi as $alok) {
            AlokasiBahan::whereKey($alok->id)->update([
                'hpp_satuan' => round((float) ($hppMap[(int) $alok->bahan_id] ?? 0), 4),
            ]);
        }
    }

    /**
     * @param  array<string,float|int>  $qtyBaikPerOutput  [id output => qty baik]. Kunci yang bukan id output
     *                                                     dianggap output tunggal virtual (produk & qty rencana batch).
     */
    public function hitung(BatchProduksi $batch, array $qtyBaikPerOutput): HasilBiayaBatch
    {
        $alokasi = $batch->alokasi()->where('status', '!=', 'dibatalkan')->get();
        $tambahan = $this->bahanTambahan->diterima($batch);

        // HPP hanya menanggung bahan Terpakai: Loss dan Kembali dikeluarkan dari bahan tambahan dulu, lalu resep.
        $tidakTerpakai = $this->rekonsiliasi->tidakTerpakai($batch);
        foreach ($tambahan as $bahanId => $qty) {
            $potong = min($qty, $tidakTerpakai[$bahanId] ?? 0.0);
            $tambahan[$bahanId] = $qty - $potong;
            if ($potong > 0) {
                $tidakTerpakai[$bahanId] -= $potong;
            }
        }
        $outputs = $batch->outputs()->get()->keyBy('id');

        // Deskripsi tiap output yang dihitung: key => [produk_id, qty_rencana, qty_baik].
        $daftar = [];
        foreach ($qtyBaikPerOutput as $key => $qtyBaik) {
            $output = $outputs->get($key);
            $daftar[(string) $key] = [
                'produk_id' => (int) ($output?->produk_id ?? $batch->produk_id),
                'qty_rencana' => (float) ($output?->qty_rencana ?? $batch->qty_rencana),
                'qty_baik' => (float) $qtyBaik,
            ];
        }

        $bomLines = Bom::whereIn('produk_jadi_id', collect($daftar)->pluck('produk_id')->unique()->values()->all())
            ->get(['produk_jadi_id', 'bahan_id', 'qty_per_unit']);

        $bahanIds = $alokasi->pluck('bahan_id')
            ->merge(array_keys($tambahan))
            ->merge($bomLines->pluck('bahan_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $hppSaatIni = $bahanIds === [] ? [] : $this->stok->resolveHppMap($bahanIds);

        $lengkap = true;
        $estimasi = false;
        $hppAlokasiPerBahan = [];

        $biayaResep = 0.0;
        foreach ($alokasi as $alok) {
            $bahanId = (int) $alok->bahan_id;
            $qty = (float) $alok->getRawOriginal('qty_dialokasikan');
            $potong = min($qty, $tidakTerpakai[$bahanId] ?? 0.0);
            if ($potong > 0) {
                $qty -= $potong;
                $tidakTerpakai[$bahanId] -= $potong;
            }
            if ($alok->hpp_satuan !== null) {
                $hpp = (float) $alok->hpp_satuan;
                $hppAlokasiPerBahan[$bahanId] ??= $hpp;
            } else {
                $hpp = (float) ($hppSaatIni[$bahanId] ?? 0);
                $estimasi = true;
            }
            if ($qty > 0 && $hpp <= 0) {
                $lengkap = false;
            }
            $biayaResep += $qty * $hpp;
        }

        $biayaTambahan = 0.0;
        foreach ($tambahan as $bahanId => $qty) {
            $hpp = (float) ($hppSaatIni[$bahanId] ?? 0);
            if ($qty > 0 && $hpp <= 0) {
                $lengkap = false;
            }
            $biayaTambahan += $qty * $hpp;
        }

        $biayaResep = round($biayaResep, 4);
        $biayaTambahan = round($biayaTambahan, 4);

        // Bobot pembagian: qty rencana output × Σ(qty_per_unit BOM × HPP bahan).
        $biayaBomPerUnit = [];
        foreach ($bomLines as $line) {
            $bahanId = (int) $line->bahan_id;
            $hpp = (float) ($hppAlokasiPerBahan[$bahanId] ?? $hppSaatIni[$bahanId] ?? 0);
            $biayaBomPerUnit[(int) $line->produk_jadi_id] = ($biayaBomPerUnit[(int) $line->produk_jadi_id] ?? 0.0)
                + (float) $line->qty_per_unit * $hpp;
        }

        $layak = array_filter($daftar, fn (array $o) => $o['qty_baik'] > self::EPS);
        $bobot = [];
        foreach ($layak as $key => $o) {
            $bobot[$key] = $o['qty_rencana'] * ($biayaBomPerUnit[$o['produk_id']] ?? 0.0);
        }
        if (array_sum($bobot) <= self::EPS) {
            foreach ($layak as $key => $o) {
                $bobot[$key] = max($o['qty_rencana'], 0.0) ?: 1.0;
            }
        }
        $totalBobot = array_sum($bobot);
        $total = $biayaResep + $biayaTambahan;
        // Ada hasil baik tetapi tanpa biaya sama sekali: HPP pasti belum benar.
        if ($total <= 0 && array_sum(array_column($daftar, 'qty_baik')) > 0) {
            $lengkap = false;
        }

        $snapshot = [];
        foreach ($daftar as $key => $o) {
            $snapshot[$key] = isset($layak[$key]) && $totalBobot > 0
                ? round(($total * $bobot[$key] / $totalBobot) / $o['qty_baik'], 4)
                : null;
        }

        return new HasilBiayaBatch($biayaResep, $biayaTambahan, $lengkap, $estimasi, $snapshot);
    }

    /**
     * Batch release lama yang alokasinya belum punya hpp_satuan: isi dari HPP saat ini dan tandai estimasi.
     *
     * @return int jumlah batch yang diperbarui
     */
    public function backfillBatchRelease(): int
    {
        return DB::transaction(function () {
            $batches = BatchProduksi::query()
                ->where('status', 'release')
                ->whereHas('alokasi', fn ($q) => $q->whereNull('hpp_satuan')->where('status', '!=', 'dibatalkan'))
                ->with(['alokasi' => fn ($q) => $q->whereNull('hpp_satuan')->where('status', '!=', 'dibatalkan')])
                ->get();

            if ($batches->isEmpty()) {
                return 0;
            }

            $bahanIds = $batches->flatMap(fn ($b) => $b->alokasi->pluck('bahan_id'))
                ->map(fn ($id) => (int) $id)->unique()->values()->all();
            $hppMap = $this->stok->resolveHppMap($bahanIds);

            foreach ($batches as $batch) {
                foreach ($batch->alokasi as $alok) {
                    AlokasiBahan::whereKey($alok->id)->update([
                        'hpp_satuan' => round((float) ($hppMap[(int) $alok->bahan_id] ?? 0), 4),
                    ]);
                }
                BatchProduksi::whereKey($batch->id)->update(['biaya_estimasi' => true]);
            }

            return $batches->count();
        });
    }
}
