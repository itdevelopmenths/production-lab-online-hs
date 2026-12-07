<?php

namespace Database\Seeders;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Data uji manual validasi bahan di tahap Release & Issue (bukan bagian DatabaseSeeder).
 *
 *   php artisan db:seed --class=UjiOpnameBatchSeeder
 *
 * Skenario A (UJI-A-n): stok Gudang Operasional pas. Release, lalu isi pemakaian aktual alkohol 1010 (menguap):
 *                       Simpan, lalu buat Request 10 ml lewat Penyesuaian Bahan; batch terkunci sampai bahan diterima.
 * Skenario B (UJI-B-n): alkohol kurang 50 ml, tombol Release terkunci sejak awal.
 *
 * Aman dijalankan berulang: batch uji Rencana lama dibatalkan, stok bahan uji dikembalikan, batch baru dibuat.
 * Hanya menyentuh produk ber-SKU "UJI-". Butuh db:seed dasar (gudang & user).
 */
class UjiOpnameBatchSeeder extends Seeder
{
    private const QTY_BATCH = 10;

    private const STOK_PUSAT = 5000;

    /** bahan => [sku, nama, qty_per_unit BOM, stok awal Gudang Operasional] */
    private const SKENARIO = [
        'A' => [
            ['UJI-A-ALK', '[UJI] Alkohol A', 100, 1000],
            ['UJI-A-BBT', '[UJI] Bibit Parfum A', 20, 200],
        ],
        'B' => [
            ['UJI-B-ALK', '[UJI] Alkohol B', 50, 450],
            ['UJI-B-FIX', '[UJI] Fixative B', 10, 100],
        ],
    ];

    public function run(StokService $stok): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Seeder data uji tidak boleh dijalankan di production.');

            return;
        }

        $ops = Gudang::where('kode', 'GD-OPS')->first();
        $pusat = Gudang::where('kode', 'GD-PUSAT')->first();
        $tujuan = Gudang::where('kode', 'FF-PUSAT')->first();
        $creator = User::where('email', 'operasional@heavenscent.id')->first();

        if (! $ops || ! $pusat || ! $creator) {
            $this->command?->error('Gudang GD-OPS/GD-PUSAT atau user operasional belum ada. Jalankan db:seed dulu.');

            return;
        }

        Auth::setUser($creator);

        DB::transaction(function () use ($stok, $ops, $pusat, $tujuan, $creator) {
            $this->batalkanRondeLama();

            foreach (self::SKENARIO as $skenario => $daftarBahan) {
                $produk = Produk::firstOrCreate(
                    ['sku' => "UJI-{$skenario}-PJ"],
                    ['nama' => "[UJI] Parfum Skenario {$skenario} 50ml", 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]
                );

                $ronde = BatchProduksi::where('no_batch', 'like', "UJI-{$skenario}-%")->count() + 1;
                $batch = BatchProduksi::create([
                    'no_batch' => "UJI-{$skenario}-{$ronde}",
                    'produk_id' => $produk->id,
                    'qty_rencana' => self::QTY_BATCH,
                    'gudang_operasional_id' => $ops->id,
                    'gudang_tujuan_rencana_id' => $tujuan?->id,
                    'status' => 'rencana',
                    'tanggal' => now()->toDateString(),
                    'created_by' => $creator->id,
                ]);
                $batch->outputs()->create(['produk_id' => $produk->id, 'qty_rencana' => self::QTY_BATCH]);

                foreach ($daftarBahan as [$sku, $nama, $perUnit, $stokOps]) {
                    $bahan = Produk::firstOrCreate(
                        ['sku' => $sku],
                        ['nama' => $nama, 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]
                    );
                    Bom::updateOrCreate(
                        ['produk_jadi_id' => $produk->id, 'bahan_id' => $bahan->id],
                        ['qty_per_unit' => $perUnit]
                    );
                    $batch->alokasi()->create([
                        'bahan_id' => $bahan->id,
                        'qty_dialokasikan' => $perUnit * self::QTY_BATCH,
                        'status' => 'aktif',
                    ]);

                    $stok->setAbsolut($bahan->id, $ops->id, $stokOps, "Data uji {$batch->no_batch}");
                    $stok->setAbsolut($bahan->id, $pusat->id, self::STOK_PUSAT, "Data uji {$batch->no_batch}");
                }

                $this->command?->info("Batch {$batch->no_batch} siap (status Rencana).");
            }
        });
    }

    private function batalkanRondeLama(): void
    {
        $lama = BatchProduksi::where('no_batch', 'like', 'UJI-%')->where('status', 'rencana')->get();

        foreach ($lama as $batch) {
            $batch->alokasi()->where('status', 'aktif')->update(['status' => 'dibatalkan']);
            $batch->update(['status' => 'dibatalkan']);
        }
    }
}
