<?php

namespace Database\Seeders;

use App\Http\Controllers\BatchController;
use App\Models\BarangDatang;
use App\Models\BarangDatangItem;
use App\Models\BatchProduksi;
use App\Models\Bom;
use App\Models\Gudang;
use App\Models\Kategori;
use App\Models\LokasiRak;
use App\Models\PickingList;
use App\Models\Produk;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockRequest;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Picking\PickingListService;
use App\Services\RequestService;
use App\Services\StokService;
use App\Services\TransferService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Data uji manual "transfer tertaut ke batch" pada Rekonsiliasi Bahan Baku (bukan bagian DatabaseSeeder).
 *
 *   php artisan db:seed --class=UjiJejakTransferSeeder
 *
 * Satu batch UJI-T-n berstatus Release, dibuat lewat alur asli (Request, persetujuan, Transfer, penerimaan):
 *  - Alkohol : resep 460, diminta 460, dikirim 500 (digenapkan); ada evidence.
 *              Setelah Release ada bahan tambahan: diminta 10, dikirim 50. Diterima 550.
 *  - Bibit   : resep 200, diterima 200; ditambah satu transfer 50 yang masih di jalan (tidak dihitung).
 *  - Botol   : resep 90, dikirim 100, diterima baik 97 dan rusak 3; Kembali 7 bila tanpa Loss. Bila Gudang Pusat memakai rak,
 *              botol diambil lewat Picking List sehingga PO dan supplier aslinya tampil.
 *
 * Aman dijalankan berulang: tiap kali membuat batch baru. Hanya menyentuh produk ber-SKU "UJI-T-".
 * Butuh db:seed dasar (gudang & user).
 */
class UjiJejakTransferSeeder extends Seeder
{
    private const QTY_BATCH = 10;

    private const SUPPLIER = '[UJI] PT Aroma Nusantara';

    private Gudang $ops;

    private Gudang $pusat;

    private User $pemohon;

    private User $petugas;

    private User $manajer;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Seeder data uji tidak boleh dijalankan di production.');

            return;
        }

        $ops = Gudang::where('kode', 'GD-OPS')->first();
        $pusat = Gudang::where('kode', 'GD-PUSAT')->first();
        $users = User::with(['roles.permissions', 'permissions'])->whereIn('email', ['operasional@heavenscent.id', 'gudang@heavenscent.id', 'manager@heavenscent.id'])->get()->keyBy('email');

        if (! $ops || ! $pusat || $users->count() < 3) {
            $this->command?->error('Gudang GD-OPS/GD-PUSAT atau user operasional/gudang/manager belum ada. Jalankan db:seed dulu.');

            return;
        }

        [$this->ops, $this->pusat] = [$ops, $pusat];
        $this->pemohon = $users['operasional@heavenscent.id'];
        $this->petugas = $users['gudang@heavenscent.id'];
        $this->manajer = $users['manager@heavenscent.id'];

        $sebelumnya = Auth::user();
        DB::transaction(fn () => $this->isi());
        $sebelumnya ? Auth::setUser($sebelumnya) : Auth::forgetUser();
    }

    private function isi(): void
    {
        $supplier = Supplier::firstOrCreate(['nama' => self::SUPPLIER], ['kategori' => 'lokal', 'is_active' => true]);
        $rak = Kategori::firstOrCreate(['nama' => 'UJI RAK'], ['dicatat_di_rak' => true]);

        $alkohol = $this->bahan('UJI-T-ALK', '[UJI] Alkohol Transfer', 'ml', $supplier);
        $bibit = $this->bahan('UJI-T-BBT', '[UJI] Bibit Transfer', 'ml', $supplier);
        $botol = $this->bahan('UJI-T-BTL', '[UJI] Botol Transfer', 'pcs', $supplier, $rak);

        $batch = $this->batch([[$alkohol, 46], [$bibit, 20], [$botol, 9]]);

        $stok = app(StokService::class);
        $stok->setAbsolut($alkohol->id, $this->pusat->id, 5000, "Data uji {$batch->no_batch}");
        $stok->setAbsolut($bibit->id, $this->pusat->id, 5000, "Data uji {$batch->no_batch}");
        $this->terimaDariSupplier($botol, $supplier, 100, $batch);

        $this->terima($this->kirim($this->minta($batch, $alkohol, 460, $this->evidence($batch)), $alkohol, 500));
        $this->terima($this->kirim($this->minta($batch, $bibit, 200), $bibit, 200));
        $this->terima($this->kirim($this->minta($batch, $botol, 90), $botol, 100), rusak: 3, keterangan: 'Botol retak saat bongkar');

        Auth::setUser($this->pemohon);
        app()->call([app(BatchController::class), 'release'], ['batch' => $batch]);

        $this->kirim($this->minta($batch, $bibit, 50), $bibit, 50);
        $this->terima($this->kirim($this->mintaTambahan($batch, $alkohol, 10), $alkohol, 50));

        $this->command?->info("Batch {$batch->no_batch} siap (status Release): ".route('batches.show', $batch));
    }

    private function bahan(string $sku, string $nama, string $satuan, Supplier $supplier, ?Kategori $kategori = null): Produk
    {
        return Produk::firstOrCreate(['sku' => $sku], [
            'nama' => $nama, 'tipe' => 'bahan', 'satuan' => $satuan, 'is_active' => true,
            'supplier_id' => $supplier->id, 'kategori_id' => $kategori?->id,
        ]);
    }

    /** @param array<int, array{0: Produk, 1: int}> $resep */
    private function batch(array $resep): BatchProduksi
    {
        $produk = Produk::firstOrCreate(['sku' => 'UJI-T-PJ'], ['nama' => '[UJI] Parfum Transfer 50ml', 'tipe' => 'produk_jadi', 'satuan' => 'pcs', 'is_active' => true]);
        $ronde = BatchProduksi::where('no_batch', 'like', 'UJI-T-%')->count() + 1;
        $batch = BatchProduksi::create([
            'no_batch' => sprintf('UJI-T-%02d', $ronde), 'produk_id' => $produk->id, 'qty_rencana' => self::QTY_BATCH,
            'gudang_operasional_id' => $this->ops->id,
            'gudang_tujuan_rencana_id' => Gudang::where('kode', 'FF-PUSAT')->value('id'),
            'status' => 'rencana', 'tanggal' => now()->toDateString(), 'created_by' => $this->pemohon->id,
        ]);
        $batch->outputs()->create(['produk_id' => $produk->id, 'qty_rencana' => self::QTY_BATCH]);

        foreach ($resep as [$bahan, $perUnit]) {
            Bom::updateOrCreate(['produk_jadi_id' => $produk->id, 'bahan_id' => $bahan->id], ['qty_per_unit' => $perUnit]);
            $batch->alokasi()->create(['bahan_id' => $bahan->id, 'qty_dialokasikan' => $perUnit * self::QTY_BATCH, 'status' => 'aktif']);
        }

        return $batch;
    }

    /** Barang datang dari PO ke Gudang Pusat; bila gudang memakai rak, lotnya mencatat PO asal. */
    private function terimaDariSupplier(Produk $bahan, Supplier $supplier, int $qty, BatchProduksi $batch): void
    {
        $po = PurchaseOrder::create([
            'no_po' => "PO-{$batch->no_batch}", 'supplier_id' => $supplier->id, 'tanggal' => now()->toDateString(),
            'status' => 'selesai', 'created_by' => $this->manajer->id,
        ]);
        $poItem = PurchaseOrderItem::create(['po_id' => $po->id, 'produk_id' => $bahan->id, 'qty' => $qty, 'harga_total' => $qty * 1500]);
        $datang = BarangDatang::create(['po_id' => $po->id, 'tanggal_terima' => now()->toDateString(), 'created_by' => $this->petugas->id]);
        $datangItem = BarangDatangItem::create(['bardat_id' => $datang->id, 'po_item_id' => $poItem->id, 'qty_diterima' => $qty]);
        $lokasi = LokasiRak::firstOrCreate(['gudang_id' => $this->pusat->id, 'kode' => 'UJI-01'], ['tipe' => 'rak', 'is_active' => true]);

        Auth::setUser($this->petugas);
        app(StokService::class)->masuk(
            $bahan->id, $this->pusat->id, $qty, 'purchase_order', $po->id, "Barang datang {$po->no_po}",
            lokasi: LokasiKonteks::masuk($lokasi->id, now()->toDateString(), 'barang_datang_item', $datangItem->id),
        );
    }

    private function evidence(BatchProduksi $batch): string
    {
        $path = "request-evidence/{$batch->id}/uji-permintaan.png";
        Storage::disk('public')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return $path;
    }

    private function minta(BatchProduksi $batch, Produk $bahan, int $qty, ?string $evidence = null): StockRequest
    {
        Auth::setUser($this->pemohon);
        $request = app(RequestService::class)->create([
            'jenis' => 'request_bahan', 'referensi_batch_id' => $batch->id,
            'gudang_asal_id' => $this->ops->id, 'gudang_tujuan_id' => $this->pusat->id,
            'catatan' => "Data uji {$batch->no_batch}", 'evidence_path' => $evidence,
            'items' => [['produk_id' => $bahan->id, 'qty_diminta' => $qty]],
        ], $this->pemohon);
        app(RequestService::class)->submit($request, $this->pemohon);

        return $this->setujui($request);
    }

    /** Lewat form Penyesuaian Bahan asli, supaya tercatat sebagai bahan tambahan beserta auditnya. */
    private function mintaTambahan(BatchProduksi $batch, Produk $bahan, int $qty): StockRequest
    {
        Auth::setUser($this->pemohon);
        $form = Request::create('/', 'POST', [
            'alasan' => 'penguapan', 'catatan' => 'Alkohol menguap saat pencampuran',
            'items' => [['bahan_id' => $bahan->id, 'qty' => $qty]],
        ]);
        app()->call([app(BatchController::class), 'adjustBahan'], ['request' => $form, 'batch' => $batch->fresh()]);

        return $this->setujui(StockRequest::where('referensi_batch_id', $batch->id)->where('is_bahan_tambahan', true)->latest('no_request')->firstOrFail());
    }

    private function setujui(StockRequest $request): StockRequest
    {
        app(RequestService::class)->approve($request, $this->manajer);

        return $request->load('items');
    }

    /** Qty kirim boleh digenapkan di atas qty diminta. */
    private function kirim(StockRequest $request, Produk $bahan, int $qty): Transfer
    {
        Auth::setUser($this->petugas);
        $transfers = app(TransferService::class);
        $transfer = $transfers->create([
            'jenis' => 'pemenuhan_request_bahan', 'request_id' => $request->id,
            'referensi_batch_id' => $request->referensi_batch_id,
            'gudang_asal_id' => $this->pusat->id, 'gudang_tujuan_id' => $this->ops->id,
            'items' => [['produk_id' => $bahan->id, 'request_item_id' => $request->items->first()->id, 'qty_dikirim' => $qty]],
        ], $this->petugas);

        if ($picking = PickingList::where('transfer_id', $transfer->id)->first()) {
            app(PickingListService::class)->siapAmbil($picking);
        }
        $transfers->ship($transfer->fresh(), $this->petugas);

        return $transfer->fresh();
    }

    private function terima(Transfer $transfer, int $rusak = 0, ?string $keterangan = null): void
    {
        Auth::setUser($this->pemohon);
        $item = $transfer->items()->firstOrFail();
        app(TransferService::class)->receive($transfer, ['items' => [[
            'id' => $item->id, 'qty_baik' => (float) $item->qty_dikirim - $rusak,
            'qty_rusak' => $rusak, 'keterangan_rusak' => $keterangan,
        ]]], $this->pemohon);
    }
}
