<?php

namespace Tests\Feature\Lokasi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Modal yang ditolak server harus terbuka lagi dengan isian dan pesannya. */
class ModalDitolakTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    public function test_modal_pindah_terbuka_lagi_dengan_isian_dan_pesan(): void
    {
        $lot = $this->isi($this->binA, 10);
        $url = route('stok.lokasi.index', ['tab' => 'fifo']);

        $this->get($url)->assertSee('pindahOpen: false', false)->assertDontSee('data-modal-error', false);

        $this->followingRedirects()->from($url)->post(route('stok.lokasi.pindah'), [
            '_modal' => 'pindah',
            'stok_lokasi_id' => $lot->id,
            'tujuan' => [['lokasi_id' => $this->binB->id, 'qty' => 999]],
            'catatan' => 'catatan uji pindah',
        ])->assertSee('pindahOpen: true', false)
            ->assertSee('data-modal-error', false)
            ->assertSee('value="catatan uji pindah"', false);
    }

    public function test_lot_habis_tidak_membuka_modal(): void
    {
        $lot = $this->isi($this->binA, 10);
        $lot->update(['qty_sisa' => 0]);

        $this->withSession(['_old_input' => ['_modal' => 'pindah', 'stok_lokasi_id' => $lot->id]])
            ->get(route('stok.lokasi.index', ['tab' => 'fifo']))
            ->assertOk()->assertSee('pindahOpen: false', false);
    }

    public function test_modal_non_fifo_terbuka_lagi_hanya_untuk_itemnya(): void
    {
        $lot = $this->isi($this->binA, 10);
        $transfer = $this->transfer([[$this->botol->id, 5]]);
        $item = $transfer->items->first();
        $url = route('transfers.show', $transfer);

        $respons = $this->followingRedirects()->from($url)->put(route('transfers.picking.item', [$transfer, $item]), [
            '_modal' => "nonfifo-{$item->id}",
            'metode' => 'non_fifo',
            'ambil' => [$lot->id => 999],
            'alasan' => 'alasan uji non fifo',
        ]);

        $respons->assertSee('buka: true', false)
            ->assertSee('data-modal-error', false)
            ->assertSee('value="999"', false);
        // Form Simpan Qty juga punya field `alasan`; isiannya tidak boleh ikut terisi.
        $this->assertSame(1, substr_count($respons->getContent(), 'value="alasan uji non fifo"'));
    }

    public function test_modal_lokasi_dan_import_terbuka_lagi(): void
    {
        $url = route('lokasi-rak.index', ['gudang_id' => $this->pusat->id]);

        // Kode RB01-L01-B01 sudah dipakai binA.
        $this->followingRedirects()->from($url)->post(route('lokasi-rak.store'), [
            '_modal' => 'lokasi', 'gudang_id' => $this->pusat->id,
            'rak' => 'RB01', 'level' => 'L01', 'bin' => 'B01', 'tipe' => 'simpan',
        ])->assertSee('formOpen: true', false)->assertSee('data-modal-error', false);

        $this->followingRedirects()->from($url)->post(route('lokasi-rak.import'), [
            '_modal' => 'import-lokasi', 'gudang_id' => $this->pusat->id,
            'file' => UploadedFile::fake()->createWithContent('lokasi.csv', "salah\nx\n"),
        ])->assertSee('importOpen: true', false)->assertSee('data-modal-error', false);
    }
}
