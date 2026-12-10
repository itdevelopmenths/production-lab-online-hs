<?php

namespace Tests\Feature;

use App\Http\Controllers\StokController;
use App\Models\BarangDatang;
use App\Models\BarangDatangRincian;
use App\Models\Gudang;
use App\Models\KartuStok;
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

    private function terima(PurchaseOrder $po, float $fisik, array $rincian): BarangDatang
    {
        return $this->stages->completeStage7($po, $this->gudangUser, [
            'items' => [$po->items[0]->id => ['qty_fisik' => $fisik, 'rincian' => array_map(
                fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => $r[2] ?? 'catatan gudang'], $rincian
            )]],
        ]);
    }

    public static function kasusProvider(): array
    {
        // fisik, rincian, kondisi, [[tipe, qty, is_free]] kartu stok, tambah stok
        return [
            'sesuai' => [100, [], 'sesuai', [['in', 100, false]], 100],
            'rusak' => [90, [['rusak', 10]], 'tidak_sesuai_rugi', [['in', 100, false], ['out', 10, false]], 90],
            'kurang kirim' => [90, [['kurang_kirim', 10]], 'tidak_sesuai_rugi', [['in', 90, false]], 90],
            'free' => [200, [['free', 100]], 'tidak_sesuai_untung', [['in', 100, false], ['in', 100, true]], 200],
            'retur' => [120, [['retur', 20]], 'tidak_sesuai_untung', [['in', 100, false]], 100],
            'semua rusak' => [0, [['rusak', 100]], 'tidak_sesuai_rugi', [['in', 100, false], ['out', 100, false]], 0],
            'free dan rusak' => [190, [['free', 100], ['rusak', 10]], 'campuran', [['in', 100, false], ['in', 100, true], ['out', 10, false]], 190],
        ];
    }

    #[DataProvider('kasusProvider')]
    public function test_kartu_stok_saldo_dan_hpp(float $fisik, array $rincian, string $kondisi, array $kartu, float $tambah): void
    {
        $po = $this->poAtUnloading();
        $item = $po->items[0];
        $stok = app(StokService::class);
        $awal = $stok->saldo($item->produk_id, $this->gudang->id);

        $bardat = $this->terima($po, $fisik, $rincian);
        $this->assertSame($kondisi, $bardat->kondisi);
        $this->assertEquals(0, KartuStok::where('referensi_id', $po->id)->count());

        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $baris = KartuStok::where('referensi_id', $po->id)->get()
            ->sortBy(fn ($k) => ($k->tipe === 'in' ? 0 : 2) + (int) $k->is_free)->values();
        $this->assertEquals($kartu, $baris->map(fn ($k) => [$k->tipe, (float) $k->qty, (bool) $k->is_free])->all());
        $this->assertEquals($awal + $tambah, $stok->saldo($item->produk_id, $this->gudang->id));
        $this->assertEquals($tambah, (float) $bardat->items()->first()->qty_diterima);
        if ($tambah > 0) {
            $this->assertEquals(100.0, $stok->averagePoHppMap([$item->produk_id])[$item->produk_id]);
        }
    }

    public function test_qty_fisik_dihitung_dari_rincian_bukan_dari_input(): void
    {
        $po = $this->poAtUnloading();
        $this->actingAs($this->gudangUser);

        $this->post(route('purchasing.stages.complete', [$po, PoStage::STAGE_7]), [
            'physical_check' => ['items' => [$po->items[0]->id => ['rincian' => [
                ['jenis' => 'free', 'qty' => 20, 'catatan' => 'bonus'],
                ['jenis' => 'susut', 'qty' => 3, 'catatan' => 'menguap'],
            ]]]],
        ])->assertSessionHasNoErrors();

        $baris = $po->barangDatang()->firstOrFail()->items()->firstOrFail();
        $this->assertEquals(117, (float) $baris->qty_fisik);
        $this->assertEquals(17, (float) $baris->selisih);

        $this->get(route('purchasing.show', $po))->assertOk();
    }

    public function test_catatan_panjang_tetap_bisa_diposting(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 90, [['rusak', 10, str_repeat('a', 500)]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $kartu = KartuStok::where('referensi_id', $po->id)->get();
        $this->assertCount(2, $kartu);
        $kartu->each(fn ($k) => $this->assertLessThanOrEqual(255, mb_strlen($k->catatan)));
    }

    public function test_penerimaan_tanpa_rincian_diposting_cara_lama(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 90, [['rusak', 10]]);
        BarangDatangRincian::query()->delete();
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertEquals([['in', 90.0]], KartuStok::where('referensi_id', $po->id)->get()
            ->map(fn ($k) => [$k->tipe, (float) $k->qty])->all());
    }

    public function test_qty_stok_dan_baris_rincian_dengan_dan_tanpa_rincian(): void
    {
        $po = $this->poAtUnloading();
        $item = $this->terima($po, 120, [['retur', 20, 'dikembalikan']])->items()->with('rincian')->firstOrFail();

        $this->assertEquals(100.0, $item->qtyStok());
        $this->assertSame(['Sesuai', 'Lebih Kirim, Diretur'], $item->barisRincian()->pluck('label')->all());
        $this->assertSame(
            ['label' => 'Lebih Kirim, Diretur', 'kelompok' => 'untung', 'qty' => 20.0, 'catatan' => 'dikembalikan'],
            $item->barisRincian()->last()
        );

        BarangDatangRincian::query()->delete();
        $item->load('rincian');

        $this->assertEquals(120.0, $item->qtyStok());
        $this->assertSame([[
            'label' => 'Tidak Sesuai (Untung)',
            'kelompok' => 'untung',
            'qty' => 120.0,
            'catatan' => $item->keterangan_selisih,
        ]], $item->barisRincian()->all());
    }

    public function test_baris_po_rp0_masuk_seluruhnya_sebagai_free(): void
    {
        $po = $this->poAtUnloading();
        $po->items[0]->update(['harga_total' => 0, 'hpp_per_satuan' => 0]);
        $this->terima($po, 100, []);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $kartu = KartuStok::where('referensi_id', $po->id)->get();
        $this->assertCount(1, $kartu);
        $this->assertTrue($kartu[0]->is_free);
    }

    public function test_baris_po_berharga_tanpa_hpp_bukan_free(): void
    {
        $po = $this->poAtUnloading();
        $po->items[0]->update(['hpp_per_satuan' => 0]);
        $this->terima($po, 100, []);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $this->assertFalse(KartuStok::where('referensi_id', $po->id)->firstOrFail()->is_free);
    }

    public function test_kartu_stok_menampilkan_label_pembelian_dan_free(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 200, [['free', 100]]);
        $this->stages->completeStage8($po, $this->gudangUser, now(), null, 'RESI-1');

        $tipe = $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail())
            ->getJson(route('stok.ledger.data', ['produk' => $po->items[0]->produk_id, 'gudang_id' => $this->gudang->id]))
            ->json('data.*.tipe');

        $this->assertContains('IN · Pembelian', $tipe);
        $this->assertContains('IN · Free', $tipe);
    }

    public function test_tautan_kartu_stok_penerimaan_menuju_halaman_po(): void
    {
        $po = $this->poAtUnloading();
        $format = new \ReflectionMethod(StokController::class, 'formatReferenceLink');
        $controller = app(StokController::class);

        foreach (['pembelian' => 'Pembelian', 'rusak_penerimaan_po' => 'Rusak Penerimaan PO'] as $tipe => $label) {
            $html = $format->invoke($controller, $tipe, $po->id);
            $this->assertStringContainsString('href="'.route('purchasing.show', $po->id).'"', $html);
            $this->assertStringContainsString($label.'<span', $html);
        }
    }

    public function test_form_dan_tabel_rincian(): void
    {
        $po = $this->poAtUnloading();
        $this->actingAs($this->gudangUser);

        $this->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('Tambah rincian')
            ->assertSee('Kurang Kirim')
            ->assertSee('[rincian]', false)
            ->assertDontSee('[keterangan_selisih]', false)
            ->assertDontSee('[qty_fisik]', false)
            ->assertSee('Qty Fisik (otomatis)');

        $this->terima($po, 90, [['rusak', 5, 'botol pecah'], ['kurang_kirim', 5, 'supplier kurang']]);

        $this->get(route('purchasing.show', $po))->assertOk()
            ->assertSeeInOrder(['Jenis', 'Qty', 'Catatan', 'Sesuai', 'Rusak', 'botol pecah', 'Kurang Kirim', 'supplier kurang']);
    }

    public function test_input_bertahan_setelah_ditolak_server(): void
    {
        $po = $this->poAtUnloading();
        $id = $po->items[0]->id;
        $this->actingAs($this->gudangUser);

        $this->from(route('purchasing.show', $po))
            ->followingRedirects()
            ->post(route('purchasing.stages.complete', [$po, PoStage::STAGE_7]), [
                'physical_check' => ['items' => [$id => ['qty_fisik' => 90, 'rincian' => [
                    ['jenis' => 'rusak', 'qty' => 5, 'catatan' => 'catatan-tetap-ada'],
                ]]]],
            ])
            ->assertOk()
            ->assertSee('catatan-tetap-ada');
    }

    public function test_progres_penerimaan_memakai_stok_bersih(): void
    {
        $po = $this->poAtUnloading();
        $this->terima($po, 120, [['retur', 20, 'dikembalikan']]);
        $this->actingAs($this->gudangUser);

        $html = $this->get(route('purchasing.show', $po))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/>\s*100<span[^>]*>\s*\/ 100<\/span>/', $html);
    }

    public function test_halaman_po_menampilkan_stok_tanpa_desimal(): void
    {
        $po = $this->poAtUnloading();
        $this->actingAs($this->gudangUser);
        $this->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('step="1"', false)
            ->assertDontSee('step="0.01"', false)
            ->assertSee('maximumFractionDigits: 0', false);

    }

    public function test_server_menolak_qty_po_desimal(): void
    {
        $this->actingAs(\App\Models\User::where('email', 'manager@heavenscent.id')->firstOrFail());
        $input = ['items' => [['qty' => 10.5, 'qty_satuan_beli' => 2.5]]];

        foreach (['purchasing.store', 'analisa.create-po.store'] as $route) {
            $url = \Illuminate\Support\Facades\Route::has($route) ? route($route) : url('analisa/create-po');
            $this->post($url, $input)->assertSessionHasErrors(['items.0.qty', 'items.0.qty_satuan_beli']);
        }
    }
}
