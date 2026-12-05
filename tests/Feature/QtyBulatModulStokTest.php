<?php

namespace Tests\Feature;

use App\Helpers\NumberHelper;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QtyBulatModulStokTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'manager@heavenscent.id')->firstOrFail());
    }

    public static function formDesimal(): array
    {
        return [
            'request' => ['requests.store', ['items' => [['qty_diminta' => 1.5]]], ['items.0.qty_diminta']],
            'transfer' => ['transfers.store', ['items' => [['qty_dikirim' => 1.5]]], ['items.0.qty_dikirim']],
            'mutasi stok' => ['stok.mutasi', ['qty' => 1.5], ['qty']],
            'opname stok' => ['stok.opname.store', ['qty_fisik' => 1.5], ['qty_fisik']],
            'batch' => ['batches.store', ['qty_rencana' => 1.5, 'outputs' => [['qty_rencana' => 2.5]]], ['qty_rencana', 'outputs.0.qty_rencana']],
        ];
    }

    #[DataProvider('formDesimal')]
    public function test_form_stok_menolak_qty_desimal(string $route, array $input, array $errors): void
    {
        $this->post(route($route), $input)->assertSessionHasErrors($errors);
    }

    public function test_bom_menolak_qty_desimal_dari_form_dan_csv(): void
    {
        $jadi = Produk::create(['sku' => 'PRD-QB', 'nama' => 'Jadi QB', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $bahan = Produk::bahan()->active()->firstOrFail();

        $this->put(route('bom.update', $jadi), ['items' => [['bahan_id' => $bahan->id, 'qty_per_unit' => 1.5]]])
            ->assertSessionHasErrors('items.0.qty_per_unit');

        $csv = "sku_produk_jadi;sku_bahan;qty_per_unit\nPRD-QB;{$bahan->sku};1.5\n";
        $this->post(route('bom.import'), ['file' => UploadedFile::fake()->createWithContent('bom.csv', $csv)]);

        $this->assertDatabaseMissing('bom', ['produk_jadi_id' => $jadi->id]);
    }

    public function test_format_qty_tanpa_desimal(): void
    {
        $this->assertSame('1.251', NumberHelper::formatQty(1250.5));
        $this->assertSame('20', NumberHelper::formatQty('20.00'));
    }
}
