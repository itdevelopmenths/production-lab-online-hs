<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\LokasiRak;
use App\Services\Lokasi\CadanganService;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\LokasiService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CadanganTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    public function test_pindah_hanya_boleh_sebesar_sisa_bebas(): void
    {
        $lot = $this->isi($this->binA, 100);
        $pl = $this->cadangkan($lot, 70);
        $layanan = app(LokasiService::class);

        try {
            $layanan->pindah($lot->id, [['lokasi_id' => $this->binB->id, 'qty' => 31]]);
            $this->fail('harus ditolak');
        } catch (LokasiException $e) {
            $this->assertStringContainsString($pl->no_picking, $e->getMessage());
        }

        $layanan->pindah($lot->id, [['lokasi_id' => $this->binB->id, 'qty' => 30]]);
        $this->assertEquals(70, $lot->fresh()->qty_sisa);
    }

    public function test_mutasi_keluar_melewati_qty_yang_dicadangkan(): void
    {
        $a = $this->isi($this->binA, 50, '2026-11-01');
        $b = $this->isi($this->binA, 50, '2026-11-05');
        $this->cadangkan($a, 40);

        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 20, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id));

        $this->assertEquals(40, $a->fresh()->qty_sisa);
        $this->assertEquals(40, $b->fresh()->qty_sisa);
    }

    public function test_keluar_dari_lot_tertentu_tidak_boleh_memakan_cadangan(): void
    {
        $lot = $this->isi($this->binA, 100);
        $pl = $this->cadangkan($lot, 70);
        $keluar = fn (float $qty) => app(StokService::class)->keluar($this->botol->id, $this->pusat->id, $qty, 'mutasi_manual', lokasi: LokasiKonteks::dariLot([$lot->id => $qty]));

        try {
            $keluar(31);
            $this->fail('harus ditolak');
        } catch (LokasiException $e) {
            $this->assertStringContainsString($pl->no_picking, $e->getMessage());
        }

        $this->assertEquals(100, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        $keluar(30);
        $this->assertEquals(70, $lot->fresh()->qty_sisa);
    }

    public function test_picking_selesai_atau_batal_tidak_mencadangkan(): void
    {
        $lot = $this->isi($this->binA, 100);
        $this->cadangkan($lot, 40, 'selesai');
        $this->cadangkan($lot, 30, 'dibatalkan');
        $this->cadangkan($lot, 20, 'siap_ambil');

        $this->assertEquals([$lot->id => 20], app(CadanganService::class)->perLot([$lot->id]));
    }

    public function test_tersedia_per_produk_mengurangi_cadangan_dan_karantina(): void
    {
        $karantina = $this->bin('Q01');
        $karantina->update(['tipe' => LokasiRak::TIPE_KARANTINA]);
        $lot = $this->isi($this->binA, 100);
        $this->isi($karantina, 25);
        $this->cadangkan($lot, 70);

        $this->assertEquals(30, app(CadanganService::class)->tersediaPerProduk($this->pusat->id)[$this->botol->id]);
    }
}
