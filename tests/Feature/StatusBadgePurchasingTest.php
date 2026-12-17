<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
