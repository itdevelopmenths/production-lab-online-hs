<?php

namespace App\Services\Stok;

use App\Models\StokLapisan;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Backfill data: tambal selisih antara stok produk jadi dan total sisa lapisan FIFO
 * dengan lapisan `saldo_awal`. Tidak lewat StokService (tanpa kartu stok, stok tidak berubah).
 */
class SaldoAwalLapisanService
{
    /** Selisih di bawah ini dianggap pembulatan (stok 2 dp vs lapisan 4 dp), bukan selisih nyata. */
    private const EPS = 0.0001;

    public function __construct(private readonly StokService $stok) {}

    /** @return int jumlah lapisan saldo awal yang dibuat */
    public function jalankan(): int
    {
        return DB::transaction(function () {
            $stokRows = DB::table('stok as s')
                ->join('produk as p', 'p.id', '=', 's.produk_id')
                ->where('p.tipe', 'produk_jadi')
                ->where('s.qty_saat_ini', '>', 0)
                ->get(['s.produk_id', 's.gudang_id', 's.qty_saat_ini']);

            if ($stokRows->isEmpty()) {
                return 0;
            }

            // Satu agregasi: Σ qty_sisa lapisan per (produk, gudang) untuk produk jadi.
            $sisa = [];
            $sums = DB::table('stok_lapisan as l')
                ->join('produk as p', 'p.id', '=', 'l.produk_id')
                ->where('p.tipe', 'produk_jadi')
                ->groupBy('l.produk_id', 'l.gudang_id')
                ->get(['l.produk_id', 'l.gudang_id', DB::raw('SUM(l.qty_sisa) as total')]);
            foreach ($sums as $row) {
                $sisa[$row->produk_id.'|'.$row->gudang_id] = (float) $row->total;
            }

            $tambal = [];
            foreach ($stokRows as $row) {
                $selisih = round((float) $row->qty_saat_ini - ($sisa[$row->produk_id.'|'.$row->gudang_id] ?? 0.0), 4);
                if ($selisih > self::EPS) {
                    $tambal[] = [(int) $row->produk_id, (int) $row->gudang_id, $selisih];
                }
            }

            if ($tambal === []) {
                return 0;
            }

            $hppMap = $this->stok->resolveHppMap(array_values(array_unique(array_column($tambal, 0))));
            $hariIni = now()->toDateString();

            $hppNol = [];
            foreach ($tambal as [$produkId, $gudangId, $selisih]) {
                $hpp = round((float) ($hppMap[$produkId] ?? 0), 4);
                if ($hpp <= 0) {
                    $hppNol[] = "produk_id={$produkId} gudang_id={$gudangId} qty={$selisih}";
                }

                StokLapisan::create([
                    'produk_id' => $produkId,
                    'gudang_id' => $gudangId,
                    'batch_id' => null,
                    'sumber' => 'saldo_awal',
                    'tanggal_produksi' => $hariIni,
                    'qty_awal' => $selisih,
                    'qty_sisa' => $selisih,
                    'hpp_satuan' => $hpp,
                ]);
            }

            // Lapisan tetap dibuat (Σ lapisan harus sama dengan stok); HPP nol perlu dikoreksi manual.
            if ($hppNol !== []) {
                Log::warning(
                    'Saldo awal lapisan: '.count($hppNol).' lapisan dibuat dengan HPP 0 karena HPP produk tidak dapat ditentukan. Periksa dan koreksi: '.implode('; ', $hppNol)
                );
            }

            return count($tambal);
        });
    }
}
