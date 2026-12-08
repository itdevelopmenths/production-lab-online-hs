<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderCetakRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $purchasing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
    }

    private function createPo(string $kategori = 'lokal', string $status = 'berjalan', bool $approved = true, array $override = []): PurchaseOrder
    {
        $po = PurchaseOrder::create(array_merge([
            'no_po' => 'PO-'.uniqid(),
            'supplier_id' => Supplier::where('kategori', $kategori)->firstOrFail()->id,
            'gudang_id' => Gudang::where('kode', 'GD-PUSAT')->firstOrFail()->id,
            'tanggal' => '2026-12-01',
            'skema_bayar' => 'cash',
            'status' => $status,
            'subtotal_produk' => 1000000,
            'grand_total' => 1000000,
            'created_by' => $this->purchasing->id,
        ], $override));

        if ($approved) {
            $this->addApproval($po, 1, $this->manager);
        }

        return $po->load(PurchaseOrder::relasiCetak());
    }

    private function addApproval(PurchaseOrder $po, int $putaran, User $pic): void
    {
        $po->stages()->create([
            'stage' => PoStage::STAGE_2,
            'urutan' => 3,
            'putaran' => $putaran,
            'status' => 'selesai',
            'waktu_mulai' => now()->subHours(2),
            'waktu_selesai' => now()->subHour(),
            'pic_user_id' => $pic->id,
        ]);
    }

    public function test_approved_local_po_can_be_printed(): void
    {
        $po = $this->createPo();

        $this->assertTrue($po->bisaDicetakPoLokal());
        $this->assertNull($po->alasanTidakBisaCetakPoLokal());
        $this->assertSame($this->manager->name, $po->approvalSelesai()->picUser->name);
    }

    public function test_import_supplier_po_cannot_be_printed(): void
    {
        $po = $this->createPo('impor');

        $this->assertFalse($po->bisaDicetakPoLokal());
        $this->assertSame('Cetak PO hanya tersedia untuk supplier lokal.', $po->alasanTidakBisaCetakPoLokal());
    }

    public function test_cancelled_po_cannot_be_printed(): void
    {
        $po = $this->createPo(status: 'dibatalkan');

        $this->assertSame('PO yang dibatalkan tidak dapat dicetak.', $po->alasanTidakBisaCetakPoLokal());
    }

    public function test_unapproved_po_cannot_be_printed(): void
    {
        $po = $this->createPo(approved: false);

        $this->assertSame('Belum ada catatan persetujuan Manager untuk PO ini.', $po->alasanTidakBisaCetakPoLokal());
    }

    public function test_latest_approval_round_wins(): void
    {
        $po = $this->createPo(approved: false);
        $this->addApproval($po, 1, $this->purchasing);
        $this->addApproval($po, 2, $this->manager);
        $po->load(PurchaseOrder::relasiCetak());

        $this->assertSame(2, $po->approvalSelesai()->putaran);
        $this->assertSame($this->manager->name, $po->approvalSelesai()->picUser->name);
    }

    public function test_term_of_payment_labels(): void
    {
        $this->assertSame('Cash', $this->createPo()->labelTermOfPayment());
        $this->assertSame('TOP 30 Hari', $this->createPo(override: ['skema_bayar' => 'tempo', 'tanggal_tempo' => '2026-12-31'])->labelTermOfPayment());
        $this->assertSame('Tempo', $this->createPo(override: ['skema_bayar' => 'tempo'])->labelTermOfPayment());
        $this->assertSame('Pelunasan', $this->createPo(override: ['skema_bayar' => 'pelunasan'])->labelTermOfPayment());

        $po = $this->createPo(override: ['skema_bayar' => 'termin']);
        foreach ([1, 2, 3] as $ke) {
            $po->termins()->create(['termin_ke' => $ke, 'tanggal_tempo' => '2026-12-31', 'nominal_tagihan' => 333333]);
        }
        $this->assertSame('Termin 3 kali', $po->load(PurchaseOrder::relasiCetak())->labelTermOfPayment());
    }

    public function test_item_qty_and_unit_price_use_purchase_unit(): void
    {
        $po = $this->createPo();
        $item = $po->items()->create([
            'produk_id' => Produk::bahan()->firstOrFail()->id,
            'qty' => 5000,
            'qty_satuan_beli' => 5,
            'satuan_beli' => 'drum',
            'faktor_konversi' => 1000,
            'harga_total' => 2500000,
            'hpp_per_satuan' => 500,
        ]);

        $this->assertSame(5.0, $item->qtyBeli());
        $this->assertSame(500000.0, $item->hargaSatuanBeli());
    }

    public function test_item_without_purchase_qty_falls_back_to_base_qty(): void
    {
        $po = $this->createPo();
        $item = $po->items()->create([
            'produk_id' => Produk::bahan()->firstOrFail()->id,
            'qty' => 100,
            'harga_total' => 1000000,
            'hpp_per_satuan' => 10000,
        ]);

        $this->assertSame(100.0, $item->qtyBeli());
        $this->assertSame(10000.0, $item->hargaSatuanBeli());

        $item->qty = 0;
        $item->qty_satuan_beli = 0;
        $this->assertSame(0.0, $item->hargaSatuanBeli());
    }
}
