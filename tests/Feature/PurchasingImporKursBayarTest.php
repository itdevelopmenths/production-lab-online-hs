<?php

namespace Tests\Feature;

use App\Models\KartuStok;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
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
        $po = $this->storePo($this->payload(['kurs_valas' => 16000] + $this->biayaValas()));
        $this->assertSame(3710.5, (float) $po->grand_total_valas); // 3605 - 5 + 10 + 100 + 0,5

        $this->actingAs($this->purchasing)->put(route('purchasing.update', $po), $this->payload(['kurs_valas' => 16000]))
            ->assertSessionHasNoErrors();
        $this->assertSame(3605.0, (float) $po->fresh()->grand_total_valas);

        $po->update(['status' => 'disetujui']);
        $this->actingAs($this->purchasing)->put(route('purchasing.invoice-eta', $po), ['ongkir_valas' => 100])
            ->assertSessionHasNoErrors();
        $this->assertSame(3705.0, (float) $po->fresh()->grand_total_valas);
    }

    public function test_local_po_has_no_usd_columns(): void
    {
        $lokal = Supplier::where('kategori', 'lokal')->firstOrFail();
        $po = $this->storePo($this->payload(['kurs_valas' => null], ['harga_total' => 100000, 'harga_satuan_valas' => null], $lokal));
        $this->assertNull($po->grand_total_valas);
    }

    public function test_migrasi_valas_mengisi_data_lama_tanpa_mengubah_nilai(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $lokal = $this->storePo($this->payload(['kurs_valas' => null], ['harga_total' => 100000, 'harga_satuan_valas' => null], Supplier::where('kategori', 'lokal')->firstOrFail()));
        $termin = $po->termins()->orderBy('termin_ke')->firstOrFail();
        $po->payments()->create(['skema' => 'termin', 'tanggal_bayar' => '2026-12-15', 'nominal' => 16000000, 'nominal_valas' => 1000]);
        $termin->update(['nominal_dibayar' => 16000000, 'nominal_valas' => null]);
        $po->update(['grand_total_valas' => null]);

        $baru = require database_path('migrations/2026_12_16_000004_ganti_kolom_usd_ke_valas.php');
        $baru->down();
        $lama = require database_path('migrations/2026_12_16_000001_add_kurs_bayar_impor.php');
        (new \ReflectionMethod($lama, 'isiDataLama'))->invoke($lama);
        $baru->up();

        $this->assertSame(3605.0, (float) $po->fresh()->grand_total_valas);
        $this->assertSame(16000.0, (float) $po->payments()->firstOrFail()->kurs_valas);
        $this->assertSame([1000.0, 1000.0], [(float) $termin->fresh()->nominal_valas, (float) $termin->fresh()->nominal_dibayar_valas]);
        $this->assertSame('USD', DB::table('purchase_orders')->where('id', $po->id)->value('mata_uang'));
        $this->assertNull(DB::table('purchase_orders')->where('id', $lokal->id)->value('mata_uang'));
        $item = $po->items()->firstOrFail();
        $this->assertSame([3605.0, 5.15], [(float) $item->harga_total_valas, (float) $item->harga_satuan_valas]);
        $this->assertNull($lokal->items()->firstOrFail()->harga_total_valas);
    }

    public function test_each_payment_keeps_its_own_kurs_and_po_is_settled_in_valas(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $t = $po->termins()->orderBy('termin_ke')->get();

        $this->bayar($po, ['nominal_valas' => 1000, 'kurs_valas' => 16500, 'termin_id' => $t[0]->id])->assertSessionHasNoErrors();
        $this->bayar($po, ['nominal_valas' => 2605, 'kurs_valas' => 15800, 'termin_id' => $t[1]->id])->assertSessionHasNoErrors();

        $this->assertSame([16500000.0, 41159000.0], $po->payments()->orderBy('nominal')->get()->map(fn ($p) => (float) $p->nominal)->all());
        $po->refresh();
        $this->assertSame('lunas', $po->status_pembayaran);
        $this->assertSame(0.0, $po->sisaValas());
        $this->assertSame(-21000.0, $po->selisihKurs()); // +500.000 dan -521.000 terhadap kurs PO 16.000
        $this->assertSame(['lunas', 'lunas'], $po->termins()->orderBy('termin_ke')->pluck('status')->all());
    }

    public function test_settled_by_usd_even_when_rupiah_total_differs(): void
    {
        $po = $this->poTerminGanjil();
        foreach ($po->termins()->orderBy('termin_ke')->get() as $termin) {
            $this->bayar($po, ['nominal_valas' => 1202.53, 'kurs_valas' => 16300, 'termin_id' => $termin->id])->assertSessionHasNoErrors();
        }

        $this->assertSame(58803717.0, (float) $po->payments()->sum('nominal'));
        $this->assertSame('lunas', $po->fresh()->status_pembayaran);
    }

    public function test_payment_requires_kurs_and_cannot_exceed_usd_balance(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));
        foreach ([null, 0, -1] as $kurs) {
            $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 100, 'kurs_valas' => $kurs])->assertSessionHasErrors('kurs_valas');
        }
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 3605.01, 'kurs_valas' => 16000])
            ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran ($3,605.01) melebihi sisa tagihan PO ($3,605.00). Kelebihan bayar tidak diperbolehkan.']);
        $this->assertSame(0, $po->payments()->count());
    }

    public function test_cancelled_import_po_has_no_usd_balance(): void
    {
        $po = $this->storePo($this->payload());
        $po->update(['status' => 'dibatalkan']);
        $this->assertSame(0.0, $po->fresh()->sisaValas());
    }

    /** Bayar $100 kurs 16.400 (10 Des), lalu $100 kurs 16.000 (12 Des); sisa $325. */
    private function poHppDenganDuaPembayaran(): PurchaseOrder
    {
        $po = $this->poHpp();
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 100, 'kurs_valas' => 16400, 'tanggal_bayar' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 100, 'kurs_valas' => 16000, 'tanggal_bayar' => '2026-12-12'])->assertSessionHasNoErrors();

        return $po;
    }

    public function test_hpp_is_locked_from_paid_kurs_when_stock_enters(): void
    {
        $po = $this->poHppDenganDuaPembayaran();
        $this->selesaikanSampaiStage8($po);

        $po->refresh();
        $this->assertSame(16076.1905, (float) $po->kurs_hpp); // (1.640.000 + 1.600.000 + 325 x 16.000) / 525
        $this->assertSame(8440.0, (float) $po->items()->firstOrFail()->hpp_per_satuan);
        $this->assertSame(8400000.0, (float) $po->grand_total); // estimasi kurs PO tidak berubah
    }

    public function test_payment_after_lock_does_not_change_hpp(): void
    {
        $po = $this->poHppDenganDuaPembayaran();
        $this->selesaikanSampaiStage8($po);
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 325, 'kurs_valas' => 17000])->assertSessionHasNoErrors();

        $this->assertSame(8440.0, (float) $po->items()->firstOrFail()->hpp_per_satuan);
        $this->assertSame(16076.1905, (float) $po->fresh()->kurs_hpp);
    }

    public function test_hpp_without_payments_uses_po_kurs_and_double_submit_is_safe(): void
    {
        $po = $this->poHpp();
        $this->selesaikanSampaiStage8($po);
        $saldo = KartuStok::where('referensi_id', $po->id)->count();

        try {
            $this->bukaStage8($po); // submit ganda
            $this->fail('Submit kedua harus ditolak.');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(AssertionFailedError::class, $e);
        }

        $this->assertSame(16000.0, (float) $po->fresh()->kurs_hpp);
        $this->assertSame(8400.0, (float) $po->items()->firstOrFail()->hpp_per_satuan);
        $this->assertSame($saldo, KartuStok::where('referensi_id', $po->id)->count());
    }

    public function test_lists_show_usd_for_import_and_rupiah_for_local(): void
    {
        $impor = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));
        $this->bayar($impor, ['skema' => 'tempo', 'nominal_valas' => 1000, 'kurs_valas' => 16000])->assertSessionHasNoErrors();

        $lokal = $this->storePo($this->payload(['kurs_valas' => null], ['harga_total' => 100000, 'harga_satuan_valas' => null], Supplier::where('kategori', 'lokal')->firstOrFail()));

        $ap = collect($this->actingAs($this->manager)->getJson(route('purchasing.data-ap').'?draw=1&start=0&length=50')->assertOk()->json('data'));
        $baris = $ap->firstWhere('no_po', $impor->no_po);
        $this->assertSame(['$3,605.00', '$1,000.00', '$2,605.00'], [$baris['total_label'], $baris['dibayar_label'], $baris['sisa_label']]);
        $this->assertSame('Rp 100.000', $ap->firstWhere('no_po', $lokal->no_po)['total_label']);

        $daftar = collect($this->actingAs($this->manager)->getJson(route('purchasing.data').'?draw=1&start=0&length=50')->assertOk()->json('data'));
        $this->assertSame('$3,605.00', $daftar->firstWhere('no_po', $impor->no_po)['total_label']);
        $this->assertSame('Rp 100.000', $daftar->firstWhere('no_po', $lokal->no_po)['total_label']);
    }

    public function test_cancelled_import_po_shows_zero_usd_balance_in_lists(): void
    {
        $po = $this->storePo($this->payload());
        $po->update(['status' => 'dibatalkan']);

        $ap = collect($this->actingAs($this->manager)->getJson(route('purchasing.data-ap').'?draw=1&start=0&length=50')->json('data'));
        $this->assertSame('$0.00', $ap->firstWhere('no_po', $po->no_po)['sisa_label']);
    }

    public function test_detail_shows_usd_everywhere_except_hpp(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->biayaValas())));
        $html = $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()->getContent();
        $teks = html_entity_decode(strip_tags($html));

        foreach (['$3,710.50', '$3,605.00', '-$5.00', '+$10.00', '+$100.00', '+$0.50'] as $nilai) {
            $this->assertStringContainsString($nilai, $teks);
        }
        $this->assertStringNotContainsString('Rp 59.368.000', $teks);
        $this->assertStringContainsString('Rp 84.811', $teks);
    }

    public function test_pay_form_asks_for_kurs_with_last_payment_as_default(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));
        $po->update(['status' => 'disetujui']);
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 500, 'kurs_valas' => 16400]);

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('name="kurs_valas"', false)
            ->assertSee('value="16400"', false)
            ->assertSee('kurs Rp 16.400', false)
            ->assertSee('$500.00');
    }

    public function test_cash_pay_form_asks_for_kurs_and_defaults_to_po_kurs(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'cash'])));
        $po->update(['status' => 'disetujui']);

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('name="kurs_valas"', false)
            ->assertSee('value="16000"', false);
    }
}
