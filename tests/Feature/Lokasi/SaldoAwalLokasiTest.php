<?php

namespace Tests\Feature\Lokasi;

use App\Exceptions\LokasiException;
use App\Models\KartuStok;
use App\Models\Kategori;
use App\Models\MutasiLokasi;
use App\Models\Produk;
use App\Models\StokLokasi;
use App\Models\User;
use App\Services\Lokasi\SaldoAwalLokasiService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaldoAwalLokasiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanRak;

    private const JUDUL = "Kode Barang,Tanggal FIFO,Nama Barang,Lokasi,Sisa Stok FIFO\n";

    private SaldoAwalLokasiService $saldoAwal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanRak();
        $this->pusat->forceFill(['pakai_lokasi_rak' => false])->save();
        $this->saldoAwal = app(SaldoAwalLokasiService::class);
        config(['lokasi.aktivasi_dibuka' => true]);
    }

    private function csv(string $isi): string
    {
        $path = tempnam(sys_get_temp_dir(), 'saldo');
        file_put_contents($path, $isi);

        return $path;
    }

    private function muat(string $baris): int
    {
        return $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL.$baris))['lot'];
    }

    private function stok(float $qty, ?Produk $produk = null): void
    {
        app(StokService::class)->setAbsolut(($produk ?? $this->botol)->id, $this->pusat->id, $qty);
    }

    private function ditolak(callable $aksi): string
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            return implode(' ', $e->errors()['file']);
        } catch (LokasiException $e) {
            return $e->getMessage();
        }
        $this->fail('Seharusnya ditolak.');
    }

    public function test_aktivasi_dibuka_secara_bawaan(): void
    {
        $this->assertTrue((require config_path('lokasi.php'))['aktivasi_dibuka']);
    }

    public function test_tanggal_pengganti_hanya_mengisi_sel_tanggal_yang_kosong(): void
    {
        $hasil = $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL
            ."B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-RAK-1,,x,RB01-L01-B02,5\n"), '2026-10-01');

        $this->assertSame(['lot' => 2, 'total' => 15.0, 'lot_tanggal_pengganti' => 1, 'barang_baru' => [], 'dinolkan' => []], $hasil);
        $this->assertSame(['2026-10-01', '2026-11-01'], StokLokasi::orderBy('tanggal_fifo')->get()->map(fn ($l) => $l->tanggal_fifo->toDateString())->all());

        $pesan = $this->ditolak(fn () => $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL."B-RAK-1,kemarin,x,RB01-L01-B01,10\n"), '2026-10-01'));
        $this->assertStringContainsString('tidak terbaca', $pesan);
    }

    public function test_unggah_dengan_tanggal_pengganti_menampilkan_total(): void
    {
        $file = fn () => UploadedFile::fake()->createWithContent('saldo.csv', self::JUDUL."B-RAK-1,,x,RB01-L01-B01,3.647\n");

        $this->post(route('gudang.lokasi.muat', $this->pusat), ['file' => $file(), 'tanggal_pengganti' => '2026-10-01'])
            ->assertSessionHas('success', 'Saldo awal dimuat: 1 lot, total 3.647 pcs. 1 lot memakai tanggal 01/10/2026.');

        $this->post(route('gudang.lokasi.muat', $this->pusat), ['file' => $file(), 'tanggal_pengganti' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('tanggal_pengganti');

        $this->get(route('gudang.lokasi.show', $this->pusat))->assertSee('name="tanggal_pengganti"', false);
    }

    private function muatLengkap(string $baris): array
    {
        return $this->saldoAwal->muat($this->pusat->id, $this->csv(self::JUDUL.$baris), null, true, $this->botol->kategori_id);
    }

    public function test_lengkap_membuat_barang_mengisi_stok_dan_bisa_diaktifkan(): void
    {
        $this->stok(3700);

        $hasil = $this->muatLengkap("B-RAK-1,01/11/2026,x,RB01-L01-B01,3.647\nB10,01/11/2026,,RB01-L01-B01,10\nb10,02/11/2026,Botol Hitam,RB01-L01-B02,5\n");

        $this->assertSame(['B10'], $hasil['barang_baru']);
        $baru = Produk::where('sku', 'B10')->firstOrFail();
        $this->assertSame(
            ['Botol Hitam', 'Botol Hitam', 'kemas', 'pcs', $this->botol->kategori_id],
            [$baru->nama, $baru->nama_produk, $baru->tipe, $baru->satuan, $baru->kategori_id],
        );
        $this->assertSame(1, Produk::whereRaw('upper(sku) = ?', ['B10'])->count());
        $this->assertEquals(15, app(StokService::class)->saldo($baru->id, $this->pusat->id));
        $this->assertEquals(3647, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
        $this->saldoAwal->aktifkan($this->pusat->id);
    }

    public function test_lengkap_dimuat_dua_kali_tidak_menggandakan(): void
    {
        $baris = "B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n";
        $this->muatLengkap($baris);
        $kartu = KartuStok::count();

        $this->assertSame([], $this->muatLengkap($baris)['barang_baru']);
        $this->assertSame(1, Produk::where('sku', 'B10')->count());
        $this->assertSame($kartu, KartuStok::count());
        $this->assertEquals(10, StokLokasi::sum('qty_sisa'));
    }

    public function test_muat_ulang_lengkap_menolkan_stok_yang_dihapus_dari_file(): void
    {
        $this->muatLengkap("B-1O,01/11/2026,Salah,RB01-L01-B01,10\n");

        $hasil = $this->muatLengkap("B-10,01/11/2026,Benar,RB01-L01-B01,10\n");

        $this->assertSame(['B-1O'], $hasil['dinolkan']);
        $salah = Produk::where('sku', 'B-1O')->firstOrFail();
        $this->assertEquals(0, app(StokService::class)->saldo($salah->id, $this->pusat->id));
        $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
    }

    public function test_stok_yang_diubah_transaksi_lain_tidak_dinolkan(): void
    {
        $this->muatLengkap("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB10,01/11/2026,Botol,RB01-L01-B02,5\n");
        $this->stok(12);

        $this->assertSame([], $this->muatLengkap("B10,01/11/2026,Botol,RB01-L01-B02,5\n")['dinolkan']);
        $this->assertEquals(12, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    }

    public function test_stok_yang_tidak_berasal_dari_saldo_awal_tidak_dinolkan(): void
    {
        $this->stok(10);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");

        $this->assertSame([], $this->muatLengkap("B10,01/11/2026,Botol,RB01-L01-B01,5\n")['dinolkan']);
        // Muat tanpa mode lengkap tidak pernah mengubah stok.
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
        $this->assertEquals(5, app(StokService::class)->saldo(Produk::where('sku', 'B10')->value('id'), $this->pusat->id));
        $this->assertEquals(10, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    }

    public function test_lengkap_ditolak_seluruhnya_tanpa_menyimpan_apa_pun(): void
    {
        $tanpaRak = Kategori::create(['nama' => 'Tanpa Rak']);
        Produk::create(['kategori_id' => $tanpaRak->id, 'sku' => 'NR-1', 'nama' => 'Bukan Rak', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
        $sebelum = [Produk::count(), KartuStok::count(), 0];

        $buruk = [
            'B11,01/11/2026,Botol,RB01-L01-B01,-1.944' => 'negatif',
            'B12,01/11/2026,,RB01-L01-B01,10' => 'nama barang kosong',
            str_repeat('K', 31).',01/11/2026,Botol,RB01-L01-B01,10' => '30 karakter',
            'B13,01/11/2026,'.str_repeat('n', 151).',RB01-L01-B01,10' => '150 karakter',
            "B14,01/11/2026,Botol \xE9,RB01-L01-B01,10" => 'UTF-8',
            ',01/11/2026,Botol,RB01-L01-B01,10' => 'kode barang kosong',
            'NR-1,01/11/2026,x,RB01-L01-B01,10' => 'bukan kategori',
        ];

        foreach ($buruk as $baris => $alasan) {
            $pesan = $this->ditolak(fn () => $this->muatLengkap("B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n{$baris}\n"));
            $this->assertStringContainsString('Baris 3', $pesan, $alasan);
            $this->assertStringContainsString($alasan, $pesan);
            $this->assertTrue(mb_check_encoding($pesan, 'UTF-8'), $alasan);
        }

        $this->assertSame($sebelum, [Produk::count(), KartuStok::count(), StokLokasi::count()]);
    }

    public function test_lengkap_butuh_kategori_rak_hanya_bila_ada_barang_baru(): void
    {
        $tanpaRak = Kategori::create(['nama' => 'Tanpa Rak']);
        $file = $this->csv(self::JUDUL."B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n");

        foreach ([null, $tanpaRak->id] as $kategoriId) {
            $this->assertStringContainsString('kategori', $this->ditolak(fn () => $this->saldoAwal->muat($this->pusat->id, $file, null, true, $kategoriId)));
        }

        $lama = $this->csv(self::JUDUL."B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
        $this->assertSame(1, $this->saldoAwal->muat($this->pusat->id, $lama, null, true)['lot']);
    }

    // Penjaga perilaku lama: sudah lulus sebelum implementasi.
    public function test_tanpa_mode_lengkap_stok_tidak_berubah(): void
    {
        $this->stok(12);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");

        $this->assertEquals(12, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
    }

    public function test_qty_desimal_ditolak_dan_tidak_menyimpan_apa_pun(): void
    {
        $pesan = $this->ditolak(fn () => $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-RAK-1,02/11/2026,x,RB01-L01-B01,\"12,5\"\n"));

        $this->assertStringContainsString('harus bulat', $pesan);
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_muat_memeriksa_ulang_status_aktif_di_dalam_transaksi(): void
    {
        // Meniru aktivasi yang terjadi selagi file dibaca.
        $diaktifkan = false;
        DB::listen(function ($query) use (&$diaktifkan) {
            if (! $diaktifkan && str_contains($query->sql, 'from "produk"')) {
                $diaktifkan = true;
                DB::table('gudang')->where('id', $this->pusat->id)->update(['pakai_lokasi_rak' => true]);
            }
        });

        $this->ditolak(fn () => $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n"));

        $this->assertTrue($diaktifkan);
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_parse_qty_dan_tanggal(): void
    {
        foreach (['3.647' => 3647.0, '1000' => 1000.0, '219.000' => 219000.0, '12,5' => 12.5, '-1.944' => -1944.0] as $teks => $nilai) {
            $this->assertSame($nilai, SaldoAwalLokasiService::parseQty((string) $teks), (string) $teks);
        }
        foreach (['1.5', '12,555', 'abc', '1.00.000', '0.500', ''] as $teks) {
            $this->assertNull(SaldoAwalLokasiService::parseQty($teks), $teks);
        }
        $this->assertSame('2026-11-12', SaldoAwalLokasiService::parseTanggal('12 November 2026'));
        $this->assertSame('2026-01-02', SaldoAwalLokasiService::parseTanggal('2 Januari 2026'));
        $this->assertSame('2026-11-12', SaldoAwalLokasiService::parseTanggal('12/11/2026'));
        $this->assertNull(SaldoAwalLokasiService::parseTanggal('31 Februari 2026'));
        $this->assertNull(SaldoAwalLokasiService::parseTanggal(''));
    }

    public function test_muat_lalu_selisih_lalu_aktifkan(): void
    {
        $this->stok(3700);

        $this->assertSame(1, $this->muat("B-RAK-1,12 November 2026,x,RB01-L01-B01,3.647\n,,,,0\n"));
        $this->assertEquals(53, $this->saldoAwal->selisih($this->pusat->id)->first()['selisih']);

        $this->stok(3647);
        $this->saldoAwal->aktifkan($this->pusat->id);

        $this->assertTrue((bool) $this->pusat->fresh()->pakai_lokasi_rak);
        $this->assertSame(1, MutasiLokasi::where('referensi_tipe', 'saldo_awal')->where('jenis', 'masuk')->count());
    }

    public function test_file_bermasalah_ditolak_seluruhnya_dengan_nomor_baris(): void
    {
        $kategori = Kategori::create(['nama' => 'Tanpa Rak']);
        Produk::create(['kategori_id' => $kategori->id, 'sku' => 'NR-1', 'nama' => 'Bukan Rak', 'tipe' => 'kemas', 'satuan' => 'pcs', 'is_active' => true]);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");

        $buruk = [
            'XXX,01/11/2026,x,RB01-L01-B01,10',
            'B-RAK-1,01/11/2026,x,RB99-L01-B01,10',
            'NR-1,01/11/2026,x,RB01-L01-B01,10',
            'B-RAK-1,01/11/2026,x,RB01-L01-B01,-1.944',
            'B-RAK-1,,x,RB01-L01-B01,10',
            'B-RAK-1,01/11/2026,x,RB01-L01-B01,1.5',
        ];

        foreach ($buruk as $baris) {
            $pesan = $this->ditolak(fn () => $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B02,5\n{$baris}\n"));
            $this->assertStringContainsString('Baris 3', $pesan, $baris);
        }

        $this->assertEquals(10, StokLokasi::sum('qty_sisa'));
        $this->ditolak(fn () => $this->muat(",,,,0\n"));
        $this->assertEquals(10, StokLokasi::sum('qty_sisa'));
    }

    public function test_baris_sama_dijumlahkan_dan_muat_ulang_mengganti(): void
    {
        $this->assertSame(1, $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-RAK-1,1 November 2026,x,RB01-L01-B01,5\n"));
        $this->assertEquals(15, StokLokasi::sum('qty_sisa'));

        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B02,7\n");

        $this->assertEquals(7, StokLokasi::sum('qty_sisa'));
        $this->assertSame($this->binB->id, StokLokasi::firstOrFail()->lokasi_id);
    }

    public function test_aktivasi_memasukkan_stok_tanpa_lokasi_ke_rcv(): void
    {
        $lain = $this->produkRak('B-RAK-2');
        $this->stok(10);
        $this->stok(4.5, $lain);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
        $kartu = KartuStok::count();

        $this->assertSame(['masuk' => 1, 'dikurangi' => 0], $this->saldoAwal->aktifkan($this->pusat->id, '2026-11-05'));

        $lot = StokLokasi::where('produk_id', $lain->id)->firstOrFail();
        $this->assertSame([$this->rcv->id, 4.5, '2026-11-05'], [$lot->lokasi_id, (float) $lot->qty_sisa, $lot->tanggal_fifo->toDateString()]);
        $this->assertSame($kartu, KartuStok::count());
        $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
        $this->assertSame(2, MutasiLokasi::where(['referensi_tipe' => 'saldo_awal', 'jenis' => 'masuk'])->count());
    }

    public function test_aktivasi_mengurangi_lot_tertua_lebih_dulu(): void
    {
        $this->stok(15);
        $this->muat("B-RAK-1,02/11/2026,x,RB01-L01-B01,10\nB-RAK-1,01/11/2026,x,RB01-L01-B02,5\n");
        $this->stok(8);

        $this->assertSame(['masuk' => 0, 'dikurangi' => 1], $this->saldoAwal->aktifkan($this->pusat->id));

        $this->assertSame([['2026-11-02', 8.0]], StokLokasi::get()->map(fn ($l) => [$l->tanggal_fifo->toDateString(), (float) $l->qty_sisa])->all());
    }

    public function test_aktivasi_menghapus_lot_barang_tanpa_stok_dan_bukan_rak(): void
    {
        $lepas = $this->produkRak('B-LEPAS');
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\nB-LEPAS,01/11/2026,x,RB01-L01-B02,3\n");
        $this->stok(3, $lepas);
        $lepas->update(['kategori_id' => Kategori::create(['nama' => 'Tanpa Rak'])->id]);

        $this->assertSame(['masuk' => 0, 'dikurangi' => 2], $this->saldoAwal->aktifkan($this->pusat->id));

        $this->assertSame(0, StokLokasi::count());
    }

    public function test_aktivasi_ditolak_bila_stok_sistem_minus(): void
    {
        $this->stok(5);
        DB::table('stok')->where('gudang_id', $this->pusat->id)->where('produk_id', $this->botol->id)->update(['qty_saat_ini' => -2]);

        $this->assertStringContainsString('Stok sistem minus: B-RAK-1', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));
        $this->assertFalse((bool) $this->pusat->fresh()->pakai_lokasi_rak);
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_aktivasi_kedua_ditolak_tanpa_menggandakan_lot(): void
    {
        $this->stok(10);
        $this->saldoAwal->aktifkan($this->pusat->id);

        $this->assertStringContainsString('sudah aktif', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));
        $this->assertSame(10.0, $this->saldoRak());
    }

    public function test_aktif_lagi_setelah_nonaktif_tanpa_muat_saldo_awal(): void
    {
        $this->stok(10);
        $this->saldoAwal->aktifkan($this->pusat->id);
        $this->saldoAwal->nonaktifkan($this->pusat->id);
        $this->saldoAwal->aktifkan($this->pusat->id);

        $this->assertSame(10.0, $this->saldoRak());
    }

    public function test_aktivasi_ditolak_saat_stok_negatif_diizinkan_atau_masih_dikunci(): void
    {
        $this->pusat->forceFill(['allow_negative_stock' => true])->save();
        $this->assertStringContainsString('Negatif', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));

        $this->pusat->forceFill(['allow_negative_stock' => false])->save();
        config(['lokasi.aktivasi_dibuka' => false]);
        $this->assertStringContainsString('dikunci', $this->ditolak(fn () => $this->saldoAwal->aktifkan($this->pusat->id)));

        $this->assertFalse((bool) $this->pusat->fresh()->pakai_lokasi_rak);
    }

    public function test_muat_ditolak_saat_aktif_dan_bisa_lagi_setelah_dinonaktifkan(): void
    {
        $this->stok(10);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n");
        $this->saldoAwal->aktifkan($this->pusat->id);

        $this->ditolak(fn () => $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B02,10\n"));

        $this->saldoAwal->nonaktifkan($this->pusat->id);

        $this->assertFalse((bool) $this->pusat->fresh()->pakai_lokasi_rak);
        $this->assertSame(0, StokLokasi::count());
        $this->assertSame(1, MutasiLokasi::where('referensi_tipe', 'nonaktifkan')->where('jenis', 'keluar')->count());
        $this->assertSame(1, $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B02,10\n"));
    }

    public function test_halaman_unggah_dan_tombol_aktifkan_terkunci(): void
    {
        config(['lokasi.aktivasi_dibuka' => false]);
        $this->stok(12);

        $this->post(route('gudang.lokasi.muat', $this->pusat), [
            'file' => UploadedFile::fake()->createWithContent('saldo.csv', self::JUDUL."B-RAK-1,01/11/2026,x,RB01-L01-B01,10\n"),
        ])->assertSessionHas('success');

        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertOk()
            ->assertSee('B-RAK-1')
            ->assertSee('sedang dikunci');

        $this->get(route('lokasi-rak.index', ['gudang_id' => $this->pusat->id]))->assertSee(route('gudang.lokasi.show', $this->pusat));
    }

    private function unggahLengkap(): TestResponse
    {
        return $this->post(route('gudang.lokasi.muat', $this->pusat), [
            'file' => UploadedFile::fake()->createWithContent('saldo.csv', self::JUDUL."B10,01/11/2026,Botol Hitam,RB01-L01-B01,10\n"),
            'lengkap' => '1',
            'kategori_id' => $this->botol->kategori_id,
        ]);
    }

    public function test_mode_lengkap_lewat_halaman(): void
    {
        $this->get(route('gudang.lokasi.show', $this->pusat))->assertSee('name="lengkap"', false)->assertSee('Kemasan Rak');

        $this->unggahLengkap()->assertSessionHas('success', 'Saldo awal dimuat: 1 lot, total 10 pcs. 1 barang baru: B10.');
    }

    public function test_mode_lengkap_butuh_izin_buat_barang_dan_opname(): void
    {
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->actingAs($gudang);

        $this->get(route('gudang.lokasi.show', $this->pusat))->assertOk()->assertDontSee('name="lengkap"', false);
        $this->unggahLengkap()->assertForbidden();

        $gudang->givePermissionTo('stok.opname');
        $this->unggahLengkap()->assertForbidden();

        $this->assertFalse(Produk::where('sku', 'B10')->exists());
    }

    public function test_hasil_muat_tetap_tampil_di_halaman(): void
    {
        $this->followingRedirects();

        $this->unggahLengkap()
            ->assertSee('Hasil Muat Terakhir')
            ->assertSee('Saldo awal dimuat: 1 lot, total 10 pcs. 1 barang baru: B10.');
    }

    public function test_halaman_menjelaskan_cara_membereskan_stok_dari_muat_sebelumnya(): void
    {
        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertSee('Memuat ulang mengganti isi rak sebelumnya')
            ->assertSee('Muat ulang menolkan stok barang');
    }

    public function test_spasi_tak_terlihat_tidak_membuat_barang_kembar(): void
    {
        $hasil = $this->muatLengkap("N2\u{00A0},01/11/2026,Botol,RB01-L01-B01,10\n\u{200B}N2,02/11/2026,Botol,RB01-L01-B02,5\n");

        $this->assertSame(['N2'], $hasil['barang_baru']);
        $this->assertSame(1, Produk::where('sku', 'like', '%N2%')->count());

        // Juga cocok dengan barang yang sudah ada.
        $this->assertSame(1, $this->muat("B-RAK-1\u{00A0},01/11/2026,x,RB01-L01-B01,10\n"));
    }

    public function test_error_rumus_tidak_menjadi_barang(): void
    {
        $sebelum = Produk::count();

        foreach (['#N/A,01/11/2026,Botol', '#REF!,01/11/2026,Botol', 'B15,01/11/2026,#N/A', 'B16,01/11/2026,#VALUE!'] as $awal) {
            $pesan = $this->ditolak(fn () => $this->muatLengkap("{$awal},RB01-L01-B01,10\n"));
            $this->assertStringContainsString('error rumus', $pesan, $awal);
        }

        $this->assertSame($sebelum, Produk::count());
    }

    public function test_role_gudang_bisa_muat_tapi_tidak_bisa_aktifkan(): void
    {
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->get(route('gudang.lokasi.show', $this->pusat))->assertOk();
        $this->post(route('gudang.lokasi.aktifkan', $this->pusat))->assertForbidden();
        $this->post(route('gudang.lokasi.nonaktifkan', $this->pusat))->assertForbidden();
    }

    public function test_selisih_lebih_masuk_ke_rcv_tanpa_mengubah_stok(): void
    {
        $this->stok(100);
        $this->muat("B-RAK-1,01/11/2026,x,RB01-L01-B01,30\n");
        $this->aktif();
        $kartu = KartuStok::count();

        $hasil = $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05');

        $this->assertSame(['lot' => 1, 'total' => 70.0], $hasil);
        $lot = StokLokasi::where('lokasi_id', $this->rcv->id)->firstOrFail();
        $this->assertSame([70.0, '2026-11-05'], [(float) $lot->qty_sisa, $lot->tanggal_fifo->toDateString()]);
        $this->assertSame(100.0, $this->saldoRak());
        $this->assertSame($kartu, KartuStok::count());
        $this->assertTrue($this->saldoAwal->selisih($this->pusat->id)->isEmpty());
        $this->assertSame(1, MutasiLokasi::where('referensi_tipe', 'saldo_awal')->where('ke_lokasi_id', $this->rcv->id)->count());
    }

    public function test_isi_rcv_menambah_lot_rcv_bertanggal_sama(): void
    {
        $this->stok(15);
        $this->muat("B-RAK-1,01/11/2026,x,RCV,10\n");
        $this->aktif();

        $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-01');

        $this->assertSame([15.0], StokLokasi::pluck('qty_sisa')->map(fn ($q) => (float) $q)->all());
    }

    public function test_isi_rcv_melewati_selisih_minus_dan_bukan_barang_rak(): void
    {
        $minus = $this->produkRak('B-MINUS');
        $bukanRak = $this->produkRak('B-LEPAS');
        $this->stok(5);
        $this->stok(10, $minus);
        $this->stok(8, $bukanRak);
        $this->isiLotMentah($minus, 12);
        $this->isiLotMentah($bukanRak, 3);
        $bukanRak->update(['kategori_id' => Kategori::create(['nama' => 'Bukan Rak', 'dicatat_di_rak' => false])->id]);
        $this->aktif();

        $this->assertSame(['lot' => 1, 'total' => 5.0], $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05'));
        $this->assertSame([12.0, 3.0], [$this->saldoRak($minus), $this->saldoRak($bukanRak)]);
    }

    public function test_isi_rcv_ditolak_bila_tidak_ada_selisih_lebih(): void
    {
        $this->aktif();

        $this->assertStringContainsString('Tidak ada selisih lebih', $this->ditolakIsi());
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_isi_rcv_ditolak_di_gudang_belum_aktif(): void
    {
        $this->stok(5);

        $this->assertStringContainsString('belum aktif', $this->ditolakIsi());
        $this->assertSame(0, StokLokasi::count());
    }

    public function test_halaman_menampilkan_ringkasan_dan_aktifkan_lewat_form(): void
    {
        $this->stok(12);

        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertSee('1 barang masuk RCV, 0 barang lotnya dikurangi')
            ->assertSee('name="tanggal_fifo"', false)
            ->assertDontSee('Masukkan selisih ke RCV');

        $this->post(route('gudang.lokasi.aktifkan', $this->pusat), ['tanggal_fifo' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('tanggal_fifo');
        $this->assertFalse((bool) $this->pusat->fresh()->pakai_lokasi_rak);

        $this->post(route('gudang.lokasi.aktifkan', $this->pusat), ['tanggal_fifo' => now()->toDateString()])
            ->assertSessionHas('success', 'Lokasi rak diaktifkan. 1 barang masuk RCV, 0 barang lotnya dikurangi.');
        $this->assertSame(12.0, $this->saldoRak());
    }

    public function test_tanpa_izin_aktivasi_hanya_melihat_keterangan(): void
    {
        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());

        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertSee('Aktivasi butuh izin Aktivasi Lokasi Rak')
            ->assertDontSee('name="tanggal_fifo"', false);
    }

    public function test_stok_minus_mematikan_tombol_aktifkan(): void
    {
        $this->stok(5);
        DB::table('stok')->where('gudang_id', $this->pusat->id)->update(['qty_saat_ini' => -2]);

        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertSee('Stok minus, bereskan lewat Stock Opname: B-RAK-1');
    }

    private function aktif(): void
    {
        $this->pusat->forceFill(['pakai_lokasi_rak' => true])->save();
    }

    public function test_isi_rcv_saat_aktif_membuat_lot_dan_log_tanpa_mengubah_stok(): void
    {
        $this->stok(12.5);
        $this->aktif();
        $kartu = KartuStok::count();

        $hasil = $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05');

        $this->assertSame(['lot' => 1, 'total' => 12.5], $hasil);
        $this->assertSame(12.5, $this->saldoRak());
        $this->assertEquals(12.5, app(StokService::class)->saldo($this->botol->id, $this->pusat->id));
        $this->assertSame($kartu, KartuStok::count());
        $this->assertSame(1, MutasiLokasi::where(['jenis' => 'masuk', 'referensi_tipe' => 'saldo_awal', 'ke_lokasi_id' => $this->rcv->id, 'produk_id' => $this->botol->id])->count());

        $this->assertStringContainsString('Tidak ada selisih lebih', $this->ditolakIsi());
        $this->assertSame(12.5, $this->saldoRak());
    }

    public function test_isi_rcv_saat_aktif_hanya_mengisi_yang_belum_punya_lot(): void
    {
        $this->stok(100);
        $this->aktif();
        $this->isi($this->rcv, 30, '2026-11-05');

        $this->assertSame(100.0, $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05')['total']);
        $this->assertSame(130.0, $this->saldoRak());
    }

    public function test_tombol_isi_rcv_saat_aktif(): void
    {
        $this->stok(12.5);
        $this->aktif();

        $this->get(route('gudang.lokasi.show', $this->pusat))
            ->assertSee('Masukkan selisih ke RCV')
            ->assertSee('Qty desimal ikut masuk RCV.');

        $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), ['tanggal_fifo' => now()->toDateString()])
            ->assertSessionHas('success', '1 lot dimasukkan ke RCV, total 12,50.');
    }

    public function test_tombol_isi_rcv_di_halaman(): void
    {
        $this->get(route('gudang.lokasi.show', $this->pusat))->assertDontSee('Masukkan selisih ke RCV');

        $this->stok(210);
        $this->aktif();
        $this->get(route('gudang.lokasi.show', $this->pusat))->assertSee('Masukkan selisih ke RCV');

        $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), ['tanggal_fifo' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('tanggal_fifo');
        $this->assertSame(0, StokLokasi::count());

        $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), ['tanggal_fifo' => now()->toDateString()])
            ->assertRedirect(route('gudang.lokasi.show', $this->pusat))
            ->assertSessionHas('success', '1 lot dimasukkan ke RCV, total 210.');
        $this->assertSame(210.0, $this->saldoRak());
    }

    public function test_isi_rcv_butuh_izin_kelola_lokasi(): void
    {
        $this->stok(5);
        $this->aktif();
        $data = ['tanggal_fifo' => now()->toDateString()];

        $this->actingAs(User::where('email', 'purchasing@heavenscent.id')->firstOrFail());
        $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), $data)->assertForbidden();

        $this->actingAs(User::where('email', 'gudang@heavenscent.id')->firstOrFail());
        $this->post(route('gudang.lokasi.isi-rcv', $this->pusat), $data)->assertSessionHas('success');
    }

    private function ditolakIsi(): string
    {
        try {
            $this->saldoAwal->isiSelisihKeRcv($this->pusat->id, '2026-11-05');
        } catch (ValidationException $e) {
            return implode(' ', $e->errors()['selisih']);
        }
        $this->fail('Seharusnya ditolak.');
    }

    private function isiLotMentah(Produk $produk, float $qty): void
    {
        StokLokasi::create([
            'gudang_id' => $this->pusat->id, 'lokasi_id' => $this->binA->id, 'produk_id' => $produk->id,
            'tanggal_fifo' => '2026-11-01', 'qty_sisa' => $qty, 'sumber_tipe' => 'saldo_awal', 'sumber_id' => '',
        ]);
    }
}
