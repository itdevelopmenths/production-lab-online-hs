<?php

namespace Tests\Feature\Lokasi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SkemaPickingTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_picking_untuk_manager_dan_gudang_saja(): void
    {
        $this->seed();

        foreach (['picking.kelola', 'picking.override', 'picking.cetak'] as $izin) {
            $this->assertTrue(Role::findByName('manager')->hasPermissionTo($izin), $izin);
            $this->assertTrue(Role::findByName('gudang')->hasPermissionTo($izin), $izin);
            $this->assertFalse(Role::findByName('operasional')->hasPermissionTo($izin), $izin);
        }
    }

    public function test_tabel_dan_kolom_tersedia(): void
    {
        $this->assertTrue(Schema::hasColumns('picking_list', ['no_picking', 'transfer_id', 'request_id', 'gudang_id', 'status', 'pic_user_id', 'dicetak_pada', 'jumlah_cetak', 'alasan_batal', 'created_by']));
        $this->assertTrue(Schema::hasColumns('picking_list_items', ['transfer_item_id', 'produk_id', 'stok_lokasi_id', 'lokasi_id', 'tanggal_fifo', 'sumber_tipe', 'sumber_id', 'urutan', 'metode', 'qty_rekomendasi', 'qty_ambil', 'alasan_override', 'alasan_qty']));
        $this->assertTrue(Schema::hasColumn('transfer_items', 'qty_diminta'));
    }
}
