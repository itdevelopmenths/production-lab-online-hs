<?php

namespace Tests\Feature\Lokasi;

use App\Models\KartuStok;
use App\Models\PickingList;
use App\Models\Transfer;
use App\Services\Picking\PickingListService;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tanpa transaksi pembungkus test: pengulangan transaksi hanya terjadi di transaksi terluar. */
class SimpanBersamaanTest extends TestCase
{
    use DatabaseMigrations;
    use SiapkanPicking;

    protected function setUp(): void
    {
        // Diperiksa sebelum aplikasi boot: DatabaseMigrations menjalankan rollback, yang gagal di SQLite.
        if (getenv('DB_CONNECTION') !== 'pgsql') {
            $this->markTestSkipped('Kunci nomor dan pengulangan deadlock hanya bisa diuji di PostgreSQL.');
        }
        parent::setUp();
        $this->siapkanRak();
        $this->isi($this->binA, 10);
    }

    /** Meniru deadlock PostgreSQL pada penyimpanan pertama. */
    private function deadlockSekali(string $model): void
    {
        $sudah = false;
        $model::creating(function () use (&$sudah) {
            if (! $sudah) {
                $sudah = true;
                throw new \PDOException('SQLSTATE[40P01]: deadlock detected');
            }
        });
    }

    public function test_nomor_transfer_dan_picking_diantrekan(): void
    {
        config(['database.connections.kedua' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            $this->transfer([[$this->botol->id, 5]]);

            foreach (['TRF-', 'PL-'] as $jenis) {
                $hasil = DB::connection('kedua')->selectOne('select pg_try_advisory_xact_lock(hashtext(?)) as bebas', [$jenis.date('Ym').'-']);
                $this->assertFalse((bool) $hasil->bebas, $jenis);
            }
        } finally {
            DB::rollBack();
            DB::purge('kedua');
        }
    }

    public function test_kirim_diulang_tanpa_memotong_stok_dua_kali(): void
    {
        $transfer = $this->transfer([[$this->botol->id, 5]]);
        app(PickingListService::class)->siapAmbil($transfer->pickingList);
        $this->deadlockSekali(KartuStok::class);

        app(TransferService::class)->ship($transfer, auth()->user());

        $this->assertSame('dikirim', $transfer->status);
        $this->assertSame('dikirim', $transfer->fresh()->status);
        $this->assertEquals(5, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        $this->assertSame(1, KartuStok::where('referensi_tipe', 'transfer')->count());
    }

    public function test_buat_picking_diulang(): void
    {
        $transfer = $this->transfer([[$this->botol->id, 5]]);
        $transfer->pickingList->items()->delete();
        $transfer->pickingList->delete();
        $this->deadlockSekali(PickingList::class);

        $this->assertNotNull(app(PickingListService::class)->buat($transfer));
        $this->assertSame(1, PickingList::count());
    }

    public function test_simpan_transfer_dari_form_diulang(): void
    {
        $this->deadlockSekali(PickingList::class);

        $this->post(route('transfers.store'), [
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $this->pusat->id,
            'gudang_tujuan_id' => $this->ops()->id,
            'action' => 'save_draft',
            'items' => [['produk_id' => $this->botol->id, 'qty_dikirim' => 5]],
        ])->assertSessionHas('success');

        $this->assertSame([1, 1], [Transfer::count(), PickingList::count()]);
    }
}
