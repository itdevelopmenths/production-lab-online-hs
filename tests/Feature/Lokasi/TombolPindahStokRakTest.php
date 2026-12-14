<?php

namespace Tests\Feature\Lokasi;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tombol Pindah di Stok per Lokasi dan info qty bebas pada form pindah. */
class TombolPindahStokRakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function aksi(string $tab): array
    {
        return collect($this->getJson(route('stok.lokasi.data', ['tab' => $tab]))->assertOk()->json('data'))
            ->pluck('action', 'kode_lokasi')->all();
    }

    public function test_stok_per_lokasi_punya_tombol_pindah_ke_lot_barang_di_lokasi_itu(): void
    {
        $this->isi($this->binA, 5);

        $aksi = $this->aksi('lokasi');

        $url = route('stok.lokasi.index', ['tab' => 'fifo', 'gudang_id' => $this->pusat->id, 'lokasi_id' => $this->binA->id, 'produk_id' => $this->botol->id]);
        $this->assertStringContainsString('href="'.e($url).'"', $aksi['RB01-L01-B01']);
        $this->assertStringContainsString('>Pindah</a>', $aksi['RB01-L01-B01']);
        // Bin kosong tidak punya apa pun untuk dipindah.
        $this->assertSame('', $aksi['RB01-L01-B02']);
        $this->get(route('stok.lokasi.index'))->assertSee('>Aksi</th>', false);
    }

    public function test_stok_per_lokasi_tanpa_izin_mutasi_tidak_punya_kolom_aksi(): void
    {
        $this->isi($this->binA, 5);
        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail());

        $this->assertSame('', $this->aksi('lokasi')['RB01-L01-B01']);
        $this->get(route('stok.lokasi.index'))->assertDontSee('>Aksi</th>', false);
    }

    public function test_form_pindah_menerima_qty_bebas_dan_nomor_penahan(): void
    {
        $lot = $this->isi($this->binA, 110);
        $picking = $this->cadangkan($lot, 20);

        $tombol = html_entity_decode($this->aksi('fifo')['RB01-L01-B01'], ENT_QUOTES);

        $this->assertStringContainsString('"qty":110', $tombol);
        $this->assertStringContainsString('"dicadangkan":20', $tombol);
        $this->assertStringContainsString('"tersedia":90', $tombol);
        $this->assertStringContainsString('"penahan":"'.$picking->no_picking.'"', $tombol);
    }

    public function test_form_pindah_tanpa_cadangan_bebas_seluruh_isi_lot(): void
    {
        $this->isi($this->binA, 5);

        $tombol = html_entity_decode($this->aksi('fifo')['RB01-L01-B01'], ENT_QUOTES);

        $this->assertStringContainsString('"dicadangkan":0', $tombol);
        $this->assertStringContainsString('"tersedia":5', $tombol);
        $this->assertStringContainsString('"penahan":""', $tombol);
    }
}
