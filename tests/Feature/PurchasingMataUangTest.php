<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\MataUang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuatPoImpor;
use Tests\TestCase;

class PurchasingMataUangTest extends TestCase
{
    use BuatPoImpor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpImpor();
    }

    public function test_mata_uang_disimpan_dari_buat_edit_dan_analisa(): void
    {
        $po = $this->storePo($this->payload(['mata_uang' => 'EUR']));
        $this->assertSame(MataUang::EUR, $po->mata_uang);

        $this->actingAs($this->purchasing)->put(route('purchasing.update', $po), $this->payload(['mata_uang' => 'USD']))
            ->assertSessionHasNoErrors();
        $this->assertSame(MataUang::USD, $po->fresh()->mata_uang);

        $this->actingAs($this->manager)->post(route('analisa.create-po.store'), $this->payload(['mata_uang' => 'EUR']))
            ->assertSessionHasNoErrors();
        $this->assertSame(MataUang::EUR, PurchaseOrder::where('dari_analisa', true)->firstOrFail()->mata_uang);
    }

    public function test_mata_uang_wajib_dan_hanya_usd_eur_untuk_impor(): void
    {
        foreach ([null, 'GBP'] as $mataUang) {
            $this->actingAs($this->purchasing)
                ->post(route('purchasing.store'), $this->payload(['mata_uang' => $mataUang]))
                ->assertSessionHasErrors('mata_uang');
        }
    }

    public function test_draft_eur_yang_pindah_ke_supplier_lokal_dibersihkan(): void
    {
        $po = $this->storePo($this->payload(['mata_uang' => 'EUR']));
        $lokal = Supplier::where('kategori', 'lokal')->firstOrFail();

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.update', $po), $this->payload(['mata_uang' => 'EUR'], ['harga_total' => 100000], $lokal))
            ->assertSessionHasNoErrors();

        $po->refresh();
        $item = $po->items()->firstOrFail();
        $this->assertSame(
            [null, null, null, null, null],
            [$po->mata_uang, $po->kurs_valas, $po->grand_total_valas, $item->harga_satuan_valas, $item->harga_total_valas],
        );
        $this->assertSame(100000.0, (float) $item->harga_total);
    }

    public function test_po_berkurs_tanpa_mata_uang_dianggap_usd(): void
    {
        $po = $this->storePo($this->payload());
        DB::table('purchase_orders')->where('id', $po->id)->update(['mata_uang' => null]);

        $this->assertSame('$3,605.00', $po->fresh()->totalLabel());
    }

    public function test_form_punya_dropdown_mata_uang(): void
    {
        $po = $this->storePo($this->payload(['mata_uang' => 'EUR']));

        foreach ([route('purchasing.create'), route('analisa.create-po'), route('purchasing.edit', $po)] as $url) {
            $this->actingAs($this->manager)->get($url)->assertOk()
                ->assertSee('name="mata_uang"', false)
                ->assertSee('€');
        }
    }

    public function test_po_eur_tampil_euro_di_semua_keluaran_tanpa_dolar(): void
    {
        $po = $this->approve($this->storePo($this->payload(['mata_uang' => 'EUR', 'skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-31'] + $this->biayaValas())));
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 1000, 'kurs_valas' => 16000])->assertSessionHasNoErrors();
        $teks = fn (string $html) => html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)));

        $detail = $teks($this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()->getContent());
        foreach (['€3,710.50', '€3,605.00', '-€5.00', '+€10.00', '€1,000.00', '€2,710.50'] as $nilai) {
            $this->assertStringContainsString($nilai, $detail);
        }

        $pdf = $teks(view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render());
        foreach (['Unit Price (EUR)', 'TOTAL AMOUNT (EUR)', '€5.15', '€3,710.50'] as $nilai) {
            $this->assertStringContainsString($nilai, $pdf);
        }

        foreach ([$detail, $pdf] as $halaman) {
            $this->assertDoesNotMatchRegularExpression('/\$\s?\d/', $halaman);
            $this->assertStringNotContainsString('USD', $halaman);
        }

        foreach (['purchasing.data', 'purchasing.data-ap'] as $route) {
            $baris = collect($this->actingAs($this->manager)->getJson(route($route).'?draw=1&start=0&length=50')->json('data'))->firstWhere('no_po', $po->no_po);
            $this->assertSame('€3,710.50', $baris['total_label']);
        }

        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 2710.51, 'kurs_valas' => 16000])
            ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran (€2,710.51) melebihi sisa tagihan PO (€2,710.50). Kelebihan bayar tidak diperbolehkan.']);

        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 2710.50, 'kurs_valas' => 17000])->assertSessionHasNoErrors();
        $this->assertSame('lunas', $po->fresh()->status_pembayaran);
    }

    public function test_sisa_di_form_bayar_dihitung_dari_valas_bukan_rupiah(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-31'])));
        $this->bayar($po, ['skema' => 'tempo', 'nominal_valas' => 1000, 'kurs_valas' => 18000])->assertSessionHasNoErrors();

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('Pelunasan Penuh ($2,605.00)', false)
            ->assertDontSee('$2,480.00');
    }

    public function test_sisa_termin_dihitung_dari_valas_bukan_rupiah(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $termin = $po->termins()->orderBy('termin_ke')->firstOrFail();
        $this->bayar($po, ['nominal_valas' => 400, 'kurs_valas' => 18000, 'termin_id' => $termin->id])->assertSessionHasNoErrors();

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()
            ->assertSee('(Sisa: $600.00)', false)
            ->assertDontSee('(Sisa: $550.00)', false);
    }

    public function test_total_yang_tidak_habis_dibagi_tersimpan_utuh(): void
    {
        $po = $this->storePo($this->payload(item: ['qty' => 30000, 'qty_satuan_beli' => 30000, 'harga_total_valas' => 1000]));
        $item = $po->items()->firstOrFail();

        $this->assertSame([1000.0, 0.0333], [(float) $item->harga_total_valas, (float) $item->harga_satuan_valas]);
        $this->assertSame(1000.0, (float) $po->grand_total_valas);
        $this->assertSame(16000000.0, (float) $po->grand_total);
    }

    public function test_total_kosong_atau_berkoma_ditolak(): void
    {
        foreach ([null, '250,50'] as $total) {
            $this->actingAs($this->purchasing)
                ->post(route('purchasing.store'), $this->payload(item: ['harga_total_valas' => $total]))
                ->assertSessionHasErrors('items.0.harga_total_valas');
        }
    }

    public function test_item_gratis_bertotal_nol_diterima(): void
    {
        $po = $this->storePo($this->payload(item: ['harga_total_valas' => 0]));

        $this->assertSame(0.0, (float) $po->items()->firstOrFail()->harga_total_valas);
        $this->assertSame(0.0, (float) $po->grand_total);
    }

    public function test_pratinjau_hpp_memakai_kurs_hpp_bila_sudah_terkunci(): void
    {
        $po = new PurchaseOrder(['mata_uang' => 'USD', 'kurs_valas' => 16000]);
        $this->assertSame('$0.625', $po->pratinjauHpp(10000));

        $po->kurs_hpp = 20000;
        $this->assertSame('$0.50', $po->pratinjauHpp(10000));
        $this->assertNull((new PurchaseOrder)->pratinjauHpp(10000));
    }

    public function test_detail_menampilkan_hpp_rupiah_dan_pratinjau_valas(): void
    {
        $po = $this->storePo($this->payload(
            ['mata_uang' => 'EUR', 'kurs_valas' => 17500],
            ['qty' => 1000, 'qty_satuan_beli' => 1000, 'harga_total_valas' => 250],
        ));

        $html = $this->actingAs($this->manager)->get(route('purchasing.show', $po))->assertOk()->getContent();
        $teks = html_entity_decode(strip_tags($html));

        $this->assertStringContainsString('Rp 4.375', $teks);
        $this->assertStringContainsString('≈ €0.25', $teks);
    }

    public function test_form_menampilkan_pratinjau_hpp_dan_ringkasan_mata_uang_po(): void
    {
        $po = $this->storePo($this->payload(['mata_uang' => 'EUR']));

        foreach ([route('purchasing.create'), route('analisa.create-po'), route('purchasing.edit', $po)] as $url) {
            $this->actingAs($this->manager)->get($url)->assertOk()
                ->assertSee('pratinjauHppValas(row)', false)
                ->assertSee('ringkas(grandTotal(), grandTotalValas()', false);
        }
    }
}
