<?php

namespace Tests\Unit;

use App\Services\Purchasing\RincianPenerimaanService;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RincianPenerimaanServiceTest extends TestCase
{
    private function susun(array $input, float $po = 100): array
    {
        return app(RincianPenerimaanService::class)->susun($po, $input, 'Alkohol', 'k');
    }

    private function r(string $jenis, float $qty, string $catatan = 'x'): array
    {
        return compact('jenis', 'qty', 'catatan');
    }

    #[DataProvider('kasusValid')]
    public function test_kasus_valid_menghasilkan_stok_yang_benar(float $fisik, array $input, float $sesuai, float $masuk, float $bersih): void
    {
        $baris = $this->susun(array_map(fn ($i) => $this->r(...$i), $input));
        $this->assertEquals($fisik, app(RincianPenerimaanService::class)->qtyFisik(100, $baris));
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
        ];
    }

    #[DataProvider('kasusDitolak')]
    public function test_kasus_ditolak(array $input): void
    {
        $this->expectException(ValidationException::class);
        $this->susun($input);
    }

    public static function kasusDitolak(): array
    {
        $r = fn ($jenis, $qty, $catatan = 'x') => compact('jenis', 'qty', 'catatan');

        return [
            'qty desimal' => [[$r('rusak', 10.3)]],
            'jenis tidak dikenal' => [[$r('hilang', 10)]],
            'sesuai dari klien' => [[$r('sesuai', 10)]],
            'qty nol' => [[$r('rusak', 0)]],
            'qty negatif' => [[$r('rusak', -10)]],
            'catatan kosong' => [[$r('rusak', 10, '  ')]],
            'catatan 501' => [[$r('rusak', 10, str_repeat('a', 501))]],
            'sesuai negatif' => [[$r('rusak', 150), $r('free', 50)]],
        ];
    }

    public function test_pesan_tolakan_memuat_nama_barang(): void
    {
        try {
            $this->susun([$this->r('rusak', 150)]);
            $this->fail('Rugi melebihi qty PO harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Alkohol: total rincian rugi melebihi qty PO', $e->errors()['k'][0]);
        }
    }

    public function test_qty_free_dan_susut_tidak_perlu_cocok_dengan_angka_apa_pun(): void
    {
        $baris = $this->susun([$this->r('free', 20), $this->r('susut', 3)]);

        $this->assertEquals(117, app(RincianPenerimaanService::class)->qtyFisik(100, $baris));
    }

    public function test_baris_kosong_diabaikan(): void
    {
        $this->assertCount(1, $this->susun([['jenis' => '', 'qty' => '', 'catatan' => '']]));
    }

    public function test_teks_catatan(): void
    {
        $s = app(RincianPenerimaanService::class);
        $free = $this->susun([$this->r('free', 100, 'bonus')]);
        $this->assertSame('Penerimaan PO PO-1 (100 PO + 100 free)', $s->catatanMasuk('PO-1', $free));
        $this->assertSame('Free / Bonus Supplier 100: bonus', $s->ringkasan($free));
        $this->assertNull($s->ringkasan($this->susun([])));
        $this->assertSame('Penerimaan PO PO-1', $s->catatanMasuk('PO-1', $this->susun([$this->r('rusak', 10)])));
    }
}
