<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\LokasiRak;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Layar stok per rak tanpa pilihan gudang harus bisa membedakan lokasi antar gudang. */
class SemuaGudangTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    public function test_semua_gudang_menampilkan_gudang(): void
    {
        $lain = Gudang::where('kode', '!=', 'GD-PUSAT')->firstOrFail();
        $lain->forceFill(['pakai_lokasi_rak' => true])->save();
        LokasiRak::create(['gudang_id' => $lain->id, 'kode' => 'RB09-L01-B01', 'rak' => 'RB09', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan', 'is_active' => true]);
        $this->isi($this->binA, 10);
        $this->isi($this->rcv, 3);

        foreach (['lokasi', 'fifo', 'belum', 'mutasi'] as $tab) {
            $baris = collect($this->getJson(route('stok.lokasi.data', ['tab' => $tab]))->assertOk()->json('data'));
            // Log mutasi menyebut gudang lewat Gudang Dari / Gudang Ke, tanpa kolom Gudang.
            $this->assertTrue($baris->contains($tab === 'mutasi' ? 'gudang_ke' : 'gudang', $this->pusat->nama), $tab);
            $this->assertSame($tab !== 'mutasi', array_key_exists('gudang', $baris->first()), $tab);
        }

        $this->get(route('stok.lokasi.index'))->assertSee('RB01-L01-B01 — '.$this->pusat->nama);
        $this->assertStringContainsString('Gudang;', $this->get(route('stok.lokasi.export', ['tab' => 'fifo']))->streamedContent());

        $pusat = ['tab' => 'fifo', 'gudang_id' => $this->pusat->id];
        $this->assertArrayNotHasKey('gudang', $this->getJson(route('stok.lokasi.data', $pusat))->json('data.0'));
        $this->get(route('stok.lokasi.index', $pusat))->assertDontSee('<option value="RB09"', false);
        // Rak milik gudang lain yang tertinggal di URL diabaikan.
        $this->assertNotEmpty($this->getJson(route('stok.lokasi.data', $pusat + ['rak' => 'RB09']))->json('data'));
    }

    public function test_satu_gudang_rak_tanpa_kolom_gudang(): void
    {
        $this->isi($this->binA, 10);

        $this->assertArrayNotHasKey('gudang', $this->getJson(route('stok.lokasi.data', ['tab' => 'fifo']))->json('data.0'));
    }
}
