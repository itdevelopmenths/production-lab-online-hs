<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchasingStageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchasingRincianBahanTest extends TestCase
{
    use RefreshDatabase;

    private User $purchasing;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($this->purchasing);
    }

    private function stages(): PurchasingStageService
    {
        return app(PurchasingStageService::class);
    }

    private function buatPo(): PurchaseOrder
    {
        $bahan = Produk::bahan()->active()->take(2)->get();
        $this->post(route('purchasing.store'), [
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'tanggal' => now()->toDateString(),
            'eta' => now()->addDays(7)->toDateString(),
            'sumber_dana' => 'BCA Operasional',
            'catatan' => 'CATATAN-INTERNAL',
            'items' => [
                ['produk_id' => $bahan[0]->id, 'qty' => 100, 'harga_total' => 1234567],
                ['produk_id' => $bahan[1]->id, 'qty' => 50, 'harga_total' => 500000],
            ],
        ]);

        return PurchaseOrder::latest()->firstOrFail();
    }

    private function poKonfirmasi(): PurchaseOrder
    {
        $po = $this->buatPo();
        $this->stages()->completeStage1($po, $this->purchasing);

        return $po->fresh();
    }

    private function poDisetujui(): PurchaseOrder
    {
        $po = $this->poKonfirmasi();
        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);

        return $po->fresh();
    }

    private function lembar(PurchaseOrder $po)
    {
        return $this->get(route('purchasing.rincian-bahan', $po));
    }

    public function test_konfirmasi_supplier_menampilkan_lembar_permintaan_tanpa_harga_dan_catatan(): void
    {
        $po = $this->poKonfirmasi()->load('supplier', 'items.produk');

        $response = $this->lembar($po)->assertOk()
            ->assertSee('RINCIAN PERMINTAAN BAHAN')
            ->assertSee('Bukan PO resmi, menunggu konfirmasi')
            ->assertSee($po->no_po)
            ->assertSee($po->supplier->nama)
            ->assertSee($this->purchasing->name)
            ->assertDontSee('1.234.567')
            ->assertDontSee('1234567')
            ->assertDontSee('Rp ')
            ->assertDontSee('CATATAN-INTERNAL');

        foreach ($po->items as $item) {
            $response->assertSee($item->produk->sku)->assertSee($item->produk->nama);
        }
    }

    public function test_perencanaan_dan_menunggu_approval_ditolak(): void
    {
        $po = $this->buatPo();
        $this->lembar($po)->assertForbidden();

        $this->stages()->completeStage1($po, $this->purchasing);
        $this->stages()->completeStage3($po->fresh(), $this->purchasing);
        $this->lembar($po)->assertForbidden();
    }

    public function test_disetujui_menampilkan_lembar_pemesanan_dengan_nama_dan_tanggal_manager(): void
    {
        $this->lembar($this->poDisetujui())->assertOk()
            ->assertSee('RINCIAN PEMESANAN BAHAN')
            ->assertSee('Disetujui '.$this->manager->name.', '.now()->format('d/m/Y'))
            ->assertDontSee('Bukan PO resmi');
    }

    public function test_ditolak_manager_kembali_ke_permintaan_lalu_pemesanan_setelah_disetujui_ulang(): void
    {
        $po = $this->poKonfirmasi();
        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->rejectStage2($po->fresh(), $this->manager, 'Qty salah');
        $this->lembar($po)->assertOk()->assertSee('RINCIAN PERMINTAAN BAHAN');

        $this->stages()->completeStage3($po->fresh(), $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);
        $this->lembar($po)->assertOk()->assertSee('RINCIAN PEMESANAN BAHAN');
    }

    public function test_po_dibatalkan_ditolak_walau_masih_di_konfirmasi_supplier(): void
    {
        $po = $this->poKonfirmasi();
        $this->stages()->cancelPo($po, $this->manager, 'Batal order');

        $this->lembar($po)->assertForbidden();
    }

    public function test_po_alur_lama_yang_disetujui_menampilkan_disetujui_manager(): void
    {
        $po = $this->buatPo();
        $po->stages()->delete();
        $po->update(['status' => 'dikirim_ke_gudang']);

        $this->lembar($po)->assertOk()
            ->assertSee('RINCIAN PEMESANAN BAHAN')
            ->assertSee('Disetujui Manager');
    }

    public function test_qty_menampilkan_satuan_beli_dan_satuan_dasar(): void
    {
        $po = $this->poKonfirmasi();
        $item = $po->items()->with('produk')->orderByDesc('qty')->firstOrFail();
        $item->update(['qty_satuan_beli' => 2, 'satuan_beli' => 'drum', 'faktor_konversi' => 50]);

        $this->lembar($po)->assertOk()->assertSee('2 drum (100 '.$item->produk->satuan.')');
    }

    public function test_urutan_bahan_mengikuti_urutan_input_walau_database_mengembalikan_acak(): void
    {
        $po = $this->poKonfirmasi();
        $sku = Produk::bahan()->active()->take(2)->pluck('sku')->all();

        // SQLite membalik hasil query tanpa ORDER BY, meniru PostgreSQL yang tidak menjamin urutan.
        // Koneksi SQLite dipakai ulang antar test, jadi pragma wajib dimatikan lagi.
        DB::statement('PRAGMA reverse_unordered_selects = ON');

        try {
            $this->lembar($po)->assertOk()->assertSeeInOrder($sku);
        } finally {
            DB::statement('PRAGMA reverse_unordered_selects = OFF');
        }
    }

    public function test_tanpa_izin_edit_ditolak(): void
    {
        $po = $this->poDisetujui();
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->lembar($po)->assertForbidden();
    }

    private function aksiDaftar(PurchaseOrder $po): string
    {
        $rows = $this->getJson(route('purchasing.data'))->assertOk()->json('data');

        return collect($rows)->firstWhere('id', $po->id)['action'];
    }

    public function test_tombol_di_detail_hanya_saat_konfirmasi_supplier(): void
    {
        $po = $this->poKonfirmasi();
        $url = route('purchasing.rincian-bahan', $po);
        $this->get(route('purchasing.show', $po))->assertOk()->assertSee($url);

        $this->stages()->completeStage3($po, $this->purchasing);
        $this->get(route('purchasing.show', $po))->assertOk()->assertDontSee($url);
    }

    public function test_tombol_di_daftar_hanya_setelah_disetujui(): void
    {
        $po = $this->poKonfirmasi();
        $url = route('purchasing.rincian-bahan', $po);
        $this->assertStringNotContainsString($url, $this->aksiDaftar($po));

        $this->stages()->completeStage3($po, $this->purchasing);
        $this->stages()->approveStage2($po->fresh(), $this->manager);
        $this->assertStringContainsString($url, $this->aksiDaftar($po));
    }

    public function test_tombol_di_daftar_tidak_ada_tanpa_izin_edit(): void
    {
        $po = $this->poDisetujui();
        $po->update(['status' => 'dikirim_ke_gudang']);
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->assertStringNotContainsString(route('purchasing.rincian-bahan', $po), $this->aksiDaftar($po));
    }
}
