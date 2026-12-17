<?php

namespace Tests\Unit;

use App\Models\AlokasiBahan;
use App\Models\BatchProduksi;
use App\Models\PickingList;
use App\Models\PoRevisi;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderTermin;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Support\Status\StatusBadge;
use App\Support\Status\StatusMap;
use App\Support\Status\StatusTone;
use PHPUnit\Framework\TestCase;

class StatusBadgeTest extends TestCase
{
    public function test_urgensi_utama(): void
    {
        $this->assertSame('<span class="st st--urgent">Overdue</span>', StatusBadge::html('bayar', 'overdue'));
        $this->assertSame('<span class="st st--urgent">Order</span>', StatusBadge::html('analisa', 'po'));
        $this->assertSame('<span class="st st--idle">Batal</span>', StatusBadge::html('po', 'dibatalkan'));
        $this->assertSame('<span class="st st--active">Dikirim</span>', StatusBadge::html('transfer', 'dikirim'));
        $this->assertSame('<span class="st st--done">AP: Lunas</span>', StatusBadge::html('bayar', 'lunas', 'AP: '));
    }

    public function test_nilai_kosong_dan_asing_tidak_error_dan_ter_escape(): void
    {
        $this->assertSame('<span class="st st--idle">—</span>', StatusBadge::html('po', null));
        $this->assertSame('<span class="st st--idle">—</span>', StatusBadge::html('po', ''));
        $this->assertSame('<span class="st st--idle">Entah apa</span>', StatusBadge::html('po', 'entah_apa'));
        $this->assertStringNotContainsString('<script>', StatusBadge::html('po', '<script>'));
        $this->assertStringNotContainsString('<b>', StatusBadge::make('<b>x</b>', 'bad'));
    }

    public function test_setiap_status_model_terpetakan(): void
    {
        $sumber = [
            'po' => PurchaseOrder::STATUS,
            'bayar' => [...PurchaseOrder::STATUS_PEMBAYARAN, ...PurchaseOrderTermin::STATUS],
            'transfer' => Transfer::STATUS,
            'request' => StockRequest::STATUS,
            'batch' => BatchProduksi::STATUS,
            'alokasi' => AlokasiBahan::STATUS,
            'picking' => array_keys(PickingList::STATUS),
            'revisi' => [PoRevisi::STATUS_MENUNGGU, PoRevisi::STATUS_DISETUJUI, PoRevisi::STATUS_DITOLAK, PoRevisi::STATUS_DIBATALKAN],
        ];

        foreach ($sumber as $domain => $nilai) {
            foreach ($nilai as $status) {
                $this->assertArrayHasKey($status, StatusMap::domain($domain), "$domain.$status");
            }
        }
    }

    public function test_varian_antrean_dashboard_diterjemahkan_ke_tingkat(): void
    {
        $this->assertSame(StatusTone::Urgent, StatusTone::fromVariant('danger'));
        $this->assertSame(StatusTone::Bad, StatusTone::fromVariant('bad'));
        $this->assertSame(StatusTone::Waiting, StatusTone::fromVariant('warning'));
        $this->assertSame(StatusTone::Active, StatusTone::fromVariant('primary'));
        $this->assertSame(StatusTone::Active, StatusTone::fromVariant('info'));
        $this->assertSame(StatusTone::Done, StatusTone::fromVariant('success'));
        $this->assertSame(StatusTone::Idle, StatusTone::fromVariant('neutral'));
        $this->assertSame(StatusTone::Idle, StatusTone::fromVariant(null));
    }
}
