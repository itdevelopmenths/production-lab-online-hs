<?php

namespace App\Console\Commands;

use App\Models\Gudang;
use App\Services\Lokasi\SaldoAwalLokasiService;
use Illuminate\Console\Command;

class RekonsiliasiLokasi extends Command
{
    protected $signature = 'stok:rekonsiliasi-lokasi';

    protected $description = 'Bandingkan saldo stok dengan jumlah per lokasi rak di gudang aktif (hanya melaporkan, tidak memperbaiki)';

    public function handle(SaldoAwalLokasiService $saldoAwal): int
    {
        $rows = [];

        foreach (Gudang::where('pakai_lokasi_rak', true)->orderBy('nama')->get(['id', 'nama']) as $gudang) {
            foreach ($saldoAwal->selisih($gudang->id) as $baris) {
                $rows[] = [$baris['sku'], $gudang->nama, $baris['stok_sistem'], $baris['saldo_rak'], $baris['selisih']];
            }
        }

        if ($rows === []) {
            $this->info('Semua saldo stok cocok dengan jumlah per lokasi rak.');

            return self::SUCCESS;
        }

        $this->error('Ditemukan '.count($rows).' selisih:');
        $this->table(['SKU', 'Gudang', 'Saldo', 'Di Rak', 'Selisih'], $rows);

        return self::FAILURE;
    }
}
