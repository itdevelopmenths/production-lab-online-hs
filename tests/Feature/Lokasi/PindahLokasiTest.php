<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\LokasiRak;
use App\Models\MutasiLokasi;
use App\Models\StokLokasi;
use App\Services\Lokasi\LokasiService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PindahLokasiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    private LokasiService $lokasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
        $this->lokasi = app(LokasiService::class);
    }

    public function test_penempatan_bisa_dipecah_dan_stok_gudang_tetap(): void
    {
        $lot = $this->isi($this->rcv, 1000, '2026-12-05');
        $kartu = KartuStok::count();

        $this->lokasi->pindah($lot->id, [['lokasi_id' => $this->binA->id, 'qty' => 600], ['lokasi_id' => $this->binB->id, 'qty' => 400]]);

        $this->assertEquals(0, $lot->fresh()->qty_sisa);
        $tujuan = StokLokasi::whereIn('lokasi_id', [$this->binA->id, $this->binB->id])->get();
        $this->assertEquals(['2026-12-05', '2026-12-05'], $tujuan->map(fn ($l) => $l->tanggal_fifo->toDateString())->all());
        $this->assertEquals(1000, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        $this->assertSame($kartu, KartuStok::count());
        $this->assertSame(2, MutasiLokasi::where('jenis', 'pindah')->where('referensi_tipe', 'penempatan')->count());
        $this->assertSame(1, MutasiLokasi::where('jenis', 'pindah')->distinct()->count('kelompok_id'));
    }

    public static function pindahDitolak(): array
    {
        return [
            'melebihi lot' => [[['A', 700]]],
            'total tujuan melebihi lot' => [[['A', 400], ['A', 300]]],
            'qty nol' => [[['A', 0]]],
            'tanpa tujuan' => [[]],
            'tujuan sama dengan asal' => [[['B', 100]]],
            'tujuan nonaktif' => [[['NONAKTIF', 100]]],
            'tujuan gudang lain' => [[['LAIN', 100]]],
            'tujuan area penerimaan tanpa izin' => [[['RCV', 100]]],
        ];
    }

    #[DataProvider('pindahDitolak')]
    public function test_pindah_ditolak_dan_lot_asal_tidak_berubah(array $tujuan): void
    {
        $lot = $this->isi($this->binB, 600);
        $nonaktif = $this->bin('B03');
        $nonaktif->update(['is_active' => false]);
        $lain = LokasiRak::create(['gudang_id' => Gudang::where('kode', 'GD-OPS')->value('id'), 'kode' => 'X-1-1', 'tipe' => 'simpan', 'is_active' => true]);
        $id = ['A' => $this->binA->id, 'B' => $this->binB->id, 'NONAKTIF' => $nonaktif->id, 'LAIN' => $lain->id, 'RCV' => $this->rcv->id];

        try {
            $this->lokasi->pindah($lot->id, array_map(fn ($t) => ['lokasi_id' => $id[$t[0]], 'qty' => $t[1]], $tujuan));
            $this->fail('Seharusnya ditolak.');
        } catch (LokasiException) {
            $this->assertEquals(600, $lot->fresh()->qty_sisa);
            $this->assertEquals(600, $this->saldoRak());
        }
    }

    public function test_manager_boleh_memindah_balik_ke_area_penerimaan(): void
    {
        $lot = $this->isi($this->binA, 50);

        $this->lokasi->pindah($lot->id, [['lokasi_id' => $this->rcv->id, 'qty' => 50]], 'koreksi', bolehKeRcv: true);

        $this->assertEquals(50, StokLokasi::where('lokasi_id', $this->rcv->id)->sum('qty_sisa'));
    }

    public function test_gudang_tidak_aktif_ditolak(): void
    {
        $lot = $this->isi($this->binA, 50);
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();

        $this->expectException(LokasiException::class);
        $this->lokasi->pindah($lot->id, [['lokasi_id' => $this->binB->id, 'qty' => 10]]);
    }

    public function test_memindahkan_seluruh_lot_dua_kali_ditolak(): void
    {
        $lot = $this->isi($this->binA, 50);
        $tujuan = [['lokasi_id' => $this->binB->id, 'qty' => 50]];
        $this->lokasi->pindah($lot->id, $tujuan);

        $this->expectException(LokasiException::class);
        $this->lokasi->pindah($lot->id, $tujuan);
    }
}
