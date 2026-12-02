<?php

namespace Database\Seeders;

use App\Models\Gudang;
use App\Models\Produk;
use App\Services\StokService;
use Illuminate\Database\Seeder;

/**
 * Isi saldo awal bahan "Oil Bro" di Gudang Bahan Baku Pusat (GD-PUSAT).
 *
 *   php artisan db:seed --class=OilBroStokPusatSeeder
 *
 * Idempotent: dilewati jika saldo Oil Bro di GD-PUSAT sudah > 0.
 * Mutasi lewat StokService agar kartu stok konsisten.
 */
class OilBroStokPusatSeeder extends Seeder
{
    /** Saldo awal dalam ml. */
    private const QTY = 10000;

    public function run(StokService $stok): void
    {
        $gudang = Gudang::where('kode', 'GD-PUSAT')->first();
        $produk = Produk::where('nama', 'Oil Bro')->first();

        if (! $gudang || ! $produk) {
            $this->command?->error('Gudang GD-PUSAT atau produk "Oil Bro" belum ada. Jalankan db:seed dan ProductVarianBomSeeder dulu.');

            return;
        }

        if ($stok->saldo($produk->id, $gudang->id) > 0) {
            $this->command?->warn('Oil Bro di GD-PUSAT sudah punya stok, dilewati.');

            return;
        }

        $stok->masuk($produk->id, $gudang->id, self::QTY, 'mutasi_manual', null, 'Saldo awal');

        $this->command?->info('Oil Bro di '.$gudang->nama.' diisi '.number_format(self::QTY, 0, ',', '.').' '.$produk->satuan.'.');
    }
}
