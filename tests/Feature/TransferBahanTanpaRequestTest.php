<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\RequestService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferBahanTanpaRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $gudang;

    private User $operasional;

    private User $manager;

    private Gudang $pusat;

    private Gudang $ops;

    private Gudang $fulfillment;

    private Produk $bahan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->pusat = Gudang::where('tipe', 'bahan_baku')->firstOrFail();
        $this->ops = Gudang::where('tipe', 'operasional')->firstOrFail();
        $this->fulfillment = Gudang::where('tipe', 'fulfillment')->firstOrFail();
        $this->bahan = Produk::create(['sku' => 'RAW-TNR-01', 'nama' => 'Bahan Tanpa Request', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);

        app(StokService::class)->masuk($this->bahan->id, $this->pusat->id, 500, 'mutasi_manual', null, $this->manager->id);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $this->ops->id,
            'action' => 'ship',
            'items' => [['produk_id' => $this->bahan->id, 'qty_dikirim' => 40]],
        ], $override);
    }

    private function buatRequestDisetujui(): StockRequest
    {
        $service = app(RequestService::class);
        $request = $service->create([
            'jenis' => 'request_bahan',
            // Pada tabel requests: gudang_asal = pemohon, gudang_tujuan = pemasok.
            'gudang_asal_id' => $this->ops->id,
            'gudang_tujuan_id' => $this->pusat->id,
            'status' => 'diajukan',
            'items' => [['produk_id' => $this->bahan->id, 'qty_diminta' => 25]],
        ], $this->operasional);
        $service->approve($request, $this->manager);

        return $request->fresh();
    }

    public function test_gudang_kirim_bahan_ke_operasional_tanpa_request_lalu_diterima(): void
    {
        $this->actingAs($this->gudang)
            ->post(route('transfers.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $transfer = Transfer::with('items')->latest('created_at')->firstOrFail();
        $this->assertSame('pemenuhan_request_bahan', $transfer->jenis);
        $this->assertNull($transfer->request_id);
        $this->assertSame('dikirim', $transfer->status);
        $this->assertEqualsWithDelta(460, app(StokService::class)->saldo($this->bahan->id, $this->pusat->id), 0.001);

        $this->actingAs($this->operasional)
            ->post(route('transfers.receive', $transfer), ['items' => [[
                'id' => $transfer->items->first()->id, 'qty_baik' => 40, 'qty_rusak' => 0,
            ]]])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertSame('selesai', $transfer->fresh()->status);
        $this->assertEqualsWithDelta(40, app(StokService::class)->saldo($this->bahan->id, $this->ops->id), 0.001);
    }

    public function test_tanpa_request_tujuan_selain_operasional_ditolak(): void
    {
        $this->actingAs($this->gudang)
            ->post(route('transfers.store'), $this->payload(['gudang_tujuan_id' => $this->fulfillment->id]))
            ->assertSessionHasErrors('gudang_tujuan_id');

        $this->assertSame(0, Transfer::where('jenis', 'pemenuhan_request_bahan')->whereNull('request_id')->where('gudang_tujuan_id', $this->fulfillment->id)->count());
    }

    public function test_tanpa_request_item_tidak_boleh_menunjuk_item_request_lain(): void
    {
        $request = $this->buatRequestDisetujui();
        $itemRequest = $request->items()->firstOrFail();

        $this->actingAs($this->gudang)
            ->post(route('transfers.store'), $this->payload(['items' => [[
                'produk_id' => $this->bahan->id, 'qty_dikirim' => 5, 'request_item_id' => $itemRequest->id,
            ]]]))
            ->assertSessionHasNoErrors();

        $transfer = Transfer::with('items')->latest('created_at')->firstOrFail();
        $this->assertNull($transfer->items->first()->request_item_id);
        $this->assertSame('disetujui', $request->fresh()->status);
    }

    public function test_dengan_request_tetap_merujuk_request(): void
    {
        $request = $this->buatRequestDisetujui();

        $this->actingAs($this->gudang)
            ->post(route('transfers.store'), $this->payload([
                'request_id' => $request->id,
                'items' => [['produk_id' => $this->bahan->id, 'qty_dikirim' => 25, 'request_item_id' => $request->items()->value('id')]],
            ]))
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $transfer = Transfer::with('items')->latest('created_at')->firstOrFail();
        $this->assertSame($request->id, $transfer->request_id);
        $this->assertNotNull($transfer->items->first()->request_item_id);
        $this->assertSame('diproses', $request->fresh()->status);
    }

    public function test_form_menawarkan_request_sebagai_pilihan_opsional(): void
    {
        $request = $this->buatRequestDisetujui();

        $this->actingAs($this->gudang)
            ->get(route('transfers.create', ['jenis' => 'pemenuhan_request_bahan']))
            ->assertOk()
            ->assertSee('Referensi Request (Opsional)')
            ->assertSee('Tanpa Request')
            ->assertSee($request->no_request);

        $this->actingAs($this->gudang)
            ->get(route('transfers.create', ['request_id' => $request->id]))
            ->assertOk()
            ->assertSee('Referensi Request (Opsional)')
            ->assertSee('value="'.$request->id.'" selected', false);
    }
}
