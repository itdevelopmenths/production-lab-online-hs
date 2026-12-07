<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PurchasingGudangOnlyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_with_create_and_receive_but_without_edit_can_open_its_new_draft_po(): void
    {
        $this->seed();
        Role::where('name', 'manager')->firstOrFail()->revokePermissionTo('purchasing.edit');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->assertFalse($manager->can('purchasing.edit'));

        $supplier = Supplier::active()->firstOrFail();
        $produk = Produk::bahan()->active()->firstOrFail();
        $produk->update(['supplier_id' => $supplier->id]);

        $response = $this->actingAs($manager)->post(route('purchasing.store'), [
            'supplier_id' => $supplier->id,
            'gudang_id' => Gudang::where('kode', 'GD-PUSAT')->firstOrFail()->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'cash',
            'items' => [['produk_id' => $produk->id, 'qty' => 10, 'harga_total' => 100000]],
        ]);

        $response->assertSessionHasNoErrors();
        $po = PurchaseOrder::latest('id')->firstOrFail();
        $response->assertRedirect(route('purchasing.show', $po));

        $this->actingAs($manager)->get(route('purchasing.show', $po))->assertOk();

        // User gudang murni tetap tidak boleh melihat PO draft.
        $gudang = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->actingAs($gudang)->get(route('purchasing.show', $po))->assertForbidden();
    }
}
