<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LupaPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SessionSecurityController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BomController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DivisiController;
use App\Http\Controllers\GudangController;
use App\Http\Controllers\GudangLokasiController;
use App\Http\Controllers\HppProdukJadiController;
use App\Http\Controllers\AkunPasswordController;
use App\Http\Controllers\AnalisaController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\LokasiRakController;
use App\Http\Controllers\KlasifikasiAbcController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\QaToolsController;
use App\Http\Controllers\PurchasingCetakController;
use App\Http\Controllers\PurchasingController;
use App\Http\Controllers\VarianController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StokController;
use App\Http\Controllers\StokLokasiController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleSwitcherController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UomController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Local & Testing Quick Role Switcher (Bab 9 No 6)
if (app()->environment('local', 'testing')) {
    Route::post('switch-role', [RoleSwitcherController::class, 'switch'])->name('switch-role');
}

// Guest
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->middleware('throttle:login');
});

// Lupa password: tanpa middleware guest, karena user yang sedang login juga bisa lupa password lamanya (dari halaman Ganti Password).
Route::get('lupa-password', [LupaPasswordController::class, 'create'])->name('password.request');
Route::post('lupa-password', [LupaPasswordController::class, 'store'])
    ->middleware('throttle:lupa-password')->name('password.email');
Route::get('reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
Route::post('reset-password', [ResetPasswordController::class, 'store'])
    ->middleware('throttle:reset-password')->name('password.update');

// Session Lifecycle & Heartbeat
Route::get('session/ping', [SessionSecurityController::class, 'ping'])->name('session.ping');

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    Route::put('akun/password', [AkunPasswordController::class, 'update'])
        ->middleware('throttle:ganti-password')->name('akun.password.update');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // QA tools (local + testing saja; aksi 404 bila APP_ENV bukan local atau QA_LEAD_TIME_TEST bukan true)
    if (app()->environment('local', 'testing')) {
        Route::get('qa/clock', [QaToolsController::class, 'clock'])->name('qa.clock');
        Route::post('qa/clock/advance', [QaToolsController::class, 'advanceClock'])->name('qa.clock.advance');
        Route::post('qa/clock/set', [QaToolsController::class, 'setClock'])->name('qa.clock.set');
        Route::post('qa/clock/reset', [QaToolsController::class, 'resetClock'])->name('qa.clock.reset');
        Route::post('qa/purchasing/{purchaseOrder}/shift', [QaToolsController::class, 'shiftPo'])->name('qa.purchasing.shift');
    }

    // API / Search Endpoints
    Route::get('produk/select-data', [ProdukController::class, 'selectData'])->name('produk.select-data');
    Route::get('varian/by-kategori/{kategoriId}', [VarianController::class, 'byKategori'])->name('varian.by-kategori');
    Route::get('operational-audit/data', [\App\Http\Controllers\OperationalAuditController::class, 'data'])->name('operational-audit.data');
    Route::middleware('can:audit.view')->prefix('audit-master-data')->name('master-data-audit.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MasterDataAuditController::class, 'index'])->name('index');
        Route::get('data', [\App\Http\Controllers\MasterDataAuditController::class, 'data'])->name('data');
    });

    // ===== Master Data =====
    // produk.view lolos jika user punya izin salah satu menu (Bahan & Kemasan / Produk Jadi);
    // pembatasan per menu dicek di ProdukController.
    Route::middleware('can:produk.view')->group(function () {
        Route::get('produk/data', [ProdukController::class, 'data'])->name('produk.data');
        Route::resource('produk', ProdukController::class)->except(['show']);
    });

    Route::middleware('can:kategori.view')->group(function () {
        Route::get('kategori/data', [KategoriController::class, 'data'])->name('kategori.data');
        Route::resource('kategori', KategoriController::class)->except(['show']);
    });

    // Saldo awal & aktivasi: di luar grup gudang.view agar staf gudang bisa mengaksesnya.
    Route::prefix('gudang/{gudang}/lokasi')->name('gudang.lokasi.')->group(function () {
        Route::get('/', [GudangLokasiController::class, 'show'])->middleware('can:lokasi.kelola')->name('show');
        Route::post('muat', [GudangLokasiController::class, 'muat'])->middleware('can:lokasi.kelola')->name('muat');
        Route::post('isi-rcv', [GudangLokasiController::class, 'isiRcv'])->middleware('can:lokasi.kelola')->name('isi-rcv');
        Route::post('aktifkan', [GudangLokasiController::class, 'aktifkan'])->middleware('can:lokasi.koreksi')->name('aktifkan');
        Route::post('nonaktifkan', [GudangLokasiController::class, 'nonaktifkan'])->middleware('can:lokasi.koreksi')->name('nonaktifkan');
    });

    Route::middleware('can:lokasi.master.view')->prefix('lokasi-rak')->name('lokasi-rak.')->group(function () {
        Route::get('/', [LokasiRakController::class, 'index'])->name('index');
        Route::get('data', [LokasiRakController::class, 'data'])->name('data');
        Route::post('/', [LokasiRakController::class, 'store'])->middleware('can:lokasi.master.create')->name('store');
        Route::post('import', [LokasiRakController::class, 'import'])->middleware('can:lokasi.master.create')->name('import');
        Route::put('{lokasi}', [LokasiRakController::class, 'update'])->middleware('can:lokasi.master.edit')->name('update');
        Route::delete('{lokasi}', [LokasiRakController::class, 'destroy'])->middleware('can:lokasi.master.delete')->name('destroy');
    });

    Route::middleware('can:varian.view')->group(function () {
        Route::get('varian/data', [VarianController::class, 'data'])->name('varian.data');
        Route::resource('varian', VarianController::class)->except(['show']);
    });

    Route::middleware('can:klasifikasi_abc.view')->group(function () {
        Route::get('klasifikasi-abc/options', [KlasifikasiAbcController::class, 'options'])->name('klasifikasi-abc.options');
        Route::get('klasifikasi-abc/data', [KlasifikasiAbcController::class, 'data'])->name('klasifikasi-abc.data');
        Route::get('klasifikasi-abc/available-skus', [KlasifikasiAbcController::class, 'availableSkus'])->name('klasifikasi-abc.available-skus');
        Route::get('klasifikasi-abc/{klasifikasiAbc}/skus', [KlasifikasiAbcController::class, 'skus'])->name('klasifikasi-abc.skus');
        Route::post('klasifikasi-abc/{klasifikasiAbc}/skus', [KlasifikasiAbcController::class, 'assignSkus'])
            ->middleware('can:klasifikasi_abc.manage')->name('klasifikasi-abc.assign-skus');
        Route::delete('klasifikasi-abc/{klasifikasiAbc}/skus/{produk}', [KlasifikasiAbcController::class, 'unassignSku'])
            ->middleware('can:klasifikasi_abc.manage')->name('klasifikasi-abc.unassign-sku');
        Route::resource('klasifikasi-abc', KlasifikasiAbcController::class)->except(['show', 'create', 'edit']);
    });

    Route::middleware('can:gudang.view')->group(function () {
        Route::get('gudang/data', [GudangController::class, 'data'])->name('gudang.data');
        Route::resource('gudang', GudangController::class)->except(['show']);
    });

    Route::middleware('can:supplier.view')->group(function () {
        Route::get('supplier/data', [SupplierController::class, 'data'])->name('supplier.data');
        Route::resource('supplier', SupplierController::class)->except(['show']);
    });

    Route::middleware('can:uom.view')->group(function () {
        Route::get('uom/data', [UomController::class, 'data'])->name('uom.data');
        Route::resource('uom', UomController::class)->except(['show']);
    });

    Route::middleware('can:divisi.view')->group(function () {
        Route::get('divisi/data', [DivisiController::class, 'data'])->name('divisi.data');
        Route::resource('divisi', DivisiController::class)->except(['show']);
    });

    Route::middleware('can:bom.view')->group(function () {
        Route::get('bom', [BomController::class, 'index'])->name('bom.index');
        Route::get('bom/data', [BomController::class, 'data'])->name('bom.data');
        Route::get('bom/import', [BomController::class, 'importPage'])
            ->middleware('can:bom.import')->name('bom.import-page');
        Route::get('bom/template', [BomController::class, 'downloadTemplate'])
            ->middleware('can:bom.import')->name('bom.template');
        Route::post('bom/import', [BomController::class, 'import'])
            ->middleware('can:bom.import')->name('bom.import');
        Route::post('bom/import-bulk', [BomController::class, 'importBulk'])
            ->middleware('can:bom.import')->name('bom.import-bulk');
        Route::get('bom/{produk}/edit', [BomController::class, 'edit'])->name('bom.edit');
        Route::put('bom/{produk}', [BomController::class, 'update'])
            ->middleware('can:bom.manage')->name('bom.update');
    });

    // ===== Stok & Mutasi =====
    Route::middleware('can:stok.log.view')->prefix('stok')->name('stok.')->group(function () {
        Route::get('log-pergerakan', [StokController::class, 'pergerakanLog'])->name('log-pergerakan');
        Route::get('log-pergerakan/data', [StokController::class, 'pergerakanLogData'])->name('log-pergerakan.data');
    });

    Route::middleware('can:stok.hpp_produk_jadi.view')->prefix('stok/hpp-produk-jadi')->name('stok.hpp-produk-jadi.')->group(function () {
        Route::get('/', [HppProdukJadiController::class, 'index'])->name('index');
        Route::get('data', [HppProdukJadiController::class, 'data'])->name('data');
        Route::get('{produk}', [HppProdukJadiController::class, 'show'])->name('show');
        Route::get('{produk}/masuk', [HppProdukJadiController::class, 'masukData'])->name('masuk-data');
        Route::get('{produk}/keluar', [HppProdukJadiController::class, 'keluarData'])->name('keluar-data');
    });

    // Stok per Rak: izin sendiri (lokasi.view), terpisah dari grup stok.view.
    Route::middleware('can:lokasi.view')->prefix('stok/lokasi')->name('stok.lokasi.')->group(function () {
        Route::get('/', [StokLokasiController::class, 'index'])->name('index');
        Route::get('data/{tab}', [StokLokasiController::class, 'data'])->name('data');
        Route::get('export/{tab}', [StokLokasiController::class, 'export'])->name('export');
    });

    // Pindah rak dipicu dari halaman Stok & Mutasi: cukup lokasi.mutasi, tanpa lokasi.view.
    Route::post('stok/lokasi/pindah', [StokLokasiController::class, 'pindah'])
        ->middleware('can:lokasi.mutasi')->name('stok.lokasi.pindah');

    Route::middleware('can:stok.view')->prefix('stok')->name('stok.')->group(function () {
        Route::get('/', [StokController::class, 'index'])->name('index');
        Route::get('data', [StokController::class, 'data'])->name('data');
        Route::post('mutasi', [StokController::class, 'mutasi'])
            ->middleware('can:stok.mutasi')->name('mutasi');
        Route::get('opname', [StokController::class, 'opname'])
            ->middleware('can:stok.opname')->name('opname');
        Route::post('opname', [StokController::class, 'storeOpname'])
            ->middleware('can:stok.opname')->name('opname.store');
        Route::get('current-stock', [StokController::class, 'currentStock'])->name('current-stock');
        Route::get('lokasi-info', [StokController::class, 'lokasiInfo'])->name('lokasi-info');
        Route::get('{produk}/ledger', [StokController::class, 'ledger'])
            ->middleware('can:stok.ledger.view')->name('ledger');
        Route::get('{produk}/ledger/data', [StokController::class, 'ledgerData'])
            ->middleware('can:stok.ledger.view')->name('ledger.data');
    });

    // ===== Purchasing =====
    Route::middleware('can:purchasing.view')->prefix('purchasing')->name('purchasing.')->group(function () {
        Route::get('/', [PurchasingController::class, 'index'])->name('index');
        Route::get('data', [PurchasingController::class, 'data'])->name('data');
        Route::get('data-ap', [PurchasingController::class, 'dataAp'])->middleware('can:purchasing.price.view')->name('data-ap');
        Route::get('lead-time-data', [PurchasingController::class, 'leadTimeData'])->name('lead-time-data');
        Route::get('create', [PurchasingController::class, 'create'])
            ->middleware('can:purchasing.create')->name('create');
        Route::post('/', [PurchasingController::class, 'store'])
            ->middleware('can:purchasing.create')->name('store');
        Route::get('{purchaseOrder}', [PurchasingController::class, 'show'])->name('show');
        Route::get('{purchaseOrder}/rincian-bahan', [PurchasingController::class, 'rincianBahan'])
            ->middleware('can:purchasing.edit')->name('rincian-bahan');
        Route::get('{purchaseOrder}/edit', [PurchasingController::class, 'edit'])
            ->middleware('can:purchasing.edit')->name('edit');
        Route::put('{purchaseOrder}', [PurchasingController::class, 'update'])
            ->middleware('can:purchasing.edit')->name('update');
        Route::put('{purchaseOrder}/quick-dates', [PurchasingController::class, 'quickDates'])
            ->middleware('can:purchasing.edit')->name('quick-dates');
        Route::put('{purchaseOrder}/invoice-eta', [PurchasingController::class, 'updateInvoiceEta'])
            ->middleware('can:purchasing.edit')->name('invoice-eta');
        Route::get('{purchaseOrder}/cetak', PurchasingCetakController::class)
            ->middleware('can:purchasing.price.view')->name('cetak');
        Route::post('{purchaseOrder}/submit', [PurchasingController::class, 'submit'])
            ->middleware('can:purchasing.submit')->name('submit');
        Route::post('{purchaseOrder}/approve', [PurchasingController::class, 'approve'])
            ->middleware('can:purchasing.approve')->name('approve');
        Route::post('{purchaseOrder}/receive', [PurchasingController::class, 'receive'])
            ->middleware('can:purchasing.receive')->name('receive');
        Route::post('{purchaseOrder}/pay', [PurchasingController::class, 'pay'])
            ->middleware('can:purchasing.pay')->name('pay');
        Route::post('{purchaseOrder}/cancel', [PurchasingController::class, 'cancel'])
            ->middleware('can:purchasing.cancel')->name('cancel');

        // Purchasing 9-Stage & Revisions (PRD v2.4)
        Route::post('{purchaseOrder}/stages/approval/reject', [\App\Http\Controllers\PurchasingStageController::class, 'rejectStage2'])->name('stages.reject-stage2');
        Route::post('{purchaseOrder}/stages/payment/dibayarkan', [\App\Http\Controllers\PurchasingStageController::class, 'dibayarkan'])->name('stages.dibayarkan');
        Route::post('{purchaseOrder}/stages/payment/lanjut-tempo', [\App\Http\Controllers\PurchasingStageController::class, 'lanjutTempo'])->name('stages.lanjut-tempo');
        Route::post('{purchaseOrder}/stages/{stage}/complete', [\App\Http\Controllers\PurchasingStageController::class, 'completeStage'])->name('stages.complete');
        Route::post('lead-time/{poLeadTime}/invalidate', [\App\Http\Controllers\PurchasingStageController::class, 'invalidateLeadTime'])->name('lead-time.invalidate');
    });

    // ===== PRD v2.4 Requests (Permintaan Barang) =====
    Route::middleware('can:transfer.view')->prefix('picking-list')->name('picking-list.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PickingListController::class, 'index'])->name('index');
        Route::get('data', [\App\Http\Controllers\PickingListController::class, 'data'])->name('data');
        Route::get('export', [\App\Http\Controllers\PickingListController::class, 'export'])->name('export');
    });

    Route::middleware('can:request.view')->prefix('requests')->name('requests.')->group(function () {
        Route::get('/', [\App\Http\Controllers\RequestController::class, 'index'])->name('index');
        Route::get('data', [\App\Http\Controllers\RequestController::class, 'data'])->name('data');
        Route::get('create', [\App\Http\Controllers\RequestController::class, 'create'])
            ->middleware('can:request.create')->name('create');
        Route::post('/', [\App\Http\Controllers\RequestController::class, 'store'])
            ->middleware('can:request.create')->name('store');
        Route::get('{stockRequest}', [\App\Http\Controllers\RequestController::class, 'show'])->name('show');
        Route::get('{stockRequest}/edit', [\App\Http\Controllers\RequestController::class, 'edit'])
            ->middleware('can:request.create')->name('edit');
        Route::put('{stockRequest}', [\App\Http\Controllers\RequestController::class, 'update'])
            ->middleware('can:request.create')->name('update');
        Route::post('{stockRequest}/submit', [\App\Http\Controllers\RequestController::class, 'submit'])
            ->middleware('can:request.submit')->name('submit');
        Route::post('{stockRequest}/approve', [\App\Http\Controllers\RequestController::class, 'approve'])
            ->middleware('can:request.approve')->name('approve');
        Route::post('{stockRequest}/reject', [\App\Http\Controllers\RequestController::class, 'reject'])
            ->middleware('can:request.approve')->name('reject');
        Route::post('{stockRequest}/cancel', [\App\Http\Controllers\RequestController::class, 'cancel'])
            ->middleware('can:request.cancel')->name('cancel');
    });

    // ===== PRD v2.4 Transfers (Mutasi / Pengiriman Barang) =====
    Route::get('barang-rusak', [\App\Http\Controllers\BarangRusakController::class, 'index'])
        ->middleware('can:defect.view')->name('barang-rusak.index');

    Route::middleware('can:transfer.view')->prefix('transfers')->name('transfers.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TransferController::class, 'index'])->name('index');
        Route::get('data', [\App\Http\Controllers\TransferController::class, 'data'])->name('data');
        Route::get('defect-analytics', [\App\Http\Controllers\TransferController::class, 'defectAnalytics'])->name('defect-analytics');
        Route::get('create', [\App\Http\Controllers\TransferController::class, 'create'])
            ->middleware('can:transfer.create')->name('create');
        Route::post('/', [\App\Http\Controllers\TransferController::class, 'store'])
            ->middleware('can:transfer.create')->name('store');
        Route::get('{transfer}', [\App\Http\Controllers\TransferController::class, 'show'])->name('show');
        Route::get('{transfer}/surat-jalan', [\App\Http\Controllers\TransferController::class, 'suratJalan'])->name('surat-jalan');
        Route::get('{transfer}/picking/cetak', [\App\Http\Controllers\PickingListController::class, 'cetak'])
            ->middleware('can:picking.cetak')->name('picking.cetak');
        Route::middleware('can:picking.kelola')->prefix('{transfer}/picking')->name('picking.')->group(function () {
            Route::post('/', [\App\Http\Controllers\PickingListController::class, 'buat'])->name('buat');
            Route::put('pic', [\App\Http\Controllers\PickingListController::class, 'pic'])->name('pic');
            Route::post('siap-ambil', [\App\Http\Controllers\PickingListController::class, 'siapAmbil'])->name('siap-ambil');
            Route::put('item/{item}', [\App\Http\Controllers\PickingListController::class, 'item'])->name('item');
            Route::put('qty', [\App\Http\Controllers\PickingListController::class, 'qty'])->name('qty');
        });
        Route::post('{transfer}/ship', [\App\Http\Controllers\TransferController::class, 'ship'])
            ->middleware('can:transfer.ship')->name('ship');
        Route::post('{transfer}/receive', [\App\Http\Controllers\TransferController::class, 'receive'])
            ->middleware('can:transfer.receive')->name('receive');
        Route::post('{transfer}/cancel', [\App\Http\Controllers\TransferController::class, 'cancel'])
            ->middleware('can:transfer.cancel')->name('cancel');
    });

    // ===== Analisa Stok =====
    Route::middleware('can:analisa.view')->prefix('analisa')->name('analisa.')->group(function () {
        Route::get('/', [AnalisaController::class, 'index'])->name('index');
        Route::get('lokal/data', [AnalisaController::class, 'lokalData'])->name('lokal.data');
        Route::get('impor/data', [AnalisaController::class, 'imporData'])->name('impor.data');
        Route::get('available-skus', [AnalisaController::class, 'availableSkus'])->name('available-skus');
        Route::post('add-sku', [AnalisaController::class, 'addSku'])
            ->middleware('can:analisa.manage')->name('add-sku');
        Route::get('fulfillment/data', [AnalisaController::class, 'fulfillmentData'])->name('fulfillment.data');
        Route::middleware('can:analisa.manage')->prefix('fulfillment')->name('fulfillment.')->group(function () {
            Route::get('available-produk', [AnalisaController::class, 'fulfillmentAvailableProduk'])->name('available-produk');
            Route::get('produk/{produk}', [AnalisaController::class, 'fulfillmentDetail'])->name('detail');
            Route::post('save', [AnalisaController::class, 'fulfillmentSave'])->name('save');
            Route::delete('produk/{produk}', [AnalisaController::class, 'fulfillmentDestroy'])->name('destroy');
        });
        Route::get('produksi/data', [AnalisaController::class, 'produksiData'])->name('produksi.data');
        Route::get('riwayat/data', [AnalisaController::class, 'riwayatData'])->name('riwayat.data');
        Route::post('generate-lokal', [AnalisaController::class, 'generateLokal'])
            ->middleware('can:analisa.manage')->name('generate-lokal');
        Route::post('generate-impor', [AnalisaController::class, 'generateImpor'])
            ->middleware('can:analisa.manage')->name('generate-impor');
        Route::post('impor-periode', [AnalisaController::class, 'updateImporPeriode'])
            ->middleware('can:analisa.periode_impor')->name('impor-periode.update');
        Route::post('stages-impor', [AnalisaController::class, 'updateLeadTimeStagesImpor'])
            ->middleware('can:analisa.manage')->name('stages-impor.update');
        Route::post('stages-lokal', [AnalisaController::class, 'updateLeadTimeStages'])
            ->middleware('can:analisa.manage')->name('stages-lokal.update');
        Route::post('update-manual-lokal', [AnalisaController::class, 'updateManualLokal'])
            ->middleware('can:analisa.manage')->name('update-manual-lokal');
        Route::post('update-manual-impor', [AnalisaController::class, 'updateManualImpor'])
            ->middleware('can:analisa.manage')->name('update-manual-impor');
        Route::post('snapshot', [AnalisaController::class, 'snapshot'])
            ->middleware('can:analisa.snapshot')->name('snapshot');
        Route::post('finalisasi', [AnalisaController::class, 'finalisasi'])
            ->middleware('can:analisa.snapshot')->name('finalisasi');
        Route::post('select-supplier', [AnalisaController::class, 'selectSupplier'])
            ->middleware('can:analisa.manage')->name('select-supplier');
        Route::get('compare-suppliers/{produk}', [AnalisaController::class, 'compareSuppliers'])
            ->name('compare-suppliers');
        Route::get('create-po', [AnalisaController::class, 'createPoForm'])
            ->middleware('can:analisa.create_po')->name('create-po');
        Route::post('create-po', [AnalisaController::class, 'createPo'])
            ->middleware('can:analisa.create_po')->name('create-po.store');
    });

    // ===== Produksi (Batch) =====
    Route::middleware('can:batch.view')->prefix('batch')->name('batches.')->group(function () {
        Route::get('/', [BatchController::class, 'index'])->name('index');
        Route::get('data', [BatchController::class, 'data'])->name('data');
        Route::get('create', [BatchController::class, 'create'])
            ->middleware('can:batch.create')->name('create');
        Route::post('/', [BatchController::class, 'store'])
            ->middleware('can:batch.create')->name('store');
        Route::get('{batch}', [BatchController::class, 'show'])->name('show');
        Route::post('{batch}/release', [BatchController::class, 'release'])
            ->middleware('can:batch.release')->name('release');
        Route::post('{batch}/complete', [BatchController::class, 'complete'])
            ->middleware('can:batch.complete')->name('complete');
        Route::post('{batch}/cancel', [BatchController::class, 'cancel'])
            ->middleware('can:batch.cancel')->name('cancel');
        Route::post('{batch}/opname', [BatchController::class, 'opname'])
            ->middleware('can:batch.opname')->name('opname');
        Route::post('{batch}/adjust-bahan', [BatchController::class, 'adjustBahan'])
            ->middleware('can:request.bahan.create')->name('adjust-bahan');
        Route::post('{batch}/kirim', [BatchController::class, 'kirim'])
            ->middleware('can:transfer.produk_jadi.create')->name('kirim');
    });

    // ===== Laporan =====
    Route::middleware('can:report.view')->prefix('laporan')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('produksi', [ReportController::class, 'production'])->name('production');
        Route::get('pemakaian-bahan', [ReportController::class, 'material'])->name('material');
        Route::get('defect', [ReportController::class, 'defect'])->name('defect');
        Route::get('low-stock', [ReportController::class, 'lowStock'])->name('low-stock');
        Route::get('purchasing', [ReportController::class, 'purchasing'])->name('purchasing');
        Route::get('lead-time', [ReportController::class, 'leadTime'])->name('lead-time');
        Route::get('otif', [ReportController::class, 'otif'])->middleware('can:report.otif')->name('otif');
        Route::get('otif/{supplier}', [ReportController::class, 'otifSupplier'])->middleware('can:report.otif')->name('otif.supplier');
        Route::get('fulfillment', [ReportController::class, 'fulfillment'])->name('fulfillment');
    });

    // ===== Admin: Users =====
    Route::middleware('can:user.manage')->group(function () {
        Route::get('users/data', [UserController::class, 'data'])->name('users.data');
        Route::resource('users', UserController::class)->except(['show']);
    });

    // ===== Admin: Roles & Permissions =====
    Route::middleware('can:role.manage')->group(function () {
        Route::get('roles/data', [RoleController::class, 'data'])->name('roles.data');
        Route::resource('roles', RoleController::class)->except(['show']);
    });
});
