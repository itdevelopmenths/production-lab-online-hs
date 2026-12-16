<?php

namespace Tests\Feature\Lokasi;

use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\Produk;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Lokasi\SaldoAwalLokasiService;
use App\Services\StampsBomImporter;
use App\Services\StokService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pergerakan stok dan perubahan "barang mana yang dicatat di rak" tidak boleh saling melewati,
 * dan kunci gudang tidak boleh bentrok dengan foreign key kartu_stok.
 */
class KunciKlasifikasiTest extends TestCase
{
    use DatabaseMigrations;
    use SiapkanRak;

    private const KUNCI = 'lokasi-rak.klasifikasi';

    protected function setUp(): void
    {
        // Diperiksa sebelum aplikasi boot: DatabaseMigrations menjalankan rollback, yang gagal di SQLite.
        if (getenv('DB_CONNECTION') !== 'pgsql') {
            $this->markTestSkipped('Kunci hanya bisa diuji di PostgreSQL.');
        }
        parent::setUp();
        $this->siapkanRak();
        config(['lokasi.aktivasi_dibuka' => true, 'database.connections.kedua' => config('database.connections.pgsql')]);
    }

    /** Jalankan aksi dalam transaksi yang dibatalkan, lalu periksa dari koneksi lain selagi kuncinya masih dipegang. */
    private function selagiBerjalan(callable $aksi, callable $periksa): void
    {
        DB::beginTransaction();
        try {
            $aksi();
            $periksa(DB::connection('kedua'));
        } finally {
            DB::rollBack();
            DB::purge('kedua');
        }
    }

    /** @return array<int, string> */
    private function sqlSelama(callable $aksi): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->selagiBerjalan($aksi, fn () => null);
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    private function urutan(array $sql, string $potongan): int
    {
        foreach ($sql as $i => $q) {
            if (str_contains($q, $potongan)) {
                return $i;
            }
        }
        $this->fail("Query `{$potongan}` tidak dijalankan.");
    }

    private function barangBelumRak(): Produk
    {
        $kategori = Kategori::create(['nama' => 'Bahan Uji', 'dicatat_di_rak' => false]);
        $produk = Produk::create(['kategori_id' => $kategori->id, 'sku' => 'BHN-UJI', 'nama' => 'Bahan Uji', 'tipe' => 'bahan', 'satuan' => 'pcs', 'is_active' => true]);
        app(StokService::class)->masuk($produk->id, $this->pusat->id, 10, 'mutasi_manual');

        return $produk;
    }

    private function pindahKategori(Produk $produk): void
    {
        $this->put(route('produk.update', $produk), [
            'sku' => $produk->sku, 'kategori_id' => $this->botol->kategori_id, 'nama_produk' => 'Bahan Uji',
            'tipe' => 'bahan', 'satuan' => 'pcs', 'satuan_order_moq' => 0, 'is_active' => 1,
        ])->assertSessionHas('success');
    }

    private function importBom(): void
    {
        $csv = tmpfile();
        fwrite($csv, "Item;Variant;Ingredient;Qty;Unit\nParfum Uji;;Botol B-RAK-1;1;pcs\n");
        rewind($csv);
        app(StampsBomImporter::class)->importFromHandle($csv);
    }

    private function saldoAwal(): SaldoAwalLokasiService
    {
        return app(SaldoAwalLokasiService::class);
    }

    public function test_pergerakan_stok_menunggu_perubahan_klasifikasi_yang_belum_selesai(): void
    {
        $produk = $this->barangBelumRak();
        $lain = DB::connection('kedua');
        $lain->beginTransaction();
        try {
            $lain->select('select pg_advisory_xact_lock(hashtext(?))', [self::KUNCI]);
            $lain->update('update kategori set dicatat_di_rak = true where id = ?', [$produk->kategori_id]);
            DB::statement("set lock_timeout = '300ms'");

            $this->expectException(QueryException::class);
            $this->expectExceptionMessage('55P03');
            // Barang ini belum punya baris stok di Toko, jadi tidak ada baris yang bisa dikunci.
            app(StokService::class)->masuk($produk->id, Gudang::where('tipe', 'operasional')->firstOrFail()->id, 1, 'mutasi_manual');
        } finally {
            $lain->rollBack();
            DB::statement('set lock_timeout = 0');
            DB::purge('kedua');
        }
    }

    public function test_perubahan_klasifikasi_menunggu_pergerakan_stok_yang_belum_selesai(): void
    {
        $produk = $this->barangBelumRak();
        $kategori = $produk->kategori()->firstOrFail();
        $aksi = [
            'centang kategori' => fn () => $this->put(route('kategori.update', $kategori), ['nama' => $kategori->nama, 'dicatat_di_rak' => '1'])->assertSessionHas('success'),
            'pindah kategori produk' => fn () => $this->pindahKategori($produk),
            'import BOM' => fn () => $this->importBom(),
            'nonaktifkan' => fn () => $this->saldoAwal()->nonaktifkan($this->pusat->id),
        ];

        foreach ($aksi as $nama => $jalankan) {
            $this->selagiBerjalan($jalankan, function ($lain) use ($nama) {
                $bebas = $lain->selectOne('select pg_try_advisory_xact_lock_shared(hashtext(?)) as bebas', [self::KUNCI])->bebas;
                $this->assertFalse((bool) $bebas, $nama);
            });
        }

        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $this->selagiBerjalan(fn () => $this->saldoAwal()->aktifkan($this->pusat->id), function ($lain) {
            $this->assertFalse((bool) $lain->selectOne('select pg_try_advisory_xact_lock_shared(hashtext(?)) as bebas', [self::KUNCI])->bebas, 'aktifkan');
        });
    }

    public function test_ganti_nama_kategori_tidak_menahan_pergerakan_stok(): void
    {
        $kategori = $this->botol->kategori()->firstOrFail();

        $this->selagiBerjalan(
            fn () => $this->put(route('kategori.update', $kategori), ['nama' => 'Nama Baru', 'dicatat_di_rak' => '1'])->assertSessionHas('success'),
            fn ($lain) => $this->assertTrue((bool) $lain->selectOne('select pg_try_advisory_xact_lock_shared(hashtext(?)) as bebas', [self::KUNCI])->bebas),
        );
    }

    public function test_kunci_klasifikasi_diambil_sebelum_kunci_baris(): void
    {
        $produk = $this->barangBelumRak();

        $sql = $this->sqlSelama(fn () => app(StokService::class)->masuk($produk->id, $this->pusat->id, 1, 'mutasi_manual'));
        $this->assertLessThan($this->urutan($sql, 'from "stok" where'), $this->urutan($sql, 'pg_advisory_xact_lock_shared'));

        $sql = $this->sqlSelama(fn () => $this->pindahKategori($produk));
        $this->assertLessThan($this->urutan($sql, 'update "produk"'), $this->urutan($sql, 'pg_advisory_xact_lock('));

        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $path = tempnam(sys_get_temp_dir(), 'saldo');
        file_put_contents($path, "Kode Barang,Tanggal FIFO,Nama Barang,Lokasi,Sisa Stok FIFO\nB-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
        $sql = $this->sqlSelama(fn () => $this->saldoAwal()->muat($this->pusat->id, $path, null, true, $this->botol->kategori_id));
        $this->assertLessThan($this->urutan($sql, 'for no key update'), $this->urutan($sql, 'pg_advisory_xact_lock_shared'));
    }

    public function test_kunci_gudang_tidak_bentrok_dengan_foreign_key_tetapi_menahan_picking(): void
    {
        app(StokService::class)->masuk($this->botol->id, $this->pusat->id, 10, 'mutasi_manual', lokasi: LokasiKonteks::masuk($this->binA->id, '2026-11-01'));
        DB::table('stok')->where('gudang_id', $this->pusat->id)->update(['qty_saat_ini' => 15]);
        $id = $this->pusat->id;

        $periksa = fn (string $nama) => function ($lain) use ($id, $nama) {
            $this->assertCount(1, $lain->select('select id from gudang where id = ? for key share nowait', [$id]), $nama);
            try {
                $lain->select('select id from gudang where id = ? for share nowait', [$id]);
                $this->fail("{$nama}: kunci gudang tidak lagi menahan penguncian bersama.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('55P03', $e->getMessage());
            }
        };

        $this->selagiBerjalan(fn () => $this->saldoAwal()->isiSelisihKeRcv($id, '2026-11-05'), $periksa('isi RCV'));
        $this->selagiBerjalan(fn () => $this->saldoAwal()->nonaktifkan($id), $periksa('nonaktifkan'));

        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $this->selagiBerjalan(fn () => $this->saldoAwal()->aktifkan($id), $periksa('aktifkan'));
    }
}
