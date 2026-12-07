<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\StokService;
use Database\Seeders\UjiOpnameBatchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Menjaga data uji manual validasi bahan tahap Release & Issue tetap sesuai skenarionya. */
class UjiOpnameBatchSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(UjiOpnameBatchSeeder::class);
    }

    private function batch(string $skenario): BatchProduksi
    {
        return BatchProduksi::where('no_batch', 'like', "UJI-{$skenario}-%")->where('status', 'rencana')->firstOrFail();
    }

    private function saldo(string $sku, string $kodeGudang): float
    {
        return app(StokService::class)->saldo(
            Produk::where('sku', $sku)->value('id'),
            Gudang::where('kode', $kodeGudang)->value('id')
        );
    }

    private function sebagai(string $role): self
    {
        return $this->actingAs(User::where('email', "{$role}@heavenscent.id")->firstOrFail());
    }

    public function test_skenario_a_stoknya_pas_dan_skenario_b_sudah_kurang_satu_bahan(): void
    {
        $this->assertSame([], $this->batch('A')->kekuranganBahan());

        $kurang = $this->batch('B')->kekuranganBahan();
        $this->assertCount(1, $kurang);
        $this->assertEqualsWithDelta(50, array_values($kurang)[0]['short'], 0.0001);

        $this->assertEqualsWithDelta(5000, $this->saldo('UJI-A-ALK', 'GD-PUSAT'), 0.0001);
    }

    public function test_dijalankan_ulang_memberi_ronde_baru_dengan_stok_kembali_seperti_awal(): void
    {
        $lama = $this->batch('A');
        app(StokService::class)->setAbsolut($lama->alokasi->first()->bahan_id, $lama->gudang_operasional_id, 7);

        $this->seed(UjiOpnameBatchSeeder::class);

        $this->assertSame('dibatalkan', $lama->fresh()->status);
        $this->assertNotSame($lama->no_batch, $this->batch('A')->no_batch);
        $this->assertSame(2, BatchProduksi::where('status', 'rencana')->where('no_batch', 'like', 'UJI-%')->count());
        $this->assertEqualsWithDelta(1000, $this->saldo('UJI-A-ALK', 'GD-OPS'), 0.0001);
    }

    public function test_alur_manual_release_opname_request_transfer_sampai_selesai(): void
    {
        $batch = $this->batch('A');
        $alkohol = Produk::where('sku', 'UJI-A-ALK')->firstOrFail();
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();

        $this->sebagai('operasional')->post(route('batches.release', $batch))->assertSessionHas('success');

        $items = $batch->alokasi()->get()->map(fn ($a) => [
            'bahan_id' => $a->bahan_id,
            'pemakaian_aktual' => $a->bahan_id === $alkohol->id ? 1010 : (float) $a->qty_dialokasikan,
            'alasan' => $a->bahan_id === $alkohol->id ? 'penguapan' : null,
            'keterangan' => $a->bahan_id === $alkohol->id ? '10 ml menguap' : null,
        ])->all();
        $this->sebagai('operasional')->post(route('batches.opname', $batch), ['items' => $items])
            ->assertSessionHas('success');
        $this->assertSame(0, StockRequest::where('referensi_batch_id', $batch->id)->count());
        $this->sebagai('operasional')->post(route('batches.adjust-bahan', $batch), [
            'alasan' => 'penguapan', 'catatan' => '10 ml menguap', 'items' => [['bahan_id' => $alkohol->id, 'qty' => 10]],
        ])->assertSessionHasNoErrors();
        $request = StockRequest::with('items')->where('referensi_batch_id', $batch->id)->firstOrFail();

        $selesai = fn () => $this->sebagai('operasional')->post(route('batches.complete', $batch), ['qty_baik' => 10, 'qty_rusak' => 0]);
        $selesai()->assertSessionHas('error');

        $this->sebagai('manager')->post(route('requests.approve', $request))->assertSessionHas('success');

        $this->sebagai('gudang')->post(route('transfers.store'), [
            'request_id' => $request->id,
            'gudang_asal_id' => $pusat->id,
            'gudang_tujuan_id' => $ops->id,
            'action' => 'ship',
            'items' => [['produk_id' => $alkohol->id, 'request_item_id' => $request->items->first()->id, 'qty_dikirim' => 10]],
        ])->assertSessionHas('success');
        $transfer = Transfer::with('items')->where('request_id', $request->id)->firstOrFail();

        // Sedang di jalan: batch masih terkunci.
        $selesai()->assertSessionHas('error');

        $this->sebagai('operasional')->post(route('transfers.receive', $transfer), [
            'items' => [['id' => $transfer->items->first()->id, 'qty_baik' => 10, 'qty_rusak' => 0]],
        ])->assertSessionHas('success');

        $selesai()->assertSessionHas('success');
        $this->assertSame('selesai', $batch->fresh()->status);
        $this->assertEqualsWithDelta(0, $this->saldo('UJI-A-ALK', 'GD-OPS'), 0.0001);
    }
}
