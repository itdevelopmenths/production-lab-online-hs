<?php

namespace Tests\Feature;

use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuatPoImpor;
use Tests\TestCase;

class PurchasingImporKursBayarTest extends TestCase
{
    use BuatPoImpor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpImpor();
    }

    public function test_grand_total_usd_is_stored_on_store_and_update_and_freight_change(): void
    {
        $po = $this->storePo($this->payload(['kurs_usd' => 16000] + $this->biayaUsd()));
        $this->assertSame(3710.5, (float) $po->grand_total_usd); // 3605 - 5 + 10 + 100 + 0,5

        $this->actingAs($this->purchasing)->put(route('purchasing.update', $po), $this->payload(['kurs_usd' => 16000]))
            ->assertSessionHasNoErrors();
        $this->assertSame(3605.0, (float) $po->fresh()->grand_total_usd);

        $po->update(['status' => 'disetujui']);
        $this->actingAs($this->purchasing)->put(route('purchasing.invoice-eta', $po), ['ongkir_usd' => 100])
            ->assertSessionHasNoErrors();
        $this->assertSame(3705.0, (float) $po->fresh()->grand_total_usd);
    }

    public function test_local_po_has_no_usd_columns(): void
    {
        $lokal = Supplier::where('kategori', 'lokal')->firstOrFail();
        $po = $this->storePo($this->payload(['kurs_usd' => null], ['harga_total' => 100000, 'harga_satuan_usd' => null], $lokal));
        $this->assertNull($po->grand_total_usd);
    }

    public function test_backfill_fills_legacy_import_po_so_it_still_balances(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $termin = $po->termins()->orderBy('termin_ke')->firstOrFail();
        $po->payments()->create(['skema' => 'termin', 'tanggal_bayar' => '2026-12-15', 'nominal' => 16000000, 'nominal_usd' => 1000]);
        $termin->update(['nominal_dibayar' => 16000000, 'nominal_usd' => null]);
        $po->update(['grand_total_usd' => null]);

        $migrasi = require database_path('migrations/2026_12_16_000001_add_kurs_bayar_impor.php');
        $isi = new \ReflectionMethod($migrasi, 'isiDataLama');
        $isi->invoke($migrasi);

        $this->assertSame(3605.0, (float) $po->fresh()->grand_total_usd);
        $this->assertSame(16000.0, (float) $po->payments()->firstOrFail()->kurs_usd);
        $this->assertSame([1000.0, 1000.0], [(float) $termin->fresh()->nominal_usd, (float) $termin->fresh()->nominal_dibayar_usd]);
    }
}
