<?php

namespace Tests\Feature;

use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Status\StatusBadge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\TestCase;

class StatusBadgePurchasingTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager);

        $this->po = PurchaseOrder::create([
            'no_po' => 'PO-BADGE-01',
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'tempo',
            'grand_total' => 1000000,
            'status' => 'dibatalkan',
            'status_pembayaran' => 'overdue',
            'created_by' => $manager->id,
        ]);
    }

    public function test_po_batal_tampil_abu_bukan_overdue(): void
    {
        $row = collect($this->getJson(route('purchasing.data'))->assertOk()->json('data'))
            ->firstWhere('no_po', 'PO-BADGE-01');

        $this->assertSame('<span class="st st--idle">Batal</span>', $row['status_badge']);
        $this->assertSame('<span class="st st--idle">Batal</span>', $row['status_bayar_badge']);
    }

    public function test_kolom_status_tetap_bisa_diurutkan(): void
    {
        $this->getJson(route('purchasing.data', [
            'draw' => 1,
            'columns' => [['data' => 'status', 'name' => 'status', 'orderable' => 'true']],
            'order' => [['column' => 0, 'dir' => 'asc']],
        ]))->assertOk()->assertJsonMissingPath('error');
    }

    public function test_detail_po_memakai_badge_bersama(): void
    {
        $this->get(route('purchasing.show', $this->po))
            ->assertOk()
            ->assertSee('<span class="st st--idle">Batal</span>', false)
            ->assertSee('<span class="st st--idle">AP: Batal</span>', false);
    }

    public function test_baris_po_batal_di_laporan_tidak_meredupkan_badge(): void
    {
        $this->get(route('reports.purchasing'))
            ->assertOk()
            ->assertSee('<td class="px-4 py-3 text-center" data-status>', false)
            ->assertSee('[&>td:not([data-status])]:opacity-60', false)
            ->assertDontSee(' opacity-60 bg-gray-50', false);
    }

    public function test_setiap_overdue_di_detail_po_berblok_penuh(): void
    {
        $po = $this->buatPo('PO-BADGE-02', 'berjalan', ['tanggal_tempo' => now()->subDays(3)->toDateString()]);

        $html = $this->get(route('purchasing.show', $po))->assertOk()->getContent();

        preg_match_all('/<span class="([^"]*)">\s*(?:AP: )?Overdue\s*<\/span>/', $html, $cocok);
        $this->assertGreaterThanOrEqual(2, count($cocok[1]));
        foreach ($cocok[1] as $kelas) {
            $this->assertStringContainsString('st--urgent', $kelas);
        }
    }

    public function test_tabel_lead_time_memakai_badge_bersama(): void
    {
        $this->get(route('purchasing.index'))
            ->assertOk()
            ->assertSee(Js::from(StatusBadge::make('VALID', 'done'))->toHtml(), false)
            ->assertSee(Js::from(StatusBadge::make('DIINVALIDASI', 'idle'))->toHtml(), false);
    }

    public function test_selisih_penerimaan_memakai_badge_bersama(): void
    {
        $po = $this->buatPo('PO-BADGE-03', 'dikirim_ke_gudang');
        $po->items()->create([
            'produk_id' => Produk::firstOrFail()->id,
            'qty' => 100,
            'harga_total' => 1000000,
            'hpp_per_satuan' => 10000,
        ]);

        $this->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertSee('<span class="st st--bad" x-text="\'Kurang: \'', false)
            ->assertSee('<span class="st st--waiting" x-text="\'Lebih: +\'', false)
            ->assertSee('<span class="st st--done">Sesuai</span>', false);
    }

    private function buatPo(string $no, string $status, array $tambahan = []): PurchaseOrder
    {
        return PurchaseOrder::create($tambahan + [
            'no_po' => $no,
            'supplier_id' => Supplier::active()->firstOrFail()->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'tempo',
            'grand_total' => 1000000,
            'status' => $status,
            'status_pembayaran' => $status === 'berjalan' ? 'overdue' : 'belum_lunas',
            'created_by' => auth()->id(),
        ]);
    }
}
