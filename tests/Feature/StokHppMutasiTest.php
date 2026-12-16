<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StokLapisan;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class StokHppMutasiTest extends TestCase
{
    use RefreshDatabase;

    private Produk $alkohol;

    private Gudang $pusat;

    private StokService $stok;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());

        $this->alkohol = Produk::where('sku', 'ALK-01')->firstOrFail();
        $this->pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->stok = app(StokService::class);
        KartuStok::where('produk_id', $this->alkohol->id)->delete();
    }

    private function poSelesai(float $qty, float $hpp): void
    {
        $po = PurchaseOrder::create([
            'no_po' => 'PO-HPP-1', 'supplier_id' => Supplier::where('kategori', 'lokal')->value('id'),
            'gudang_id' => $this->pusat->id, 'tanggal' => now()->toDateString(), 'status' => 'selesai',
            'stage_aktif' => 'perencanaan', 'status_pembayaran' => 'belum_lunas', 'skema_bayar' => 'cash',
            'subtotal_produk' => $qty * $hpp, 'grand_total' => $qty * $hpp, 'created_by' => auth()->id(),
        ]);
        PurchaseOrderItem::create([
            'po_id' => $po->id, 'produk_id' => $this->alkohol->id,
            'qty' => $qty, 'harga_total' => $qty * $hpp, 'hpp_per_satuan' => $hpp,
        ]);
    }

    private function catat(string $referensi, float $qty, ?float $hpp = null, bool $free = false): void
    {
        $this->stok->masuk($this->alkohol->id, $this->pusat->id, $qty, $referensi, isFree: $free, hppSatuan: $hpp);
    }

    private function rataRata(): float
    {
        return $this->stok->averagePoHppMap([$this->alkohol->id])[$this->alkohol->id] ?? 0.0;
    }

    public function test_rata_rata_menghitung_stok_awal_dan_masuk_berharga(): void
    {
        $this->poSelesai(100, 500);
        $this->catat('stok_awal', 100, 700);
        $this->assertEquals(600.0, $this->rataRata());

        $this->catat('mutasi_manual', 200, 600);
        $this->assertEquals(600.0, $this->rataRata());

        $this->catat('mutasi_manual', 50);            // tanpa harga
        $this->catat('mutasi_manual', 50, 9999, true); // free
        $this->stok->keluar($this->alkohol->id, $this->pusat->id, 150, 'mutasi_manual');
        $this->assertEquals(600.0, $this->rataRata());
    }

    public function test_porsi_bayar_menghitung_stok_awal_sebagai_dibayar(): void
    {
        $this->catat('stok_awal', 100, 500);
        $this->catat('mutasi_manual', 100, free: true);

        $this->assertEquals(0.5, $this->stok->porsiBayarMap([$this->alkohol->id])[$this->alkohol->id]);
    }

    public function test_stok_awal_hanya_sekali_per_barang_per_gudang(): void
    {
        $this->catat('stok_awal', 10, 500);
        $saldo = $this->stok->saldo($this->alkohol->id, $this->pusat->id);

        try {
            $this->catat('stok_awal', 10, 500);
            $this->fail('Stok Awal kedua harus ditolak.');
        } catch (RuntimeException $e) {
            $this->assertSame('Stok Awal untuk barang ini di gudang ini sudah pernah dicatat.', $e->getMessage());
        }

        $this->assertEquals($saldo, $this->stok->saldo($this->alkohol->id, $this->pusat->id));
    }

    public function test_lapisan_produk_jadi_memakai_hpp_yang_diisi(): void
    {
        $goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        StokLapisan::where('produk_id', $goh->id)->delete();
        DB::table('stok')->where('produk_id', $goh->id)->delete();

        $this->stok->masuk($goh->id, $ops->id, 10, 'stok_awal', hppSatuan: 25000);
        $this->stok->masuk($goh->id, $ops->id, 5, 'mutasi_manual', hppSatuan: 30000);
        $this->stok->masuk($goh->id, $ops->id, 5, 'mutasi_manual');

        $lapisan = StokLapisan::where('produk_id', $goh->id)->get();
        $this->assertEqualsCanonicalizing(['saldo_awal', 'penyesuaian', 'penyesuaian'], $lapisan->pluck('sumber')->all());
        $this->assertEqualsCanonicalizing([25000.0, 30000.0, 26666.6667], $lapisan->map(fn ($l) => (float) $l->hpp_satuan)->all());
    }

    private function mutasi(string $tipe, float $qty, array $extra = [])
    {
        return $this->post(route('stok.mutasi'), array_merge([
            'produk_id' => $this->alkohol->id, 'gudang_id' => $this->pusat->id, 'tipe' => $tipe, 'qty' => $qty,
        ], $extra));
    }

    public function test_stok_awal_wajib_hpp_dan_hpp_harus_wajar(): void
    {
        $this->mutasi('stok_awal', 10)->assertSessionHasErrors('hpp_satuan');
        foreach ([0, -5, 1000000000000] as $hpp) {
            $this->mutasi('in', 10, ['hpp_satuan' => $hpp])->assertSessionHasErrors('hpp_satuan');
        }
        $this->assertSame(0, KartuStok::where('produk_id', $this->alkohol->id)->count());
    }

    public function test_stok_awal_tersimpan_memperbarui_master_dan_hanya_sekali(): void
    {
        $this->mutasi('stok_awal', 100, ['hpp_satuan' => 700])->assertSessionHas('success');

        $kartu = KartuStok::where('produk_id', $this->alkohol->id)->sole();
        $this->assertSame(['in', 'stok_awal'], [$kartu->tipe, $kartu->referensi_tipe]);
        $this->assertEquals(700, $kartu->hpp_satuan);
        $this->assertEquals(700, $this->alkohol->fresh()->harga_hpp);

        $this->mutasi('stok_awal', 100, ['hpp_satuan' => 700])->assertSessionHas('error');
        $this->assertSame(1, KartuStok::where('produk_id', $this->alkohol->id)->count());
    }

    public function test_free_dan_keluar_tidak_menyimpan_harga_dan_masuk_boleh_kosong(): void
    {
        $this->mutasi('in', 10)->assertSessionHas('success');
        $this->mutasi('in_free', 5, ['hpp_satuan' => 999])->assertSessionHas('success');
        $this->mutasi('out', 3, ['hpp_satuan' => 999])->assertSessionHas('success');

        $this->assertSame(0, KartuStok::where('produk_id', $this->alkohol->id)->whereNotNull('hpp_satuan')->count());
    }

    public function test_staff_gudang_boleh_isi_hpp_tetapi_tidak_menerima_rata_rata(): void
    {
        $url = route('stok.current-stock', ['produk_id' => $this->alkohol->id, 'gudang_id' => $this->pusat->id]);
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();

        $this->actingAs($gudang);
        $this->mutasi('in', 10, ['hpp_satuan' => 800])->assertSessionHas('success');
        $this->getJson($url)->assertOk()->assertJsonMissingPath('hpp_rata_rata');

        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
        $this->assertEquals(800, $this->getJson($url)->json('hpp_rata_rata'));
    }

    public function test_form_mutasi_menampilkan_stok_awal_dan_isian_hpp_untuk_staff_gudang(): void
    {
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->get(route('stok.index'))
            ->assertSee('value="stok_awal"', false)
            ->assertSee('name="hpp_satuan"', false);
    }

    public function test_hpp_manual_produk_jadi_tidak_mengubah_hpp_layar_stok(): void
    {
        $produk = Produk::create(['sku' => 'PJ-TANPA-BOM', 'nama' => 'Parfum Tanpa BOM', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'harga_hpp' => 1000]);
        $ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();

        $this->mutasi('in', 5, ['produk_id' => $produk->id, 'gudang_id' => $ops->id, 'hpp_satuan' => 5000])->assertSessionHas('success');

        $this->assertEquals(1000, $produk->fresh()->harga_hpp);
        $this->assertEquals(1000.0, $this->stok->resolveHppMap([$produk->id])[$produk->id]);
        $this->assertEquals(5000, StokLapisan::where('produk_id', $produk->id)->sole()->hpp_satuan);
    }
}
