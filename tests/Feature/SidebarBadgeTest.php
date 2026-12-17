<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\SidebarCounterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarBadgeTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
    }

    private function buatDokumen(): void
    {
        [$asal, $tujuan] = Gudang::orderBy('id')->take(2)->get()->all();
        $supplier = Supplier::firstOrFail();
        $produk = Produk::firstOrFail();

        foreach (PurchaseOrder::STATUS as $i => $status) {
            PurchaseOrder::create([
                'no_po' => "PO-BADGE-{$i}",
                'supplier_id' => $supplier->id,
                'tanggal' => now(),
                'status' => $status,
                'created_by' => $this->manager->id,
            ]);
        }

        foreach (BatchProduksi::STATUS as $i => $status) {
            BatchProduksi::create([
                'no_batch' => "BATCH-BADGE-{$i}",
                'produk_id' => $produk->id,
                'qty_rencana' => 10,
                'gudang_operasional_id' => $asal->id,
                'status' => $status,
                'tanggal' => now()->toDateString(),
                'created_by' => $this->manager->id,
            ]);
        }

        foreach (StockRequest::STATUS as $i => $status) {
            StockRequest::create([
                'no_request' => "REQ-BADGE-{$i}",
                'jenis' => 'request_bahan',
                'gudang_asal_id' => $asal->id,
                'gudang_tujuan_id' => $tujuan->id,
                'status' => $status,
                'created_by' => $this->manager->id,
            ]);
        }

        foreach (Transfer::STATUS as $i => $status) {
            Transfer::create([
                'no_transaksi' => "TRF-BADGE-{$i}",
                'jenis' => 'pemenuhan_request_bahan',
                'gudang_asal_id' => $asal->id,
                'gudang_tujuan_id' => $tujuan->id,
                'status' => $status,
                'created_by' => $this->manager->id,
            ]);
        }
    }

    public function test_hanya_dokumen_yang_belum_final_yang_dihitung(): void
    {
        $this->buatDokumen();

        $this->assertSame(
            ['purchasing' => 5, 'batches' => 2, 'requests' => 4, 'transfers' => 2],
            app(SidebarCounterService::class)->untuk($this->manager),
        );
    }

    public function test_user_terbatas_gudang_tidak_menghitung_dokumen_gudang_lain(): void
    {
        $this->buatDokumen();
        $gudangLain = Gudang::orderByDesc('id')->firstOrFail();

        $user = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $user->update(['warehouse_access_type' => 'restricted']);
        $user->gudangs()->sync([$gudangLain->id]);

        $hitung = app(SidebarCounterService::class)->untuk($user->fresh());

        $this->assertSame(0, $hitung['requests']);
        $this->assertSame(0, $hitung['transfers']);
    }

    public function test_sidebar_menampilkan_badge_jumlah_belum_selesai(): void
    {
        $this->buatDokumen();

        $this->actingAs($this->manager)->get('/')
            ->assertOk()
            ->assertSee('title="5 belum selesai"', false)
            ->assertSee('title="4 belum selesai"', false)
            ->assertSee('title="2 belum selesai"', false);
    }
}
