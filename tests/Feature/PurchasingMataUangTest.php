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
}
