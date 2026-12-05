<?php

namespace Tests\Unit;

use App\Services\Purchasing\RincianPenerimaanService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RincianPenerimaanServiceTest extends TestCase
{
    private function susun(float $fisik, array $input, float $po = 100): array
    {
        return app(RincianPenerimaanService::class)->susun($po, $fisik, $input, 'Alkohol', 'k');
    }

    private function r(string $jenis, float $qty, string $catatan = 'x'): array
    {
        return compact('jenis', 'qty', 'catatan');
    }

    #[DataProvider('kasusValid')]
    public function test_kasus_valid_menghasilkan_stok_yang_benar(float $fisik, array $input, float $sesuai, float $masuk, float $bersih): void
    {
        $baris = $this->susun($fisik, array_map(fn ($i) => $this->r(...$i), $input));
        $this->assertEquals($sesuai, collect($baris)->where('jenis', 'sesuai')->sum('qty'));
        $this->assertEquals(['masuk' => $masuk, 'bersih' => $bersih], app(RincianPenerimaanService::class)->hitungStok($fisik, $baris));
    }

    public static function kasusValid(): array
    {
        // fisik, [[jenis, qty]], sesuai, masuk, bersih
        return [
            'sesuai' => [100, [], 100, 100, 100],
            'rusak' => [90, [['rusak', 10]], 90, 100, 90],
            'kurang kirim' => [90, [['kurang_kirim', 10]], 90, 90, 90],
            'free' => [200, [['free', 100]], 100, 200, 200],
            'retur' => [120, [['retur', 20]], 100, 100, 100],
            'semua rusak' => [0, [['rusak', 100]], 0, 100, 0],
            'free dan rusak' => [190, [['free', 100], ['rusak', 10]], 90, 200, 190],
            'selisih nol' => [100, [['free', 10], ['rusak', 10]], 90, 110, 100],
            'desimal' => [89.7, [['rusak', 10.3]], 89.7, 100, 89.7],
        ];
    }

    #[DataProvider('kasusDitolak')]
    public function test_kasus_ditolak(float $fisik, array $input): void
    {
        $this->expectException(ValidationException::class);
        $this->susun($fisik, $input);
    }

    public static function kasusDitolak(): array
    {
        $r = fn ($jenis, $qty, $catatan = 'x') => compact('jenis', 'qty', 'catatan');

        return [
            'selisih belum dijelaskan' => [90, []],
            'jumlah tidak cocok' => [90, [$r('rusak', 5)]],
            'jenis tidak dikenal' => [90, [$r('hilang', 10)]],
            'sesuai dari klien' => [110, [$r('sesuai', 10)]],
            'qty nol' => [100, [$r('rusak', 0)]],
            'qty negatif' => [110, [$r('rusak', -10)]],
            'catatan kosong' => [90, [$r('rusak', 10, '  ')]],
            'catatan 501' => [90, [$r('rusak', 10, str_repeat('a', 501))]],
            'sesuai negatif' => [0, [$r('rusak', 150), $r('free', 50)]],
        ];
    }

    public function test_pesan_tolakan_memuat_nama_barang_dan_angka(): void
    {
        try {
            $this->susun(90, [$this->r('rusak', 5)]);
            $this->fail('Harus ditolak.');
        } catch (ValidationException $e) {
            $pesan = $e->errors()['k'][0];
            $this->assertStringContainsString('Alkohol', $pesan);
            $this->assertStringContainsString('-10', $pesan);
            $this->assertStringContainsString('-5', $pesan);
        }
    }

    public function test_baris_kosong_diabaikan(): void
    {
        $this->assertCount(1, $this->susun(100, [['jenis' => '', 'qty' => '', 'catatan' => '']]));
    }

    public function test_teks_catatan(): void
    {
        $s = app(RincianPenerimaanService::class);
        $free = $this->susun(200, [$this->r('free', 100, 'bonus')]);
        $this->assertSame('Penerimaan PO PO-1 (100 PO + 100 free)', $s->catatanMasuk('PO-1', $free));
        $this->assertSame('Free / Bonus Supplier 100: bonus', $s->ringkasan($free));
        $this->assertNull($s->ringkasan($this->susun(100, [])));
        $this->assertSame('Penerimaan PO PO-1', $s->catatanMasuk('PO-1', $this->susun(90, [$this->r('rusak', 10)])));
    }
}
