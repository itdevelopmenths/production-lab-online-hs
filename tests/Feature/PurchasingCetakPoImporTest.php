<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuatPoImpor;
use Tests\TestCase;

class PurchasingCetakPoImporTest extends TestCase
{
    use BuatPoImpor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpImpor();
    }

    public function test_store_import_po_computes_rupiah_from_usd_and_kurs(): void
    {
        $po = $this->storePo($this->payload());
        $item = $po->items()->firstOrFail();

        // 700 x 5,15 x 16.000; harga_total kiriman browser diabaikan.
        $this->assertSame(57680000.0, (float) $item->harga_total);
        $this->assertSame(5.15, (float) $item->harga_satuan_valas);
        $this->assertSame(57680000.0, (float) $po->grand_total);
        $this->assertSame(16000.0, (float) $po->kurs_valas);
    }

    public function test_usd_price_requires_kurs(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(['kurs_valas' => null]))
            ->assertSessionHasErrors('kurs_valas');
    }

    public function test_header_costs_are_entered_in_usd_and_converted_into_hpp(): void
    {
        $po = $this->storePo($this->payload($this->biayaValas()));

        $this->assertSame(80000.0, (float) $po->diskon_total);
        $this->assertSame(160000.0, (float) $po->ppn_nominal);
        $this->assertSame(1600000.0, (float) $po->ongkos_kirim);
        $this->assertSame(8000.0, (float) $po->adjustment);
        $this->assertSame(59368000.0, (float) $po->grand_total);
        $this->assertSame(84811.4286, (float) $po->items()->firstOrFail()->hpp_per_satuan);
        $this->assertSame(
            [5.0, 10.0, 100.0, 0.5],
            [(float) $po->diskon_valas, (float) $po->ppn_valas, (float) $po->ongkir_valas, (float) $po->adjustment_valas],
        );
    }

    public function test_half_rupiah_rounds_up_like_the_form(): void
    {
        // 700 x 5,1537 x 16.250 = 58.623.337,5; hitungan float tidak boleh membulatkannya ke bawah.
        $po = $this->storePo($this->payload(['kurs_valas' => 16250], ['harga_satuan_valas' => 5.1537]));

        $this->assertSame(58623338.0, (float) $po->grand_total);
    }

    public function test_import_po_requires_usd_price_and_kurs(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(['kurs_valas' => null], ['harga_satuan_valas' => null]))
            ->assertSessionHasErrors('kurs_valas');
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(item: ['harga_satuan_valas' => null]))
            ->assertSessionHasErrors('items.0.harga_satuan_valas');
    }

    public function test_import_po_from_analisa_uses_usd_too(): void
    {
        $this->actingAs($this->manager)
            ->post(route('analisa.create-po.store'), $this->payload($this->biayaValas()))
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('dari_analisa', true)->firstOrFail();
        $this->assertSame(59368000.0, (float) $po->grand_total);
        $this->assertSame(16000.0, (float) $po->kurs_valas);
        $this->assertSame(100.0, (float) $po->ongkir_valas);
    }

    public function test_import_pdf_lists_usd_costs_and_total(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->biayaValas())));
        $html = view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render();

        foreach (['Subtotal', '$3,605.00', 'Discount', '-$5.00', 'VAT', '$10.00', 'Freight', '$100.00', 'Adjustment', '$0.50', '$3,710.50'] as $teks) {
            $this->assertStringContainsString($teks, $html);
        }
    }

    public function test_local_supplier_ignores_usd_fields(): void
    {
        $lokal = Supplier::where('kategori', 'lokal')->firstOrFail();
        $po = $this->storePo($this->payload(['ongkir_valas' => 100], ['harga_total' => 900000], $lokal));

        $this->assertNull($po->kurs_valas);
        $this->assertNull($po->ongkir_valas);
        $this->assertNull($po->items()->firstOrFail()->harga_satuan_valas);
        $this->assertSame(900000.0, (float) $po->grand_total);
    }

    public function test_update_recomputes_rupiah_when_kurs_changes(): void
    {
        $po = $this->storePo($this->payload());

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.update', $po), $this->payload(['kurs_valas' => 17000]))
            ->assertSessionHasNoErrors();

        $this->assertSame(61285000.0, (float) $po->fresh()->grand_total);
        $this->assertSame(17000.0, (float) $po->fresh()->kurs_valas);
    }

    public function test_approved_import_po_is_streamed_as_pdf(): void
    {
        $po = $this->approve($this->storePo($this->payload()));

        $response = $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $po));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_import_pdf_view_contains_template_fields_in_valas(): void
    {
        $po = $this->approve($this->storePo($this->payload()));
        $html = view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render();

        foreach (array_merge([
            'INTERNATIONAL PURCHASE ORDER (IMPORT PO)',
            $po->no_po,
            'December 07, 2026',
            'Payment Terms',
            ': Cash',
            'EXPORTER / SUPPLIER:',
            $this->impor->nama,
            'No. 188 Industrial Zone, Qingdao',
            'Qingdao Port, China',
            'export@supplier.test',
            'CONSIGNEE / NOTIFY PARTY:',
            'Komplek Sinar Buduran III, Blok A-45',
            'Yumna / +62 822-2932-6357',
            'Unit Price (USD)',
            '$5.15',
            '$3,605.00',
            'TOTAL AMOUNT (USD)',
            'Prepared By,',
            'Reviewed By,',
            $this->purchasing->name,
            $this->manager->name,
        ], config('dokumen.po_impor_syarat')) as $teks) {
            $this->assertStringContainsString(e($teks), $html);
        }

        $this->assertStringNotContainsString('57.680.000', $html);
    }

    public function test_payment_terms_follow_payment_scheme_in_english(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-06'])));
        $html = view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render();

        $this->assertStringContainsString(': TOP 30 Days', $html);
    }

    public function test_import_po_print_rules(): void
    {
        $tanpaValas = $this->approve($this->storePo($this->payload()));
        $tanpaValas->items()->update(['harga_satuan_valas' => null]);
        $belumApproval = $this->storePo($this->payload());

        foreach ([
            [$tanpaValas, 'Harga USD belum diisi untuk semua item PO ini.'],
            [$belumApproval, 'Belum ada catatan persetujuan Manager untuk PO ini.'],
        ] as [$po, $pesan]) {
            $this->actingAs($this->purchasing)
                ->getJson(route('purchasing.cetak', $po))
                ->assertForbidden()
                ->assertJsonFragment(['message' => $pesan]);
        }
    }

    public function test_print_button_shows_on_approved_import_po(): void
    {
        $po = $this->approve($this->storePo($this->payload()));

        $this->actingAs($this->purchasing)->get(route('purchasing.show', $po))
            ->assertOk()->assertSee(route('purchasing.cetak', $po));
    }

    public function test_forms_render_import_fields(): void
    {
        $po = $this->storePo($this->payload());

        $this->actingAs($this->purchasing)->get(route('purchasing.create'))
            ->assertOk()->assertSee('name="kurs_valas"', false)->assertSee('harga_satuan_valas', false)->assertDontSee('name="payment_terms"', false)->assertSee('name="diskon_valas"', false);
        $this->actingAs($this->manager)->get(route('analisa.create-po'))
            ->assertOk()->assertSee('name="kurs_valas"', false)->assertSee('harga_satuan_valas', false)->assertSee('name="diskon_valas"', false);
        $this->actingAs($this->purchasing)->get(route('purchasing.edit', $po))
            ->assertOk()->assertSee('name="kurs_valas"', false)->assertSee('harga_satuan_valas', false);
    }

    public function test_supplier_form_saves_port_of_loading_and_email(): void
    {
        $this->actingAs($this->manager)->post(route('supplier.store'), [
            'nama' => 'Ningbo Trading',
            'kategori' => 'impor',
            'email' => 'sales@ningbo.test',
            'port_of_loading' => 'Ningbo Port',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('supplier', ['nama' => 'Ningbo Trading', 'email' => 'sales@ningbo.test', 'port_of_loading' => 'Ningbo Port']);
    }

    public function test_termins_are_entered_in_usd_and_add_up_to_the_rupiah_total(): void
    {
        $po = $this->poTerminGanjil();
        $termins = $po->termins()->orderBy('termin_ke')->get();

        // Termin terakhir menyerap selisih pembulatan rupiah.
        $this->assertSame(
            [19541113.0, 19541113.0, 19541112.0],
            $termins->map(fn ($t) => (float) $t->nominal_tagihan)->all(),
        );
        $this->assertSame([1202.53, 1202.53, 1202.53], $termins->map(fn ($t) => (float) $t->nominal_valas)->all());
    }

    public function test_usd_termins_must_match_the_usd_total(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload($this->termin(1000, 2000)))
            ->assertSessionHasErrors(['termins' => 'Akumulasi jadwal termin ($3,000.00) kurang dari Grand Total PO ($3,605.00). Sesuaikan nominal termin agar totalnya sama.']);
    }

    public function test_import_termins_without_usd_are_rejected(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload([
                'skema_bayar' => 'termin',
                'termins' => [['tanggal_tempo' => '2027-01-10', 'nominal_tagihan' => 57680000]],
            ]))
            ->assertSessionHasErrors('termins.0.nominal_valas');
    }

    public function test_update_and_analisa_accept_usd_termins(): void
    {
        $po = $this->storePo($this->payload($this->termin(1000, 2605)));

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.update', $po), $this->payload(['kurs_valas' => 17000] + $this->termin(605, 3000)))
            ->assertSessionHasNoErrors();
        $this->assertSame(
            [10285000.0, 51000000.0],
            $po->termins()->orderBy('termin_ke')->get()->map(fn ($t) => (float) $t->nominal_tagihan)->all(),
        );

        $this->actingAs($this->manager)
            ->post(route('analisa.create-po.store'), $this->payload($this->termin(1000, 2605)))
            ->assertSessionHasNoErrors();
        $this->assertSame(
            [16000000.0, 41680000.0],
            PurchaseOrder::where('dari_analisa', true)->firstOrFail()->termins()->orderBy('termin_ke')->get()
                ->map(fn ($t) => (float) $t->nominal_tagihan)->all(),
        );
    }

    public function test_payment_in_usd_is_converted_with_the_po_rate(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));

        $this->bayar($po, ['nominal_valas' => 400, 'kurs_valas' => 16000, 'nominal' => 1])->assertSessionHasNoErrors();

        $bayar = $po->payments()->firstOrFail();
        $this->assertSame([6400000.0, 400.0, 16000.0], [(float) $bayar->nominal, (float) $bayar->nominal_valas, (float) $bayar->kurs_valas]);
    }

    public function test_paying_every_termin_in_usd_settles_the_po(): void
    {
        $po = $this->poTerminGanjil();

        foreach ($po->termins()->orderBy('termin_ke')->get() as $termin) {
            $this->bayar($po, ['nominal_valas' => 1202.53, 'kurs_valas' => 16250, 'termin_id' => $termin->id])->assertSessionHasNoErrors();
        }

        $this->assertSame(58623339.0, (float) $po->payments()->sum('nominal')); // 3 x round(1202,53 x 16.250)
        $this->assertSame('lunas', $po->fresh()->status_pembayaran);
        $this->assertSame(['lunas', 'lunas', 'lunas'], $po->termins()->pluck('status')->all());
    }

    public function test_usd_payment_cannot_exceed_the_usd_balance(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));

        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 3605.01, 'kurs_valas' => 16000])
            ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran ($3,605.01) melebihi sisa tagihan PO ($3,605.00). Kelebihan bayar tidak diperbolehkan.']);
        $this->bayar($po, ['skema' => 'tempo', 'nominal' => 100000, 'kurs_valas' => 16000])->assertSessionHasErrors('nominal');
        $this->assertSame(0, $po->payments()->count());
    }

    public function test_invoice_modal_takes_freight_in_valas(): void
    {
        $po = $this->storePo($this->payload());
        $po->update(['status' => 'disetujui']);

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.invoice-eta', $po), ['ongkir_valas' => 100, 'ongkos_kirim' => 5])
            ->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(
            [100.0, 1600000.0, 59280000.0],
            [(float) $po->ongkir_valas, (float) $po->ongkos_kirim, (float) $po->grand_total],
        );
    }

    public function test_po_detail_asks_for_usd_on_import_po(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $po->update(['status' => 'disetujui']);

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertSee('name="ongkir_valas"', false)
            ->assertSee("valas ? 'nominal_valas' : 'nominal'", false)
            ->assertSee('Sisa: $1,000.00');
    }
}
