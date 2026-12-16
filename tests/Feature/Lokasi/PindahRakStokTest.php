<?php

namespace Tests\Feature\Lokasi;

use App\Models\Produk;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tombol Pindah Rak (RCV ↔ rak) di halaman Stok & Mutasi. */
class PindahRakStokTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function masukSebagai(string $akun): void
    {
        $this->actingAs(User::where('email', "{$akun}@heavenscent.id")->firstOrFail());
    }

    private function aksiBaris(string $sku): string
    {
        $baris = collect($this->getJson(route('stok.data', ['gudang_id' => $this->pusat->id, 'length' => -1]))->assertOk()->json('data'))
            ->firstWhere('sku', $sku);

        $this->assertNotNull($baris, "Baris {$sku} tidak ada di tabel stok.");

        return $baris['action'];
    }

    public function test_baris_barang_rak_punya_tombol_pindah_rak(): void
    {
        $this->isi($this->rcv, 100);

        $aksi = $this->aksiBaris('B-RAK-1');

        $this->assertStringContainsString('Pindah Rak', $aksi);
        $this->assertStringContainsString('pindah-rak', $aksi);
        $this->assertStringContainsString('&quot;produk_id&quot;:'.$this->botol->id, $aksi);
        $this->assertStringContainsString('&quot;gudang_id&quot;:'.$this->pusat->id, $aksi);
    }

    public function test_barang_di_luar_rak_tanpa_tombol(): void
    {
        $produk = Produk::whereDoesntHave('kategori', fn ($q) => $q->where('dicatat_di_rak', true))->firstOrFail();
        app(StokService::class)->masuk($produk->id, $this->pusat->id, 5, 'mutasi_manual');

        $this->assertStringNotContainsString('Pindah Rak', $this->aksiBaris($produk->sku));
    }

    public function test_info_lokasi_menandai_rak_yang_terisi(): void
    {
        $this->isi($this->binA, 5, produk: $this->produkRak('B-RAK-2'));

        $lokasi = $this->getJson(route('stok.lokasi-info', ['produk_id' => $this->botol->id, 'gudang_id' => $this->pusat->id]))
            ->assertOk()->json('lokasi');
        $rak = collect($lokasi)->where('tipe', 'simpan')->map(fn (array $l) => [$l['kode'], (bool) $l['terisi']])->values()->all();

        // Rak berisi barang lain tetap dihitung terisi.
        $this->assertSame([['RB01-L01-B01', true], ['RB01-L01-B02', false]], $rak);
    }

    public function test_tanpa_izin_pindah_lokasi_tanpa_tombol_dan_modal(): void
    {
        $this->isi($this->rcv, 100);
        $this->masukSebagai('gudang');
        auth()->user()->roles->first()->revokePermissionTo('lokasi.mutasi');

        $this->assertStringNotContainsString('Pindah Rak', $this->aksiBaris('B-RAK-1'));
        $this->get(route('stok.index'))->assertOk()->assertDontSee('id="form-pindah-rak"', false);
    }

    public function test_arah_rak_ke_rcv_hanya_untuk_pemegang_koreksi(): void
    {
        $this->get(route('stok.index'))->assertOk()
            ->assertSee('id="form-pindah-rak"', false)
            ->assertSee('Kembalikan ke RCV');

        $this->masukSebagai('gudang');

        $this->get(route('stok.index'))->assertOk()
            ->assertSee('id="form-pindah-rak"', false)
            ->assertDontSee('Kembalikan ke RCV');
    }

    public function test_pindah_yang_ditolak_membuka_modal_lagi_dengan_pesannya(): void
    {
        $lot = $this->isi($this->rcv, 10);

        $this->followingRedirects()
            ->from(route('stok.index'))
            ->post(route('stok.lokasi.pindah'), [
                '_modal' => 'pindah_rak',
                'produk_id' => $this->botol->id,
                'gudang_id' => $this->pusat->id,
                'label' => 'B-RAK-1 uji',
                'arah' => 'ke_rak',
                'stok_lokasi_id' => $lot->id,
                'tujuan' => [['lokasi_id' => $this->binA->id, 'qty' => 99]],
            ])
            ->assertOk()
            ->assertSee('data-modal-error', false)
            ->assertSee('melebihi isi lot')
            ->assertSee('B-RAK-1 uji');

        $this->assertEquals(10, $lot->fresh()->qty_sisa);
    }
}
