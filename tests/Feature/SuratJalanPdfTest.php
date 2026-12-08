<?php

namespace Tests\Feature;

use App\Http\Controllers\TransferController;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\Role;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuratJalanPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Transfer $transfer;

    private Produk $bahan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->bahan = Produk::bahan()->firstOrFail();

        $tujuan = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $tujuan->update(['alamat' => 'Jl. Operasional No. 5']);

        $this->transfer = Transfer::create([
            'no_transaksi' => 'TRF-PDF-001',
            'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => Gudang::where('kode', 'GD-PUSAT')->firstOrFail()->id,
            'gudang_tujuan_id' => $tujuan->id,
            'status' => 'dikirim',
            'created_by' => $this->manager->id,
        ]);
        $this->transfer->items()->create([
            'produk_id' => $this->bahan->id,
            'qty_dikirim' => 10,
            'qty_rusak' => 0,
        ]);
    }

    public function test_surat_jalan_returns_inline_pdf(): void
    {
        $response = $this->actingAs($this->manager)->get(route('transfers.surat-jalan', $this->transfer));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('inline', $disposition);
        $this->assertStringContainsString('Surat-Jalan-TRF-PDF-001.pdf', $disposition);
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_surat_jalan_view_contains_document_data(): void
    {
        $html = view('pdf.surat-jalan', [
            'transfer' => $this->transfer->load(TransferController::RELASI_SURAT_JALAN),
        ])->render();

        foreach ([
            'SURAT JALAN',
            'TRF-PDF-001',
            'Gudang Bahan Baku Pusat',
            'Gudang Operasional',
            'Jl. Operasional No. 5',
            $this->bahan->sku,
            'PT. WANGI SURGANUSA KREASI',
            '60219',
        ] as $teks) {
            $this->assertStringContainsString(e($teks), $html);
        }
    }

    public function test_surat_jalan_requires_transfer_view(): void
    {
        $role = Role::create(['name' => 'tanpa_transfer', 'guard_name' => 'web']);
        $role->syncPermissions(['purchasing.view']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->get(route('transfers.surat-jalan', $this->transfer))
            ->assertForbidden();
    }

    public function test_alamat_multi_baris(): void
    {
        Gudang::query()->update(['alamat' => "Baris Satu\nBaris Dua"]);

        $html = view('pdf.surat-jalan', ['transfer' => $this->transfer->fresh()->load(TransferController::RELASI_SURAT_JALAN)])->render();

        $this->assertStringContainsString('Baris Satu<br />', $html);
    }
}
