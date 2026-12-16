<?php

namespace Tests\Feature\Lokasi;

use App\Models\BatchProduksi;
use App\Models\KartuStok;
use App\Models\PickingList;
use App\Models\Produk;
use App\Models\Transfer;
use App\Services\Lokasi\SaldoAwalLokasiService;
use App\Services\Picking\PickingListService;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Database\QueryException;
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

    public function test_isi_rcv_otomatis_tidak_bentrok_dengan_kunci_foreign_key_gudang(): void
    {
        config(['database.connections.kedua' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            app(SaldoAwalLokasiService::class)->masukkanOtomatisKeRcv([$this->botol->id]);

            // Penulis kartu_stok mengambil FOR KEY SHARE pada gudang sambil memegang baris stok.
            $this->assertCount(1, DB::connection('kedua')->select('select id from gudang where id = ? for key share nowait', [$this->pusat->id]));

            // Aktifkan dan Nonaktifkan tetap harus menunggu.
            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('55P03');
            DB::connection('kedua')->select('select id from gudang where id = ? for update nowait', [$this->pusat->id]);
        } finally {
            DB::rollBack();
            DB::purge('kedua');
        }
    }

    public function test_aktivasi_menahan_ubah_kategori_dan_produk_sampai_selesai(): void
    {
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        config(['lokasi.aktivasi_dibuka' => true, 'database.connections.kedua' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            app(SaldoAwalLokasiService::class)->aktifkan($this->pusat->id);

            foreach (['kategori' => $this->botol->kategori_id, 'produk' => $this->botol->id] as $tabel => $id) {
                try {
                    DB::connection('kedua')->select("select id from {$tabel} where id = ? for no key update nowait", [$id]);
                    $this->fail("Baris {$tabel} masih bisa diubah selagi aktivasi berjalan.");
                } catch (QueryException $e) {
                    $this->assertStringContainsString('55P03', $e->getMessage());
                }
            }
        } finally {
            DB::rollBack();
            DB::purge('kedua');
        }
    }

    public function test_kirim_hasil_batch_mengunci_baris_batch(): void
    {
        $batch = BatchProduksi::create([
            'no_batch' => 'BATCH-KUNCI',
            'produk_id' => Produk::create(['sku' => 'PJ-KUNCI', 'nama' => 'Produk Jadi Uji', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true])->id,
            'qty_rencana' => 10,
            'qty_baik' => 10,
            'gudang_operasional_id' => $this->ops()->id,
            'status' => 'selesai',
            'tanggal' => now()->toDateString(),
            'created_by' => auth()->id(),
        ]);
        config(['database.connections.kedua' => config('database.connections.pgsql')]);

        DB::beginTransaction();
        try {
            $this->post(route('batches.kirim', $batch))->assertSessionHas('success');

            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('55P03');
            // NO KEY UPDATE tidak bentrok dengan kunci foreign key, hanya dengan kunci eksplisit.
            DB::connection('kedua')->select('select id from batch_produksi where id = ? for no key update nowait', [$batch->id]);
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
