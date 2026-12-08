<?php

namespace Tests\Feature\Lokasi;

use App\Models\Kategori;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\LokasiRingkasanService;
use App\Services\StokService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RingkasanDanRekonsiliasiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    public function test_rekonsiliasi_melaporkan_selisih(): void
    {
        $lot = $this->isi($this->binA, 10);
        $this->artisan('stok:rekonsiliasi-lokasi')->assertExitCode(0);

        $lot->update(['qty_sisa' => 8]);
        $this->artisan('stok:rekonsiliasi-lokasi')->expectsOutputToContain('B-RAK-1')->assertExitCode(1);
        $this->assertEquals(8, $lot->fresh()->qty_sisa);
    }

    public function test_lot_kosong_barang_yang_keluar_dari_rak_bukan_selisih(): void
    {
        $this->isi($this->binA, 5);
        app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 5, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id));
        Kategori::findOrFail($this->botol->kategori_id)->update(['dicatat_di_rak' => false]);
        app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 100, 'mutasi_manual');

        $this->artisan('stok:rekonsiliasi-lokasi')->assertExitCode(0);
    }

    public function test_rekonsiliasi_dijadwalkan_harian(): void
    {
        $jadwal = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'stok:rekonsiliasi-lokasi'));

        $this->assertSame('0 0 * * *', $jadwal?->expression);
    }

    public function test_ringkasan_menghitung_bin_tanpa_area_penerimaan(): void
    {
        $this->isi($this->binA, 10);
        $this->isi($this->rcv, 4, '2026-01-01');

        $r = app(LokasiRingkasanService::class)->untuk(null);

        $this->assertSame([1, 2, 1, 1, 1], [$r['bin_terisi'], $r['total_bin'], $r['bin_kosong'], $r['jenis_barang'], $r['belum_ditempatkan']]);
        $this->assertEquals(['pcs' => 14], $r['total_per_satuan']);
        $this->assertSame(0, $r['rcv_lebih_sehari']);
    }

    public function test_barang_lebih_dari_sehari_di_rcv_dihitung(): void
    {
        $lot = $this->isi($this->rcv, 4);
        $lot->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->assertSame(1, app(LokasiRingkasanService::class)->untuk(null)['rcv_lebih_sehari']);
        $this->assertNull(app(LokasiRingkasanService::class)->untuk([]));
    }

    public function test_beranda_menampilkan_kartu_hanya_bila_ada_gudang_aktif(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('Bin Terisi');
        $this->get(route('stok.lokasi.index'))->assertOk()->assertSee('Bin Terisi');

        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();

        $this->assertNull(app(LokasiRingkasanService::class)->untuk(null));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Bin Terisi');
    }
}
