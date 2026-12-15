<?php

namespace Tests\Feature;

use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class PurchasingCetakPoLokalTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $purchasing;

    private Gudang $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->gudang->update([
            'alamat' => 'Komplek Sinar Buduran III, Blok A-45',
            'pic_nama' => 'Yumna',
            'pic_telepon' => '+62 822-2932-6357',
            'jam_bongkar' => 'Senin–Sabtu (08.00–14.00 WIB)',
        ]);
    }

    private function createPo(string $kategori = 'lokal', string $status = 'berjalan', bool $approved = true, array $override = [], int $jumlahItem = 1): PurchaseOrder
    {
        $po = PurchaseOrder::create(array_merge([
            'no_po' => 'PO-'.uniqid(),
            'supplier_id' => Supplier::where('kategori', $kategori)->firstOrFail()->id,
            'gudang_id' => $this->gudang->id,
            'tanggal' => now()->toDateString(),
            'skema_bayar' => 'cash',
            'status' => $status,
            'stage_aktif' => PoStage::STAGE_4,
            'subtotal_produk' => 1000000,
            'ppn_nominal' => 110000,
            'grand_total' => 1110000,
            'created_by' => $this->purchasing->id,
        ], $override));

        $produkId = Produk::bahan()->firstOrFail()->id;
        for ($i = 0; $i < $jumlahItem; $i++) {
            $po->items()->create([
                'produk_id' => $produkId,
                'qty' => 100,
                'harga_total' => 1000000,
                'hpp_per_satuan' => 10000,
            ]);
        }

        if ($approved) {
            $po->stages()->create([
                'stage' => PoStage::STAGE_2,
                'urutan' => 3,
                'putaran' => 1,
                'status' => 'selesai',
                'waktu_mulai' => now()->subHours(2),
                'waktu_selesai' => now()->subHour(),
                'pic_user_id' => $this->manager->id,
            ]);
        }

        return $po;
    }

    private function renderPo(PurchaseOrder $po): string
    {
        return view('pdf.po-lokal', ['po' => $po->fresh()->load(PurchaseOrder::relasiCetak())])->render();
    }

    public function test_purchasing_gets_inline_pdf_for_approved_local_po(): void
    {
        $po = $this->createPo();

        $response = $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $po));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('inline', $disposition);
        $this->assertStringContainsString("{$po->no_po}.pdf", $disposition);
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_forbidden_cases_return_403_with_reason(): void
    {
        foreach ([
            [$this->createPo('impor'), 'Harga USD belum diisi untuk semua item PO ini.'],
            [$this->createPo(status: 'dibatalkan'), 'PO yang dibatalkan tidak dapat dicetak.'],
            [$this->createPo(approved: false), 'Belum ada catatan persetujuan Manager untuk PO ini.'],
        ] as [$po, $pesan]) {
            $this->actingAs($this->purchasing)
                ->getJson(route('purchasing.cetak', $po))
                ->assertForbidden()
                ->assertJsonFragment(['message' => $pesan]);
        }
    }

    public function test_user_without_price_permission_is_forbidden(): void
    {
        $role = Role::create(['name' => 'tanpa_harga', 'guard_name' => 'web']);
        $role->syncPermissions(['purchasing.view']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)->get(route('purchasing.cetak', $this->createPo()))->assertForbidden();
    }

    public function test_pdf_view_contains_template_fields(): void
    {
        $po = $this->createPo();
        $html = $this->renderPo($po);

        foreach (array_merge([
            'PURCHASE ORDER (PO)',
            $po->no_po,
            now()->locale('id')->translatedFormat('d F Y'),
            'PT Alkohol Nusantara',
            'Gudang Bahan Baku Pusat',
            'Komplek Sinar Buduran III, Blok A-45',
            'Yumna / +62 822-2932-6357',
            'Senin–Sabtu (08.00–14.00 WIB)',
            '1.110.000',
            $this->manager->name,
            $this->purchasing->name,
            '60219',
        ], config('dokumen.po_syarat')) as $teks) {
            $this->assertStringContainsString(e($teks), $html);
        }
    }

    public function test_zero_cost_rows_are_hidden(): void
    {
        $html = $this->renderPo($this->createPo());

        foreach (['Diskon', 'Ongkos Kirim', 'Adjustment'] as $label) {
            $this->assertStringNotContainsString($label, $html);
        }
        foreach (['Subtotal', 'PPN', 'GRAND TOTAL'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        $html = $this->renderPo($this->createPo(override: ['ongkos_kirim' => 50000, 'grand_total' => 1160000]));

        $this->assertStringContainsString('Ongkos Kirim', $html);
        $this->assertStringContainsString('50.000', $html);
    }

    public function test_fractional_quantity_is_not_rounded(): void
    {
        $po = $this->createPo();
        $po->items()->update(['qty' => 2.5, 'harga_total' => 250000]);

        $html = $this->renderPo($po);

        $this->assertStringContainsString('<td class="angka">2,5</td>', $html);
        $this->assertStringContainsString('<td class="angka">100.000</td>', $html);
    }

    public function test_fractional_unit_price_matches_line_total(): void
    {
        $po = $this->createPo();
        $po->items()->update(['qty' => 200000, 'harga_total' => 5100000]);

        $html = $this->renderPo($po);

        $this->assertStringContainsString('<td class="angka">200.000</td>', $html);
        $this->assertStringContainsString('<td class="angka">25,5</td>', $html);
    }

    public function test_empty_contact_lines_are_not_printed(): void
    {
        Supplier::where('kategori', 'lokal')->update(['kontak' => null, 'alamat' => null]);
        $this->gudang->update(['alamat' => null, 'pic_nama' => null, 'pic_telepon' => null, 'jam_bongkar' => null]);

        $html = $this->renderPo($this->createPo());

        foreach (['UP:', 'Alamat:', 'Jam Operasional Bongkar'] as $label) {
            $this->assertStringNotContainsString($label, $html);
        }
    }

    public function test_special_characters_are_escaped(): void
    {
        Supplier::where('kategori', 'lokal')->update(['nama' => 'CV Bunga & Daun <Wangi>']);

        $html = $this->renderPo($this->createPo());

        $this->assertStringContainsString('CV Bunga &amp; Daun &lt;Wangi&gt;', $html);
    }

    public function test_many_items_still_render_pdf(): void
    {
        $po = $this->createPo(jumlahItem: 30);

        $this->actingAs($this->purchasing)
            ->get(route('purchasing.cetak', $po))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_print_button_visibility(): void
    {
        $po = $this->createPo();

        $this->actingAs($this->purchasing)
            ->get(route('purchasing.show', $po))
            ->assertOk()
            ->assertSee(route('purchasing.cetak', $po), false);

        foreach ([$this->createPo(approved: false), $this->createPo('impor')] as $lain) {
            $this->actingAs($this->purchasing)
                ->get(route('purchasing.show', $lain))
                ->assertOk()
                ->assertDontSee(route('purchasing.cetak', $lain), false);
        }
    }

    public function test_pdf_po_berukuran_kecil(): void
    {
        $isi = $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $this->createPo()))->getContent();

        $this->assertLessThan(200_000, strlen($isi));
    }

    public function test_nama_barang_panjang_tanpa_spasi_tidak_mendorong_total_keluar_halaman(): void
    {
        if (! Process::run(['which', 'pdftotext'])->successful()) {
            $this->markTestSkipped('pdftotext tidak tersedia.');
        }
        $po = $this->createPo();
        $po->items()->update(['harga_total' => 1234567]);
        $po->items()->with('produk')->firstOrFail()->produk->update(['nama' => str_repeat('ABCDEFGHIJ', 9)]);

        $file = tempnam(sys_get_temp_dir(), 'po');
        file_put_contents($file, $this->actingAs($this->purchasing)->get(route('purchasing.cetak', $po))->getContent());
        $teks = Process::run(['pdftotext', $file, '-'])->output();
        unlink($file);

        $this->assertStringContainsString('1.234.567', $teks);
    }

    public function test_alamat_multi_baris_dicetak_per_baris(): void
    {
        $po = $this->createPo();
        $po->supplier->update(['alamat' => "Jl. Satu\nBlok Dua"]);
        $this->gudang->update(['alamat' => "Gudang Satu\nLantai Dua"]);

        $html = $this->renderPo($po);

        $this->assertStringContainsString('Jl. Satu<br />', $html);
        $this->assertStringContainsString('Gudang Satu<br />', $html);
    }

    public function test_jumlah_baris_sama_dengan_subtotal_bila_ada_pecahan(): void
    {
        $po = $this->createPo(override: ['subtotal_produk' => 2001, 'ppn_nominal' => 0, 'grand_total' => 2001], jumlahItem: 2);
        $po->items()->update(['harga_total' => 1000.5]);

        $html = $this->renderPo($po);

        $this->assertSame(2, substr_count($html, '>1.000,5<'));
        $this->assertStringContainsString('>2.001<', $html);
    }
}
