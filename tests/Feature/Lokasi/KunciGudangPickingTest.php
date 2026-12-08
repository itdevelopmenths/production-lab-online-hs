<?php

namespace Tests\Feature\Lokasi;

use App\Services\Picking\PickingListService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tanpa transaksi pembungkus test, supaya datanya terlihat oleh koneksi kedua. */
class KunciGudangPickingTest extends TestCase
{
    use DatabaseMigrations;
    use SiapkanPicking;

    protected function setUp(): void
    {
        // Diperiksa sebelum aplikasi boot: DatabaseMigrations menjalankan rollback, yang gagal di SQLite.
        if (getenv('DB_CONNECTION') !== 'pgsql') {
            $this->markTestSkipped('Kunci baris hanya bisa diuji di PostgreSQL.');
        }
        parent::setUp();
    }

    public function test_buat_picking_menahan_perubahan_gudang(): void
    {
        $this->siapkanRak();
        $this->isi($this->binA, 10);
        $t = $this->transfer([[$this->botol->id, 5]]);
        $t->pickingList->items()->delete();
        $t->pickingList->delete();
        config(['database.connections.kedua' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            app(PickingListService::class)->buat($t);
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('55P03');
            // NO KEY UPDATE tidak bentrok dengan kunci foreign key, hanya dengan kunci eksplisit.
            DB::connection('kedua')->select('select id from gudang where id = ? for no key update nowait', [$this->pusat->id]);
        } finally {
            DB::rollBack();
            DB::purge('kedua');
        }
    }
}
