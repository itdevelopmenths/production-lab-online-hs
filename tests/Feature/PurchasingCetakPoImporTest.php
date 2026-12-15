<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PurchasingCetakPoImporTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $purchasing;

    private Gudang $gudang;

    private Supplier $impor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->gudang->update([
            'alamat' => 'Komplek Sinar Buduran III, Blok A-45',
            'pic_nama' => 'Yumna',
            'pic_telepon' => '+62 822-2932-6357',
        ]);
        $this->impor = Supplier::where('kategori', 'impor')->firstOrFail();
        $this->impor->update([
            'alamat' => 'No. 188 Industrial Zone, Qingdao',
            'port_of_loading' => 'Qingdao Port, China',
            'email' => 'export@supplier.test',
        ]);
    }

    private function payload(array $override = [], array $item = [], ?Supplier $supplier = null): array
    {
        $supplier ??= $this->impor;
        $produk = Produk::bahan()->active()->firstOrFail();
        $supplier->produks()->syncWithoutDetaching([$produk->id => ['status' => 'aktif']]);

        return array_merge([
            'supplier_id' => $supplier->id,
            'gudang_id' => $this->gudang->id,
            'tanggal' => '2026-12-07',
            'skema_bayar' => 'cash',
            'kurs_usd' => 16000,
            'items' => [array_merge([
                'produk_id' => $produk->id,
                'qty' => 700,
                'qty_satuan_beli' => 700,
                'satuan_beli' => 'pcs',
                'faktor_konversi' => 1,
                'harga_total' => 1,
                'harga_satuan_usd' => 5.15,
            ], $item)],
        ], $override);
    }

    private function storePo(array $payload): PurchaseOrder
    {
        $this->actingAs($this->purchasing)->post(route('purchasing.store'), $payload)
            ->assertSessionHasNoErrors();

        return PurchaseOrder::latest('created_at')->orderByDesc('no_po')->firstOrFail();
    }

    private function approve(PurchaseOrder $po): PurchaseOrder
    {
        $po->stages()->create([
            'stage' => PoStage::STAGE_2,
            'urutan' => 3,
            'putaran' => 1,
            'status' => 'selesai',
            'waktu_mulai' => now()->subHours(2),
            'waktu_selesai' => now()->subHour(),
            'pic_user_id' => $this->manager->id,
        ]);

        return $po;
    }

    public function test_store_import_po_computes_rupiah_from_usd_and_kurs(): void
    {
        $po = $this->storePo($this->payload());
        $item = $po->items()->firstOrFail();

        // 700 x 5,15 x 16.000; harga_total kiriman browser diabaikan.
        $this->assertSame(57680000.0, (float) $item->harga_total);
        $this->assertSame(5.15, (float) $item->harga_satuan_usd);
        $this->assertSame(57680000.0, (float) $po->grand_total);
        $this->assertSame(16000.0, (float) $po->kurs_usd);
    }

    public function test_usd_price_requires_kurs(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(['kurs_usd' => null]))
            ->assertSessionHasErrors('kurs_usd');
    }

    private function biayaUsd(): array
    {
        // Nilai Rupiah sengaja ngawur: untuk impor hanya input USD yang dipakai.
        return [
            'diskon_total' => 999, 'ppn_nominal' => 999, 'ongkos_kirim' => 999, 'adjustment' => 999,
            'diskon_usd' => 5, 'ppn_usd' => 10, 'ongkir_usd' => 100, 'adjustment_usd' => 0.5,
        ];
    }

    public function test_header_costs_are_entered_in_usd_and_converted_into_hpp(): void
    {
        $po = $this->storePo($this->payload($this->biayaUsd()));

        $this->assertSame(80000.0, (float) $po->diskon_total);
        $this->assertSame(160000.0, (float) $po->ppn_nominal);
        $this->assertSame(1600000.0, (float) $po->ongkos_kirim);
        $this->assertSame(8000.0, (float) $po->adjustment);
        $this->assertSame(59368000.0, (float) $po->grand_total);
        $this->assertSame(84811.4286, (float) $po->items()->firstOrFail()->hpp_per_satuan);
        $this->assertSame(
            [5.0, 10.0, 100.0, 0.5],
            [(float) $po->diskon_usd, (float) $po->ppn_usd, (float) $po->ongkir_usd, (float) $po->adjustment_usd],
        );
    }

    public function test_half_rupiah_rounds_up_like_the_form(): void
    {
        // 700 x 5,1537 x 16.250 = 58.623.337,5; hitungan float tidak boleh membulatkannya ke bawah.
        $po = $this->storePo($this->payload(['kurs_usd' => 16250], ['harga_satuan_usd' => 5.1537]));

        $this->assertSame(58623338.0, (float) $po->grand_total);
    }

    public function test_import_po_requires_usd_price_and_kurs(): void
    {
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(['kurs_usd' => null], ['harga_satuan_usd' => null]))
            ->assertSessionHasErrors('kurs_usd');
        $this->actingAs($this->purchasing)
            ->post(route('purchasing.store'), $this->payload(item: ['harga_satuan_usd' => null]))
            ->assertSessionHasErrors('items.0.harga_satuan_usd');
    }

    public function test_import_po_from_analisa_uses_usd_too(): void
    {
        $this->actingAs($this->manager)
            ->post(route('analisa.create-po.store'), $this->payload($this->biayaUsd()))
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('dari_analisa', true)->firstOrFail();
        $this->assertSame(59368000.0, (float) $po->grand_total);
        $this->assertSame(16000.0, (float) $po->kurs_usd);
        $this->assertSame(100.0, (float) $po->ongkir_usd);
    }

    public function test_import_pdf_lists_usd_costs_and_total(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->biayaUsd())));
        $html = view('pdf.po-impor', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render();

        foreach (['Subtotal', '$3,605.00', 'Discount', '-$5.00', 'VAT', '$10.00', 'Freight', '$100.00', 'Adjustment', '$0.50', '$3,710.50'] as $teks) {
            $this->assertStringContainsString($teks, $html);
        }
    }

    public function test_local_supplier_ignores_usd_fields(): void
    {
        $lokal = Supplier::where('kategori', 'lokal')->firstOrFail();
        $po = $this->storePo($this->payload(['ongkir_usd' => 100], ['harga_total' => 900000], $lokal));

        $this->assertNull($po->kurs_usd);
        $this->assertNull($po->ongkir_usd);
        $this->assertNull($po->items()->firstOrFail()->harga_satuan_usd);
        $this->assertSame(900000.0, (float) $po->grand_total);
    }

    public function test_update_recomputes_rupiah_when_kurs_changes(): void
    {
        $po = $this->storePo($this->payload());

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.update', $po), $this->payload(['kurs_usd' => 17000]))
            ->assertSessionHasNoErrors();

        $this->assertSame(61285000.0, (float) $po->fresh()->grand_total);
        $this->assertSame(17000.0, (float) $po->fresh()->kurs_usd);
    }

    public function test_approved_import_po_is_streamed_as_pdf(): void
    {
        $po = $this->approve($this->storePo($this->payload()));

        $response = $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $po));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_import_pdf_view_contains_template_fields_in_usd(): void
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
        $tanpaUsd = $this->approve($this->storePo($this->payload()));
        $tanpaUsd->items()->update(['harga_satuan_usd' => null]);
        $belumApproval = $this->storePo($this->payload());

        foreach ([
            [$tanpaUsd, 'Harga USD belum diisi untuk semua item PO ini.'],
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
            ->assertOk()->assertSee('name="kurs_usd"', false)->assertSee('harga_satuan_usd', false)->assertDontSee('name="payment_terms"', false)->assertSee('name="diskon_usd"', false);
        $this->actingAs($this->manager)->get(route('analisa.create-po'))
            ->assertOk()->assertSee('name="kurs_usd"', false)->assertSee('harga_satuan_usd', false)->assertSee('name="diskon_usd"', false);
        $this->actingAs($this->purchasing)->get(route('purchasing.edit', $po))
            ->assertOk()->assertSee('name="kurs_usd"', false)->assertSee('harga_satuan_usd', false);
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

    private function termin(float ...$usd): array
    {
        // Nilai Rupiah dari browser sengaja ngawur: untuk impor hanya USD yang dipakai.
        return ['skema_bayar' => 'termin', 'termins' => array_map(
            fn (float $nilai, int $i) => ['tanggal_tempo' => '2027-01-'.(10 + $i), 'nominal_usd' => $nilai, 'nominal_tagihan' => 1],
            $usd,
            array_keys($usd),
        )];
    }

    /** PO 700 x 5,1537 x 16.250 = Rp 58.623.338 (USD 3.607,59) dengan tiga termin USD. */
    private function poTerminGanjil(): PurchaseOrder
    {
        $override = ['kurs_usd' => 16250] + $this->termin(1202.53, 1202.53, 1202.53);

        return $this->approve($this->storePo($this->payload($override, ['harga_satuan_usd' => 5.1537])));
    }

    private function bayar(PurchaseOrder $po, array $data): TestResponse
    {
        $po->update(['status' => 'disetujui']); // syarat pembayaran: sudah disetujui Manager

        return $this->actingAs($this->manager)->post(route('purchasing.pay', $po), $data + [
            'skema' => 'termin',
            'tanggal_bayar' => '2026-12-15',
        ]);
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
        $this->assertSame([1202.53, 1202.53, 1202.53], $termins->map(fn ($t) => (float) $t->nominal_usd)->all());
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
            ->assertSessionHasErrors('termins.0.nominal_usd');
    }

    public function test_update_and_analisa_accept_usd_termins(): void
    {
        $po = $this->storePo($this->payload($this->termin(1000, 2605)));

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.update', $po), $this->payload(['kurs_usd' => 17000] + $this->termin(605, 3000)))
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

        $this->bayar($po, ['nominal_usd' => 400, 'nominal' => 1])->assertSessionHasNoErrors();

        $bayar = $po->payments()->firstOrFail();
        $this->assertSame([6400000.0, 400.0], [(float) $bayar->nominal, (float) $bayar->nominal_usd]);
    }

    public function test_paying_every_termin_in_usd_settles_the_rupiah_exactly(): void
    {
        $po = $this->poTerminGanjil();

        foreach ($po->termins()->orderBy('termin_ke')->get() as $termin) {
            $this->bayar($po, ['nominal_usd' => 1202.53, 'termin_id' => $termin->id])->assertSessionHasNoErrors();
        }

        $this->assertSame(58623338.0, (float) $po->payments()->sum('nominal'));
        $this->assertSame('lunas', $po->fresh()->status_pembayaran);
        $this->assertSame(['lunas', 'lunas', 'lunas'], $po->termins()->pluck('status')->all());
    }

    public function test_usd_payment_cannot_exceed_the_usd_balance(): void
    {
        $po = $this->approve($this->storePo($this->payload(['skema_bayar' => 'tempo', 'tanggal_tempo' => '2027-01-07'])));

        $this->bayar($po, ['skema' => 'tempo', 'nominal_usd' => 3605.01])
            ->assertSessionHasErrors(['nominal' => 'Nominal pembayaran ($3,605.01) melebihi sisa tagihan PO ($3,605.00). Kelebihan bayar tidak diperbolehkan.']);
        $this->bayar($po, ['skema' => 'tempo', 'nominal' => 100000])->assertSessionHasErrors('nominal');
        $this->assertSame(0, $po->payments()->count());
    }

    public function test_invoice_modal_takes_freight_in_usd(): void
    {
        $po = $this->storePo($this->payload());
        $po->update(['status' => 'disetujui']);

        $this->actingAs($this->purchasing)
            ->put(route('purchasing.invoice-eta', $po), ['ongkir_usd' => 100, 'ongkos_kirim' => 5])
            ->assertSessionHasNoErrors();

        $po->refresh();
        $this->assertSame(
            [100.0, 1600000.0, 59280000.0],
            [(float) $po->ongkir_usd, (float) $po->ongkos_kirim, (float) $po->grand_total],
        );
    }

    public function test_po_detail_asks_for_usd_on_import_po(): void
    {
        $po = $this->approve($this->storePo($this->payload($this->termin(1000, 2605))));
        $po->update(['status' => 'disetujui']);

        $this->actingAs($this->manager)->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertSee('name="ongkir_usd"', false)
            ->assertSee("usd ? 'nominal_usd' : 'nominal'", false)
            ->assertSee('Sisa: $1,000.00');
    }
}
