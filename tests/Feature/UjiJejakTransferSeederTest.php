<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\User;
use App\Services\JejakBahanService;
use App\Services\RekonsiliasiBahanService;
use Database\Seeders\UjiJejakTransferSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Menjaga data uji manual "transfer tertaut ke batch" tetap sesuai skenarionya. */
class UjiJejakTransferSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function batch(): BatchProduksi
    {
        return BatchProduksi::where('no_batch', 'like', 'UJI-T-%')->latest('no_batch')->firstOrFail();
    }

    /** @return array{0: object, 1: object} baris rekonsiliasi dan jejak satu bahan */
    private function bahan(string $sku): array
    {
        $id = Produk::where('sku', $sku)->value('id');
        $baris = app(RekonsiliasiBahanService::class)->baris($this->batch());

        return [$baris->get($id), app(JejakBahanService::class)->perBahan($this->batch(), $baris)->get($id)];
    }

    public function test_kasus_digenapkan_tambahan_perjalanan_rusak_dan_po_supplier(): void
    {
        Gudang::where('kode', 'GD-PUSAT')->update(['pakai_lokasi_rak' => true]);
        $this->seed(UjiJejakTransferSeeder::class);

        $this->assertSame('release', $this->batch()->status);

        [$baris, $alkohol] = $this->bahan('UJI-T-ALK');
        $this->assertSame([460.0, 500.0, 40.0, 50.0], [$baris->resep, $alkohol->diterima, $alkohol->lebih, $baris->tambahan]);
        $awal = $alkohol->transfers->firstWhere('tambahan', false);
        $this->assertSame([460.0, 500.0], [$awal->qty_diminta, $awal->qty_dikirim]);
        $this->assertCount(1, $awal->evidence);

        [, $bibit] = $this->bahan('UJI-T-BBT');
        $this->assertSame([200.0, 0.0], [$bibit->diterima, $bibit->lebih]);
        $this->assertSame(['selesai', 'dikirim'], $bibit->transfers->pluck('status')->all());

        [, $botol] = $this->bahan('UJI-T-BTL');
        $this->assertSame([97.0, 7.0], [$botol->diterima, $botol->lebih]);
        $this->assertSame(3.0, $botol->transfers[0]->qty_rusak);
        $this->assertSame('[UJI] PT Aroma Nusantara', $botol->transfers[0]->asal[0]->supplier);

        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager)->get(route('batches.show', $this->batch()))->assertOk();
        $this->actingAs($manager)->get(route('purchasing.show', $botol->transfers[0]->asal[0]->po_id))->assertOk();
    }

    public function test_tanpa_rak_dan_dijalankan_ulang_tetap_jalan(): void
    {
        $this->seed(UjiJejakTransferSeeder::class);
        $pertama = $this->batch()->no_batch;
        $this->seed(UjiJejakTransferSeeder::class);

        $this->assertNotSame($pertama, $this->batch()->no_batch);
        $this->assertSame('release', $this->batch()->status);
        [, $botol] = $this->bahan('UJI-T-BTL');
        $this->assertCount(0, $botol->transfers[0]->asal);
    }
}
