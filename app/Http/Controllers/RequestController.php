<?php

namespace App\Http\Controllers;

use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\User;
use App\Rules\QtyBulat;
use App\Services\Authorization\InventoryTransferAuthorizationService;
use App\Services\Authorization\LocationScopeService;
use App\Services\BahanTambahanService;
use App\Services\Lokasi\CadanganService;
use App\Services\Picking\PickingListService;
use App\Services\RequestService;
use App\Support\UiTableHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class RequestController extends Controller
{
    public function __construct(
        private readonly RequestService $requestService,
        private readonly LocationScopeService $locationScope,
        private readonly InventoryTransferAuthorizationService $authz,
        private readonly PickingListService $picking,
        private readonly CadanganService $cadangan
    ) {
    }

    public function index(Request $request)
    {
        $this->authorize('request.view');

        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);
        $isOperasional = $user->can('request.bahan.create') && ! $isManager;
        $isFulfillment = $user->can('request.produk_jadi.create') && ! $isManager;

        return view('requests.index', compact('isManager', 'isOperasional', 'isFulfillment'));
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('request.view');

        $user = auth()->user();
        $userId = (int) $user->id;
        $isManager = $user->hasAnyRole(['manager', 'admin']);
        $accessibleIds = $this->locationScope->getAccessibleWarehouseIds($user);

        $query = StockRequest::query()
            ->with(['gudangPemohon:id,nama,kode', 'gudangTujuan:id,nama,kode', 'creator:id,name', 'batch:id,no_batch', 'transfers:id,request_id,status', 'transfers.pickingList:id,transfer_id,status,gudang_id'])
            ->when($accessibleIds !== null, function ($q) use ($accessibleIds, $userId) {
                $q->where(function ($sub) use ($accessibleIds, $userId) {
                    $sub->whereIn('gudang_asal_id', $accessibleIds)
                        ->orWhereIn('gudang_tujuan_id', $accessibleIds)
                        ->orWhere('created_by', $userId);
                });
            })
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest('created_at');

        return DataTables::eloquent($query)
            ->orderColumn('tanggal_request', fn ($q, $order) => $q->orderBy('created_at', $order))
            ->editColumn('jenis', fn ($r) => match ($r->jenis) {
                'request_bahan' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-400 border border-amber-200 dark:border-amber-500/20">Bahan Baku (Operasional)</span>',
                'request_produk_jadi' => '<span class="inline-flex items-center px-2 py-0.5 rounded-[5px] text-xs font-medium bg-sky-50 dark:bg-sky-500/10 text-sky-800 dark:text-sky-400 border border-sky-200 dark:border-sky-500/20">Produk Jadi (Fulfillment)</span>',
                default => e($r->jenis),
            })
            ->editColumn('status', function ($r) {
                return UiTableHelper::statusPill(ucfirst($r->status), (string) $r->status);
            })
            ->editColumn('tanggal_request', fn ($r) => $r->tanggal_request ? $r->tanggal_request->format('d/m/Y') : '-')
            ->addColumn('pemohon', fn ($r) => $r->gudangPemohon?->nama ?? '-')
            ->addColumn('tujuan', fn ($r) => $r->gudangTujuan?->nama ?? '-')
            ->addColumn('batch_no', fn ($r) => $r->batch?->no_batch ?? '-')
            ->addColumn('action', function ($r) use ($userId, $isManager, $user) {
                $detailUrl = route('requests.show', $r);
                $buttons = [
                    UiTableHelper::actionLink($detailUrl, 'Detail', 'eye', 'default'),
                ];

                // Status DRAFT: Pembuat atau Manager dapat Edit & Batalkan
                if ($r->status === 'draft' && ((int) $r->created_by === $userId || $isManager)) {
                    if ($this->authz->canCreateRequestForType($user, $r->jenis)) {
                        $buttons[] = UiTableHelper::actionLink(route('requests.edit', $r), 'Edit', 'pencil', 'default');
                    }
                    if ($user->can('request.cancel')) {
                        $buttons[] = UiTableHelper::actionButton('', 'Batalkan', 'x', 'danger', [
                            'class' => 'btn-cancel-req',
                            'data-action' => route('requests.cancel', $r),
                            'data-no' => $r->no_request,
                        ]);
                    }
                }

                // Status DIAJUKAN: Pihak berwenang approve dapat Setujui / Tolak
                if ($r->status === 'diajukan') {
                    if ($user->can('request.approve')) {
                        $csrf = csrf_field();
                        $approveUrl = route('requests.approve', $r);
                        $buttons[] = '<form method="POST" action="' . e($approveUrl) . '" class="inline" onsubmit="return confirm(\'Setujui request ' . e($r->no_request) . '?\')">' . $csrf
                            . UiTableHelper::actionButton('', 'Setujui', 'check', 'success', ['type' => 'submit'])
                            . '</form>';
                        $buttons[] = UiTableHelper::actionButton('', 'Tolak', 'x', 'danger', [
                            'class' => 'btn-reject-req',
                            'data-action' => route('requests.reject', $r),
                            'data-no' => $r->no_request,
                        ]);
                    } elseif ((int) $r->created_by === $userId && $user->can('request.cancel')) {
                        $buttons[] = UiTableHelper::actionButton('', 'Batalkan', 'x', 'danger', [
                            'class' => 'btn-cancel-req',
                            'data-action' => route('requests.cancel', $r),
                            'data-no' => $r->no_request,
                        ]);
                    }
                }

                // Status DISETUJUI: Buat Transfer & opsi Revisi
                if ($r->status === 'disetujui') {
                    $hasActiveTransfer = $r->transfers->where('status', '!=', 'dibatalkan')->isNotEmpty();
                    if (! $hasActiveTransfer && $this->authz->canCreateTransferForRequest($user, $r)) {
                        $buttons[] = UiTableHelper::actionLink(route('transfers.create', ['request_id' => $r->id]), 'Buat Transfer', 'send', 'info');
                    }

                    if (((int) $r->created_by === $userId || $isManager) && $this->authz->canCreateRequestForType($user, $r->jenis)) {
                        $buttons[] = UiTableHelper::actionLink(route('requests.edit', $r), 'Revisi', 'pencil', 'warning');
                    }
                }

                foreach ($r->transfers as $transfer) {
                    if ($transfer->pickingList && $this->picking->bisaDicetakOleh($transfer->pickingList, $transfer, $user)) {
                        $buttons[] = UiTableHelper::actionLink(route('transfers.picking.cetak', $transfer), 'Cetak Picking List', 'printer', 'default', ['target' => '_blank']);
                    }
                }

                return UiTableHelper::actionGroup($buttons);
            })
            ->rawColumns(['jenis', 'status', 'action'])
            ->toJson();
    }

    public function create(Request $request)
    {
        $this->authorize('request.create');
        $user = auth()->user();

        $allowedJenis = $this->authz->allowedRequestTypes($user);
        abort_if(empty($allowedJenis), 403, 'Anda tidak memiliki hak akses untuk membuat Permintaan Barang.');

        $allowBatchRequest = in_array('request_bahan', $allowedJenis, true);
        if ($request->filled('batch_id') && ! $allowBatchRequest) {
            abort(403, 'Anda tidak memiliki izin membuat Request Bahan Baku dari Batch Produksi.');
        }

        $gudang = Gudang::active()->orderBy('nama')->get();
        $allowedTipes = $this->authz->allowedRequestProductTipes($user);
        $produk = Produk::active()
            ->when($allowedTipes !== null, fn ($q) => $q->whereIn('tipe', $allowedTipes))
            ->orderBy('nama')
            ->get(['id', 'sku', 'nama', 'satuan', 'tipe']);

        $activeBatches = $allowBatchRequest
            ? BatchProduksi::with(['alokasi.bahan', 'outputs.produk'])
                ->whereIn('status', ['rencana', 'release'])
                ->orderByDesc('id')
                ->get(['id', 'no_batch', 'status', 'gudang_operasional_id'])
            : collect();

        $gudangPusat = Gudang::bahanBakuPusat()->first()
            ?? Gudang::where('tipe', 'bahan_baku')->first()
            ?? Gudang::where('kode', 'GD-PUSAT')->first();
        $defaultBatchTujuanId = $gudangPusat?->id ? (string) $gudangPusat->id : '';

        $productsById = $produk->keyBy('id');

        $batch = null;
        $defaultGudangPemohonId = null;
        // Request Bahan Baku biasanya dikirim dari Gudang Pusat; stok tersedianya tampil sebagai informasi.
        $defaultGudangTujuanId = old('jenis', $allowedJenis[0]) === 'request_bahan' ? $gudangPusat?->id : null;
        $gudangPusatId = $allowBatchRequest ? $gudangPusat?->id : null;
        $stokTersedia = $gudangPusatId ? $this->cadangan->tersediaPerProduk($gudangPusatId) : [];
        $rawPrefilledItems = [];

        if ($request->filled('batch_id')) {
            $batch = $activeBatches->firstWhere('id', (int) $request->batch_id)
                ?? BatchProduksi::with(['alokasi.bahan', 'gudangOperasional', 'outputs.produk'])->find($request->batch_id);
            if ($batch) {
                $defaultGudangPemohonId = $batch->gudang_operasional_id;
                $defaultGudangTujuanId = $gudangPusat?->id;
                $rawPrefilledItems = $this->buildBatchPrefillItems($batch);
            }
        }

        $rawBatchItems = [];
        foreach ($activeBatches as $ab) {
            $rawBatchItems[(string) $ab->id] = $this->buildBatchPrefillItems($ab);
        }

        // Bahan batch bisa non-aktif / di luar tipe yang diizinkan sehingga tidak ada di $produk.
        // Ambil langsung dari DB agar baris prefill tetap terisi (bukan dropdown kosong).
        $prefillIds = collect($rawBatchItems)->flatten(1)->pluck('produk_id')
            ->merge(collect($rawPrefilledItems)->pluck('produk_id'))
            ->filter()->unique()->values();
        $fallbackById = $prefillIds->isEmpty()
            ? collect()
            : Produk::whereIn('id', $prefillIds)->get(['id', 'sku', 'nama', 'satuan', 'tipe'])->keyBy('id');

        $batchPrefills = [];
        foreach ($activeBatches as $ab) {
            $batchPrefills[(string) $ab->id] = [
                'id' => $ab->id,
                'no_batch' => $ab->no_batch,
                'gudang_pemohon_id' => $ab->gudang_operasional_id ? (string) $ab->gudang_operasional_id : '',
                'gudang_tujuan_id' => $defaultBatchTujuanId,
                'items' => $this->hydratePrefillItems($rawBatchItems[(string) $ab->id], $productsById, $fallbackById),
            ];
        }

        $prefilledItems = $this->hydratePrefillItems($rawPrefilledItems, $productsById, $fallbackById);

        return view('requests.create', compact(
            'gudang',
            'produk',
            'batch',
            'allowedJenis',
            'defaultGudangPemohonId',
            'defaultGudangTujuanId',
            'prefilledItems',
            'activeBatches',
            'batchPrefills',
            'gudangPusatId',
            'stokTersedia'
        ));
    }

    /**
     * Susun item bahan baku yang perlu diminta untuk satu batch produksi.
     *
     * @return array<int, array{produk_id: int, qty_diminta: float, keterangan: string}>
     */
    private function buildBatchPrefillItems(BatchProduksi $batch): array
    {
        // Batch Release: resep sudah di-issue, hanya tambahan yang belum diminta yang diisikan.
        if ($batch->resepSudahDiissue()) {
            return collect(app(BahanTambahanService::class)->perluDiminta($batch))
                ->map(fn ($qty, $bahanId) => [
                    'produk_id' => (int) $bahanId,
                    'qty_diminta' => $qty,
                    'keterangan' => 'Tambahan batch ' . $batch->no_batch,
                ])->values()->all();
        }

        // Batch Rencana yang stoknya kurang (mis. setelah opname fisik): minta sebesar kekurangannya saja.
        $kurang = $batch->kekuranganBahan();
        if ($kurang !== []) {
            return collect($kurang)->map(fn ($k, $bahanId) => [
                'produk_id' => (int) $bahanId,
                'qty_diminta' => $k['short'],
                'keterangan' => 'Kekurangan batch ' . $batch->no_batch,
            ])->values()->all();
        }

        $items = [];
        $rekap = $batch->rekapBahan();

        if (! empty($rekap)) {
            foreach ($rekap as $item) {
                $sisa = max(0.0, (float) $item['kebutuhan'] - (float) $item['diterima']);
                $qty = $sisa > 0 ? $sisa : (float) $item['kebutuhan'];
                if ($qty > 0) {
                    $items[] = [
                        'produk_id' => (int) $item['bahan_id'],
                        'qty_diminta' => $qty,
                        'keterangan' => 'Alokasi batch ' . $batch->no_batch,
                    ];
                }
            }
        }

        if (empty($items)) {
            $batch->loadMissing('alokasi');
            foreach ($batch->alokasi as $alokasi) {
                $qty = (float) $alokasi->qty_dialokasikan;
                if ($qty > 0) {
                    $items[] = [
                        'produk_id' => (int) $alokasi->bahan_id,
                        'qty_diminta' => $qty,
                        'keterangan' => 'Alokasi batch ' . $batch->no_batch,
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Lengkapi metadata produk untuk kebutuhan komponen dropdown search pada Alpine.
     *
     * @param  array<int, array{produk_id: int, qty_diminta: float, keterangan: string}>  $items
     * @return array<int, array<string, mixed>>
     */
    private function hydratePrefillItems(array $items, $productsById, $fallbackProductsById): array
    {
        return collect($items)->map(function ($it) use ($productsById, $fallbackProductsById) {
            $prodId = (int) ($it['produk_id'] ?? 0);
            $prod = $prodId > 0 ? ($productsById->get($prodId) ?? $fallbackProductsById->get($prodId)) : null;

            return [
                'produk_id' => $prodId,
                'qty_diminta' => $it['qty_diminta'] ?? 1,
                'keterangan' => $it['keterangan'] ?? '',
                'satuan' => $prod?->satuan ?? '-',
                'selectedItem' => $prod ? [
                    'id' => $prod->id,
                    'sku' => $prod->sku,
                    'nama' => $prod->nama,
                    'satuan' => $prod->satuan,
                    'tipe' => $prod->tipe,
                ] : null,
            ];
        })->filter(fn ($it) => $it['selectedItem'] !== null)->values()->all();
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('request.create');

        $validated = $request->validate([
            'jenis' => 'required|in:request_bahan,request_produk_jadi',
            'gudang_pemohon_id' => 'required|exists:gudang,id',
            'gudang_tujuan_id' => 'required|exists:gudang,id|different:gudang_pemohon_id',
            'batch_id' => 'nullable|exists:batch_produksi,id',
            'catatan' => 'nullable|string|max:500',
            'action' => 'nullable|in:save_draft,submit',
            'items' => 'required|array|min:1',
            'items.*.produk_id' => 'required|exists:produk,id',
            'items.*.qty_diminta' => ['required', 'numeric', 'min:0.001', new QtyBulat],
            'items.*.keterangan' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $this->authorizeRequestCreationPayload($user, $validated['jenis'], $validated['items']);

        try {
            DB::beginTransaction();
            $data = [
                'jenis' => $validated['jenis'],
                'gudang_asal_id' => $validated['gudang_pemohon_id'],
                'gudang_tujuan_id' => $validated['gudang_tujuan_id'],
                'referensi_batch_id' => $validated['jenis'] === 'request_bahan' ? ($validated['batch_id'] ?? null) : null,
                'catatan' => $validated['catatan'] ?? null,
                'items' => $validated['items'],
            ];

            $stockRequest = $this->requestService->create($data, $user);
            $this->tandaiBahanTambahan($stockRequest);

            if ($request->input('action') === 'submit') {
                $this->requestService->submit($stockRequest, $user);
                $message = "Request {$stockRequest->no_request} berhasil disimpan dan langsung diajukan ke Manajer.";
            } else {
                $message = "Draft Request {$stockRequest->no_request} berhasil dibuat.";
            }
            DB::commit();

            return redirect()->route('requests.show', $stockRequest)->with('success', $message);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /** Request bahan untuk batch yang sudah Release selalu bahan tambahan: ikut mengunci, dipotong, dan diaudit. */
    private function tandaiBahanTambahan(StockRequest $stockRequest): void
    {
        if ($stockRequest->jenis !== 'request_bahan' || ! $stockRequest->referensi_batch_id || $stockRequest->is_bahan_tambahan) {
            return;
        }

        $batch = BatchProduksi::find($stockRequest->referensi_batch_id);
        if (! $batch?->resepSudahDiissue()) {
            return;
        }

        $service = app(BahanTambahanService::class);
        $service->tandaiDanCatat($batch, $stockRequest, $service->alasanTerakhir($batch), (string) $stockRequest->catatan, 'Form Request Bahan');
    }

    public function show(StockRequest $stockRequest)
    {
        $this->authorize('request.view');

        $stockRequest->load([
            'gudangPemohon',
            'gudangTujuan',
            'batch',
            'creator',
            'approver',
            'items.produk.uom',
            'transfers.gudangAsal',
            'transfers.gudangTujuan',
            'transfers.creator',
            'transfers.pickingList',
        ]);

        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);
        $canApprove = $user->can('request.approve') && $stockRequest->status === 'diajukan';
        $canSubmit = $user->can('request.submit') && ((int) $stockRequest->created_by === (int) $user->id || $isManager) && $stockRequest->status === 'draft';
        $canCancel = $user->can('request.cancel') && in_array($stockRequest->status, ['draft', 'diajukan', 'disetujui'], true) &&
            (((int) $stockRequest->created_by === (int) $user->id) || $isManager);
        $canCreateTransfer = $stockRequest->status === 'disetujui' &&
            $stockRequest->transfers->where('status', '!=', 'dibatalkan')->isEmpty() &&
            $this->authz->canCreateTransferForRequest($user, $stockRequest);
        $canEdit = $this->authz->canCreateRequestForType($user, $stockRequest->jenis) &&
            in_array($stockRequest->status, ['draft', 'disetujui'], true) &&
            ($isManager || (int) $stockRequest->created_by === (int) $user->id);

        $cetakPicking = $stockRequest->transfers
            ->filter(fn ($transfer) => $transfer->pickingList && $this->picking->bisaDicetakOleh($transfer->pickingList, $transfer, $user))
            ->pluck('id')
            ->all();

        return view('requests.show', compact('stockRequest', 'canApprove', 'canSubmit', 'canCancel', 'canCreateTransfer', 'canEdit', 'isManager', 'cetakPicking'));
    }

    public function edit(StockRequest $stockRequest)
    {
        $this->authorize('request.create');
        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);

        abort_unless(
            $this->authz->canCreateRequestForType($user, $stockRequest->jenis),
            403,
            'Anda tidak memiliki izin mengubah jenis Request ini.'
        );

        abort_if(
            ! in_array($stockRequest->status, ['draft', 'disetujui'], true) ||
            ((int) $stockRequest->created_by !== (int) $user->id && ! $isManager),
            403,
            'Request tidak dapat diedit pada status saat ini.'
        );

        $stockRequest->load(['items.produk.uom', 'gudangPemohon', 'gudangTujuan', 'batch']);
        $gudang = Gudang::active()->orderBy('nama')->get();
        $allowedTipes = $this->authz->allowedRequestProductTipes($user);
        $produk = Produk::active()
            ->when($allowedTipes !== null, fn ($q) => $q->whereIn('tipe', $allowedTipes))
            ->orderBy('nama')
            ->get(['id', 'sku', 'nama', 'satuan', 'tipe']);
        $activeBatches = $stockRequest->jenis === 'request_bahan'
            ? BatchProduksi::whereIn('status', ['rencana', 'release'])->orderByDesc('id')->get(['id', 'no_batch', 'status'])
            : collect();

        return view('requests.edit', compact('stockRequest', 'gudang', 'produk', 'activeBatches'));
    }

    public function update(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->authorize('request.create');
        $user = auth()->user();
        $isManager = $user->hasAnyRole(['manager', 'admin']);

        $this->authz->authorizeOrAbort(
            $this->authz->canCreateRequestForType($user, $stockRequest->jenis),
            'Anda tidak memiliki izin mengubah jenis Request ini.'
        );

        abort_if(
            (int) $stockRequest->created_by !== (int) $user->id && ! $isManager,
            403,
            'Anda tidak memiliki izin mengubah Request ini.'
        );

        $validated = $request->validate([
            'gudang_pemohon_id' => 'required|exists:gudang,id',
            'gudang_tujuan_id' => 'required|exists:gudang,id|different:gudang_pemohon_id',
            'batch_id' => 'nullable|exists:batch_produksi,id',
            'catatan' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.produk_id' => 'required|exists:produk,id',
            'items.*.qty_diminta' => ['required', 'numeric', 'min:0.001', new QtyBulat],
            'items.*.keterangan' => 'nullable|string|max:255',
        ]);

        $this->authorizeRequestCreationPayload($user, $stockRequest->jenis, $validated['items']);

        try {
            $wasApproved = $stockRequest->status === 'disetujui';
            $data = [
                'gudang_asal_id' => $validated['gudang_pemohon_id'],
                'gudang_tujuan_id' => $validated['gudang_tujuan_id'],
                'referensi_batch_id' => $stockRequest->jenis === 'request_bahan' ? ($validated['batch_id'] ?? null) : null,
                'catatan' => $validated['catatan'] ?? null,
                'items' => $validated['items'],
            ];
            $stockRequest = $this->requestService->update($stockRequest, $data, $user);
            $this->tandaiBahanTambahan($stockRequest);

            $msg = "Request {$stockRequest->no_request} berhasil diperbarui.";
            if ($wasApproved) {
                $msg .= " Karena request sebelumnya sudah disetujui, perubahan ini mereset status kembali ke 'diajukan' dan memerlukan persetujuan ulang Manager (FR-REQ-08).";
            }

            return redirect()->route('requests.show', $stockRequest)->with('success', $msg);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function submit(StockRequest $stockRequest): RedirectResponse
    {
        $this->authorize('request.submit');

        try {
            $this->requestService->submit($stockRequest, auth()->user());
            return redirect()->route('requests.show', $stockRequest)->with('success', "Request {$stockRequest->no_request} berhasil diajukan ke Manajer.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function approve(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->authorize('request.approve');

        try {
            $this->requestService->approve($stockRequest, auth()->user());
            return redirect()->route('requests.show', $stockRequest)->with('success', "Request {$stockRequest->no_request} berhasil disetujui.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->authorize('request.approve');

        $request->validate([
            'alasan' => 'required|string|max:500',
        ]);

        try {
            $this->requestService->reject($stockRequest, auth()->user(), $request->input('alasan'));
            return redirect()->route('requests.show', $stockRequest)->with('warning', "Request {$stockRequest->no_request} ditolak.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function cancel(Request $request, StockRequest $stockRequest): RedirectResponse
    {
        $this->authorize('request.cancel');

        $request->validate([
            'alasan' => 'required|string|max:500',
        ]);

        try {
            $this->requestService->cancel($stockRequest, auth()->user(), $request->input('alasan'));
            return redirect()->route('requests.show', $stockRequest)->with('info', "Request {$stockRequest->no_request} telah dibatalkan.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Pastikan actor berizin atas jenis Request serta seluruh kategori produk item pada payload.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function authorizeRequestCreationPayload(User $user, string $jenis, array $items): void
    {
        $this->authz->authorizeOrAbort(
            $this->authz->canCreateRequestForType($user, $jenis),
            'Anda tidak memiliki izin untuk membuat atau mengubah jenis Request ini.'
        );

        $produkIds = collect($items)->pluck('produk_id')->filter()->all();
        $categories = $this->authz->resolveProductCategories($produkIds);
        $this->authz->authorizeOrAbort(
            $this->authz->canCreateRequestWithCategories($user, $categories),
            'Anda tidak memiliki izin Request untuk kategori produk yang dipilih.'
        );
    }
}
