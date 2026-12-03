<?php

namespace Tests\Feature\HppProdukJadi;

use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StokLapisan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class HppProdukJadiMenuTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSION = 'stok.hpp_produk_jadi.view';

    private Produk $goh;

    private Gudang $ops;

    private Gudang $ff;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->seed();

        $this->goh = Produk::where('sku', 'GOH-P50')->firstOrFail();
        $this->ops = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->ff = Gudang::where('kode', 'FF-PUSAT')->firstOrFail();
    }

    private function lapisan(Gudang $gudang, float $qty, float $hpp, ?string $batchId = null): StokLapisan
    {
        return StokLapisan::create([
            'produk_id' => $this->goh->id,
            'gudang_id' => $gudang->id,
            'batch_id' => $batchId,
            'sumber' => 'saldo_awal',
            'tanggal_produksi' => '2026-11-01',
            'qty_awal' => $qty,
            'qty_sisa' => $qty,
            'hpp_satuan' => $hpp,
        ]);
    }

    private function user(string $nama): User
    {
        return User::where('email', $nama.'@heavenscent.id')->firstOrFail();
    }

    /** @return array<string, mixed>|null */
    private function barisGoh(User $user): ?array
    {
        $json = $this->actingAs($user)->getJson(route('stok.hpp-produk-jadi.data', ['length' => 500]))
            ->assertOk()->json();

        return collect($json['data'])->firstWhere('sku', 'GOH-P50');
    }

    public function test_manager_melihat_daftar_dengan_total_dan_hpp_acuan(): void
    {
        $this->lapisan($this->ops, 4, 1000);
        $this->lapisan($this->ops, 6, 2000);

        $this->actingAs($this->user('manager'))->get(route('stok.hpp-produk-jadi.index'))
            ->assertOk()
            ->assertSee('HPP Produk Jadi')
            ->assertSee('rata-rata tertimbang');

        $baris = $this->barisGoh($this->user('manager'));

        $this->assertNotNull($baris);
        $this->assertSame('10 '.$this->goh->satuan, $baris['total_stok']);
        $this->assertSame('Rp 1.600,00', $baris['hpp_acuan']);
        $this->assertSame('—', $baris['peringatan']);
    }

    public function test_role_tanpa_permission_ditolak(): void
    {
        $gudang = $this->user('gudang');

        $this->actingAs($gudang)->get(route('stok.hpp-produk-jadi.index'))->assertForbidden();
        $this->actingAs($gudang)->getJson(route('stok.hpp-produk-jadi.data'))->assertForbidden();

        $gudang->givePermissionTo(self::PERMISSION);

        $this->actingAs($gudang)->get(route('stok.hpp-produk-jadi.index'))->assertOk();
        $this->actingAs($gudang)->getJson(route('stok.hpp-produk-jadi.data'))->assertOk();
    }

    public function test_breadcrumb_tidak_menautkan_halaman_stok(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(self::PERMISSION);

        $this->actingAs($user)->get(route('stok.index'))->assertForbidden();
        $this->actingAs($user)->get(route('stok.hpp-produk-jadi.index'))
            ->assertOk()
            ->assertSee('Stok &amp; Mutasi', false)
            ->assertDontSee('href="'.route('stok.index').'"', false);
    }

    public function test_scope_gudang_membatasi_total_dan_hpp_acuan(): void
    {
        $this->lapisan($this->ops, 4, 1000);
        $this->lapisan($this->ff, 6, 2000);

        $user = $this->user('operasional');
        $user->update(['warehouse_access_type' => 'restricted']);
        $user->gudangs()->sync([$this->ops->id]);
        $user->givePermissionTo(self::PERMISSION);

        $baris = $this->barisGoh($user->fresh());

        $this->assertSame('4 '.$this->goh->satuan, $baris['total_stok']);
        $this->assertSame('Rp 1.000,00', $baris['hpp_acuan']);

        $global = $this->barisGoh($this->user('manager'));
        $this->assertSame('10 '.$this->goh->satuan, $global['total_stok']);
        $this->assertSame('Rp 1.600,00', $global['hpp_acuan']);
    }

    public function test_produk_tanpa_stok_menampilkan_strip(): void
    {
        $baris = $this->barisGoh($this->user('manager'));

        $this->assertNotNull($baris);
        $this->assertSame('0 '.$this->goh->satuan, $baris['total_stok']);
        $this->assertSame('—', $baris['hpp_acuan']);
        $this->assertSame('—', $baris['peringatan']);
    }

    public function test_peringatan_menghitung_batch_biaya_tidak_lengkap_atau_estimasi_yang_masih_punya_sisa(): void
    {
        $managerId = $this->user('manager')->id;
        $mk = function (array $biaya) use ($managerId): object {
            $id = (string) Str::uuid();
            DB::table('batch_produksi')->insert(array_merge([
                'id' => $id,
                'no_batch' => 'B-'.Str::random(8),
                'produk_id' => $this->goh->id,
                'qty_rencana' => 10,
                'status' => 'selesai',
                'tanggal' => '2026-11-01',
                'created_by' => $managerId,
                'created_at' => now(),
                'updated_at' => now(),
            ], $biaya));

            return (object) ['id' => $id];
        };

        $lengkap = $mk(['biaya_lengkap' => true, 'biaya_estimasi' => false]);
        $tidakLengkap = $mk(['biaya_lengkap' => false, 'biaya_estimasi' => false]);
        $estimasi = $mk(['biaya_lengkap' => true, 'biaya_estimasi' => true]);
        $habis = $mk(['biaya_lengkap' => false, 'biaya_estimasi' => true]);

        $this->lapisan($this->ops, 2, 1000, $lengkap->id);
        $this->lapisan($this->ops, 2, 1000, $tidakLengkap->id);
        $this->lapisan($this->ops, 2, 1000, $estimasi->id);
        $l = $this->lapisan($this->ops, 2, 1000, $habis->id);
        $l->update(['qty_sisa' => 0]);

        $baris = $this->barisGoh($this->user('manager'));

        $this->assertStringContainsString('2 batch', $baris['peringatan']);
        $this->assertSame('6 '.$this->goh->satuan, $baris['total_stok']);
    }

    public function test_nav_item_hanya_tampil_untuk_pemilik_permission(): void
    {
        $this->actingAs($this->user('manager'))->get(route('dashboard'))
            ->assertOk()->assertSee(route('stok.hpp-produk-jadi.index'), false);

        $this->actingAs($this->user('gudang'))->get(route('dashboard'))
            ->assertOk()->assertDontSee(route('stok.hpp-produk-jadi.index'), false);

        $gudang = $this->user('gudang');
        $gudang->givePermissionTo(self::PERMISSION);
        $this->actingAs($gudang)->get(route('dashboard'))
            ->assertOk()->assertSee(route('stok.hpp-produk-jadi.index'), false);
    }
}
