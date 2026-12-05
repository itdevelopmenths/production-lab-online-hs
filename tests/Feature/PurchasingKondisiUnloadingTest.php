<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchasingStageService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PurchasingKondisiUnloadingTest extends TestCase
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

    public static function kondisiProvider(): array
    {
        return [
            'sesuai' => [100, 'sesuai'],
            'rugi' => [90, 'tidak_sesuai_rugi'],
            'untung' => [200, 'tidak_sesuai_untung'],
        ];
    }

    #[DataProvider('kondisiProvider')]
    public function test_kondisi_ditentukan_dari_qty_fisik_dan_hpp_tetap_harga_po(int $qtyFisik, string $kondisi): void
    {
        $po = $this->poAtUnloading();
        $item = $po->items[0];
        $stok = app(StokService::class);
        $stokAwal = $stok->saldo($item->produk_id, $this->gudang->id);

        $bardat = $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$item->id => ['qty_fisik' => $qtyFisik, 'keterangan_selisih' => 'Catatan gudang']],
        ]);

        $this->assertSame($kondisi, $bardat->kondisi);
        $baris = $bardat->items()->firstOrFail();
        $this->assertSame($kondisi, $baris->kondisi());
        $this->assertSame($qtyFisik === 100 ? null : 'Catatan gudang', $baris->keterangan_selisih);

        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertEquals($stokAwal + $qtyFisik, $stok->saldo($item->produk_id, $this->gudang->id));
        $this->assertEquals(100.0, $stok->averagePoHppMap([$item->produk_id])[$item->produk_id]);
    }

    public function test_barang_kurang_dan_lebih_dalam_satu_po_menjadi_campuran(): void
    {
        $po = $this->poAtUnloading(2);
        [$a, $b] = [$po->items[0], $po->items[1]];

        $bardat = $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [
                $a->id => ['qty_fisik' => 90, 'keterangan_selisih' => 'Menguap'],
                $b->id => ['qty_fisik' => 200, 'keterangan_selisih' => 'Bonus supplier'],
            ],
        ]);

        $this->assertSame('campuran', $bardat->kondisi);
        $this->assertSame('tidak_sesuai_rugi', $bardat->items()->where('po_item_id', $a->id)->firstOrFail()->kondisi());
        $this->assertSame('tidak_sesuai_untung', $bardat->items()->where('po_item_id', $b->id)->firstOrFail()->kondisi());
    }

    #[DataProvider('qtyTidakSesuaiProvider')]
    public function test_catatan_wajib_jika_tidak_sesuai(int $qtyFisik): void
    {
        $po = $this->poAtUnloading();

        $this->expectException(ValidationException::class);

        $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$po->items[0]->id => ['qty_fisik' => $qtyFisik, 'keterangan_selisih' => '  ']],
        ]);
    }

    public static function qtyTidakSesuaiProvider(): array
    {
        return ['rugi' => [90], 'untung' => [200]];
    }

    public function test_halaman_po_tanpa_dropdown_kondisi_dan_menampilkan_kondisi_serta_catatan(): void
    {
        $po = $this->poAtUnloading();
        $this->actingAs($this->gudangUser);

        $this->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertDontSee('physical_check[kondisi]', false)
            ->assertSee('Tidak Sesuai (Rugi)')
            ->assertSee('Tidak Sesuai (Untung)');

        $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$po->items[0]->id => ['qty_fisik' => 90, 'keterangan_selisih' => 'Botol pecah']],
        ]);

        $this->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertSeeInOrder(['Kondisi', 'Catatan', 'Tidak Sesuai (Rugi)', 'Botol pecah']);
    }
}
