<?php

namespace Tests\Feature;

use App\Models\BarangDatang;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\RincianPenerimaanService;
use App\Services\Purchasing\SupplierOtifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupplierOtifTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function supplier(string $nama): Supplier
    {
        return Supplier::create(['nama' => $nama, 'kategori' => 'lokal', 'is_active' => true]);
    }

    /** PO satu bahan qty 100 dengan satu penerimaan. $rincian: [[jenis, qty], ...] */
    private function poDiterima(Supplier $supplier, array $opsi = []): PurchaseOrder
    {
        $o = $opsi + [
            'eta' => '2026-11-10', 'terima' => '2026-11-10', 'rincian' => [], 'selisih' => null,
            'posting' => 'diposting', 'status' => 'selesai', 'gudang' => 'GD-PUSAT', 'catat_item' => true,
        ];
        $user = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $baris = array_map(fn ($r) => ['jenis' => $r[0], 'qty' => $r[1], 'catatan' => 'catatan '.$r[0]], $o['rincian']);
        $fisik = app(RincianPenerimaanService::class)->qtyFisik(100, $baris);
        $selisih = $o['selisih'] ?? $fisik - 100;

        $po = PurchaseOrder::create([
            'no_po' => 'PO-'.uniqid(), 'supplier_id' => $supplier->id,
            'gudang_id' => Gudang::where('kode', $o['gudang'])->firstOrFail()->id,
            'tanggal' => '2025-01-01', 'eta' => $o['eta'], 'status' => $o['status'],
            'skema_bayar' => 'tempo', 'created_by' => $user->id,
        ]);
        $item = $po->items()->create([
            'produk_id' => Produk::bahan()->active()->firstOrFail()->id,
            'qty' => 100, 'harga_total' => 10000, 'hpp_per_satuan' => 100,
        ]);
        $bardat = BarangDatang::create([
            'po_id' => $po->id, 'tanggal_terima' => $o['terima'], 'kondisi' => 'sesuai',
            'status_posting' => $o['posting'], 'created_by' => $user->id,
        ]);
        if ($o['catat_item']) {
            $bardat->items()->create([
                'po_item_id' => $item->id, 'qty_fisik' => 100 + $selisih,
                'qty_diterima' => 100 + $selisih, 'selisih' => $selisih,
            ])->rincian()->createMany($baris);
        }

        return $po;
    }

    private function transaksi(string $dari = '2026-01-01', string $sampai = '2026-12-31', ?array $gudangIds = null): Collection
    {
        return app(SupplierOtifService::class)->transaksi(Carbon::parse($dari), Carbon::parse($sampai), null, $gudangIds);
    }

    private function ranking(): Collection
    {
        return app(SupplierOtifService::class)->ranking($this->transaksi());
    }

    public function test_rate_sesuai_contoh_sepuluh_po(): void
    {
        $s = $this->supplier('PT Aroma');
        $telat = ['terima' => '2026-11-12'];
        $kurang = ['rincian' => [['kurang_kirim', 10]]];
        foreach (range(1, 6) as $i) {
            $this->poDiterima($s);
        }
        $this->poDiterima($s, $kurang);
        $this->poDiterima($s, $kurang);
        $this->poDiterima($s, $telat);
        $this->poDiterima($s, $telat + $kurang);

        $baris = $this->ranking()->sole();

        $this->assertSame(10, $baris['jumlah_po']);
        $this->assertSame(['memenuhi' => 8, 'dinilai' => 10, 'rate' => 80.0], $baris['on_time']);
        $this->assertSame(['memenuhi' => 7, 'dinilai' => 10, 'rate' => 70.0], $baris['in_full']);
        $this->assertSame(['memenuhi' => 6, 'dinilai' => 10, 'rate' => 60.0], $baris['otif']);
    }

    public static function jenisProvider(): array
    {
        return [
            'rusak' => [[['rusak', 10]], false],
            'susut' => [[['susut', 10]], false],
            'reject' => [[['reject', 10]], false],
            'kurang kirim' => [[['kurang_kirim', 10]], false],
            'free' => [[['free', 10]], true],
            'lebih ditagih' => [[['lebih_ditagih', 10]], true],
            'toleransi' => [[['toleransi', 10]], true],
            'retur' => [[['retur', 10]], true],
            'free tidak menutupi rusak' => [[['free', 10], ['rusak', 10]], false],
        ];
    }

    #[DataProvider('jenisProvider')]
    public function test_jenis_rincian_menentukan_in_full(array $rincian, bool $inFull): void
    {
        $this->poDiterima($this->supplier('A'), ['rincian' => $rincian]);

        $this->assertSame($inFull, $this->transaksi()->sole()['in_full']);
    }

    public function test_on_time_memakai_eta_terakhir(): void
    {
        $po = $this->poDiterima($this->supplier('A'), ['eta' => '2026-11-10', 'terima' => '2026-11-12']);

        $t = $this->transaksi()->sole();
        $this->assertFalse($t['on_time']);
        $this->assertSame(2, $t['hari_telat']);
        $this->assertFalse($t['otif']);

        $po->update(['eta' => '2026-11-12']);

        $t = $this->transaksi()->sole();
        $this->assertTrue($t['on_time']);
        $this->assertSame(0, $t['hari_telat']);
        $this->assertTrue($t['otif']);
    }

    public function test_po_tanpa_eta_hanya_dinilai_in_full(): void
    {
        $this->poDiterima($this->supplier('Tanpa ETA'), ['eta' => null]);
        $this->poDiterima($this->supplier('Selalu Telat'), ['terima' => '2026-11-20']);

        $ranking = $this->ranking();

        $this->assertSame(['Selalu Telat', 'Tanpa ETA'], $ranking->pluck('supplier_nama')->all());
        $this->assertSame(['memenuhi' => 0, 'dinilai' => 0, 'rate' => null], $ranking[1]['otif']);
        $this->assertSame(['memenuhi' => 0, 'dinilai' => 0, 'rate' => null], $ranking[1]['on_time']);
        $this->assertSame(['memenuhi' => 1, 'dinilai' => 1, 'rate' => 100.0], $ranking[1]['in_full']);
    }

    public function test_satu_bahan_gagal_membuat_po_tidak_in_full(): void
    {
        $po = $this->poDiterima($this->supplier('A'));
        $item = $po->items()->create([
            'produk_id' => Produk::bahan()->active()->skip(1)->firstOrFail()->id,
            'qty' => 50, 'harga_total' => 5000, 'hpp_per_satuan' => 100,
        ]);
        $po->barangDatang()->firstOrFail()->items()->create([
            'po_item_id' => $item->id, 'qty_fisik' => 45, 'qty_diterima' => 45, 'selisih' => -5,
        ])->rincian()->create(['jenis' => 'rusak', 'qty' => 5, 'catatan' => 'pecah']);

        $t = $this->transaksi()->sole();

        $this->assertCount(2, $t['items']);
        $this->assertFalse($t['in_full']);
    }

    public function test_penerimaan_lama_tanpa_rincian_menampilkan_qty_selisih(): void
    {
        $this->poDiterima($this->supplier('A'), ['selisih' => -10]);

        $t = $this->transaksi()->sole();

        $this->assertFalse($t['in_full']);
        $this->assertSame(90.0, $t['items'][0]['qty_stok']);
        $this->assertSame('Kurang/Rusak (data lama)', $t['items'][0]['rincian'][0]['label']);
        $this->assertSame(10.0, $t['items'][0]['rincian'][0]['qty']);
    }

    public function test_bahan_tidak_tercatat_di_penerimaan_tidak_in_full(): void
    {
        $this->poDiterima($this->supplier('A'), ['catat_item' => false]);

        $t = $this->transaksi()->sole();

        $this->assertFalse($t['in_full']);
        $this->assertSame(0.0, $t['items'][0]['qty_stok']);
        $this->assertSame('Tidak tercatat di penerimaan', $t['items'][0]['rincian'][0]['label']);
        $this->assertSame(100.0, $t['items'][0]['rincian'][0]['qty']);
    }

    public function test_po_batal_dan_belum_diposting_diabaikan(): void
    {
        $s = $this->supplier('A');
        $this->poDiterima($s, ['status' => 'dibatalkan']);
        $this->poDiterima($s, ['posting' => 'belum', 'status' => 'berjalan']);

        $this->assertCount(0, $this->transaksi());
    }

    public function test_batas_periode_inklusif(): void
    {
        $s = $this->supplier('A');
        foreach (['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'] as $tgl) {
            $this->poDiterima($s, ['terima' => $tgl]);
        }

        $this->assertSame(
            ['2026-11-30', '2026-11-01'],
            $this->transaksi('2026-11-01', '2026-11-30')->map(fn ($t) => $t['tanggal_terima']->toDateString())->all()
        );
    }

    public function test_urutan_ranking(): void
    {
        // OTIF sama (0%) diurutkan In Full, lalu jumlah PO, lalu nama.
        $telat = ['terima' => '2026-11-20'];
        $this->poDiterima($this->supplier('D Kurang'), $telat + ['rincian' => [['kurang_kirim', 1]]]);
        $this->poDiterima($this->supplier('C Satu'), $telat);
        $this->poDiterima($this->supplier('B Satu'), $telat);
        $dua = $this->supplier('E Dua');
        $this->poDiterima($dua, $telat);
        $this->poDiterima($dua, $telat);
        $this->poDiterima($this->supplier('Z Sempurna'));

        $this->assertSame(
            ['Z Sempurna', 'E Dua', 'B Satu', 'C Satu', 'D Kurang'],
            $this->ranking()->pluck('supplier_nama')->all()
        );
    }

    public function test_dibatasi_gudang(): void
    {
        $po = $this->poDiterima($this->supplier('A'));

        $this->assertCount(1, $this->transaksi(gudangIds: [$po->gudang_id]));
        $this->assertCount(0, $this->transaksi(gudangIds: []));
    }

    public static function aksesProvider(): array
    {
        return [
            ['manager', 200], ['purchasing', 200],
            ['gudang', 403], ['operasional', 403], ['fulfillment', 403],
        ];
    }

    #[DataProvider('aksesProvider')]
    public function test_akses_per_role(string $role, int $status): void
    {
        $user = User::where('email', "{$role}@heavenscent.id")->firstOrFail();

        $this->actingAs($user)->get(route('reports.otif'))->assertStatus($status);

        $menu = $this->actingAs($user)->get(route('reports.index'));
        $status === 200
            ? $menu->assertSee(route('reports.otif'))
            : $menu->assertDontSee(route('reports.otif'));
    }

    private function sebagai(string $role): static
    {
        return $this->actingAs(User::where('email', "{$role}@heavenscent.id")->firstOrFail());
    }

    public function test_halaman_ranking_menautkan_ke_halaman_detail_supplier(): void
    {
        $this->travelTo('2026-12-05');
        $s = $this->supplier('PT Aroma');
        $this->poDiterima($s);
        $this->poDiterima($s);
        $po = $this->poDiterima($s, ['terima' => '2026-11-12', 'rincian' => [['rusak', 10]]]);

        $this->sebagai('purchasing')
            ->get(route('reports.otif'))
            ->assertOk()
            ->assertSee('PT Aroma')
            ->assertSee('66,7%')
            ->assertSee('(2/3)')
            ->assertSee(route('reports.otif.supplier', ['supplier' => $s, 'dari' => '2025-12-05', 'sampai' => '2026-12-05']))
            ->assertDontSee(route('purchasing.show', $po))
            ->assertDontSee('catatan rusak');
    }

    public function test_halaman_detail_menampilkan_ringkasan_dan_invoice_supplier_itu_saja(): void
    {
        $this->travelTo('2026-12-05');
        $s = $this->supplier('PT Aroma');
        $this->poDiterima($s);
        $this->poDiterima($s);
        $po = $this->poDiterima($s, ['terima' => '2026-11-12', 'rincian' => [['rusak', 10]]]);
        $lain = $this->poDiterima($this->supplier('CV Lain'));
        $periode = ['dari' => '2026-11-01', 'sampai' => '2026-11-30'];

        $this->sebagai('purchasing')
            ->get(route('reports.otif.supplier', ['supplier' => $s] + $periode))
            ->assertOk()
            ->assertSee('PT Aroma')
            ->assertSee('66,7%')
            ->assertSee('(2/3)')
            ->assertSee(route('purchasing.show', $po))
            ->assertSee('Telat 2 hari')
            ->assertSee('Tidak In Full')
            ->assertSee('catatan rusak')
            ->assertSee(route('reports.otif', $periode))
            ->assertDontSee(route('purchasing.show', $lain));
    }

    public function test_halaman_detail_tanpa_penerimaan_pada_periode(): void
    {
        $s = $this->supplier('PT Aroma');

        $this->sebagai('purchasing')
            ->get(route('reports.otif.supplier', $s))
            ->assertOk()
            ->assertSee('Belum ada penerimaan PO pada periode ini.');
    }

    public function test_halaman_detail_butuh_izin_otif(): void
    {
        $this->sebagai('gudang')
            ->get(route('reports.otif.supplier', $this->supplier('A')))
            ->assertForbidden();
    }

    public function test_nama_supplier_di_halaman_detail_di_escape_satu_kali(): void
    {
        $s = $this->supplier('A & <script>alert(1)</script>');

        $this->sebagai('purchasing')
            ->get(route('reports.otif.supplier', $s))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('&amp;amp;', false)
            ->assertSee('A &amp; &lt;script&gt;', false);
    }

    public function test_periode_default_dua_belas_bulan_dan_parameter_kosong(): void
    {
        $this->travelTo('2026-12-05');
        $this->poDiterima($this->supplier('Baru'), ['terima' => '2025-12-05']);
        $this->poDiterima($this->supplier('Lama'), ['terima' => '2025-12-04']);
        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail());

        foreach ([[], ['dari' => '', 'sampai' => '', 'supplier_id' => '']] as $query) {
            $ranking = $this->get(route('reports.otif', $query))->assertOk()->viewData('ranking');
            $this->assertSame(['Baru'], $ranking->pluck('supplier_nama')->all());
        }
    }

    public function test_rentang_tanggal_terbalik_ditolak(): void
    {
        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail())
            ->get(route('reports.otif', ['dari' => '2026-11-30', 'sampai' => '2026-11-01']))
            ->assertSessionHasErrors('sampai');
    }
}
