<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\Uom;
use App\Models\User;
use App\Services\Purchasing\PurchasingCostCalculator;
use App\Services\Purchasing\PurchasingInputGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchasingInputIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private PurchasingCostCalculator $calculator;

    private PurchasingInputGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->calculator = app(PurchasingCostCalculator::class);
        $this->guard = app(PurchasingInputGuard::class);
    }

    public function test_alokasi_header_item_terakhir_menanggung_sisa_sehingga_jumlah_sama_persis(): void
    {
        $items = [
            ['produk_id' => 1, 'qty' => 1, 'harga_total' => 100],
            ['produk_id' => 2, 'qty' => 1, 'harga_total' => 100],
            ['produk_id' => 3, 'qty' => 1, 'harga_total' => 100],
        ];

        $totals = $this->calculator->calculatePoTotals($items, 100, 10, 7, -1);

        $this->assertEquals(100.0, round(array_sum(array_column($totals['items'], 'diskon')), 2));
        $this->assertEquals(10.0, round(array_sum(array_column($totals['items'], 'ppn')), 2));
        $this->assertEquals(7.0, round(array_sum(array_column($totals['items'], 'ongkir')), 2));
        $this->assertEquals(-1.0, round(array_sum(array_column($totals['items'], 'adjustment')), 2));
        $this->assertEquals(33.34, $totals['items'][2]['diskon']);
    }

    public function test_net_item_negatif_ditolak(): void
    {
        $this->expectException(ValidationException::class);

        $this->calculator->calculatePoTotals([
            ['produk_id' => 1, 'qty' => 10, 'harga_total' => 1000, 'adjustment' => -5000],
            ['produk_id' => 2, 'qty' => 10, 'harga_total' => 9000],
        ]);
    }

    public function test_faktor_konversi_wajib_cocok_dengan_master(): void
    {
        Uom::updateOrCreate(['kode' => 'kg'], ['nama' => 'Kilogram', 'kategori' => 'massa', 'satuan_dasar' => 'gram', 'faktor_konversi' => 1000, 'is_active' => true]);
        $p = Produk::create(['sku' => 'GUARD-01', 'nama' => 'Bahan Guard', 'tipe' => 'bahan', 'satuan' => 'gram', 'harga_hpp' => 0]);

        $row = fn (string $satuan, float $faktor) => [['produk_id' => $p->id, 'qty' => 1, 'qty_satuan_beli' => 5, 'satuan_beli' => $satuan, 'faktor_konversi' => $faktor]];

        // Satuan dasar dengan faktor selain 1: ditolak
        $this->assertRejected(fn () => $this->guard->assertKonversiValid($row('gram', 5)));
        // Uom master dengan faktor menyimpang: ditolak
        $this->assertRejected(fn () => $this->guard->assertKonversiValid($row('KG', 1)));
        $this->assertRejected(fn () => $this->guard->assertKonversiValid($row('kg', 10000)));

        // Valid: sesuai master, dan kemasan custom tetap diizinkan
        $this->guard->assertKonversiValid($row('gram', 1));
        $this->guard->assertKonversiValid($row('kg', 1000));
        $this->guard->assertKonversiValid($row('Jerigen 5L', 5000));
        $this->addToAssertionCount(3);
    }

    public function test_adjustment_negatif_di_atas_batas_butuh_permission(): void
    {
        $purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $items = [['produk_id' => 1, 'qty' => 1, 'harga_total' => 100000, 'adjustment' => 0]];

        // Pembulatan kecil: boleh
        $this->guard->assertAdjustmentNegatifDiizinkan($purchasing, $items, -500);

        // Di atas batas: purchasing ditolak, manager lolos (Gate::before)
        $this->assertRejected(fn () => $this->guard->assertAdjustmentNegatifDiizinkan($purchasing, $items, -5000));
        $itemsNeg = [['produk_id' => 1, 'qty' => 1, 'harga_total' => 100000, 'adjustment' => -3000]];
        $this->assertRejected(fn () => $this->guard->assertAdjustmentNegatifDiizinkan($purchasing, $itemsNeg, 0));
        $this->guard->assertAdjustmentNegatifDiizinkan($manager, $items, -5000);

        // Permission eksplisit juga cukup
        $purchasing->givePermissionTo(PurchasingInputGuard::PERMISSION_ADJUSTMENT_NEGATIF);
        $this->guard->assertAdjustmentNegatifDiizinkan($purchasing->fresh(), $items, -5000);
        $this->addToAssertionCount(3);
    }

    private function assertRejected(callable $fn): void
    {
        try {
            $fn();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('ValidationException diharapkan tetapi tidak dilempar.');
    }
}
