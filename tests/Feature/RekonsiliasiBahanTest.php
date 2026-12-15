<?php

namespace Tests\Feature;

use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\DemandAduService;
use App\Services\RekonsiliasiBahanService;
use App\Services\StokService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Terpakai = Resep - Koreksi + Loss; Loss diambil dari stok Gudang Operasional. */
class RekonsiliasiBahanTest extends TestCase
{
    use RefreshDatabase;

    private const CONTOH = ['qty_koreksi' => 30, 'qty_loss' => 20, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh'];

    private User $operasional;

    private Gudang $gudangOp;

    private Produk $alkohol;

    private BatchProduksi $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->operasional = User::where('email', 'operasional@heavenscent.id')->firstOrFail();
        $this->gudangOp = Gudang::where('kode', 'GD-OPS')->firstOrFail();
        $this->alkohol = Produk::create(['sku' => 'RAW-REK', 'nama' => 'Alkohol Rek', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $pj = Produk::create(['sku' => 'PJ-REK', 'nama' => 'Parfum Rek', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        Bom::create(['produk_jadi_id' => $pj->id, 'bahan_id' => $this->alkohol->id, 'qty_per_unit' => 100]);

        // Batch sudah Release: stok resep sudah keluar dari GD-OPS.
        $this->batch = BatchProduksi::create([
            'no_batch' => 'B-REK-0001', 'produk_id' => $pj->id, 'qty_rencana' => 10,
            'gudang_operasional_id' => $this->gudangOp->id, 'status' => 'release',
            'tanggal' => now()->toDateString(), 'created_by' => $this->operasional->id,
        ]);
        $this->batch->alokasi()->create(['bahan_id' => $this->alkohol->id, 'qty_dialokasikan' => 1000, 'status' => 'dilepas', 'hpp_satuan' => 10]);
    }

    private function rek(): RekonsiliasiBahanService
    {
        return app(RekonsiliasiBahanService::class);
    }

    private function catat(array $nilai, ?Produk $bahan = null, float $teoritis = 1000): void
    {
        $this->batch->opname()->create(array_merge(
            ['bahan_id' => ($bahan ?? $this->alkohol)->id, 'pemakaian_teoritis' => $teoritis],
            $nilai,
        ));
    }

    private function terimaTambahan(Produk $bahan, float $qty, ?StockRequest $req = null): void
    {
        $pusat = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $req ??= StockRequest::create([
            'no_request' => 'REQ-REK-'.random_int(10000, 99999), 'jenis' => 'request_bahan',
            'referensi_batch_id' => $this->batch->id, 'gudang_asal_id' => $this->gudangOp->id,
            'gudang_tujuan_id' => $pusat->id, 'status' => 'selesai', 'is_bahan_tambahan' => true,
            'created_by' => $this->operasional->id,
        ]);
        $trf = Transfer::create([
            'no_transaksi' => 'TRF-REK-'.random_int(10000, 99999), 'jenis' => 'pemenuhan_request_bahan',
            'gudang_asal_id' => $pusat->id, 'gudang_tujuan_id' => $this->gudangOp->id,
            'request_id' => $req->id, 'referensi_batch_id' => $this->batch->id, 'status' => 'selesai',
            'created_by' => $this->operasional->id,
        ]);
        TransferItem::create(['transfer_id' => $trf->id, 'produk_id' => $bahan->id, 'qty_dikirim' => $qty, 'qty_diterima' => $qty, 'qty_baik' => $qty, 'qty_rusak' => 0]);
    }

    public function test_baris_format_lama_dianggap_belum_direkonsiliasi(): void
    {
        $this->catat(['pemakaian_aktual' => 1000]);

        $this->assertFalse($this->batch->opname()->first()->formatBaru());
        $this->assertSame('Alkohol Rek: belum direkonsiliasi', $this->rek()->belumSeimbang($this->batch)[$this->alkohol->id]);
    }

    private function barisRusak(): ?object
    {
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();

        return $this->actingAs($manager)->get(route('barang-rusak.index'))->assertOk()
            ->viewData('items')->first(fn ($i) => $i->produk_id === $this->alkohol->id);
    }

    public function test_loss_masuk_barang_rusak_walau_pemakaian_di_bawah_resep(): void
    {
        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh', 'ditemukan_pada' => now()]);

        $baris = $this->barisRusak();

        $this->assertEqualsWithDelta(20, $baris->total_rusak, 0.001);
        $this->assertEqualsWithDelta(1000, $baris->total_dikirim, 0.001);
        $this->assertEqualsWithDelta(2, $baris->loss_rate, 0.001);
        $this->assertSame('Tumpah (Rekonsiliasi Batch)', $baris->details->first()->jenis_label);
        $this->assertSame('Botol jatuh', $baris->details->first()->keterangan);
    }

    public function test_penyesuaian_dan_loss_pada_batch_yang_sama_hanya_dihitung_sekali(): void
    {
        $this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'tumpah', 'catatan' => 'Tambah bahan', 'items' => [['bahan_id' => $this->alkohol->id, 'qty' => 20]],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(20, $this->barisRusak()->total_rusak, 0.001);

        $this->catat(['pemakaian_aktual' => 1000, 'qty_loss' => 20, 'qty_kembali' => 0, 'alasan' => 'tumpah']);

        $this->assertEqualsWithDelta(20, $this->barisRusak()->total_rusak, 0.001);
        $this->assertCount(1, $this->barisRusak()->details);
    }

    public function test_terpakai_di_atas_resep_tanpa_loss_tidak_masuk_barang_rusak(): void
    {
        $this->catat(['pemakaian_aktual' => 1010, 'qty_loss' => 0, 'qty_kembali' => 0]);

        $this->assertNull($this->barisRusak());
    }

    private function simpan(array $nilai, array $itemLain = [])
    {
        return $this->actingAs($this->operasional)->post(route('batches.opname', $this->batch), [
            'items' => array_merge([array_merge(['bahan_id' => $this->alkohol->id], $nilai)], $itemLain),
        ]);
    }

    private function loss(float $loss, float $koreksi = 0): array
    {
        return ['qty_loss' => $loss, 'qty_koreksi' => $koreksi, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh'];
    }

    private function stok(float $qty): void
    {
        app(StokService::class)->masuk($this->alkohol->id, $this->gudangOp->id, $qty, 'mutasi_manual');
    }

    private function mutasiBatch(): int
    {
        return KartuStok::where('referensi_id', $this->batch->id)->count();
    }

    public function test_simpan_menghitung_terpakai_dari_resep(): void
    {
        $this->simpan(self::CONTOH)->assertSessionHas('success');

        $op = $this->batch->opname()->firstOrFail();
        $this->assertEquals([970, 20, 30], [(float) $op->pemakaian_aktual, (float) $op->qty_loss, (float) $op->qty_kembali]);
        $this->assertTrue($op->ikutBom());
        $this->assertSame('tumpah', $op->alasan);
        $this->assertSame(0, $this->mutasiBatch());
        $this->assertSame(0, StockRequest::count());
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Simpan Rekonsiliasi', 'Selesaikan Batch Produksi']);
    }

    public function test_koreksi_di_atas_resep_dan_isian_tanpa_alasan_ditolak(): void
    {
        $this->simpan($this->loss(0, 1001))->assertSessionHasErrors('items.0.qty_koreksi');
        $this->simpan(['qty_koreksi' => 2])->assertSessionHasErrors('items.0.keterangan');
        $this->simpan(['qty_loss' => 2])->assertSessionHasErrors(['items.0.alasan', 'items.0.keterangan']);
        $this->assertSame(0, $this->batch->opname()->count());
    }

    public function test_angka_negatif_desimal_bahan_asing_dan_ganda_ditolak(): void
    {
        $this->simpan(['qty_loss' => -1])->assertSessionHasErrors('items.0.qty_loss');
        $this->simpan(['qty_koreksi' => '0.5'])->assertSessionHasErrors('items.0.qty_koreksi');

        $asing = Produk::create(['sku' => 'RAW-ASG', 'nama' => 'Bahan Asing', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $this->simpan([], [['bahan_id' => $asing->id]])->assertSessionHasErrors('items');
        $this->simpan([], [['bahan_id' => $this->alkohol->id]])->assertSessionHasErrors();
        $this->assertSame(0, $this->batch->opname()->count());
    }

    public function test_simpan_ditolak_pada_batch_selesai(): void
    {
        $this->batch->update(['status' => 'selesai']);

        $this->simpan(self::CONTOH)->assertStatus(422);
        $this->assertSame(0, $this->batch->opname()->count());
    }

    private function selesaikan()
    {
        return $this->actingAs($this->operasional)->post(route('batches.complete', $this->batch), ['qty_baik' => 10, 'qty_rusak' => 0]);
    }

    private function saldo(Produk $bahan): float
    {
        return app(StokService::class)->saldo($bahan->id, $this->gudangOp->id);
    }

    public function test_selesai_memasukkan_koreksi_lalu_memotong_loss(): void
    {
        $this->simpan(self::CONTOH);

        $this->selesaikan()->assertSessionHas('success');

        $this->assertEqualsWithDelta(10, $this->saldo($this->alkohol), 0.001);
        $this->assertSame(1, KartuStok::where('catatan', 'Sisa dikembalikan B-REK-0001')->where('tipe', 'in')->count());
        $this->assertSame(1, KartuStok::where('catatan', 'Loss B-REK-0001')->where('tipe', 'out')->count());
        $this->assertEqualsWithDelta(9700, (float) $this->batch->fresh()->biaya_bahan_resep, 0.01);
        $this->assertEqualsWithDelta(0, (float) $this->batch->fresh()->biaya_bahan_tambahan, 0.01);
        $audit = $this->batch->operationalAudits()->where('event', 'complete')->firstOrFail();
        $this->assertSame('0 ml', $audit->old_values['Stok Alkohol Rek (RAW-REK)']);
        $this->assertSame('10 ml', $audit->new_values['Stok Alkohol Rek (RAW-REK)']);
    }

    public function test_selesai_ditolak_bila_belum_direkonsiliasi(): void
    {
        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol Rek: belum direkonsiliasi', session('error'));
        $this->assertSame('release', $this->batch->fresh()->status);
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))
            ->assertSee('rekonsiliasi bahan belum disimpan');
    }

    public function test_stok_kurang_mengunci_tanpa_mutasi_lalu_terbuka_setelah_stok_cukup(): void
    {
        $this->simpan($this->loss(10, 4));
        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol Rek: kurang 6 ml, 6 ml belum diminta', session('error'));
        $this->assertSame('release', $this->batch->fresh()->status);
        $this->assertSame(0, $this->mutasiBatch());

        $this->stok(6);
        $this->selesaikan()->assertSessionHas('success');
        $this->assertEqualsWithDelta(0, $this->saldo($this->alkohol), 0.001);
    }

    public function test_gudang_boleh_minus_tidak_mengunci(): void
    {
        $this->gudangOp->update(['allow_negative_stock' => true]);
        $this->simpan($this->loss(10));

        $this->selesaikan()->assertSessionHas('success');
        $this->assertEqualsWithDelta(-10, $this->saldo($this->alkohol), 0.001);
    }

    public function test_koreksi_sebesar_resep_tetap_bisa_selesai(): void
    {
        $this->simpan(['qty_koreksi' => 1000, 'keterangan' => 'Tidak jadi dipakai']);

        $this->selesaikan()->assertSessionHas('success');
        $this->assertEqualsWithDelta(1000, $this->saldo($this->alkohol), 0.001);
    }

    public function test_dua_bahan_satu_kurang_tidak_ada_mutasi(): void
    {
        $oil = Produk::create(['sku' => 'RAW-OIL-R', 'nama' => 'Oil Rek', 'tipe' => 'bahan', 'satuan' => 'ml', 'is_active' => true]);
        $this->batch->alokasi()->create(['bahan_id' => $oil->id, 'qty_dialokasikan' => 100, 'status' => 'dilepas', 'hpp_satuan' => 10]);

        $this->simpan(['qty_koreksi' => 30, 'keterangan' => 'Sisa'], [array_merge(['bahan_id' => $oil->id], $this->loss(5))])
            ->assertSessionHas('success');

        $this->selesaikan()->assertSessionHas('error');
        $this->assertSame(0, $this->mutasiBatch());
    }

    public function test_format_7_desember_terkunci_dan_isian_membawa_loss(): void
    {
        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh']);

        $this->selesaikan()->assertSessionHas('error');
        $this->assertStringContainsString('Alkohol Rek: belum direkonsiliasi', session('error'));
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSee('name="items[0][qty_loss]" value="20"', false)
            ->assertSee('name="items[0][qty_koreksi]" value="0"', false);
    }

    public function test_tabel_menampilkan_terpakai_diterima_kembali(): void
    {
        $this->terimaTambahan($this->alkohol, 1020);
        $this->simpan($this->loss(10));

        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Resep', 'Koreksi', 'Loss', 'Terpakai', 'Diterima', 'Kembali', 'Alkohol Rek', '1.010', '1.020', '10'])
            ->assertDontSee('Pembanding transfer');
    }

    public function test_batch_selesai_format_lama_menampilkan_angka_tersimpan(): void
    {
        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30]);
        $this->batch->update(['status' => 'selesai']);

        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Rekonsiliasi Bahan Baku', 'Alkohol Rek', '20', '950', '30']);
    }

    public function test_kirim_ulang_selesai_dan_simpan_tidak_mengembalikan_stok_dua_kali(): void
    {
        $this->simpan(self::CONTOH);
        $this->selesaikan();

        $this->selesaikan()->assertStatus(422);
        $this->simpan(['qty_koreksi' => 100, 'keterangan' => 'Ulang'])->assertStatus(422);

        $this->assertEqualsWithDelta(10, $this->saldo($this->alkohol), 0.001);
        $this->assertEqualsWithDelta(30, (float) $this->batch->opname()->firstOrFail()->qty_kembali, 0.001);
    }

    public function test_adu_dan_laporan_pemakaian_menghitung_loss_dan_koreksi(): void
    {
        $stok = app(StokService::class);
        $stok->masuk($this->alkohol->id, $this->gudangOp->id, 1000, 'mutasi_manual');
        $stok->keluar($this->alkohol->id, $this->gudangOp->id, 1000, 'batch_produksi', $this->batch->id);
        $this->simpan(self::CONTOH);
        $this->selesaikan()->assertSessionHas('success');

        $adu = app(DemandAduService::class)->aduBahanPusat([$this->alkohol->id]);
        $this->assertEqualsWithDelta(990, $adu[$this->alkohol->id]['total'], 0.001);

        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $row = $this->actingAs($manager)->get(route('reports.material'))->assertOk()
            ->viewData('rows')->firstWhere('produk_id', $this->alkohol->id);
        $this->assertEqualsWithDelta(990, (float) $row->total_keluar, 0.001);
    }

    public function test_batch_selesai_dan_laporan_selisih_menampilkan_loss_dan_kembali(): void
    {
        $this->simpan(self::CONTOH);
        $this->selesaikan();

        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSeeTextInOrder(['Koreksi', 'Loss', 'Terpakai', 'Diterima', 'Kembali', 'Alkohol Rek', '30', '20', '990', '10'])
            ->assertDontSee('Aktual Opname');
        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager)->get(route('reports.low-stock'))->assertOk()
            ->assertSeeTextInOrder(['Loss', 'Kembali ke Stok', 'Alkohol Rek', '990', '20', '30']);
    }

    private function penyesuaianDiterima(): StockRequest
    {
        $this->actingAs($this->operasional)->post(route('batches.adjust-bahan', $this->batch), [
            'alasan' => 'penguapan', 'catatan' => 'Suhu panas', 'items' => [['bahan_id' => $this->alkohol->id, 'qty' => 20]],
        ])->assertSessionHasNoErrors();
        $req = StockRequest::firstOrFail();
        StockRequest::whereKey($req->id)->update(['status' => 'selesai']);
        $this->terimaTambahan($this->alkohol, 20, $req);

        return $req;
    }

    private function assertIsianAwalMemuatLoss(): void
    {
        $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk()
            ->assertSee('name="items[0][qty_koreksi]" value="0"', false)
            ->assertSee('name="items[0][qty_loss]" value="20"', false)
            ->assertSee('value="penguapan" selected', false)
            ->assertSee('value="Suhu panas', false);
    }

    public function test_isian_awal_membawa_loss_dari_penyesuaian_bahan(): void
    {
        $this->penyesuaianDiterima();

        $this->assertIsianAwalMemuatLoss();
    }

    public function test_isian_awal_batch_berjalan_dengan_opname_lama_tidak_menghapus_loss(): void
    {
        $this->penyesuaianDiterima();
        $this->catat(['pemakaian_aktual' => 1020, 'alasan' => 'penguapan']);
        $this->assertEqualsWithDelta(20, $this->barisRusak()->total_rusak, 0.001);

        $this->assertIsianAwalMemuatLoss();
    }

    public function test_sisa_mengikuti_rumus(): void
    {
        $this->assertSame(10.0, $this->rek()->sisa(60, 80, 0, 10));
        $this->assertSame(12.0, $this->rek()->sisa(60, 80, 2, 10));
        $this->assertSame(1.0, $this->rek()->sisa(60, 0, 2, 1));
        $this->assertSame(0.0, $this->rek()->sisa(60, 50, 0, 10));
    }

    public function test_baris_ikut_bom_terpakai_termasuk_loss_dan_pembagi_loss_rate_resep_plus_loss(): void
    {
        $this->terimaTambahan($this->alkohol, 50);
        $this->catat(['pemakaian_aktual' => 970, 'qty_loss' => 20, 'qty_kembali' => 30, 'ikut_bom' => true, 'alasan' => 'tumpah', 'ditemukan_pada' => now()]);

        $this->assertSame(990.0, $this->batch->opname()->firstOrFail()->terpakai());
        $this->assertEqualsWithDelta(1020, $this->barisRusak()->total_dikirim, 0.001);

        $manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->actingAs($manager)->get(route('reports.low-stock'))->assertOk()
            ->assertSeeTextInOrder(['Loss', 'Kembali ke Stok', 'Alkohol Rek', '990', '20', '30']);
    }

    public function test_rekonsiliasi_lama_yang_tidak_sama_dengan_resep_diberi_saran_isian(): void
    {
        $halaman = fn () => $this->actingAs($this->operasional)->get(route('batches.show', $this->batch))->assertOk();

        $this->catat(['pemakaian_aktual' => 950, 'qty_loss' => 20, 'qty_kembali' => 30, 'alasan' => 'tumpah', 'keterangan' => 'Botol jatuh']);
        $halaman()->assertSee('data-info="lama"', false)
            ->assertSeeText('Rekonsiliasi sebelumnya: Terpakai 950 ml, Kembali 30 ml. Bila masih benar, isi Koreksi 50 ml.');

        $this->batch->opname()->update(['pemakaian_aktual' => 1010, 'qty_kembali' => 0]);
        $halaman()->assertSeeText('Rekonsiliasi sebelumnya: Terpakai 1.010 ml, Kembali 0 ml. Bila masih benar, tambahkan 10 ml ke Loss.');

        $this->batch->opname()->update(['pemakaian_aktual' => 1000]);
        $halaman()->assertDontSee('data-info="lama"', false);

        $this->simpan($this->loss(20, 50));
        $halaman()->assertDontSee('data-info="lama"', false);
    }
}
