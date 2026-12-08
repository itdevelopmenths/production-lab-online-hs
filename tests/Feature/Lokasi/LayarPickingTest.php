<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\User;
use App\Services\Picking\PickingListService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayarPickingTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    private function orang(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_detail_menampilkan_picking_dan_kirim_menunggu_siap_ambil(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 150]]);

        $this->get(route('transfers.show', $t))->assertOk()
            ->assertSee($t->pickingList->no_picking)
            ->assertSee('RB01-L01-B01')
            ->assertSee('Tidak Cukup')
            ->assertSee(route('transfers.picking.siap-ambil', $t))
            ->assertDontSee(route('transfers.ship', $t));

        $this->post(route('transfers.picking.siap-ambil', $t))->assertSessionHas('success');

        $this->get(route('transfers.show', $t))->assertSee(route('transfers.ship', $t));
    }

    public function test_ubah_qty_lewat_http(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $baris = $t->pickingList->items[0];

        $this->put(route('transfers.picking.qty', $t), ['qty' => [$baris->id => 60], 'alasan' => 'Fisik 60'])
            ->assertSessionHas('success');

        $this->assertEquals(60, $t->items[0]->fresh()->qty_dikirim);
        $this->get(route('transfers.show', $t))->assertSee('Koreksi lewat Mutasi Manual')->assertSee('Fisik 60');
    }

    public function test_non_fifo_fifo_dan_pic_lewat_http(): void
    {
        [$a, , $c] = $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 500]]);
        $url = route('transfers.picking.item', [$t, $t->items[0]]);

        $this->put($url, ['metode' => 'non_fifo', 'ambil' => [$c->id => 500, $a->id => ''], 'alasan' => 'uji'])
            ->assertSessionHas('success');
        $this->assertSame($c->id, $t->pickingList->items()->sole()->stok_lokasi_id);

        $this->put($url, ['metode' => 'fifo'])->assertSessionHas('success');
        $this->assertSame($a->id, $t->pickingList->items()->sole()->stok_lokasi_id);

        $this->put(route('transfers.picking.pic', $t), ['pic_user_id' => auth()->id()])->assertSessionHas('success');
        $this->assertSame(auth()->id(), (int) $t->pickingList->fresh()->pic_user_id);
    }

    public function test_operasional_hanya_melihat(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $this->actingAs($this->orang('operasional@heavenscent.id'));

        $this->get(route('transfers.show', $t))->assertOk()
            ->assertSee($t->pickingList->no_picking)
            ->assertDontSee(route('transfers.picking.qty', $t))
            ->assertDontSee(route('transfers.picking.siap-ambil', $t));
        $this->post(route('transfers.picking.siap-ambil', $t))->assertForbidden();
    }

    public function test_tanpa_akses_gudang_asal_ditolak(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $orang = $this->orang('gudang@heavenscent.id');
        $orang->gudangs()->sync([Gudang::where('id', '<>', $this->pusat->id)->firstOrFail()->id]);
        $this->actingAs($orang);

        $this->post(route('transfers.picking.siap-ambil', $t))->assertForbidden();
        $this->put(route('transfers.picking.qty', $t), ['qty' => []])->assertForbidden();
        $this->assertSame('draft', $t->pickingList->fresh()->status);
    }

    public function test_non_fifo_butuh_izin_override(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $orang = $this->orang('gudang@heavenscent.id');
        $orang->gudangs()->sync([$this->pusat->id]);
        $orang->roles->first()->revokePermissionTo('picking.override');
        $this->actingAs($orang->fresh());

        $this->put(route('transfers.picking.item', [$t, $t->items[0]]), ['metode' => 'non_fifo', 'ambil' => [$lot->id => 10], 'alasan' => 'uji'])
            ->assertForbidden();
    }

    public function test_item_milik_transfer_lain_ditolak(): void
    {
        $this->isi($this->binA, 100);
        $t1 = $this->transfer([[$this->botol->id, 10]]);
        $t2 = $this->transfer([[$this->botol->id, 10]]);

        // bootstrap/app.php mengubah 404 menjadi kembali dengan pesan error.
        $this->put(route('transfers.picking.item', [$t1, $t2->items[0]]), ['metode' => 'fifo'])
            ->assertRedirect()->assertSessionHas('error')->assertSessionMissing('success');
    }

    public function test_tombol_buat_untuk_draft_lama(): void
    {
        $this->isi($this->binA, 100);
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $t = $this->transfer([[$this->botol->id, 10]]);
        $this->pusat->forceFill(['pakai_lokasi_rak' => true])->save();

        $this->get(route('transfers.show', $t))->assertSee('Buat Picking List')->assertDontSee(route('transfers.ship', $t));
        $this->post(route('transfers.picking.buat', $t))->assertSessionHas('success');
        $this->assertSame('draft', $t->pickingList()->sole()->status);
    }

    public function test_form_buat_transfer_mengenal_gudang_berlokasi(): void
    {
        $this->get(route('transfers.create'))->assertOk()
            ->assertViewHas('gudangBerlokasi', fn ($ids) => $ids->contains((string) $this->pusat->id))
            ->assertSee('Kirim setelah Picking List Siap Ambil.');
    }

    public function test_pilihan_lot_non_fifo_menghitung_cadangan_item_sendiri_sebagai_bebas(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $this->transfer([[$this->botol->id, 15]]);

        $pilihan = app(PickingListService::class)->lotPilihan($t->pickingList, $t->items[0]);

        $this->assertEquals([[85.0, 80.0]], $pilihan->map(fn ($l) => [$l['bebas'], $l['dipilih']])->all());
    }

    public function test_panel_menahan_form_lain_selama_qty_belum_disimpan(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);

        $this->get(route('transfers.show', $t))->assertSee('Klik Simpan Qty dulu', false);
    }

    public function test_hitung_ulang_fifo_tampil_tanpa_izin_override(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $orang = $this->orang('gudang@heavenscent.id');
        $orang->gudangs()->sync([$this->pusat->id]);
        $orang->roles->first()->revokePermissionTo('picking.override');

        $this->actingAs($orang->fresh())->get(route('transfers.show', $t))
            ->assertSee('Hitung ulang FIFO')
            ->assertDontSee('Pilih lot sendiri (NON FIFO)');
    }

    public function test_form_transfer_tahu_barang_mana_yang_dicatat_di_rak(): void
    {
        $biasa = Produk::bahan()->firstOrFail();

        $this->get(route('transfers.create'))
            ->assertViewHas('produkRak', fn ($ids) => $ids->contains((string) $this->botol->id) && ! $ids->contains((string) $biasa->id))
            ->assertSee('butuhPicking()', false);
    }

    /**
     * Tombol yang sudah disabled saat form disusun tidak ikut terkirim, sehingga action=ship hilang
     * dan "Kirim Sekarang" hanya menyimpan draft. Tidak ada test JS, jadi yang dijaga penundaannya.
     */
    public function test_form_transfer_baru_mengunci_tombol_setelah_data_terkirim(): void
    {
        $this->get(route('transfers.create'))
            ->assertSee('setTimeout(() => { this.submitting = true; });', false)
            ->assertDontSee("\n                    this.submitting = true;\n", false);
    }

    public function test_alasan_lama_di_alasan_override_tetap_tampil(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $t->pickingList->items()->update(['alasan_override' => 'Alasan lama']);

        $this->get(route('transfers.show', $t))->assertSee('Alasan lama');
    }
}
