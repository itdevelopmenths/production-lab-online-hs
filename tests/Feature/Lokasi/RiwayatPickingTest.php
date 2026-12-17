<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\PickingList;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Picking\PickingListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiwayatPickingTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    private Transfer $penuh;

    private Transfer $kurang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();

        $request = StockRequest::create([
            'no_request' => 'REQ-RIW-1', 'jenis' => 'request_bahan', 'status' => 'disetujui',
            'gudang_pemohon_id' => $this->ops()->id, 'gudang_tujuan_id' => $this->pusat->id,
            'tanggal_request' => now()->toDateString(), 'created_by' => auth()->id(),
        ]);
        $this->isi($this->binA, 100);
        $kedua = $this->produkRak('B-RAK-2');
        $this->isi($this->binB, 100, produk: $kedua);

        $this->penuh = $this->transfer([[$this->botol->id, 10]], ['request_id' => $request->id]);
        $this->travel(3)->days();
        $this->kurang = $this->transfer([[$kedua->id, 10]]);

        $layanan = app(PickingListService::class);
        $layanan->pilihPic($this->kurang->pickingList, auth()->id());
        $layanan->ubahQty($this->kurang->pickingList, [$this->kurang->pickingList->items[0]->id => 7], 'Fisik 7');
        $layanan->siapAmbil($this->kurang->pickingList);
    }

    /** @return array<int, string> nomor PL yang tampil */
    private function nomor(array $filter = []): array
    {
        $data = $this->getJson(route('picking-list.data', $filter))->assertOk()->json('data');

        return collect($data)->map(fn (array $b) => strip_tags($b['no_picking']))->sort()->values()->all();
    }

    public function test_daftar_memuat_dokumen_terkait(): void
    {
        $baris = collect($this->getJson(route('picking-list.data'))->json('data'))
            ->keyBy(fn (array $b) => strip_tags($b['no_picking']));
        $penuh = $baris[$this->penuh->pickingList->no_picking];
        $kurang = $baris[$this->kurang->pickingList->no_picking];

        $this->assertSame($this->penuh->no_transfer, $penuh['no_transfer']);
        $this->assertSame(['REQ-RIW-1', '<span class="st st--idle">Draft</span>', '-', '-'], [$penuh['no_request'], $penuh['status'], $penuh['pic'], $penuh['selisih']]);
        $this->assertSame(['-', '<span class="st st--waiting">Siap ambil</span>', auth()->user()->name, 'Ada selisih'], [$kurang['no_request'], $kurang['status'], $kurang['pic'], $kurang['selisih']]);
        $this->get(route('picking-list.index'))->assertOk()->assertSee('Export CSV');
    }

    public function test_tiap_filter_menyaring(): void
    {
        $penuh = $this->penuh->pickingList->no_picking;
        $kurang = $this->kurang->pickingList->no_picking;
        $hariIni = now()->toDateString();

        $this->assertSame([$penuh, $kurang], $this->nomor());
        $this->assertSame([$kurang], $this->nomor(['dari' => $hariIni]));
        $this->assertSame([$penuh], $this->nomor(['sampai' => now()->subDay()->toDateString()]));
        $this->assertSame([$kurang], $this->nomor(['status' => 'siap_ambil']));
        $this->assertSame([$kurang], $this->nomor(['pic' => auth()->id()]));
        $this->assertSame([$penuh], $this->nomor(['sku' => 'b-rak-1']));
        $this->assertSame([$kurang], $this->nomor(['selisih' => 1]));
        $this->assertSame([$penuh, $kurang], $this->nomor(['dari' => 'bukan-tanggal']));
    }

    public function test_dibatasi_akses_gudang(): void
    {
        $orang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $orang->gudangs()->sync([Gudang::where('id', '<>', $this->pusat->id)->where('id', '<>', $this->ops()->id)->firstOrFail()->id]);
        $this->actingAs($orang);

        $this->assertSame([], $this->nomor());
    }

    public function test_export_mengikuti_filter_dan_mengamankan_sel(): void
    {
        auth()->user()->update(['name' => '=cmd|calc']);

        $csv = $this->get(route('picking-list.export', ['selisih' => 1]))->assertOk()->streamedContent();

        $this->assertStringContainsString('"No. PL";"No. Transfer"', $csv);
        $this->assertStringContainsString($this->kurang->pickingList->no_picking, $csv);
        $this->assertStringNotContainsString($this->penuh->pickingList->no_picking, $csv);
        $this->assertStringContainsString("'=cmd|calc", $csv);
    }

    public function test_halaman_request_punya_tab_picking_list(): void
    {
        $this->get(route('requests.index'))->assertOk()
            ->assertSee(route('picking-list.index'))
            ->assertSee('Picking List');
    }

    public function test_tanggal_filter_tidak_sah_diabaikan(): void
    {
        $jumlah = $this->getJson(route('picking-list.data', ['draw' => 1, 'dari' => '2026-13-99']))->assertOk()->json('recordsFiltered');

        $this->assertSame(2, $jumlah);
    }
}
