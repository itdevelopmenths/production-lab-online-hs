<?php

namespace Tests\Feature\Lokasi;

use App\Services\Lokasi\LokasiKonteks;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Semua penulis lot mengunci urut id, supaya dua transaksi tidak saling menunggu. */
class UrutanKunciTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanPicking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
    }

    /** @return array<int, string> query pada tabel lot selama aksi berjalan */
    private function sqlLot(callable $aksi): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $aksi();

        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'from "stok_lokasi" where')));
    }

    public function test_keluar_fifo_mengunci_lot_urut_id(): void
    {
        $this->isi($this->binA, 10);

        $q = $this->sqlLot(fn () => app(StokService::class)->keluar($this->botol->id, $this->pusat->id, 5, 'mutasi_manual', lokasi: LokasiKonteks::dariLokasi($this->binA->id)));

        $this->assertStringContainsString('order by "id" asc', $q[0]);
        $this->assertStringNotContainsString('order by "tanggal_fifo"', $q[0]);
    }

    public function test_buat_picking_mengunci_lot_semua_barang_sekaligus(): void
    {
        $kedua = $this->produkRak('B-RAK-2');
        $this->isi($this->binA, 10);
        $this->isi($this->binB, 10, produk: $kedua);

        $q = $this->sqlLot(fn () => $this->transfer([[$kedua->id, 1], [$this->botol->id, 1]]));

        $this->assertStringContainsString('"produk_id" in', $q[0]);
        $this->assertStringContainsString('order by "id" asc', $q[0]);
    }
}
