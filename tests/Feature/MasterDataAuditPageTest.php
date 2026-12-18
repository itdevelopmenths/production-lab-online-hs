<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\KlasifikasiAbc;
use App\Models\LokasiRak;
use App\Models\MasterDataAudit;
use App\Models\Produk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataAuditPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function manager(): User
    {
        return User::where('email', 'manager@heavenscent.id')->firstOrFail();
    }

    private function buatRak(): LokasiRak
    {
        $gudang = Gudang::create(['kode' => 'GAR', 'nama' => 'Gudang Audit Rak', 'tipe' => 'operasional', 'is_pusat' => false, 'status' => 'aktif']);

        return LokasiRak::create([
            'gudang_id' => $gudang->id, 'kode' => 'A-01-01', 'rak' => 'A', 'level' => '01', 'bin' => '01',
            'tipe' => LokasiRak::TIPE_SIMPAN, 'is_active' => true,
        ]);
    }

    public function test_rak_dicatat_saat_dibuat_diubah_dan_dihapus(): void
    {
        $this->actingAs($this->manager());
        $rak = $this->buatRak();

        $dibuat = MasterDataAudit::where('auditable_type', LokasiRak::class)->where('auditable_id', $rak->id)->where('event', 'created')->first();
        $this->assertNotNull($dibuat);
        $this->assertSame('A-01-01 (Gudang Audit Rak)', $dibuat->item_name);

        $rak->update(['is_active' => false]);
        $diubah = MasterDataAudit::where('auditable_type', LokasiRak::class)->where('event', 'updated')->firstOrFail();
        $this->assertSame(['is_active'], $diubah->changed_fields);

        $rak->delete();
        $this->assertTrue(MasterDataAudit::where('auditable_type', LokasiRak::class)->where('event', 'deleted')->exists());
    }

    public function test_hapus_gudang_mencatat_hapus_tiap_rak(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        $rak = $this->buatRak();

        $this->deleteJson(route('gudang.destroy', $rak->gudang_id))->assertOk();

        $this->assertTrue(MasterDataAudit::where('auditable_type', LokasiRak::class)->where('auditable_id', $rak->id)->where('event', 'deleted')->exists());
    }

    public function test_klasifikasi_abc_dicatat(): void
    {
        $this->actingAs($this->manager());
        $abc = KlasifikasiAbc::create(['kode' => 'Z', 'nama' => 'Kelas Z', 'tambahan_buffer_hari' => 1, 'is_active' => true]);

        $this->assertTrue(MasterDataAudit::where('auditable_type', KlasifikasiAbc::class)->where('auditable_id', $abc->id)->where('event', 'created')->exists());
    }

    public function test_password_dan_remember_token_tidak_masuk_log(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        $user = User::factory()->create();

        $user->update(['password' => 'rahasia-baru-123', 'name' => 'Nama Baru']);
        $user->forceFill(['remember_token' => 'abc'])->save();

        $semua = MasterDataAudit::where('auditable_type', User::class)->get();
        foreach ($semua as $audit) {
            $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
            $this->assertArrayNotHasKey('password', $audit->old_values ?? []);
            $this->assertArrayNotHasKey('remember_token', $audit->new_values ?? []);
        }
        $this->assertSame(1, $semua->where('event', 'updated')->count());
    }

    public function test_halaman_dan_data_hanya_untuk_pemegang_audit_view(): void
    {
        $biasa = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $this->actingAs($biasa)->get(route('master-data-audit.index'))->assertForbidden();
        $this->actingAs($biasa)->getJson(route('master-data-audit.data'))->assertForbidden();

        $this->actingAs($this->manager())->get(route('master-data-audit.index'))->assertOk()->assertSee('Audit Master Data');
    }

    public function test_data_memfilter_entitas_dan_event_serta_meng_escape_nilai(): void
    {
        $this->actingAs($this->manager());
        $rak = $this->buatRak();
        Produk::create(['sku' => 'XSS-1', 'nama' => '<b>XSS</b>', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);

        $res = $this->getJson(route('master-data-audit.data', ['entitas' => 'lokasi-rak', 'event' => 'created']))->assertOk();
        $rows = collect($res->json('data'));
        $this->assertCount(1, $rows);
        $this->assertSame('Lokasi Rak', strip_tags($rows[0]['entitas']));
        $this->assertStringContainsString('A-01-01', $rows[0]['item']);

        $semua = $this->getJson(route('master-data-audit.data'))->json('data');
        $this->assertStringNotContainsString('<b>XSS</b>', json_encode($semua, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
