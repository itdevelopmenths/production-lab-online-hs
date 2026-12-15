<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\User;
use App\Services\Lokasi\CadanganService;
use App\Services\Picking\PickingListService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UbahPickingListTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    private PickingListService $picking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
        $this->picking = app(PickingListService::class);
    }

    private function ditolak(callable $aksi): string
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->implode(' ');
        }

        $this->fail('Seharusnya ditolak.');
    }

    public function test_non_fifo_wajib_alasan(): void
    {
        [, , $c] = $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 500]]);

        $this->ditolak(fn () => $this->picking->nonFifo($t->pickingList, $t->items[0], [$c->id => 500], ' '));

        $this->picking->nonFifo($t->pickingList, $t->items[0], [$c->id => 500], 'Bin atas tidak terjangkau');
        $baris = $t->pickingList->items()->sole();
        $this->assertSame(['non_fifo', 500.0, 'Bin atas tidak terjangkau'], [$baris->metode, $baris->qty_ambil, $baris->alasan_override]);
    }

    public function test_non_fifo_menolak_lot_asing_total_berlebih_dan_qty_tidak_bulat(): void
    {
        $lot = $this->isi($this->binA, 100);
        $lain = $this->isi($this->binB, 100, '2026-11-01', $this->produkRak('B-RAK-2'));
        $t = $this->transfer([[$this->botol->id, 50]]);
        $coba = fn (array $ambil) => $this->ditolak(fn () => $this->picking->nonFifo($t->pickingList, $t->items[0], $ambil, 'uji'));

        $coba([$lain->id => 10]);
        $coba([999999 => 10]);
        $coba([$lot->id => 51]);
        $coba([$lot->id => 1.5]);
        $coba([$lot->id => -1]);
        $coba([]);

        $this->assertSame(['fifo', 50.0], [$t->pickingList->items()->sole()->metode, $t->pickingList->items()->sole()->qty_ambil]);
    }

    public function test_item_milik_transfer_lain_ditolak(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t1 = $this->transfer([[$this->botol->id, 10]]);
        $t2 = $this->transfer([[$this->botol->id, 10]]);

        $this->ditolak(fn () => $this->picking->nonFifo($t1->pickingList, $t2->items[0], [$lot->id => 5], 'uji'));
        $this->ditolak(fn () => $this->picking->kembaliFifo($t1->pickingList, $t2->items[0]));
        $this->ditolak(fn () => $this->picking->ubahQty($t1->pickingList, [$t2->pickingList->items[0]->id => 5], 'uji'));

        $this->assertSame([10.0, 10.0], [$t1->pickingList->items()->sole()->qty_ambil, $t2->pickingList->items()->sole()->qty_ambil]);
    }

    public function test_turunkan_qty_menurunkan_qty_kirim_dan_melepas_cadangan(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $baris = $t->pickingList->items[0];

        $this->ditolak(fn () => $this->picking->ubahQty($t->pickingList, [$baris->id => 60], ''));
        $this->picking->ubahQty($t->pickingList, [$baris->id => 60], 'Fisik hanya 60');

        $this->assertEquals(60, $t->items[0]->fresh()->qty_dikirim);
        $this->assertEquals([$lot->id => 60], app(CadanganService::class)->perLot([$lot->id]));
        $this->assertSame([80.0, 60.0, 'Fisik hanya 60'], [$baris->fresh()->qty_rekomendasi, $baris->fresh()->qty_ambil, $baris->fresh()->alasan_qty]);

        $this->picking->ubahQty($t->pickingList, [$baris->id => 80], null);
        $this->assertNull($baris->fresh()->alasan_qty);
    }

    public function test_qty_di_luar_batas_ditolak(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $baris = $t->pickingList->items[0];

        foreach ([81, -1, 10.5] as $qty) {
            $this->ditolak(fn () => $this->picking->ubahQty($t->pickingList, [$baris->id => $qty], 'uji'));
        }
        $this->assertEquals(80, $baris->fresh()->qty_ambil);
    }

    public function test_menaikkan_kembali_ditolak_bila_sudah_dipakai_dokumen_lain(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $baris = $t->pickingList->items[0];
        $this->picking->ubahQty($t->pickingList, [$baris->id => 60], 'uji');
        $this->transfer([[$this->botol->id, 40]]);

        $this->ditolak(fn () => $this->picking->ubahQty($t->pickingList, [$baris->id => 80], null));
        $this->assertEquals(60, $baris->fresh()->qty_ambil);
    }

    public function test_kembali_fifo_mengembalikan_rekomendasi(): void
    {
        [$a, , $c] = $this->contohPrd();
        $t = $this->transfer([[$this->botol->id, 500]]);
        $this->picking->nonFifo($t->pickingList, $t->items[0], [$c->id => 200], 'uji');
        $this->assertEquals(200, $t->items[0]->fresh()->qty_dikirim);

        $this->picking->kembaliFifo($t->pickingList, $t->items[0]);

        $this->assertEquals([$a->id => 500], $t->pickingList->items()->pluck('qty_ambil', 'stok_lokasi_id')->all());
        $this->assertEquals(500, $t->items[0]->fresh()->qty_dikirim);
    }

    public function test_siap_ambil_hanya_dari_draft(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);

        $this->picking->siapAmbil($t->pickingList);

        $this->assertSame('siap_ambil', $t->pickingList->fresh()->status);
        $this->ditolak(fn () => $this->picking->siapAmbil($t->pickingList));
    }

    public function test_form_lama_setelah_selesai_atau_transfer_batal_ditolak(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $baris = $t->pickingList->items[0];
        $semua = [
            fn () => $this->picking->ubahQty($t->pickingList, [$baris->id => 60], 'uji'),
            fn () => $this->picking->nonFifo($t->pickingList, $t->items[0], [$lot->id => 5], 'uji'),
            fn () => $this->picking->kembaliFifo($t->pickingList, $t->items[0]),
            fn () => $this->picking->pilihPic($t->pickingList, auth()->id()),
            fn () => $this->picking->siapAmbil($t->pickingList),
        ];

        $t->pickingList->fresh()->update(['status' => 'selesai']);
        foreach ($semua as $aksi) {
            $this->ditolak($aksi);
        }

        $t->pickingList->fresh()->update(['status' => 'draft']);
        app(TransferService::class)->cancel($t->fresh(), auth()->user(), 'uji');
        foreach ($semua as $aksi) {
            $this->ditolak($aksi);
        }
        $this->assertEquals(80, $baris->fresh()->qty_ambil);
    }

    public function test_pic_harus_punya_akses_gudang_asal_atau_tujuan(): void
    {
        $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $orang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $orang->forceFill(['warehouse_access_type' => 'assigned'])->save();
        $orang->gudangs()->sync([Gudang::whereNotIn('id', [$this->pusat->id, $t->gudang_tujuan_id])->firstOrFail()->id]);

        $this->ditolak(fn () => $this->picking->pilihPic($t->pickingList, $orang->id));
        $this->assertNotContains($orang->id, $this->picking->calonPic($t->pickingList)->pluck('id'));

        foreach ([$this->pusat->id, $t->gudang_tujuan_id] as $gudangId) {
            $orang->gudangs()->sync([$gudangId]);
            $this->assertContains($orang->id, $this->picking->calonPic($t->pickingList)->pluck('id'));
            $this->picking->pilihPic($t->pickingList, null);
            $this->picking->pilihPic($t->pickingList, $orang->id);
            $this->assertSame($orang->id, (int) $t->pickingList->fresh()->pic_user_id);
        }
    }

    public function test_non_fifo_menolak_lot_yang_sama_ditulis_dua_kali(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);

        $this->ditolak(fn () => $this->picking->nonFifo($t->pickingList, $t->items[0], [$lot->id => 40, '0'.$lot->id => 40], 'uji'));

        $this->assertSame(1, $t->pickingList->items()->count());
    }

    public function test_alasan_non_fifo_tetap_ada_saat_qty_dikurangi(): void
    {
        $lot = $this->isi($this->binA, 100);
        $t = $this->transfer([[$this->botol->id, 80]]);
        $this->picking->nonFifo($t->pickingList, $t->items[0], [$lot->id => 50], 'Bin atas');
        $baris = $t->pickingList->items()->firstOrFail();

        $this->picking->ubahQty($t->pickingList, [$baris->id => 30], 'Fisik 30');
        $this->assertSame(['Bin atas', 'Fisik 30'], [$baris->fresh()->alasan_override, $baris->fresh()->alasan_qty]);

        $this->picking->ubahQty($t->pickingList, [$baris->id => 50], null);
        $this->assertSame(['Bin atas', null], [$baris->fresh()->alasan_override, $baris->fresh()->alasan_qty]);
    }

    /** Sebelum ada alasan_qty, alasan pengurangan qty disimpan di alasan_override baris FIFO. */
    public function test_migration_memindahkan_alasan_qty_lama_milik_baris_fifo(): void
    {
        $lot = $this->isi($this->binA, 100);
        $fifo = $this->transfer([[$this->botol->id, 10]])->pickingList->items()->firstOrFail();
        $kedua = $this->transfer([[$this->botol->id, 10]]);
        $this->picking->nonFifo($kedua->pickingList, $kedua->items[0], [$lot->id => 10], 'Bin atas');
        $nonFifo = $kedua->pickingList->items()->firstOrFail();
        $fifo->forceFill(['alasan_override' => 'Fisik kurang'])->save();
        $migration = require database_path('migrations/2026_12_09_000003_add_alasan_qty_to_picking_list_items.php');

        $migration->down();
        $migration->up();

        $this->assertSame([null, 'Fisik kurang'], [$fifo->fresh()->alasan_override, $fifo->fresh()->alasan_qty]);
        $this->assertSame(['Bin atas', null], [$nonFifo->fresh()->alasan_override, $nonFifo->fresh()->alasan_qty]);
    }
}
