<?php

namespace Tests\Feature\Lokasi;

use App\Models\BarangDatang;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\PoStage;
use App\Models\PurchaseOrder;
use App\Models\StokLokasi;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Purchasing\PurchasingStageService;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PenerimaanKeRakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    private User $manager;

    private User $gudangUser;

    private PurchasingStageService $stages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->gudangUser = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->stages = app(PurchasingStageService::class);
    }

    private function buatPo(array $override = []): PurchaseOrder
    {
        $po = PurchaseOrder::create(array_merge([
            'no_po' => 'PO-'.uniqid(),
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'gudang_id' => $this->pusat->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'tempo',
            'status' => 'berjalan',
            'subtotal_produk' => 10000,
            'grand_total' => 10000,
            'created_by' => $this->gudangUser->id,
        ], $override));

        $po->items()->create(['produk_id' => $this->botol->id, 'qty' => 100, 'harga_total' => 10000, 'hpp_per_satuan' => 100]);

        return $po->load('items');
    }

    private function poAtUnloading(): PurchaseOrder
    {
        $po = $this->buatPo(['stage_aktif' => PoStage::STAGE_7]);
        $po->stages()->create(['stage' => PoStage::STAGE_7, 'urutan' => 7, 'putaran' => 1, 'status' => 'berjalan', 'waktu_mulai' => now()->subHours(2)]);

        return $po;
    }

    private function terima(PurchaseOrder $po, float $fisik, array $rincian): BarangDatang
    {
        return $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$po->items[0]->id => ['qty_fisik' => $fisik, 'rincian' => array_map(
                fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => 'catatan gudang'], $rincian
            )]],
        ]);
    }

    private function transfer(string $asal, string $tujuan, string $status, float $qty): Transfer
    {
        $transfer = Transfer::create([
            'no_transaksi' => 'TRF-'.uniqid(),
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => Gudang::where('kode', $asal)->value('id'),
            'gudang_tujuan_id' => Gudang::where('kode', $tujuan)->value('id'),
            'status' => $status,
            'created_by' => $this->gudangUser->id,
        ]);
        $transfer->items()->create(['produk_id' => $this->botol->id, 'qty_dikirim' => $qty, 'qty_rusak' => 0]);

        return $transfer->load('items');
    }

    private function assertRakSamaDenganStok(): void
    {
        $this->assertEquals(app(StokService::class)->saldo($this->botol->id, $this->pusat->id), $this->saldoRak());
    }

    public function test_input_sistem_po_membuat_lot_di_rcv_dan_rusak_dikurangi_dari_lot_itu(): void
    {
        $po = $this->poAtUnloading();
        $bardat = $this->terima($po, 100, [['rusak', 5]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $lot = StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail();
        $this->assertSame('barang_datang_item', $lot->sumber_tipe);
        $this->assertSame($bardat->fresh()->tanggal_terima->toDateString(), $lot->tanggal_fifo->toDateString());
        $this->assertEquals(95, $lot->qty_sisa);
        $this->assertRakSamaDenganStok();
    }

    public function test_free_dan_rusak_masuk_ke_satu_lot_rcv(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 115, [['free', 20], ['rusak', 5]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertEquals(115, StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail()->qty_sisa);
        $this->assertSame(1, KartuStok::where('referensi_id', $po->id)->where('is_free', true)->count());
        $this->assertRakSamaDenganStok();
    }

    public function test_penerimaan_jalur_lama_membuat_lot_di_rcv(): void
    {
        $po = $this->buatPo(['status' => 'dikirim_ke_gudang']);

        $this->post(route('purchasing.receive', $po), [
            'tanggal_terima' => now()->subDay()->toDateString(),
            'kondisi' => 'baik',
            'items' => [['po_item_id' => $po->items[0]->id, 'qty_diterima' => 100]],
        ])->assertSessionHasNoErrors();

        $lot = StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail();
        $this->assertEquals(100, $lot->qty_sisa);
        $this->assertSame(now()->subDay()->toDateString(), $lot->tanggal_fifo->toDateString());
        $this->assertRakSamaDenganStok();
    }

    public function test_terima_transfer_masuk_hanya_qty_baik_ke_rcv(): void
    {
        $transfer = $this->transfer('GD-OPS', 'GD-PUSAT', 'dikirim', 210);

        app(TransferService::class)->receive($transfer, ['items' => [
            ['id' => $transfer->items[0]->id, 'qty_baik' => 200, 'qty_rusak' => 10, 'keterangan_rusak' => 'pecah'],
        ]], $this->manager);

        $this->assertEquals(200, StokLokasi::where('lokasi_id', $this->rcv->id)->where('sumber_tipe', 'transfer_item')->sum('qty_sisa'));
        $this->assertRakSamaDenganStok();
    }

    public function test_batal_transfer_terkirim_mengembalikan_lot_asal(): void
    {
        $lot = $this->isi($this->binA, 100);
        $transfer = $this->transfer('GD-PUSAT', 'GD-OPS', 'dikirim', 40);
        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 40, 'transfer', $transfer->id, lokasi: LokasiKonteks::dariLot([$lot->id => 40]));

        app(TransferService::class)->cancel($transfer, $this->manager, 'salah kirim');

        $this->assertEquals(100, $lot->fresh()->qty_sisa);
        $this->assertRakSamaDenganStok();
    }

    public function test_kirim_transfer_barang_rak_ditolak_sampai_ada_picking_list(): void
    {
        $this->isi($this->binA, 100);
        $transfer = $this->transfer('GD-PUSAT', 'GD-OPS', 'draft', 40);

        try {
            app(TransferService::class)->ship($transfer, $this->manager);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertSame('draft', $transfer->fresh()->status);
            $this->assertEquals(100, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        }
    }
}
