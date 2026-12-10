<?php

namespace App\Http\Controllers;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\PickingList;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Rules\QtyBulat;
use App\Services\Authorization\InventoryTransferAuthorizationService;
use App\Services\Authorization\LocationScopeService;
use App\Services\Picking\PickingListService;
use App\Services\StokService;
use App\Services\TransferService;
use App\Support\UiTableHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class TransferController extends Controller
{
    public const RELASI_SURAT_JALAN = ['gudangAsal', 'gudangTujuan', 'stockRequest', 'creator', 'sender', 'receiver', 'items.produk.uom'];

    public function __construct(
        private readonly TransferService $transferService,
        private readonly LocationScopeService $locationScope,
        private readonly StokService $stokService,
        private readonly InventoryTransferAuthorizationService $authz
    ) {}

    public function index(Request $request)
    {
        $this->authorize('transfer.view');

        $year = (int) $request->input('year', date('Y'));
        $month = $request->filled('month') ? (int) $request->input('month') : null;
        $gudangId = $request->filled('gudang_id') ? (int) $request->input('gudang_id') : null;

        $warehouses = Gudang::active()->orderBy('nama')->get(['id', 'nama', 'kode', 'tipe']);
        $defectAnalytics = $this->transferService->getMonthlyWarehouseDefectAnalytics($year, $month, $gudangId);

        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);
        $isGudang = $user->can('transfer.bahan.ship') && ! $isManager;

        return view('transfers.index', compact('defectAnalytics', 'year', 'month', 'gudangId', 'warehouses', 'isManager', 'isGudang'));
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('transfer.view');

        $user = auth()->user();
        $userId = (int) $user->id;
        $accessibleIds = $this->locationScope->getAccessibleWarehouseIds($user);

        $query = Transfer::query()
            ->with([
                'gudangAsal:id,nama,kode',
                'gudangTujuan:id,nama,kode',
                'stockRequest:id,no_request',
                'creator:id,name',
                'items.produk:id,nama,sku,satuan',
            ])
            ->when($accessibleIds !== null, function ($q) use ($accessibleIds) {
                $q->where(function ($sub) use ($accessibleIds) {
                    $sub->whereIn('gudang_asal_id', $accessibleIds)
                        ->orWhereIn('gudang_tujuan_id', $accessibleIds);
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis))
            ->latest('id');

        return DataTables::eloquent($query)
            ->orderColumn('tanggal_transfer', fn ($q, $order) => $q->orderBy('created_at', $order))
            ->orderColumn('no_transfer', fn ($q, $order) => $q->orderBy('no_transaksi', $order))
            ->addColumn('no_transfer', fn ($t) => $t->no_transaksi)
            ->editColumn('status', function ($t) {
                $tone = match ($t->status) {
                    'draft' => 'draft',
                    'dikirim' => 'in_transit',
                    'selesai' => 'completed',
                    'dibatalkan' => 'cancelled',
                    default => 'draft',
                };
                $label = match ($t->status) {
                    'draft' => 'Draft',
                    'dikirim' => 'In Transit',
                    'selesai' => 'Selesai',
                    'dibatalkan' => 'Dibatalkan',
                    default => ucfirst($t->status),
                };

                return UiTableHelper::statusPill($label, $tone);
            })
            ->editColumn('jenis', fn ($t) => match ($t->jenis) {
                'pemenuhan_request_bahan' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-400 border border-amber-200 dark:border-amber-500/20">Bahan Baku</span>',
                'retur_bahan' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-orange-50 dark:bg-orange-500/10 text-orange-800 dark:text-orange-400 border border-orange-200 dark:border-orange-500/20">Retur Bahan</span>',
                'kirim_produk_jadi' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-sky-50 dark:bg-sky-500/10 text-sky-800 dark:text-sky-400 border border-sky-200 dark:border-sky-500/20">Produk Jadi</span>',
                'antar_fulfillment' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-indigo-50 dark:bg-indigo-500/10 text-indigo-800 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/20">Antar Fulfillment</span>',
                'retur_produk_jadi' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-rose-50 dark:bg-rose-500/10 text-rose-800 dark:text-rose-400 border border-rose-200 dark:border-rose-500/20">Retur Produk Jadi</span>',
                'request_bahan' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-400 border border-amber-200 dark:border-amber-500/20">Bahan Baku</span>',
                'request_produk_jadi' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-sky-50 dark:bg-sky-500/10 text-sky-800 dark:text-sky-400 border border-sky-200 dark:border-sky-500/20">Produk Jadi</span>',
                'distribusi' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-indigo-50 dark:bg-indigo-500/10 text-indigo-800 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/20">Distribusi</span>',
                default => e(Transfer::JENIS_LABELS[$t->jenis] ?? $t->jenis),
            })
            ->editColumn('tanggal_transfer', fn ($t) => $t->tanggal_transfer ? $t->tanggal_transfer->format('d/m/Y') : ($t->created_at ? $t->created_at->format('d/m/Y') : '-'))
            ->addColumn('asal', fn ($t) => $t->gudangAsal?->nama ?? '-')
            ->addColumn('tujuan', fn ($t) => $t->gudangTujuan?->nama ?? '-')
            ->addColumn('request_no', fn ($t) => $t->stockRequest ? '<a href="'.route('requests.show', $t->stockRequest).'" class="text-blue-600 dark:text-blue-400 hover:underline font-mono text-xs">'.e($t->stockRequest->no_request).'</a>' : '-')
            ->addColumn('qty_dikirim', fn ($t) => \App\Helpers\NumberHelper::formatQty($t->items->sum('qty_dikirim')))
            ->addColumn('qty_rusak', function ($t) {
                $rusak = (float) $t->items->sum('qty_rusak');
                if ($rusak > 0) {
                    return '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-bold bg-rose-100 dark:bg-rose-500/15 text-rose-800 dark:text-rose-400 border border-rose-300 dark:border-rose-500/30">'.\App\Helpers\NumberHelper::formatQty($rusak).'</span>';
                }

                return '<span class="text-text-muted">0</span>';
            })
            ->addColumn('action', function ($t) {
                $buttons = [
                    UiTableHelper::actionLink(route('transfers.show', $t), 'Detail', 'eye', 'default'),
                ];

                if (in_array($t->status, ['dikirim', 'selesai'], true)) {
                    $buttons[] = UiTableHelper::actionLink(route('transfers.surat-jalan', $t), 'Surat Jalan', 'printer', 'default', ['target' => '_blank']);
                }

                return UiTableHelper::actionGroup($buttons);
            })
            ->rawColumns(['status', 'jenis', 'request_no', 'qty_rusak', 'action'])
            ->toJson();
    }

    public function defectAnalytics(Request $request): JsonResponse
    {
        $this->authorize('transfer.view');

        $year = (int) $request->input('year', date('Y'));
        $month = $request->filled('month') ? (int) $request->input('month') : null;
        $gudangId = $request->filled('gudang_id') ? (int) $request->input('gudang_id') : null;

        $analytics = $this->transferService->getMonthlyWarehouseDefectAnalytics($year, $month, $gudangId);

        return response()->json($analytics);
    }

    public function create(Request $request)
    {
        $this->authorize('transfer.create');
        $user = auth()->user();

        $allowedJenis = $this->authz->allowedTransferJenis($user);
        abort_if(empty($allowedJenis), 403, 'Anda tidak memiliki hak akses untuk membuat Transfer Barang.');

        $canTransferBahan = $this->authz->canCreateTransferCategory($user, InventoryTransferAuthorizationService::CATEGORY_BAHAN);
        $canTransferProdukJadi = $this->authz->canCreateTransferCategory($user, InventoryTransferAuthorizationService::CATEGORY_PRODUK_JADI);
        $allowedProductTipes = $this->authz->allowedTransferProductTipes($user);

        $warehouses = Gudang::active()->orderBy('nama')->get();
        $originIds = $this->locationScope->getTransferOriginWarehouseIds($user);
        $warehousesAsal = $originIds === null ? $warehouses : $warehouses->whereIn('id', $originIds)->values();
        $products = Produk::active()
            ->when($allowedProductTipes !== null, fn ($q) => $q->whereIn('tipe', $allowedProductTipes))
            ->orderBy('nama')
            ->get(['id', 'sku', 'nama', 'satuan', 'tipe']);

        $stockRequest = null;
        $batch = null;
        $referensiBatchId = null;
        $defaultGudangAsalId = null;
        $defaultGudangTujuanId = null;
        $defaultJenis = in_array('antar_fulfillment', $allowedJenis, true) ? 'antar_fulfillment' : $allowedJenis[0];
        $prefilledItems = [];

        $reqId = $request->input('request_id', $request->old('request_id'));
        $batchIdParam = $request->input('batch_id', $request->old('batch_id', $request->old('referensi_batch_id')));

        if (! empty($reqId)) {
            $stockRequest = StockRequest::with(['items.produk.uom', 'gudangPemohon', 'gudangTujuan', 'batch'])->findOrFail($reqId);

            $this->authz->authorizeOrAbort(
                $this->authz->canCreateTransferForRequest($user, $stockRequest),
                'Anda tidak memiliki izin untuk membuat Transfer berdasarkan jenis Request ini.'
            );

            abort_if($stockRequest->status !== 'disetujui', 422, 'Hanya Request dengan status "disetujui" yang dapat dibuatkan Transfer.');

            // In active request, asal is supplier warehouse (gudang_tujuan_id in request)
            // and tujuan is applicant warehouse (gudang_pemohon_id in request)
            $defaultGudangAsalId = $stockRequest->gudang_tujuan_id;
            $defaultGudangTujuanId = $stockRequest->gudang_pemohon_id;
            $defaultJenis = $stockRequest->jenis === 'request_bahan' ? 'pemenuhan_request_bahan' : 'kirim_produk_jadi';
            $referensiBatchId = $stockRequest->referensi_batch_id;
            $effectiveGudangAsalId = $request->old('gudang_asal_id') ?: $defaultGudangAsalId;

            $reqProdukIds = $stockRequest->items->pluck('produk_id')->filter()->all();
            $reqCategories = $this->authz->resolveCategoriesForTransferPayload($defaultJenis, $stockRequest, $reqProdukIds);
            $this->authz->authorizeOrAbort(
                $this->authz->canCreateTransferWithCategories($user, $reqCategories),
                'Anda tidak memiliki izin Transfer untuk salah satu kategori produk pada Request ini.'
            );

            foreach ($stockRequest->items as $item) {
                $stokTersedia = $effectiveGudangAsalId ? $this->stokService->saldo($item->produk_id, (int) $effectiveGudangAsalId) : 0;
                $prefilledItems[] = [
                    'request_item_id' => $item->id,
                    'produk_id' => $item->produk_id,
                    'sku' => $item->produk?->sku,
                    'nama' => $item->produk?->nama,
                    'satuan' => $item->produk?->satuan ?? 'Pcs',
                    'qty_diminta' => (float) $item->qty_diminta,
                    'qty_dikirim' => (float) $item->qty_diminta,
                    'stok_tersedia' => (float) $stokTersedia,
                    'keterangan' => $item->keterangan,
                ];
            }
        } elseif (! empty($batchIdParam)) {
            $batch = BatchProduksi::with(['outputs.produk', 'gudangOperasional', 'gudangTujuan', 'produk'])->findOrFail($batchIdParam);

            $this->authz->authorizeOrAbort(
                $this->authz->canCreateTransferForBatch($user, $batch),
                'Anda tidak memiliki izin Transfer Produk Jadi untuk mengirimkan hasil Batch.'
            );

            $defaultGudangAsalId = $batch->gudang_operasional_id;
            $defaultGudangTujuanId = $batch->gudang_tujuan_rencana_id;
            $defaultJenis = 'kirim_produk_jadi';
            $referensiBatchId = $batch->id;
            $effectiveGudangAsalId = $request->old('gudang_asal_id') ?: $defaultGudangAsalId;

            if ($batch->outputs->isNotEmpty()) {
                foreach ($batch->outputs as $out) {
                    $stokTersedia = $effectiveGudangAsalId ? $this->stokService->saldo($out->produk_id, (int) $effectiveGudangAsalId) : 0;
                    $prefilledItems[] = [
                        'produk_id' => $out->produk_id,
                        'sku' => $out->produk?->sku,
                        'nama' => $out->produk?->nama,
                        'satuan' => $out->produk?->satuan ?? 'Pcs',
                        'qty_diminta' => (float) ($out->qty_baik ?? $out->qty_rencana),
                        'qty_dikirim' => (float) ($out->qty_baik ?? $out->qty_rencana),
                        'stok_tersedia' => (float) $stokTersedia,
                        'keterangan' => 'Hasil batch '.$batch->no_batch,
                    ];
                }
            } elseif ($batch->produk_id) {
                $stokTersedia = $effectiveGudangAsalId ? $this->stokService->saldo($batch->produk_id, (int) $effectiveGudangAsalId) : 0;
                $prefilledItems[] = [
                    'produk_id' => $batch->produk_id,
                    'sku' => $batch->produk?->sku,
                    'nama' => $batch->produk?->nama,
                    'satuan' => $batch->produk?->satuan ?? 'Pcs',
                    'qty_diminta' => (float) ($batch->qty_baik ?? $batch->qty_rencana),
                    'qty_dikirim' => (float) ($batch->qty_baik ?? $batch->qty_rencana),
                    'stok_tersedia' => (float) $stokTersedia,
                    'keterangan' => 'Hasil batch '.$batch->no_batch,
                ];
            }
        }

        if ($request->filled('jenis')) {
            $requestedJenis = $request->input('jenis') === 'distribusi' ? 'antar_fulfillment' : $request->input('jenis');
            if (in_array($requestedJenis, Transfer::JENIS, true)) {
                $this->authz->authorizeOrAbort(
                    in_array($requestedJenis, $allowedJenis, true),
                    'Anda tidak memiliki izin untuk jenis Transfer yang dipilih.'
                );
                $defaultJenis = $requestedJenis;
            }
        }

        // Referensi Request opsional untuk Transfer Bahan Baku: hanya Request disetujui dari gudang asal milik user.
        $requestOptions = $canTransferBahan
            ? StockRequest::with(['gudangPemohon:id,nama'])
                ->where('jenis', 'request_bahan')
                ->where('status', 'disetujui')
                ->when($originIds !== null, fn ($q) => $q->whereIn('gudang_tujuan_id', $originIds))
                ->latest()
                ->get()
            : collect();

        $gudangBerlokasi = Gudang::where('pakai_lokasi_rak', true)->pluck('id')->map(fn ($id) => (string) $id);
        $produkRak = Produk::whereHas('kategori', fn ($q) => $q->where('dicatat_di_rak', true))->pluck('id')->map(fn ($id) => (string) $id);

        return view('transfers.create', compact(
            'gudangBerlokasi',
            'produkRak',
            'requestOptions',
            'stockRequest',
            'batch',
            'referensiBatchId',
            'warehouses',
            'warehousesAsal',
            'products',
            'defaultGudangAsalId',
            'defaultGudangTujuanId',
            'defaultJenis',
            'prefilledItems',
            'allowedJenis',
            'canTransferBahan',
            'canTransferProdukJadi',
            'allowedProductTipes'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('transfer.create');

        $validated = $request->validate([
            'request_id' => 'nullable|exists:requests,id',
            'batch_id' => 'nullable|exists:batch_produksi,id',
            'referensi_batch_id' => 'nullable|exists:batch_produksi,id',
            'jenis' => 'nullable|string',
            'gudang_asal_id' => 'required|exists:gudang,id',
            'gudang_tujuan_id' => 'required|exists:gudang,id|different:gudang_asal_id',
            'catatan' => 'nullable|string|max:500',
            'action' => 'nullable|in:save_draft,ship',
            'items' => 'required|array|min:1',
            'items.*.produk_id' => 'required|exists:produk,id',
            'items.*.request_item_id' => 'nullable|exists:request_items,id',
            'items.*.qty_dikirim' => ['required', 'numeric', 'min:0.001', new QtyBulat],
            'items.*.keterangan' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $jenisInput = $validated['jenis'] ?? null;
        if ($jenisInput === 'distribusi') {
            $jenisInput = 'antar_fulfillment';
        }

        $stockReq = ! empty($validated['request_id'])
            ? StockRequest::with('items.produk:id,tipe')->findOrFail($validated['request_id'])
            : null;

        $jenis = 'antar_fulfillment';
        $batchId = $validated['batch_id'] ?? $validated['referensi_batch_id'] ?? null;

        if ($stockReq) {
            $jenis = $stockReq->jenis === 'request_bahan' ? 'pemenuhan_request_bahan' : 'kirim_produk_jadi';
            if (! $batchId) {
                $batchId = $stockReq->referensi_batch_id;
            }
        } elseif (! empty($jenisInput) && in_array($jenisInput, Transfer::JENIS, true)) {
            $jenis = $jenisInput;
        }

        $produkIds = collect($validated['items'])->pluck('produk_id')->filter()->all();
        $categories = $this->authz->resolveCategoriesForTransferPayload($jenis, $stockReq, $produkIds);

        $this->authz->authorizeOrAbort(
            $this->authz->canCreateTransferWithCategories($user, $categories),
            'Anda tidak memiliki izin Transfer untuk jenis atau kategori produk yang dipilih.'
        );

        if ($request->input('action') === 'ship') {
            $this->authz->authorizeOrAbort(
                $this->authz->canShipCategories($user, $categories),
                'Anda tidak memiliki izin untuk langsung mengirim Transfer kategori produk ini.'
            );
        }

        if ($mismatch = $this->authz->resolveExplicitJenisItemMismatch($jenis, $produkIds)) {
            throw ValidationException::withMessages(['items' => $mismatch]);
        }

        if (! $this->locationScope->canTransferFromWarehouse($user, (int) $validated['gudang_asal_id'])) {
            throw ValidationException::withMessages([
                'gudang_asal_id' => 'Anda hanya dapat membuat transfer dari gudang asal milik Anda sendiri.',
            ]);
        }

        try {
            // Transaksi terluar: deadlock di dalam create() atau ship() hanya bisa diulang dari sini.
            [$transfer, $message] = DB::transaction(function () use ($request, $validated, $jenis, $batchId, $user) {
                $transferData = [
                    'jenis' => $jenis,
                    'gudang_asal_id' => $validated['gudang_asal_id'],
                    'gudang_tujuan_id' => $validated['gudang_tujuan_id'],
                    'request_id' => $validated['request_id'] ?? null,
                    'referensi_batch_id' => $batchId,
                    'catatan' => $validated['catatan'] ?? null,
                    'items' => $validated['items'],
                ];

                $transfer = $this->transferService->create($transferData, $user);

                if ($request->input('action') === 'ship') {
                    $this->transferService->ship($transfer, $user);

                    return [$transfer, "Transfer {$transfer->no_transfer} berhasil dibuat dan langsung dikirim (In Transit). Stok gudang asal telah dipotong."];
                }

                return [$transfer, "Draft Transfer {$transfer->no_transfer} berhasil dibuat."];
            }, 3);

            return redirect()->route('transfers.show', $transfer)->with('success', $message);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(Transfer $transfer)
    {
        $this->authorize('transfer.view');

        $transfer->load([
            'gudangAsal',
            'gudangTujuan',
            'stockRequest',
            'creator',
            'sender',
            'receiver',
            'items.produk.uom',
        ]);

        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);

        $canShip = $transfer->status === 'draft' && $this->authz->canShipTransfer($user, $transfer);

        // Segregation of Duties: non-managers cannot receive transfers they created themselves
        $canReceive = $transfer->status === 'dikirim'
            && $this->authz->canReceiveTransfer($user, $transfer)
            && ($isManager || (int) $transfer->created_by !== (int) $user->id);

        $canCancel = $this->authz->canCancelTransfer($user, $transfer);

        // Alasan tombol terima tidak tampil, supaya pesan di UI sesuai penyebab sebenarnya.
        $receiveBlockReason = null;
        if ($transfer->status === 'dikirim' && ! $canReceive) {
            $receiveBlockReason = $this->authz->canReceiveTransfer($user, $transfer)
                ? 'Penerimaan memerlukan petugas gudang yang berbeda (Segregation of Duties).'
                : 'Akun Anda tidak memiliki izin menerima transfer kategori ini. Hubungi manager untuk pengaturan izin.';
        }

        $layananPicking = app(PickingListService::class);
        $picking = PickingList::with(['items.lokasi', 'pic'])->where('transfer_id', $transfer->id)->first();
        $perluPicking = $transfer->status === 'draft' && $layananPicking->perlu($transfer);

        // Gudang berlokasi baru bisa mengirim setelah Picking List Siap Ambil.
        if ($perluPicking && $picking?->status !== 'siap_ambil') {
            $canShip = false;
        }

        $bolehKelolaPicking = $transfer->status === 'draft'
            && $user->can('picking.kelola')
            && $this->locationScope->canAccessWarehouse($user, (int) $transfer->gudang_asal_id);
        $ubahPicking = $bolehKelolaPicking && $picking?->bisaDiubah();
        $rincianPicking = $picking ? $layananPicking->rincian($transfer, $picking) : collect();
        $lotPilihan = $ubahPicking && $user->can('picking.override')
            ? $rincianPicking->mapWithKeys(fn (array $r) => [$r['item']->id => $layananPicking->lotPilihan($picking, $r['item'])])
            : collect();
        $calonPic = $ubahPicking ? $layananPicking->calonPic((int) $picking->gudang_id) : collect();
        $bolehCetakPicking = $picking && $layananPicking->bisaDicetakOleh($picking, $transfer, $user);

        return view('transfers.show', compact(
            'transfer', 'canShip', 'canReceive', 'canCancel', 'isManager', 'receiveBlockReason',
            'picking', 'perluPicking', 'bolehKelolaPicking', 'ubahPicking', 'rincianPicking', 'lotPilihan', 'calonPic', 'bolehCetakPicking'
        ));
    }

    public function ship(Request $request, Transfer $transfer): RedirectResponse
    {
        $this->authorize('transfer.ship');
        $user = auth()->user();
        $this->authz->authorizeOrAbort(
            $this->authz->canShipTransfer($user, $transfer),
            'Anda tidak memiliki izin untuk mengirim Transfer kategori produk ini.'
        );

        try {
            $this->transferService->ship($transfer, $user);

            return redirect()->route('transfers.show', $transfer)->with('success', "Transfer {$transfer->no_transfer} berhasil dikirim (In Transit). Stok gudang asal telah dikurangi.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function receive(Request $request, Transfer $transfer): RedirectResponse
    {
        $this->authorize('transfer.receive');
        $user = auth()->user();
        $this->authz->authorizeOrAbort(
            $this->authz->canReceiveTransfer($user, $transfer),
            'Anda tidak memiliki izin untuk menerima Transfer kategori produk ini.'
        );

        $isManager = $user->hasAnyRole(['manager', 'admin']);
        abort_if(
            ! $isManager && (int) $transfer->created_by === (int) $user->id,
            403,
            'Pembuat transfer tidak dapat mengonfirmasi penerimaan barangnya sendiri.'
        );

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:transfer_items,id',
            'items.*.qty_baik' => ['required', 'numeric', 'min:0', new QtyBulat],
            'items.*.qty_rusak' => ['required', 'numeric', 'min:0', new QtyBulat],
            'items.*.keterangan_rusak' => 'nullable|string|max:500',
        ]);

        // Validate defect reason and anti-fraud invariant: qty_dikirim = qty_baik + qty_rusak
        $transferItems = $transfer->items->keyBy('id');
        foreach ($validated['items'] as $itemData) {
            $tItem = $transferItems->get($itemData['id']);
            if (! $tItem) {
                return back()->with('error', 'Item transfer tidak valid.');
            }

            $baik = (float) $itemData['qty_baik'];
            $rusak = (float) $itemData['qty_rusak'];
            $dikirim = (float) $tItem->qty_dikirim;

            if (abs(($baik + $rusak) - $dikirim) > 0.0001) {
                return back()->withInput()->with('error', "Total Qty Baik ({$baik}) + Qty Rusak ({$rusak}) harus sama persis dengan Qty Dikirim ({$dikirim}) untuk item {$tItem->produk?->nama}.");
            }

            if ($rusak > 0 && empty(trim($itemData['keterangan_rusak'] ?? ''))) {
                return back()->withInput()->with('error', "Keterangan rusak wajib diisi jika terdapat barang rusak pada item {$tItem->produk?->nama}.");
            }
        }

        try {
            $this->transferService->receive($transfer, ['items' => $validated['items']], $user);

            return redirect()->route('transfers.show', $transfer)->with('success', "Transfer {$transfer->no_transfer} berhasil diterima. Stok baik telah masuk ke gudang tujuan dan barang rusak telah dicatat dalam metrik defect bulanan.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function cancel(Request $request, Transfer $transfer): RedirectResponse
    {
        $this->authorize('transfer.cancel');

        $user = auth()->user();
        $this->authz->authorizeOrAbort(
            $this->authz->canCancelTransfer($user, $transfer),
            'Anda tidak memiliki wewenang untuk membatalkan dokumen Transfer ini.'
        );

        try {
            $wasInTransit = $transfer->status === 'dikirim';
            $alasan = trim((string) $request->input('alasan')) ?: 'Dibatalkan oleh pembuat/manager';
            $this->transferService->cancel($transfer, $user, $alasan);

            $message = $wasInTransit
                ? "Transfer In Transit {$transfer->no_transfer} berhasil dibatalkan. Stok gudang asal telah dikembalikan."
                : "Draft Transfer {$transfer->no_transfer} berhasil dibatalkan.";

            return redirect()->route('transfers.show', $transfer)->with('info', $message);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function suratJalan(Transfer $transfer)
    {
        $this->authorize('transfer.view');

        $transfer->load(self::RELASI_SURAT_JALAN);

        return Pdf::loadView('pdf.surat-jalan', compact('transfer'))
            ->setPaper('a4')
            ->stream('Surat-Jalan-'.str_replace(['/', '\\'], '-', (string) $transfer->no_transfer).'.pdf');
    }
}
