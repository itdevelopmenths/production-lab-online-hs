<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\BarangDatangRincian;
use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchasingStageService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class BarangRusakPenerimaanPoTest extends TestCase
{
    use RefreshDatabase;

    private User $gudangUser;

    private Gudang $gudang;

    private PurchasingStageService $stages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->gudangUser = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->stages = app(PurchasingStageService::class);
    }

    /** PO di stage Unloading: tiap barang dipesan 100 dengan total Rp 10.000 (HPP Rp 100). */
    private function poAtUnloading(int $jumlahBarang = 1): PurchaseOrder
    {
        $po = PurchaseOrder::create([
            'no_po' => 'PO-'.uniqid(),
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'gudang_id' => $this->gudang->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'tempo',
            'status' => 'berjalan',
            'stage_aktif' => PoStage::STAGE_7,
            'subtotal_produk' => 10000 * $jumlahBarang,
            'grand_total' => 10000 * $jumlahBarang,
            'created_by' => $this->gudangUser->id,
        ]);

        foreach (Produk::bahan()->active()->take($jumlahBarang)->get() as $produk) {
            $po->items()->create(['produk_id' => $produk->id, 'qty' => 100, 'harga_total' => 10000, 'hpp_per_satuan' => 100]);
        }

        $po->stages()->create([
            'stage' => PoStage::STAGE_7,
            'urutan' => 7,
            'putaran' => 1,
            'status' => 'berjalan',
            'waktu_mulai' => now()->subHours(2),
        ]);

        return $po->load('items');
    }

    private function terima(PurchaseOrder $po, float $fisik, array $rincian): BarangDatang
    {
        return $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$po->items[0]->id => ['qty_fisik' => $fisik, 'rincian' => array_map(
                fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => $r[2] ?? 'catatan gudang'], $rincian
            )]],
        ]);
    }

    public function test_hanya_rusak_susut_reject_dari_penerimaan_terposting(): void
    {
        $po = $this->poAtUnloading();
        // fisik 85: rusak 5 + susut 3 + reject 2 + kurang kirim 5
        $this->terima($po, 85, [['rusak', 5], ['susut', 3], ['reject', 2], ['kurang_kirim', 5]]);

        $this->assertCount(0, $this->laporan());
        $this->assertCount(0, $this->logPo($po));
        $this->assertEquals(0.0, $this->rusakPurchasing());

        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $laporan = $this->laporan();
        $this->assertCount(1, $laporan);
        $this->assertEquals(10.0, $laporan[0]->total_rusak);
        $this->assertCount(1, $laporan[0]->details);
        $this->assertEquals(100.0, $laporan[0]->total_dikirim);

        $log = $this->logPo($po);
        $this->assertCount(1, $log);
        $this->assertEquals(10.0, $log->first()->qty_rusak);

        $this->assertEquals(10.0, $this->rusakPurchasing());
    }

    public function test_kurang_kirim_saja_tidak_masuk_barang_rusak(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 90, [['kurang_kirim', 10]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertCount(0, $this->laporan());
        $this->assertCount(0, $this->logPo($po));
        $this->assertEquals(0.0, $this->rusakPurchasing());
    }

    public function test_pembagi_loss_rate_memuat_barang_baik_dan_loss_terposting(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 190, [['free', 100], ['rusak', 10]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertEquals(200.0, $this->laporan()[0]->total_dikirim);
        $this->assertEquals(200.0, $this->analitik()['total_qty_dikirim']);
    }

    public function test_pembagi_loss_rate_penerimaan_lama_tidak_berubah(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 90, [['rusak', 10]]);
        BarangDatangRincian::query()->delete();
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertEquals(100.0, $this->laporan()[0]->total_dikirim);
        $this->assertEquals(100.0, $this->analitik()['total_qty_dikirim']);
    }

    public function test_keterangan_hanya_memuat_catatan_rusak_susut_reject(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 85, [
            ['rusak', 5, 'botol pecah'], ['susut', 3, 'menguap'], ['reject', 2, 'gagal qc'],
            ['kurang_kirim', 10, 'supplier kurang'], ['free', 5, 'bonus supplier'],
        ]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $harapan = 'Rusak 5: botol pecah; Susut / Penguapan 3: menguap; Reject QC 2: gagal qc';
        $this->assertSame($harapan, $this->laporan()[0]->details[0]->keterangan);
        $this->assertSame($harapan, $this->logPo($po)->first()->keterangan);
    }

    public function test_keterangan_penerimaan_lama_memakai_keterangan_selisih(): void
    {
        $po = $this->poAtUnloading();
        $item = $this->terima($po, 90, [['rusak', 10]])->items()->firstOrFail();
        BarangDatangRincian::query()->delete();
        $item->update(['keterangan_selisih' => 'catatan lama']);

        $this->assertSame('catatan lama', $this->laporan()[0]->details[0]->keterangan);
        $this->assertSame('catatan lama', $this->logPo($po)->first()->keterangan);
    }

    private function analitik(): array
    {
        return app(TransferService::class)
            ->getCombinedMonthlyWarehouseDefectAnalytics(now()->year, null, $this->gudang->id)['summary'];
    }

    private function laporan(): Collection
    {
        return app(TransferService::class)->barangRusakList([$this->gudang->id], now()->startOfMonth(), now());
    }

    private function logPo(PurchaseOrder $po): Collection
    {
        return app(TransferService::class)->getRecentDefectLogs(20)->where('nomor', $po->no_po);
    }

    private function rusakPurchasing(): float
    {
        return app(TransferService::class)
            ->getCombinedMonthlyWarehouseDefectAnalytics(now()->year, null, $this->gudang->id)['summary']['by_source']['purchasing'];
    }
}
