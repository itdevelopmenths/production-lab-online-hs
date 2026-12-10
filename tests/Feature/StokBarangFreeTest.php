<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokBarangFreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
    }

    public function test_mutasi_manual_masuk_free(): void
    {
        $produk = Produk::where('sku', 'ALK-01')->firstOrFail();
        $gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $awal = app(StokService::class)->saldo($produk->id, $gudang->id);

        $this->post(route('stok.mutasi'), [
            'produk_id' => $produk->id, 'gudang_id' => $gudang->id,
            'tipe' => 'in_free', 'qty' => 10, 'catatan' => 'bonus',
        ])->assertSessionHas('success');

        $kartu = KartuStok::where('produk_id', $produk->id)->where('catatan', 'bonus')->firstOrFail();
        $this->assertSame('in', $kartu->tipe);
        $this->assertTrue($kartu->is_free);
        $this->assertEquals($awal + 10, app(StokService::class)->saldo($produk->id, $gudang->id));
        $this->get(route('stok.index'))->assertSee('value="in_free"', false);
    }
}
