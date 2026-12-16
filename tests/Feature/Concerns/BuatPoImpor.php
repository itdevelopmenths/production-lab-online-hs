<?php

namespace Tests\Feature\Concerns;

use App\Models\Gudang;
use App\Models\PoStage;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\PurchasingStageService;
use Illuminate\Testing\TestResponse;

/** Helper tes PO impor: butuh RefreshDatabase di kelas pemakai. */
trait BuatPoImpor
{
    protected User $manager;

    protected User $purchasing;

    protected Gudang $gudang;

    protected Supplier $impor;

    protected function setUpImpor(): void
    {
        $this->seed();

        $this->manager = User::where('email', 'manager@heavenscent.id')->firstOrFail();
        $this->purchasing = User::where('email', 'purchasing@heavenscent.id')->firstOrFail();
        $this->gudang = Gudang::where('kode', 'GD-PUSAT')->firstOrFail();
        $this->gudang->update([
            'alamat' => 'Komplek Sinar Buduran III, Blok A-45',
            'pic_nama' => 'Yumna',
            'pic_telepon' => '+62 822-2932-6357',
        ]);
        $this->impor = Supplier::where('kategori', 'impor')->firstOrFail();
        $this->impor->update([
            'alamat' => 'No. 188 Industrial Zone, Qingdao',
            'port_of_loading' => 'Qingdao Port, China',
            'email' => 'export@supplier.test',
        ]);
    }

    protected function payload(array $override = [], array $item = [], ?Supplier $supplier = null): array
    {
        $supplier ??= $this->impor;
        $produk = Produk::bahan()->active()->firstOrFail();
        $supplier->produks()->syncWithoutDetaching([$produk->id => ['status' => 'aktif']]);

        return array_merge([
            'supplier_id' => $supplier->id,
            'gudang_id' => $this->gudang->id,
            'tanggal' => '2026-12-07',
            'skema_bayar' => 'cash',
            'mata_uang' => 'USD',
            'kurs_valas' => 16000,
            'items' => [array_merge([
                'produk_id' => $produk->id,
                'qty' => 700,
                'qty_satuan_beli' => 700,
                'satuan_beli' => 'pcs',
                'faktor_konversi' => 1,
                'harga_total' => 1,
                'harga_satuan_valas' => 5.15,
            ], $item)],
        ], $override);
    }

    protected function storePo(array $payload): PurchaseOrder
    {
        $this->actingAs($this->purchasing)->post(route('purchasing.store'), $payload)
            ->assertSessionHasNoErrors();

        return PurchaseOrder::latest('created_at')->orderByDesc('no_po')->firstOrFail();
    }

    protected function approve(PurchaseOrder $po): PurchaseOrder
    {
        $po->stages()->create([
            'stage' => PoStage::STAGE_2,
            'urutan' => 3,
            'putaran' => 1,
            'status' => 'selesai',
            'waktu_mulai' => now()->subHours(2),
            'waktu_selesai' => now()->subHour(),
            'pic_user_id' => $this->manager->id,
        ]);

        return $po;
    }

    protected function biayaValas(): array
    {
        // Nilai Rupiah sengaja ngawur: untuk impor hanya input USD yang dipakai.
        return [
            'diskon_total' => 999, 'ppn_nominal' => 999, 'ongkos_kirim' => 999, 'adjustment' => 999,
            'diskon_valas' => 5, 'ppn_valas' => 10, 'ongkir_valas' => 100, 'adjustment_valas' => 0.5,
        ];
    }

    protected function termin(float ...$valas): array
    {
        // Nilai Rupiah dari browser sengaja ngawur: untuk impor hanya USD yang dipakai.
        return ['skema_bayar' => 'termin', 'termins' => array_map(
            fn (float $nilai, int $i) => ['tanggal_tempo' => '2027-01-'.(10 + $i), 'nominal_valas' => $nilai, 'nominal_tagihan' => 1],
            $valas,
            array_keys($valas),
        )];
    }

    /** PO 700 x 5,1537 x 16.250 = Rp 58.623.338 (USD 3.607,59) dengan tiga termin USD. */
    protected function poTerminGanjil(): PurchaseOrder
    {
        $override = ['kurs_valas' => 16250] + $this->termin(1202.53, 1202.53, 1202.53);

        return $this->approve($this->storePo($this->payload($override, ['harga_satuan_valas' => 5.1537])));
    }

    protected function bayar(PurchaseOrder $po, array $data): TestResponse
    {
        $po->update(['status' => 'disetujui']); // syarat pembayaran: sudah disetujui Manager

        return $this->actingAs($this->manager)->post(route('purchasing.pay', $po), $data + [
            'skema' => 'termin',
            'tanggal_bayar' => '2026-12-15',
        ]);
    }

    /** PO impor 1.000 pcs x $0,45 + ongkir $75 = $525; kurs PO 16.000 (HPP estimasi Rp 8.400), skema tempo. */
    protected function poHpp(): PurchaseOrder
    {
        return $this->storePo($this->payload([
            'skema_bayar' => 'tempo',
            'tanggal_tempo' => '2027-01-31',
            'ongkir_valas' => 75,
            'ongkos_kirim' => 1,
        ], ['qty' => 1000, 'qty_satuan_beli' => 1000, 'harga_satuan_valas' => 0.45]));
    }

    /** Memajukan PO ke Unloading, lalu menyelesaikan Unloading dan Input Sistem (stok masuk). */
    protected function selesaikanSampaiStage8(PurchaseOrder $po): void
    {
        $gudangUser = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        $stages = app(PurchasingStageService::class);

        $po->update(['status' => 'berjalan', 'stage_aktif' => PoStage::STAGE_7]);
        $po->stages()->create([
            'stage' => PoStage::STAGE_7,
            'urutan' => 7,
            'putaran' => 1,
            'status' => 'berjalan',
            'waktu_mulai' => now()->subHours(2),
        ]);

        $item = $po->items()->firstOrFail();
        $stages->completeStage7($po->fresh(), $gudangUser, ['items' => [$item->id => ['qty_fisik' => (float) $item->qty, 'rincian' => []]]]);
        $this->bukaStage8($po);
    }

    protected function bukaStage8(PurchaseOrder $po): void
    {
        $gudangUser = User::where('email', 'gudang@heavenscent.id')->firstOrFail();
        app(PurchasingStageService::class)->completeStage8($po->fresh(), $gudangUser, now(), null, 'RESI-1');
    }
}
