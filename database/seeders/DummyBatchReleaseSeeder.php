<?php

namespace Database\Seeders;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\Stok;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Data dummy Batch Produksi berstatus "release" untuk demo/QA (bukan bagian DatabaseSeeder).
 *
 *   php artisan db:seed --class=DummyBatchReleaseSeeder
 *
 * Meniru alur BatchController::store + release:
 *  1. batch rencana + output + alokasi bahan dari BOM,
 *  2. stok bahan di gudang operasional ditambah bila kurang (via StokService::masuk),
 *  3. release: stok keluar per alokasi (StokService::keluar), alokasi "dilepas", status "release".
 *
 * Idempotent: berhenti jika sudah ada kartu stok issue berpenanda "[DUMMY]".
 * Butuh produk jadi ber-BOM (ProductVarianBomSeeder) dan gudang/user dasar (db:seed).
 */
class DummyBatchReleaseSeeder extends Seeder
{
    private const MARK = '[DUMMY]';

    private const JUMLAH_BATCH = 3;

    public function run(StokService $stok): void
    {
        if (KartuStok::where('referensi_tipe', 'batch_produksi')->where('catatan', 'like', self::MARK.'%')->exists()) {
            $this->command?->warn('Data dummy batch release sudah ada, dilewati.');

            return;
        }

        $ops = Gudang::where('kode', 'GD-OPS')->first();
        $tujuan = Gudang::where('kode', 'FF-PUSAT')->first();
        $creator = User::where('email', 'operasional@heavenscent.id')->first();

        if (! $ops || ! $tujuan || ! $creator) {
            $this->command?->error('Gudang GD-OPS/FF-PUSAT atau user operasional belum ada. Jalankan db:seed dulu.');

            return;
        }

        $produkJadi = Produk::with('bom')
            ->where('tipe', 'produk_jadi')
            ->has('bom')
            ->orderBy('sku')
            ->limit(self::JUMLAH_BATCH)
            ->get();

        if ($produkJadi->isEmpty()) {
            $this->command?->error('Tidak ada produk jadi ber-BOM. Jalankan ProductVarianBomSeeder dulu.');

            return;
        }

        Auth::setUser($creator);
        mt_srand(20261128);

        foreach ($produkJadi as $i => $produk) {
            DB::transaction(function () use ($stok, $produk, $ops, $tujuan, $creator, $i) {
                $qty = (float) (mt_rand(2, 10) * 50);

                $batch = BatchProduksi::create([
                    'no_batch' => $this->nextNo(),
                    'produk_id' => $produk->id,
                    'qty_rencana' => $qty,
                    'gudang_operasional_id' => $ops->id,
                    'gudang_tujuan_rencana_id' => $tujuan->id,
                    'status' => 'rencana',
                    'tanggal' => now()->subDays(3 - min($i, 2))->toDateString(),
                    'created_by' => $creator->id,
                ]);

                $batch->outputs()->create([
                    'produk_id' => $produk->id,
                    'qty_rencana' => $qty,
                    'catatan' => self::MARK.' Output dummy',
                ]);

                foreach ($produk->bom as $bomItem) {
                    $batch->alokasi()->create([
                        'bahan_id' => $bomItem->bahan_id,
                        'qty_dialokasikan' => (float) $bomItem->qty_per_unit * $qty,
                        'status' => 'aktif',
                    ]);
                }

                // Pastikan stok operasional cukup agar release tidak gagal (stok tidak boleh minus).
                foreach ($batch->alokasi as $alok) {
                    $tersedia = (float) Stok::where('gudang_id', $ops->id)
                        ->where('produk_id', $alok->bahan_id)
                        ->value('qty_saat_ini');
                    $kurang = (float) $alok->qty_dialokasikan - $tersedia;
                    if ($kurang > 0) {
                        $stok->masuk(
                            $alok->bahan_id, $ops->id, ceil($kurang * 1.2),
                            'mutasi_manual', null, self::MARK.' Saldo awal untuk '.$batch->no_batch,
                            now()->subDays(5)
                        );
                    }
                }

                // Release & Issue (sama dengan BatchController::release).
                $totalBahan = 0;
                foreach ($batch->alokasi()->where('status', 'aktif')->get() as $alok) {
                    $stok->keluar(
                        $alok->bahan_id, $ops->id, (float) $alok->qty_dialokasikan,
                        'batch_produksi', $batch->id, self::MARK." Issue {$batch->no_batch}"
                    );
                    $alok->update(['status' => 'dilepas']);
                    $totalBahan++;
                }
                $batch->update(['status' => 'release']);

                $batch->recordAudit(
                    event: 'release',
                    actionTitle: "Pelepasan & Issue bahan baku Batch {$batch->no_batch} dari {$ops->nama}",
                    customChanges: ['status' => ['rencana', 'release']],
                    metadata: [
                        'total_bahan_diissue' => $totalBahan,
                        'gudang_operasional' => $ops->nama,
                    ]
                );

                $this->command?->info("Batch {$batch->no_batch} ({$produk->sku} x {$qty}) → release, {$totalBahan} bahan di-issue.");
            });
        }
    }

    /** Sama dengan BatchController::nextNo: B-{tahun}-{urut 4 digit}. */
    private function nextNo(): string
    {
        $year = now()->year;
        $prefix = "B-{$year}-";

        $last = BatchProduksi::where('no_batch', 'like', $prefix.'%')
            ->orderByDesc('no_batch')
            ->value('no_batch');

        $seq = ($last && preg_match('/-(\d+)$/', $last, $m)) ? ((int) $m[1]) + 1 : 1;

        while (BatchProduksi::where('no_batch', sprintf('B-%d-%04d', $year, $seq))->exists()) {
            $seq++;
        }

        return sprintf('B-%d-%04d', $year, $seq);
    }
}
