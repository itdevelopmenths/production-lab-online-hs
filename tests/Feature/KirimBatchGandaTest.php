<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class KirimBatchGandaTest extends TestCase
{
    use RefreshDatabase;

    public function test_klik_ganda_kirim_ke_fulfillment_hanya_membuat_satu_transfer(): void
    {
        $this->seed();
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager);
        $ops = Gudang::where('tipe', 'operasional')->firstOrFail();
        $tujuan = Gudang::where('tipe', 'fulfillment')->firstOrFail();
        $batch = BatchProduksi::create([
            'no_batch' => 'BATCH-GANDA',
            'produk_id' => Produk::where('tipe', 'produk_jadi')->value('id')
                ?? Produk::create(['sku' => 'PJ-GANDA', 'nama' => 'Produk Jadi Uji', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true])->id,
            'qty_rencana' => 10,
            'qty_baik' => 10,
            'gudang_operasional_id' => $ops->id,
            'gudang_tujuan_rencana_id' => $tujuan->id,
            'status' => 'selesai',
            'tanggal' => now()->toDateString(),
            'created_by' => $manager->id,
        ]);

        // Meniru permintaan kedua yang menyimpan Transfer tepat setelah permintaan ini memeriksa "sudah ada".
        $sudah = false;
        DB::listen(function ($query) use (&$sudah, $batch, $ops, $tujuan, $manager) {
            if (! $sudah && str_contains($query->sql, 'from "transfers"') && str_contains($query->sql, 'referensi_batch_id')) {
                $sudah = true;
                DB::table('transfers')->insert([
                    'id' => (string) Str::uuid(),
                    'no_transaksi' => 'TRF-LAIN-0001',
                    'jenis' => 'kirim_produk_jadi',
                    'gudang_asal_id' => $ops->id,
                    'gudang_tujuan_id' => $tujuan->id,
                    'referensi_batch_id' => $batch->id,
                    'status' => 'draft',
                    'created_by' => $manager->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->post(route('batches.kirim', $batch))->assertSessionHas('info');

        $this->assertTrue($sudah);
        $this->assertSame(1, Transfer::where('referensi_batch_id', $batch->id)->count());
    }
}
