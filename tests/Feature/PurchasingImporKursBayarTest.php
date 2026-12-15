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

    public function test_each_payment_keeps_its_own_kurs_and_po_is_settled_in_usd(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $t = $po->termins()->orderBy('termin_ke')->get();

        $this->bayar($po, ['nominal_usd' => 1000, 'kurs_usd' => 16500, 'termin_id' => $t[0]->id])->assertSessionHasNoErrors();
        $this->bayar($po, ['nominal_usd' => 2605, 'kurs_usd' => 15800, 'termin_id' => $t[1]->id])->assertSessionHasNoErrors();

        $this->assertSame([16500000.0, 41159000.0], $po->payments()->orderBy('nominal')->get()->map(fn ($p) => (float) $p->nominal)->all());
        $po->refresh();
        $this->assertSame('lunas', $po->status_pembayaran);
        $this->assertSame(0.0, $po->sisaUsd());
        $this->assertSame(-21000.0, $po->selisihKurs()); // +500.000 dan -521.000 terhadap kurs PO 16.000
        $this->assertSame(['lunas', 'lunas'], $po->termins()->orderBy('termin_ke')->pluck('status')->all());
    }

    public function test_settled_by_usd_even_when_rupiah_total_differs(): void
    {
        $po = $this->poTerminGanjil();
        foreach ($po->termins()->orderBy('termin_ke')->get() as $termin) {
            $this->bayar($po, ['nominal_usd' => 1202.53, 'kurs_usd' => 16300, 'termin_id' => $termin->id])->assertSessionHasNoErrors();
        }

        $this->assertSame(58803717.0, (float) $po->payments()->sum('nominal'));
        $this->assertSame('lunas', $po->fresh()->status_pembayaran);
    }

    public function test_payment_requires_kurs_and_cannot_exceed_usd_balance(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));
        foreach ([null, 0, -1] as $kurs) {
            $this->bayar($po, ['skema' => 'tempo', 'nominal_usd' => 100, 'kurs_usd' => $kurs])->assertSessionHasErrors('kurs_usd');
        }
        $this->bayar($po, ['skema' => 'tempo', 'nominal_usd' => 3605.01, 'kurs_usd' => 16000])
            ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran ($3,605.01) melebihi sisa tagihan PO ($3,605.00). Kelebihan bayar tidak diperbolehkan.']);
        $this->assertSame(0, $po->payments()->count());
    }

    public function test_cancelled_import_po_has_no_usd_balance(): void
    {
        $po = $this->storePo($this->payload());
        $po->update(['status' => 'dibatalkan']);
        $this->assertSame(0.0, $po->fresh()->sisaUsd());
    }
}
