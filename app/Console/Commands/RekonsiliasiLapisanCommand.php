<?php

namespace App\Console\Commands;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\StokLapisanPemakaian;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RekonsiliasiLapisanCommand extends Command
{
    /** Toleransi karena stok.qty_saat_ini 2 desimal sedangkan lapisan 4 desimal. */
    private const TOLERANSI = 0.01;

    protected $signature = 'stok:rekonsiliasi-lapisan';

    protected $description = 'Bandingkan saldo stok produk jadi dengan total sisa lapisan FIFO per gudang (hanya melaporkan, tidak memperbaiki)';

    public function handle(): int
    {
        $saldo = DB::table('stok')
            ->join('produk', 'produk.id', '=', 'stok.produk_id')
            ->where('produk.tipe', 'produk_jadi')
            ->select('stok.produk_id', 'stok.gudang_id', 'stok.qty_saat_ini')
            ->get();

        $lapisan = StokLapisan::query()
            ->select('produk_id', 'gudang_id', DB::raw('SUM(qty_sisa) as total_sisa'))
            ->groupBy('produk_id', 'gudang_id')
            ->get();

        $pasangan = [];
        foreach ($saldo as $row) {
            $key = $row->produk_id.'|'.$row->gudang_id;
            $pasangan[$key] = [
                'produk_id' => (int) $row->produk_id,
                'gudang_id' => (int) $row->gudang_id,
                'saldo' => max((float) $row->qty_saat_ini, 0.0),
                'lapisan' => 0.0,
            ];
        }
        foreach ($lapisan as $row) {
            $key = $row->produk_id.'|'.$row->gudang_id;
            $pasangan[$key] ??= [
                'produk_id' => (int) $row->produk_id,
                'gudang_id' => (int) $row->gudang_id,
                'saldo' => 0.0,
                'lapisan' => 0.0,
            ];
            $pasangan[$key]['lapisan'] = (float) $row->total_sisa;
        }

        $selisih = array_filter(
            $pasangan,
            fn (array $p) => abs($p['saldo'] - $p['lapisan']) >= self::TOLERANSI
        );

        // Total sepanjang riwayat: tidak berkurang walau stok sudah kembali cocok.
        $tanpaLapisan = StokLapisanPemakaian::query()
            ->whereNull('lapisan_id')
            ->whereNull('dipulihkan_pada')
            ->count();

        $this->info('Rekonsiliasi lapisan FIFO vs saldo stok produk jadi');
        $this->line('Pasangan (produk, gudang) diperiksa: '.count($pasangan));

        if ($selisih !== []) {
            $skuMap = Produk::whereIn('id', array_unique(array_column($selisih, 'produk_id')))
                ->pluck('sku', 'id');
            $gudangMap = Gudang::whereIn('id', array_unique(array_column($selisih, 'gudang_id')))
                ->pluck('nama', 'id');

            $rows = array_map(fn (array $p) => [
                $skuMap[$p['produk_id']] ?? $p['produk_id'],
                $gudangMap[$p['gudang_id']] ?? $p['gudang_id'],
                $this->fmt($p['saldo']),
                $this->fmt($p['lapisan']),
                $this->fmt($p['saldo'] - $p['lapisan']),
            ], array_values($selisih));

            $this->error('Ditemukan '.count($selisih).' selisih:');
            $this->table(['SKU', 'Gudang', 'Saldo', 'Σ Lapisan', 'Selisih'], $rows);
        } else {
            $this->info('Semua saldo cocok dengan total lapisan.');
        }

        $this->line('Riwayat (kumulatif, tidak berkurang): pemakaian tanpa lapisan yang tidak dipulihkan: '.$tanpaLapisan);

        return $selisih === [] ? self::SUCCESS : self::FAILURE;
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.') ?: '0';
    }
}
