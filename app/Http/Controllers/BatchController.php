<?php

namespace App\Http\Controllers;

use App\Exceptions\BahanTambahanBelumTerpenuhiException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\RekonsiliasiBahanBelumSeimbangException;
use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\KartuStok;
use App\Models\Produk;
use App\Models\StockRequest;
use App\Models\Stok;
use App\Models\Transfer;
use App\Rules\QtyBulat;
use App\Services\Authorization\InventoryTransferAuthorizationService;
use App\Services\BahanTambahanService;
use App\Services\RekonsiliasiBahanService;
use App\Services\RequestService;
use App\Services\Stok\BatchBiayaService;
use App\Services\Stok\LapisanKonteks;
use App\Services\StokService;
use App\Services\TransferService;
use App\Support\UiTableHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class BatchController extends Controller
{
    public function __construct(private readonly StokService $stok, private readonly BatchBiayaService $biayaBatch, private readonly BahanTambahanService $bahanTambahan, private readonly RekonsiliasiBahanService $rekonsiliasi)
    {
    }

    public function index()
    {
        $this->authorize('batch.view');

        return view('batches.index');
    }

    public function data(): JsonResponse
    {
        $this->authorize('batch.view');

        $query = BatchProduksi::query()->select('batch_produksi.*')
            ->with(['produk:id,sku,nama,satuan', 'outputs.produk:id,sku,nama,satuan', 'gudangTujuan:id,nama'])
            ->latest('batch_produksi.created_at');

        return DataTables::eloquent($query)
            ->orderColumn('tanggal', fn ($q, $order) => $q->orderBy('batch_produksi.tanggal', $order)->orderBy('batch_produksi.created_at', $order))
            ->addColumn('produk_nama', function ($b) {
                if ($b->outputs->isNotEmpty()) {
                    return $b->outputs->map(function ($out) {
                        $nama = e($out->produk?->nama ?? '-');
                        $qty = \App\Helpers\NumberHelper::formatQty($out->qty_rencana);
                        $satuan = e($out->produk?->satuan ?? 'pcs');
                        return "<div class='py-0.5'><span class='font-medium text-[#101828] dark:text-white'>{$nama}</span> <span class='text-text-muted font-mono text-[11px]'>({$qty} {$satuan})</span></div>";
                    })->implode('');
                }
                $nama = e($b->produk?->nama ?? '-');
                $satuan = e($b->produk?->satuan ?? 'pcs');
                $qty = \App\Helpers\NumberHelper::formatQty($b->qty_rencana);
                return "<div><span class='font-medium text-[#101828] dark:text-white'>{$nama}</span> <span class='text-text-muted font-mono text-[11px]'>({$qty} {$satuan})</span></div>";
            })
            ->editColumn('qty_rencana', fn ($b) => \App\Helpers\NumberHelper::formatQty($b->qty_rencana))
            ->addColumn('qty_baik', fn ($b) => $b->qty_baik !== null ? \App\Helpers\NumberHelper::formatQty($b->qty_baik) : '-')
            ->addColumn('qty_rusak', fn ($b) => $b->qty_rusak !== null ? \App\Helpers\NumberHelper::formatQty($b->qty_rusak) : '-')
            ->editColumn('tanggal', fn ($b) => $b->tanggal?->format('d/m/Y'))
            ->editColumn('status', function ($b) {
                $tone = match ($b->status) {
                    'rencana' => 'pending',
                    'release' => 'in_transit',
                    'selesai' => 'completed',
                    'dibatalkan' => 'cancelled',
                    default => 'draft',
                };
                $label = $b->status === 'release' ? 'Release' : ucfirst($b->status);

                return UiTableHelper::statusPill($label, $tone);
            })
            ->addColumn('yield', function ($b) {
                $y = $b->yield();
                return $y !== null ? number_format($y, 1) . '%' : '-';
            })
            ->addColumn('action', fn ($b) => UiTableHelper::actionGroup([
                UiTableHelper::actionLink(route('batches.show', $b), 'Detail', 'eye', 'default'),
            ]))
            ->rawColumns(['action', 'produk_nama', 'status'])
            ->toJson();
    }

    public function create()
    {
        $this->authorize('batch.create');
        $produk = Produk::produkJadi()->active()->orderBy('nama')->get(['id', 'sku', 'nama', 'satuan']);
        $gudangOp = Gudang::active()->where('tipe', 'operasional')->orderBy('nama')->get(['id', 'nama']);
        $gudangFf = Gudang::active()->fulfillment()->orderBy('nama')->get(['id', 'nama']);

        $bomMap = \App\Models\Bom::with('bahan:id,sku,nama,satuan')
            ->get()
            ->groupBy('produk_jadi_id')
            ->map(fn ($items) => $items->map(fn ($b) => [
                'bahan_id' => $b->bahan_id,
                'nama' => $b->bahan?->nama ?? '-',
                'sku' => $b->bahan?->sku ?? '-',
                'satuan' => $b->bahan?->satuan ?? 'pcs',
                'qty_per_unit' => (float) $b->qty_per_unit,
            ]));

        return view('batches.create', compact('produk', 'gudangOp', 'gudangFf', 'bomMap'));
    }

    public function store(Request $request)
    {
        $this->authorize('batch.create');

        $data = $request->validate([
            'produk_id' => ['nullable', 'exists:produk,id'],
            'qty_rencana' => ['nullable', 'numeric', 'gt:0', new QtyBulat],
            'outputs' => ['nullable', 'array', 'min:1'],
            'outputs.*.produk_id' => ['required_with:outputs', 'distinct', 'exists:produk,id'],
            'outputs.*.qty_rencana' => ['required_with:outputs', 'numeric', 'gt:0', new QtyBulat],
            'outputs.*.catatan' => ['nullable', 'string', 'max:255'],
            'gudang_operasional_id' => ['nullable', 'exists:gudang,id'],
            'gudang_tujuan_rencana_id' => ['nullable', 'exists:gudang,id'],
            'tanggal' => ['required', 'date'],
        ], [
            'outputs.*.produk_id.distinct' => 'Produk jadi luaran tidak boleh dipilih lebih dari sekali.',
        ]);

        // Process outputs: either array or single fallback
        $outputsList = [];
        $isLegacySingle = empty($data['outputs']);
        if (!empty($data['outputs'])) {
            foreach ($data['outputs'] as $idx => $row) {
                if (!empty($row['produk_id']) && (float) ($row['qty_rencana'] ?? 0) > 0) {
                    $outputsList[] = [
                        'input_index' => $idx,
                        'produk_id' => (int) $row['produk_id'],
                        'qty_rencana' => (float) $row['qty_rencana'],
                        'catatan' => $row['catatan'] ?? null,
                    ];
                }
            }
        }

        if (empty($outputsList)) {
            abort_unless(!empty($data['produk_id']) && (float) ($data['qty_rencana'] ?? 0) > 0, 422, 'Minimal satu produk jadi luaran harus ditentukan.');
            $isLegacySingle = true;
            $outputsList[] = [
                'input_index' => 0,
                'produk_id' => (int) $data['produk_id'],
                'qty_rencana' => (float) $data['qty_rencana'],
                'catatan' => null,
            ];
        }

        // Validasi server-side: setiap produk luaran harus bertipe produk_jadi dan memiliki minimal 1 resep BOM
        $produkIds = array_values(array_unique(array_column($outputsList, 'produk_id')));
        $produkMap = Produk::withCount('bom')->whereIn('id', $produkIds)->get()->keyBy('id');
        $bomErrors = [];

        foreach ($outputsList as $out) {
            $produk = $produkMap->get($out['produk_id']);
            $fieldKey = $isLegacySingle ? 'produk_id' : 'outputs.' . $out['input_index'] . '.produk_id';

            if (! $produk || $produk->tipe !== 'produk_jadi') {
                $bomErrors[$fieldKey][] = 'Produk luaran batch harus bertipe Produk Jadi yang valid.';
                continue;
            }

            if ((int) $produk->bom_count === 0) {
                $bomErrors[$fieldKey][] = "Produk \"{$produk->nama}\" ({$produk->sku}) belum memiliki formula BOM sehingga tidak dapat diproduksi.";
            }
        }

        if (! empty($bomErrors)) {
            $bomErrors['outputs'] = collect($bomErrors)->flatten()->values()->all();
            throw ValidationException::withMessages($bomErrors);
        }

        $primaryProdukId = $outputsList[0]['produk_id'];
        $totalQtyRencana = array_sum(array_column($outputsList, 'qty_rencana'));

        $batch = DB::transaction(function () use ($data, $outputsList, $primaryProdukId, $totalQtyRencana) {
            $batch = BatchProduksi::create([
                'no_batch' => $this->nextNo(),
                'produk_id' => $primaryProdukId,
                'qty_rencana' => $totalQtyRencana,
                'gudang_operasional_id' => $data['gudang_operasional_id'] ?? null,
                'gudang_tujuan_rencana_id' => $data['gudang_tujuan_rencana_id'] ?? null,
                'status' => 'rencana',
                'tanggal' => $data['tanggal'],
                'created_by' => auth()->id(),
            ]);

            // Save individual outputs
            foreach ($outputsList as $out) {
                $batch->outputs()->create([
                    'produk_id' => $out['produk_id'],
                    'qty_rencana' => $out['qty_rencana'],
                    'catatan' => $out['catatan'],
                ]);
            }

            // BOM explode aggregated across all outputs -> alokasi bahan (aktif)
            $aggregatedBom = [];
            foreach ($outputsList as $out) {
                $produk = Produk::with('bom')->find($out['produk_id']);
                if ($produk && $produk->bom) {
                    foreach ($produk->bom as $bomItem) {
                        $bahanId = $bomItem->bahan_id;
                        $kebutuhan = (float) $bomItem->qty_per_unit * (float) $out['qty_rencana'];
                        $aggregatedBom[$bahanId] = ($aggregatedBom[$bahanId] ?? 0) + $kebutuhan;
                    }
                }
            }

            foreach ($aggregatedBom as $bahanId => $totalAlokasi) {
                $batch->alokasi()->create([
                    'bahan_id' => $bahanId,
                    'qty_dialokasikan' => $totalAlokasi,
                    'status' => 'aktif',
                ]);
            }

            return $batch;
        });

        return redirect()->route('batches.show', $batch)->with('success', "Batch {$batch->no_batch} dibuat, alokasi bahan tercipta.");
    }

    public function show(BatchProduksi $batch)
    {
        $this->authorize('batch.view');
        $batch->load([
            'produk',
            'outputs.produk:id,sku,nama,satuan',
            'gudangOperasional',
            'gudangTujuan',
            'creator:id,name',
            'alokasi.bahan:id,sku,nama,satuan,tipe',
            'opname.bahan:id,nama',
            'transferKirim:id,no_transaksi,referensi_batch_id,status,gudang_asal_id,gudang_tujuan_id',
            'stockRequests.gudangPemohon',
            'stockRequests.gudangTujuan',
            'modernTransfers.gudangAsal',
            'modernTransfers.gudangTujuan',
            'transfers:id,referensi_batch_id,jenis,status',
        ]);

        $bahanIds = $batch->alokasi->pluck('bahan_id')->unique()->filter()->values();

        // 1. Stok fisik di Gudang Operasional saat ini
        $stokOperasional = [];
        if ($batch->gudang_operasional_id && $bahanIds->isNotEmpty()) {
            $stokOperasional = Stok::where('gudang_id', $batch->gudang_operasional_id)
                ->whereIn('produk_id', $bahanIds)
                ->pluck('qty_saat_ini', 'produk_id')
                ->map(fn ($v) => (float) $v)
                ->toArray();
        }

        // 2. Total Alokasi Aktif (dari seluruh batch rencana/aktif) di Gudang Operasional
        $alokasiAktifTotal = [];
        if ($batch->gudang_operasional_id && $bahanIds->isNotEmpty()) {
            $alokasiAktifTotal = DB::table('alokasi_bahan as ab')
                ->join('batch_produksi as bp', 'bp.id', '=', 'ab.batch_id')
                ->whereIn('ab.bahan_id', $bahanIds)
                ->where('ab.status', 'aktif')
                ->where(function ($q) use ($batch) {
                    $q->where('bp.gudang_operasional_id', $batch->gudang_operasional_id)
                      ->orWhereNull('bp.gudang_operasional_id');
                })
                ->groupBy('ab.bahan_id')
                ->select('ab.bahan_id', DB::raw('SUM(ab.qty_dialokasikan) as total_alokasi'))
                ->pluck('total_alokasi', 'ab.bahan_id')
                ->map(fn ($v) => (float) $v)
                ->toArray();
        }

        // 3. Stok fisik di Gudang Bahan Baku Pusat (sebagai referensi untuk Request Bahan jika kurang)
        $gudangPusat = Gudang::bahanBakuPusat()->first()
            ?? Gudang::where('tipe', 'bahan_baku')->first()
            ?? Gudang::where('kode', 'GD-PUSAT')->first();
        $stokPusat = [];
        if ($gudangPusat && $bahanIds->isNotEmpty()) {
            $stokPusat = Stok::where('gudang_id', $gudangPusat->id)
                ->whereIn('produk_id', $bahanIds)
                ->pluck('qty_saat_ini', 'produk_id')
                ->map(fn ($v) => (float) $v)
                ->toArray();
        }

        // 4. Analisa Early Warning / Peringatan Dini
        $earlyWarnings = [];
        $hasDeficitFisik = false;
        $hasDeficitRencana = false;
        $isBatchFinal = in_array($batch->status, ['selesai', 'dibatalkan'], true);

        foreach ($batch->alokasi as $a) {
            $bahanId = $a->bahan_id;
            $qtyAlokasi = (float) $a->qty_dialokasikan;
            $fisikOp = (float) ($stokOperasional[$bahanId] ?? 0);
            $totalAlok = (float) ($alokasiAktifTotal[$bahanId] ?? 0);
            $stokRencana = $fisikOp - $totalAlok;
            $pusat = (float) ($stokPusat[$bahanId] ?? 0);

            $isActiveAllocation = $a->status === 'aktif' && ! $isBatchFinal;
            $kurangFisik = $isActiveAllocation ? max(0, $qtyAlokasi - $fisikOp) : 0.0;

            if ($isActiveAllocation && $kurangFisik > 0) {
                $hasDeficitFisik = true;
            }
            if ($isActiveAllocation && $stokRencana < 0) {
                $hasDeficitRencana = true;
            }

            $earlyWarnings[$a->id] = [
                'stok_fisik_op' => $fisikOp,
                'total_alokasi' => $totalAlok,
                'stok_rencana' => $stokRencana,
                'stok_pusat' => $pusat,
                'kurang_fisik' => $kurangFisik,
                'is_cukup_fisik' => ! $isActiveAllocation || $kurangFisik <= 0,
                'is_cukup_rencana' => ! $isActiveAllocation || $stokRencana >= 0,
            ];
        }

        $releaseTerkunci = $batch->kekuranganBahan() !== [];
        $tambahanBelum = $batch->status === 'release' ? $this->bahanTambahan->belumTerpenuhi($batch) : [];
        $rekonsiliasiBelum = $batch->status === 'release' ? $this->rekonsiliasi->belumSeimbang($batch) : [];
        $sudahDiissue = in_array($batch->status, ['release', 'selesai'], true);
        $tambahanDiterima = $sudahDiissue ? $this->bahanTambahan->diterima($batch) : [];
        $tambahanMenunggu = $batch->status === 'release' ? $this->bahanTambahan->menunggu($batch) : [];
        $barisRekonsiliasi = $sudahDiissue ? $this->rekonsiliasi->baris($batch) : collect();
        $lossTercatat = $batch->status === 'release' && ! $barisRekonsiliasi->contains(fn ($r) => $r->opname?->formatBaru())
            ? app(TransferService::class)->lossTercatatBatch($batch)
            : [];

        $readinessSummary = $this->buildReadinessSummary($batch, $hasDeficitFisik, $hasDeficitRencana);
        $selesaiAudits = $batch->status === 'selesai'
            ? $this->buildSelesaiAudits($batch, $bahanIds)
            : [];

        // Setelah Release resep sudah di-issue: progres hanya soal bahan tambahan.
        if ($batch->resepSudahDiissue()) {
            $rekapBahan = $this->bahanTambahan->rekap($batch);
            $showProgresPemenuhan = collect($rekapBahan)->contains(fn ($rb) => $rb['kebutuhan'] - $rb['diterima'] > 0.0001);
        } else {
            $rekapBahan = $batch->rekapBahan();
            $showProgresPemenuhan = $this->shouldShowProgresPemenuhan($batch, $rekapBahan, $hasDeficitFisik);
        }

        // Alasan pembatalan tersimpan di log audit (event 'cancelled'); batch lama tidak punya alasan.
        $pembatalan = null;
        if ($batch->status === 'dibatalkan') {
            $cancelAudit = $batch->operationalAudits()->where('event', 'cancelled')->first();
            $pembatalan = [
                'alasan' => $cancelAudit?->new_values['alasan_pembatalan'] ?? null,
                'oleh' => $cancelAudit?->user_name,
                'waktu' => $cancelAudit?->created_at,
            ];
        }

        // Riwayat penyesuaian bahan (penguapan dll.) tersimpan di audit 'adjust_bahan' + Request Bahan terkait.
        $adjustAudits = $batch->operationalAudits()->where('event', 'adjust_bahan')->get();
        $adjustRequestIds = $adjustAudits->map(fn ($a) => $a->metadata['request_id'] ?? null)->filter()->unique()->values();
        $adjustRequests = $adjustRequestIds->isEmpty()
            ? collect()
            : StockRequest::with('items.produk:id,sku,nama,satuan')->whereIn('id', $adjustRequestIds)->get()->keyBy('id');
        $riwayatPenyesuaian = $adjustAudits->map(function ($audit) use ($adjustRequests) {
            $req = $adjustRequests->get($audit->metadata['request_id'] ?? null);

            return [
                'waktu' => $audit->created_at,
                'oleh' => $audit->user_name,
                'alasan' => $audit->metadata['alasan'] ?? null,
                'catatan' => $audit->metadata['catatan'] ?? null,
                'request' => $req,
                'items' => $req?->items ?? collect(),
            ];
        })->all();

        return view('batches.show', compact(
            'batch',
            'pembatalan',
            'riwayatPenyesuaian',
            'releaseTerkunci',
            'tambahanBelum',
            'rekonsiliasiBelum',
            'tambahanDiterima',
            'tambahanMenunggu',
            'barisRekonsiliasi',
            'lossTercatat',
            'earlyWarnings',
            'hasDeficitFisik',
            'hasDeficitRencana',
            'readinessSummary',
            'selesaiAudits',
            'gudangPusat',
            'rekapBahan',
            'showProgresPemenuhan'
        ));
    }

    /** Release & Issue: tarik bahan riil dari stok gudang operasional, alokasi dilepas. */
    public function release(BatchProduksi $batch)
    {
        $this->authorize('batch.release');
        abort_unless($batch->status === 'rencana', 422, 'Hanya batch berstatus Rencana yang dapat di-release.');
        abort_unless($batch->gudang_operasional_id, 422, 'Gudang operasional batch belum ditentukan.');

        // Release dikunci sampai semua bahan terpenuhi; pesan menyebut seluruh bahan yang kurang.
        $kurang = $batch->kekuranganBahan();
        if ($kurang !== []) {
            throw new InsufficientStockException(array_values($kurang));
        }

        try {
            DB::transaction(function () use ($batch) {
                $this->biayaBatch->simpanHppBahanSaatRelease($batch);

                $totalAlokasi = 0;
                $perubahan = ['status' => ['rencana', 'release']];
                foreach ($batch->alokasi()->with('bahan:id,sku,nama,satuan')->where('status', 'aktif')->get() as $alok) {
                    $qty = (float) $alok->qty_dialokasikan;
                    $kartu = $this->stok->keluar($alok->bahan_id, $batch->gudang_operasional_id, $qty, 'batch_produksi', $batch->id, "Issue {$batch->no_batch}");
                    $sisa = (float) $kartu->saldo_setelah;
                    $perubahan[$this->labelAudit('Stok', $alok->bahan)] = [
                        $this->qtyAudit($sisa + $qty, $alok->bahan),
                        $this->qtyAudit($sisa, $alok->bahan),
                    ];
                    $alok->update(['status' => 'dilepas']);
                    $totalAlokasi++;
                }
                $batch->update(['status' => 'release']);

                $batch->loadMissing('gudangOperasional');
                $batch->recordAudit(
                    event: 'release',
                    actionTitle: "Pelepasan & Issue bahan baku Batch {$batch->no_batch} dari " . ($batch->gudangOperasional?->nama ?? 'Gudang Operasional'),
                    customChanges: $perubahan,
                    metadata: [
                        'total_bahan_diissue' => $totalAlokasi,
                        'gudang_operasional' => $batch->gudangOperasional?->nama,
                    ]
                );
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Bahan di-issue dari stok operasional.');
    }

    /** Selesai: catat qty baik/rusak, produk jadi masuk stok. */
    public function complete(Request $request, BatchProduksi $batch)
    {
        $this->authorize('batch.complete');
        abort_unless($batch->status === 'release', 422, 'Hanya batch yang sudah Release yang dapat diselesaikan.');

        $data = $request->validate([
            'qty_baik' => ['nullable', 'integer', 'min:0'],
            'qty_rusak' => ['nullable', 'integer', 'min:0'],
            'outputs' => ['nullable', 'array'],
            'outputs.*.id' => ['required_with:outputs', 'distinct', 'exists:batch_produksi_outputs,id'],
            'outputs.*.qty_baik' => ['required_with:outputs', 'integer', 'min:0'],
            'outputs.*.qty_rusak' => ['required_with:outputs', 'integer', 'min:0'],
        ], [
            'outputs.*.id.distinct' => 'Output batch tidak boleh dikirim lebih dari sekali.',
        ]);

        if (!empty($data['outputs'])) {
            foreach ($data['outputs'] as $index => $row) {
                $output = $batch->outputs()->where('id', $row['id'])->first();
                if ($output) {
                    $baik = (int) ($row['qty_baik'] ?? 0);
                    $rusak = (int) ($row['qty_rusak'] ?? 0);
                    $total = $baik + $rusak;
                    $target = (int) round((float) $output->qty_rencana);
                    if ($total !== $target) {
                        throw ValidationException::withMessages([
                            "outputs.{$index}.qty_baik" => "Total kuantitas (Qty Baik + Qty Rusak: {$total}) untuk {$output->produk?->nama} tidak boleh lebih atau kurang dari kuantitas rencana ({$target}).",
                        ]);
                    }
                }
            }
        } else {
            $qtyBaik = (int) ($data['qty_baik'] ?? 0);
            $qtyRusak = (int) ($data['qty_rusak'] ?? 0);
            $total = $qtyBaik + $qtyRusak;
            $target = (int) round((float) $batch->qty_rencana);
            if ($total !== $target) {
                throw ValidationException::withMessages([
                    'qty_baik' => "Total kuantitas (Qty Baik + Qty Rusak: {$total}) tidak boleh lebih atau kurang dari kuantitas rencana ({$target}).",
                ]);
            }
        }

        $belum = $this->bahanTambahan->belumTerpenuhi($batch);
        if ($belum !== []) {
            throw new BahanTambahanBelumTerpenuhiException($belum);
        }
        $tambahanDiterima = $this->bahanTambahan->diterima($batch);

        DB::transaction(function () use ($batch, $data, $tambahanDiterima) {
            // Dikunci agar tidak diselesaikan dua kali atau direkonsiliasi ulang di tengah jalan.
            abort_unless(BatchProduksi::whereKey($batch->id)->lockForUpdate()->value('status') === 'release', 422, 'Hanya batch yang sudah Release yang dapat diselesaikan.');
            $belumSeimbang = $this->rekonsiliasi->belumSeimbang($batch);
            if ($belumSeimbang !== []) {
                throw new RekonsiliasiBahanBelumSeimbangException($belumSeimbang);
            }

            $gudang = $batch->gudang_operasional_id ?? $batch->gudang_tujuan_rencana_id;
            $waktuSelesai = now();
            $tanggalProduksi = $waktuSelesai->toDateString();

            if (!empty($data['outputs'])) {
                $totalBaik = 0;
                $totalRusak = 0;

                $outputs = [];
                $qtyBaikPerOutput = [];
                foreach ($data['outputs'] as $row) {
                    $output = $batch->outputs()->where('id', $row['id'])->first();
                    if ($output) {
                        $outputs[] = [$output, $row];
                        $qtyBaikPerOutput[$output->id] = (float) ($row['qty_baik'] ?? 0);
                    }
                }
                $biaya = $this->biayaBatch->hitung($batch, $qtyBaikPerOutput);

                foreach ($outputs as [$output, $row]) {
                    $baik = (float) ($row['qty_baik'] ?? 0);
                    $rusak = (float) ($row['qty_rusak'] ?? 0);
                    $hppSnapshot = $biaya->hppSnapshotPerOutput[$output->id] ?? null;
                    $output->update([
                        'qty_baik' => $baik,
                        'qty_rusak' => $rusak,
                        'hpp_snapshot' => $hppSnapshot,
                    ]);
                    $totalBaik += $baik;
                    $totalRusak += $rusak;

                    if ($gudang && $baik > 0) {
                        $this->stok->masuk(
                            $output->produk_id,
                            $gudang,
                            $baik,
                            'batch_produksi',
                            $batch->id,
                            "Hasil {$batch->no_batch} - {$output->produk?->nama}",
                            lapisan: LapisanKonteks::batch($batch->id, (float) $hppSnapshot, $tanggalProduksi)
                        );
                    }
                }
                $batch->update([
                    'qty_baik' => $totalBaik,
                    'qty_rusak' => $totalRusak,
                    'status' => 'selesai',
                    'waktu_selesai' => $waktuSelesai,
                    'biaya_bahan_resep' => $biaya->biayaBahanResep,
                    'biaya_bahan_tambahan' => $biaya->biayaBahanTambahan,
                    'biaya_lengkap' => $biaya->lengkap,
                    'biaya_estimasi' => $biaya->estimasi || (bool) $batch->biaya_estimasi,
                ]);
            } else {
                $qtyBaik = (float) ($data['qty_baik'] ?? 0);
                $qtyRusak = (float) ($data['qty_rusak'] ?? 0);

                // Jalur lama tanpa rincian output: batch sendiri menjadi satu-satunya output.
                $biaya = $this->biayaBatch->hitung($batch, [$batch->id => $qtyBaik]);
                $hppSnapshot = $biaya->hppSnapshotPerOutput[$batch->id] ?? null;

                $firstOutput = $batch->outputs()->first();
                if ($firstOutput) {
                    $firstOutput->update([
                        'qty_baik' => $qtyBaik,
                        'qty_rusak' => $qtyRusak,
                        'hpp_snapshot' => $hppSnapshot,
                    ]);
                }

                $batch->update([
                    'qty_baik' => $qtyBaik,
                    'qty_rusak' => $qtyRusak,
                    'status' => 'selesai',
                    'waktu_selesai' => $waktuSelesai,
                    'biaya_bahan_resep' => $biaya->biayaBahanResep,
                    'biaya_bahan_tambahan' => $biaya->biayaBahanTambahan,
                    'biaya_lengkap' => $biaya->lengkap,
                    'biaya_estimasi' => $biaya->estimasi || (bool) $batch->biaya_estimasi,
                ]);

                if ($gudang && $qtyBaik > 0) {
                    $this->stok->masuk(
                        $batch->produk_id,
                        $gudang,
                        $qtyBaik,
                        'batch_produksi',
                        $batch->id,
                        "Hasil {$batch->no_batch}",
                        lapisan: LapisanKonteks::batch($batch->id, (float) $hppSnapshot, $tanggalProduksi)
                    );
                }
            }

            // Sisa dikembalikan dulu agar ikut tersedia saat bahan tambahan dipotong.
            $stokBerubah = $this->kembalikanSisa($batch);
            [$stokTerpotong, $tidakTerpotong] = $this->potongBahanTambahan($batch, $tambahanDiterima);
            foreach ($stokTerpotong as $label => [$sebelum, $sesudah]) {
                $stokBerubah[$label] = [$stokBerubah[$label][0] ?? $sebelum, $sesudah];
            }
            $perubahan = ['status' => ['release', 'selesai']] + $stokBerubah;

            $finalBaik = $batch->qty_baik;
            $finalRusak = $batch->qty_rusak;
            $batch->recordAudit(
                event: 'complete',
                actionTitle: "Penyelesaian Batch {$batch->no_batch} (Qty Baik: {$finalBaik}, Qty Rusak: {$finalRusak})",
                customChanges: $perubahan,
                metadata: array_filter([
                    'qty_baik' => (float) $finalBaik,
                    'qty_rusak' => (float) $finalRusak,
                    'yield' => $batch->yield(),
                    'bahan_tambahan' => $tambahanDiterima === [] ? null : $this->bahanTambahan->rincianAlasan($batch),
                    'tidak_terpotong' => $tidakTerpotong === [] ? null : implode(', ', $tidakTerpotong),
                ], fn ($v) => $v !== null)
            );
        });

        return back()->with('success', 'Batch selesai, produk jadi masuk stok.');
    }

    public function cancel(Request $request, BatchProduksi $batch)
    {
        $this->authorize('batch.cancel');
        abort_unless($batch->status === 'rencana', 422, 'Hanya batch Rencana yang dapat dibatalkan (alokasi dilepas tanpa mutasi stok).');

        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:500'],
        ], [
            'alasan.required' => 'Alasan pembatalan wajib diisi.',
            'alasan.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ]);

        DB::transaction(function () use ($batch, $data) {
            $batch->alokasi()->where('status', 'aktif')->update(['status' => 'dibatalkan']);
            $batch->update(['status' => 'dibatalkan']);

            $batch->recordAudit(
                event: 'cancelled',
                actionTitle: "Pembatalan Rencana Batch {$batch->no_batch} & pelepasan alokasi",
                customChanges: [
                    'status' => ['rencana', 'dibatalkan'],
                    'alasan_pembatalan' => trim($data['alasan']),
                ]
            );
        });

        return back()->with('success', 'Batch dibatalkan, alokasi dilepas.');
    }

    /**
     * Simpan rekonsiliasi bahan batch Release: Terpakai, Loss, dan Kembali per bahan. Stok tidak bergerak di sini;
     * sisa baru dikembalikan saat batch diselesaikan. Kekurangan tetap otomatis dibuatkan Request Bahan.
     */
    public function opname(
        Request $request,
        BatchProduksi $batch,
        RequestService $requestService,
        InventoryTransferAuthorizationService $authz
    ) {
        $this->authorize('batch.opname');
        $hanyaRelease = 'Rekonsiliasi bahan hanya untuk batch berstatus Release.';
        abort_unless($batch->status === 'release', 422, $hanyaRelease);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.bahan_id' => ['required', 'distinct', 'exists:produk,id'],
            'items.*.pemakaian_aktual' => ['required', 'numeric', 'min:0', new QtyBulat],
            'items.*.qty_loss' => ['nullable', 'numeric', 'min:0', new QtyBulat],
            'items.*.qty_kembali' => ['nullable', 'numeric', 'min:0', new QtyBulat],
            'items.*.alasan' => ['nullable', Rule::in(array_keys(BahanTambahanService::ALASAN))],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'items.*.bahan_id.distinct' => 'Satu bahan tidak boleh dikirim lebih dari sekali.',
        ]);

        $baris = $this->rekonsiliasi->baris($batch);
        $items = [];
        $errors = [];

        foreach ($data['items'] as $index => $row) {
            $info = $baris->get((int) $row['bahan_id']);
            if (! $info) {
                $errors['items'] = 'Bahan yang dipilih bukan bagian dari batch ini.';

                continue;
            }

            $nama = $info->bahan?->nama ?? '-';
            $terpakai = (float) $row['pemakaian_aktual'];
            $loss = (float) ($row['qty_loss'] ?? 0);
            $kembali = (float) ($row['qty_kembali'] ?? 0);

            if ($kembali > 0 && $this->rekonsiliasi->selisih($info->total, $terpakai, $loss, $kembali) < 0) {
                $errors["items.{$index}.qty_kembali"] = "{$nama}: Terpakai + Loss + Kembali melebihi total bahan.";
            }
            if ($loss > 0 || $this->rekonsiliasi->selisih($info->total, $terpakai, $loss, 0) < 0) {
                if (empty($row['alasan'])) {
                    $errors["items.{$index}.alasan"] = "{$nama}: pilih alasan loss atau kekurangan bahan.";
                }
                if (blank($row['keterangan'] ?? null)) {
                    $errors["items.{$index}.keterangan"] = "{$nama}: isi keterangan loss atau kekurangan bahan.";
                }
            }

            $items[] = [
                'info' => $info,
                'pemakaian_aktual' => $terpakai,
                'qty_loss' => $loss,
                'qty_kembali' => $kembali,
                'alasan' => $row['alasan'] ?? null,
                'keterangan' => $row['keterangan'] ?? null,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $stockRequest = DB::transaction(function () use ($batch, $items, $hanyaRelease, $requestService, $authz) {
            // Cegah simpan bersamaan dengan penyelesaian batch.
            abort_unless(BatchProduksi::whereKey($batch->id)->lockForUpdate()->value('status') === 'release', 422, $hanyaRelease);

            $lama = $batch->opname()->get()->keyBy('bahan_id');
            $perubahan = [];
            $alasanTercatat = null;

            $batch->opname()->delete();
            foreach ($items as $item) {
                $info = $item['info'];
                $bahan = $info->bahan;
                $sebelum = $lama->get($info->bahan_id);

                $nilaiLama = $sebelum ? $this->nilaiPemakaian($sebelum->pemakaian_aktual, $sebelum->keterangan, $bahan) : null;
                $nilaiBaru = $this->nilaiPemakaian($item['pemakaian_aktual'], $item['keterangan'], $bahan);
                if ($nilaiLama !== $nilaiBaru) {
                    $perubahan[$this->labelAudit('Pemakaian Aktual', $bahan)] = [$nilaiLama, $nilaiBaru];
                }
                foreach (['Loss' => 'qty_loss', 'Kembali' => 'qty_kembali'] as $label => $kolom) {
                    $qtyLama = (float) ($sebelum?->{$kolom} ?? 0);
                    if (abs($qtyLama - $item[$kolom]) > 0.0001) {
                        $perubahan[$this->labelAudit($label, $bahan)] = [$this->qtyAudit($qtyLama, $bahan), $this->qtyAudit($item[$kolom], $bahan)];
                    }
                }

                $adaLoss = $item['qty_loss'] > 0;
                $melebihiResep = $item['pemakaian_aktual'] + $item['qty_loss'] - $info->resep > 0.0001;
                $alasan = $adaLoss || $melebihiResep ? $item['alasan'] : null;
                $alasanTercatat ??= $alasan;

                // Tanggal temuan loss dipertahankan selama angkanya tidak berubah.
                $lossTetap = $adaLoss && $sebelum?->formatBaru() && (float) $sebelum->qty_loss === $item['qty_loss'];

                $batch->opname()->create([
                    'bahan_id' => $info->bahan_id,
                    'pemakaian_teoritis' => $info->resep,
                    'pemakaian_aktual' => $item['pemakaian_aktual'],
                    'qty_loss' => $item['qty_loss'],
                    'qty_kembali' => $item['qty_kembali'],
                    'keterangan' => $item['keterangan'],
                    'alasan' => $alasan,
                    'ditemukan_pada' => $adaLoss ? ($lossTetap ? ($sebelum->ditemukan_pada ?? $sebelum->created_at) : now()) : null,
                ]);
            }

            $batch->recordAudit(
                event: 'opname',
                actionTitle: "Pencatatan rekonsiliasi bahan Batch {$batch->no_batch}",
                customChanges: $perubahan,
                metadata: array_filter([
                    'total_bahan_diopname' => count($items),
                    'alasan' => $alasanTercatat,
                ])
            );

            $perlu = $this->bahanTambahan->perluDiminta($batch);
            if ($perlu === []) {
                return null;
            }

            $this->authorize('request.bahan.create');
            $kurang = collect($items)->filter(fn ($item) => isset($perlu[$item['info']->bahan_id]));
            $permintaan = [];
            foreach ($perlu as $bahanId => $qty) {
                $item = $kurang->first(fn ($i) => $i['info']->bahan_id === $bahanId);
                $permintaan[] = ['produk_id' => $bahanId, 'qty_diminta' => $qty, 'keterangan' => $item['keterangan'] ?? null];
            }

            return $this->buatRequestTambahan(
                $batch, $permintaan, $kurang->first()['alasan'] ?? 'lainnya',
                Str::limit($kurang->pluck('keterangan')->filter()->unique()->implode(', '), 300), 'Opname pemakaian',
                $requestService, $authz
            );
        });

        return back()->with('success', $stockRequest
            ? "Rekonsiliasi bahan dicatat. Request {$stockRequest->no_request} dibuat untuk bahan tambahan; batch terkunci sampai bahan diterima."
            : 'Rekonsiliasi bahan batch dicatat.');
    }

    /**
     * Penyesuaian bahan saat batch Release: bahan tambahan (penguapan, tumpah, dll.)
     * otomatis dibuatkan Request Bahan ke Gudang Bahan Baku Pusat dan langsung diajukan.
     */
    public function adjustBahan(
        Request $request,
        BatchProduksi $batch,
        RequestService $requestService,
        InventoryTransferAuthorizationService $authz
    ) {
        $this->authorize('request.bahan.create');
        abort_unless($batch->status === 'release', 422, 'Penyesuaian bahan hanya untuk batch berstatus Release.');
        abort_unless($batch->gudang_operasional_id, 422, 'Gudang operasional batch belum ditentukan.');

        $data = $request->validate([
            'alasan' => ['required', Rule::in(array_keys(BahanTambahanService::ALASAN))],
            'catatan' => ['required', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.bahan_id' => ['required', 'integer'],
            'items.*.qty' => ['nullable', 'numeric', 'min:0', new QtyBulat],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'alasan.required' => 'Alasan penyesuaian wajib dipilih.',
            'alasan.in' => 'Alasan penyesuaian tidak valid.',
            'catatan.required' => 'Catatan penyesuaian wajib diisi.',
            'catatan.max' => 'Catatan maksimal 300 karakter.',
            'items.*.qty.min' => 'Qty tambahan tidak boleh negatif.',
            'evidence.mimes' => 'Evidence harus berupa foto (JPG, PNG, WEBP) atau PDF.',
            'evidence.max' => 'Ukuran evidence maksimal 5 MB.',
        ]);

        $batch->loadMissing('alokasi.bahan');
        $allowedBahanIds = $batch->alokasi->pluck('bahan_id')->map(fn ($id) => (int) $id)->all();

        $items = collect($data['items'])
            ->filter(fn ($row) => (float) ($row['qty'] ?? 0) > 0)
            ->map(function ($row) use ($allowedBahanIds) {
                $bahanId = (int) $row['bahan_id'];
                if (! in_array($bahanId, $allowedBahanIds, true)) {
                    throw ValidationException::withMessages([
                        'items' => 'Bahan yang dipilih bukan bagian dari resep batch ini.',
                    ]);
                }

                return [
                    'produk_id' => $bahanId,
                    'qty_diminta' => (float) $row['qty'],
                ];
            })
            ->groupBy('produk_id')
            ->map(fn ($rows, $bahanId) => [
                'produk_id' => (int) $bahanId,
                'qty_diminta' => $rows->sum('qty_diminta'),
            ])
            ->values()
            ->all();

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => 'Isi minimal satu bahan dengan qty tambahan lebih dari 0.',
            ]);
        }

        $evidencePath = $request->file('evidence')?->store("request-evidence/{$batch->id}", 'public') ?: null;

        try {
            $stockRequest = DB::transaction(fn () => $this->buatRequestTambahan(
                $batch, $items, $data['alasan'], trim($data['catatan']), 'Penyesuaian bahan',
                $requestService, $authz, $evidencePath
            ));
        } catch (\Throwable $e) {
            if ($evidencePath) {
                Storage::disk('public')->delete($evidencePath);
            }
            throw $e;
        }

        return redirect()->route('requests.show', $stockRequest)
            ->with('success', "Request {$stockRequest->no_request} dibuat dari penyesuaian bahan batch {$batch->no_batch} dan sudah diajukan ke Manajer.");
    }

    /**
     * Buat & ajukan Request Bahan tambahan, lalu catat di audit batch kenapa bahan ditambah.
     * Panggil di dalam transaksi.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function buatRequestTambahan(
        BatchProduksi $batch,
        array $items,
        string $alasan,
        string $catatan,
        string $sumber,
        RequestService $requestService,
        InventoryTransferAuthorizationService $authz,
        ?string $evidencePath = null
    ): StockRequest {
        $user = auth()->user();
        $authz->authorizeOrAbort(
            $authz->canCreateRequestForType($user, 'request_bahan'),
            'Anda tidak memiliki izin untuk membuat Request Bahan Baku.'
        );
        $produkIds = collect($items)->pluck('produk_id')->all();
        $authz->authorizeOrAbort(
            $authz->canCreateRequestWithCategories($user, $authz->resolveProductCategories($produkIds)),
            'Anda tidak memiliki izin Request untuk kategori bahan yang dipilih.'
        );

        $gudangPusat = Gudang::bahanBakuPusat()->first()
            ?? Gudang::where('tipe', 'bahan_baku')->first()
            ?? Gudang::where('kode', 'GD-PUSAT')->first();
        abort_unless($gudangPusat, 422, 'Gudang Bahan Baku Pusat belum tersedia.');

        $alasanLabel = BahanTambahanService::ALASAN[$alasan] ?? ucfirst($alasan);
        $stockRequest = $requestService->create([
            'jenis' => 'request_bahan',
            'referensi_batch_id' => $batch->id,
            'gudang_asal_id' => $batch->gudang_operasional_id,
            'gudang_tujuan_id' => $gudangPusat->id,
            'catatan' => "Penyesuaian bahan batch {$batch->no_batch} ({$alasanLabel})" . ($catatan !== '' ? ": {$catatan}" : ''),
            'evidence_path' => $evidencePath,
            'items' => $items,
        ], $user);

        $catatanPerBahan = collect($items)->pluck('keterangan', 'produk_id')->filter()->all();
        $this->bahanTambahan->tandaiDanCatat($batch, $stockRequest, $alasan, $catatan, $sumber, $catatanPerBahan);
        $requestService->submit($stockRequest, $user);

        return $stockRequest;
    }

    /**
     * Sisa bahan hasil rekonsiliasi masuk lagi ke stok Gudang Operasional.
     *
     * @return array<string, array{0:string,1:string}> perubahan stok untuk audit
     */
    private function kembalikanSisa(BatchProduksi $batch): array
    {
        $gudangId = (int) $batch->gudang_operasional_id;
        $kembali = $this->rekonsiliasi->kembali($batch);
        if (! $gudangId || $kembali === []) {
            return [];
        }

        $bahanById = Produk::whereIn('id', array_keys($kembali))->get(['id', 'sku', 'nama', 'satuan'])->keyBy('id');
        $perubahan = [];
        foreach ($kembali as $bahanId => $qty) {
            $bahan = $bahanById->get($bahanId);
            $kartu = $this->stok->masuk($bahanId, $gudangId, $qty, 'batch_produksi', $batch->id, "Sisa dikembalikan {$batch->no_batch}");
            $sesudah = (float) $kartu->saldo_setelah;
            $perubahan[$this->labelAudit('Stok', $bahan)] = [
                $this->qtyAudit($sesudah - $qty, $bahan),
                $this->qtyAudit($sesudah, $bahan),
            ];
        }

        return $perubahan;
    }

    /**
     * Bahan tambahan yang sudah diterima dikeluarkan dari Gudang Operasional saat batch selesai.
     * Bila stoknya sudah berkurang lewat jalur lain, dipotong sebanyak yang ada dan sisanya dicatat,
     * supaya batch tidak terjebak.
     *
     * @param  array<int,float>  $tambahan
     * @return array{0: array<string, array{0:string,1:string}>, 1: array<int,string>} perubahan stok & yang tidak terpotong
     */
    private function potongBahanTambahan(BatchProduksi $batch, array $tambahan): array
    {
        $batch->loadMissing('gudangOperasional');
        $bolehMinus = (bool) $batch->gudangOperasional?->allow_negative_stock;
        $gudangId = (int) $batch->gudang_operasional_id;
        $bahanById = Produk::whereIn('id', array_keys($tambahan))->get(['id', 'sku', 'nama', 'satuan'])->keyBy('id');
        $perubahan = [];
        $tidakTerpotong = [];

        foreach ($tambahan as $bahanId => $qty) {
            $bahan = $bahanById->get($bahanId);
            $potong = $bolehMinus ? $qty : min($qty, max(0.0, $this->stok->saldo($bahanId, $gudangId)));
            if ($qty - $potong > 0.0001) {
                $tidakTerpotong[] = ($bahan?->nama ?? '-') . ' ' . $this->qtyAudit($qty - $potong, $bahan);
            }
            if ($potong <= 0) {
                continue;
            }

            $kartu = $this->stok->keluar($bahanId, $gudangId, $potong, 'batch_produksi', $batch->id, "Bahan tambahan {$batch->no_batch}");
            $sisa = (float) $kartu->saldo_setelah;
            $perubahan[$this->labelAudit('Stok', $bahan)] = [
                $this->qtyAudit($sisa + $potong, $bahan),
                $this->qtyAudit($sisa, $bahan),
            ];
        }

        return [$perubahan, $tidakTerpotong];
    }

    /** Ajukan Kirim Produk Jadi ke Fulfillment (buat dokumen Transfer modern). */
    public function kirim(BatchProduksi $batch, TransferService $transferService, InventoryTransferAuthorizationService $authz)
    {
        $this->authorize('transfer.produk_jadi.create');
        abort_unless($batch->status === 'selesai', 422, 'Batch harus Selesai untuk dikirim.');
        abort_unless((float) $batch->qty_baik > 0, 422, 'Tidak ada qty baik untuk dikirim.');

        $existing = Transfer::where('referensi_batch_id', $batch->id)
            ->where('jenis', 'kirim_produk_jadi')
            ->where('status', '!=', 'dibatalkan')
            ->first();

        if ($existing) {
            return redirect()->route('transfers.show', $existing)
                ->with('info', "Dokumen transfer untuk batch {$batch->no_batch} sudah dibuat ({$existing->no_transaksi}).");
        }

        $gudangTujuanId = $batch->gudang_tujuan_rencana_id
            ?: Gudang::where('tipe', 'fulfillment')->where('is_pusat', true)->value('id')
            ?: Gudang::where('tipe', 'fulfillment')->value('id');
        abort_unless($gudangTujuanId, 422, 'Gudang tujuan fulfillment belum tersedia.');

        $outputs = $batch->outputs()->where('qty_baik', '>', 0)->get();
        $items = $outputs->isNotEmpty()
            ? $outputs->map(fn ($out) => [
                'produk_id' => $out->produk_id,
                'qty_dikirim' => (float) $out->qty_baik,
            ])->all()
            : [[
                'produk_id' => $batch->produk_id,
                'qty_dikirim' => (float) $batch->qty_baik,
            ]];

        $produkIds = collect($items)->pluck('produk_id')->filter()->all();
        $categories = $authz->resolveCategoriesForTransferPayload('kirim_produk_jadi', null, $produkIds);
        $authz->authorizeOrAbort(
            $authz->canCreateTransferWithCategories(auth()->user(), $categories),
            'Anda tidak memiliki izin Transfer Produk Jadi untuk mengirim hasil batch ini.'
        );

        $transfer = DB::transaction(function () use ($batch, $gudangTujuanId, $items, $transferService) {
            $transfer = $transferService->create([
                'jenis' => 'kirim_produk_jadi',
                'gudang_asal_id' => $batch->gudang_operasional_id,
                'gudang_tujuan_id' => $gudangTujuanId,
                'referensi_batch_id' => $batch->id,
                'catatan' => "Kirim hasil batch {$batch->no_batch}",
                'items' => $items,
            ], auth()->user());

            $batch->recordAudit(
                event: 'kirim',
                actionTitle: "Pengajuan Pengiriman Produk Jadi Batch {$batch->no_batch} ke Fulfillment ({$transfer->no_transaksi})",
                metadata: [
                    'transfer_id' => $transfer->id,
                    'no_transaksi' => $transfer->no_transaksi,
                    'qty_dikirim' => (float) $batch->qty_baik,
                ]
            );

            return $transfer;
        });

        return redirect()->route('transfers.show', $transfer)->with('success', "Dokumen kirim {$transfer->no_transaksi} dibuat.");
    }

    /**
     * Tentukan visibilitas card "Progres Pemenuhan Bahan Baku":
     * sembunyikan saat stok operasional cukup (Siap Rilis), seluruh rekap sudah lengkap 100%,
     * atau batch tidak lagi rencana — kecuali masih ada Request/Transfer bahan yang belum selesai.
     */
    private function shouldShowProgresPemenuhan(BatchProduksi $batch, array $rekapBahan, bool $hasDeficitFisik): bool
    {
        $rekap = collect($rekapBahan);
        if ($rekap->isEmpty()) {
            return false;
        }

        $hasActiveBahanProcess = $batch->stockRequests->contains(
            fn ($sr) => $sr->jenis === 'request_bahan'
                && ! in_array($sr->status, ['selesai', 'ditolak', 'dibatalkan'], true)
        ) || $batch->modernTransfers->contains(
            fn ($trf) => $trf->jenis === 'pemenuhan_request_bahan'
                && in_array($trf->status, ['draft', 'dikirim'], true)
        ) || $batch->transfers->contains(
            fn ($lt) => in_array($lt->jenis, ['req_bahan', 'pemenuhan_request_bahan'], true)
                && ! in_array($lt->status, ['selesai', 'ditolak', 'dibatalkan'], true)
        );

        if ($hasActiveBahanProcess) {
            return true;
        }

        if ($batch->status !== 'rencana' || ! $hasDeficitFisik) {
            return false;
        }

        $allFulfilled = $rekap->every(
            fn ($rb) => ((float) ($rb['kebutuhan'] ?? 0) - (float) ($rb['diterima'] ?? 0)) <= 0.0001
        );

        return ! $allFulfilled;
    }

    private function buildReadinessSummary(BatchProduksi $batch, bool $hasDeficitFisik, bool $hasDeficitRencana): array
    {
        if ($batch->status === 'selesai') {
            return [
                'value' => 'Selesai Dipakai',
                'subtitle' => 'Bahan dilepas & batch selesai',
                'variant' => 'success',
            ];
        }

        if ($batch->status === 'dibatalkan') {
            return [
                'value' => 'Alokasi Dilepas',
                'subtitle' => 'Batch dibatalkan tanpa potong stok',
                'variant' => 'default',
            ];
        }

        if ($hasDeficitFisik) {
            return [
                'value' => 'Stok Kurang',
                'subtitle' => 'Perlu transfer dari GD Pusat',
                'variant' => 'danger',
            ];
        }

        if ($hasDeficitRencana) {
            return [
                'value' => 'Defisit Rencana',
                'subtitle' => 'Alokasi batch lain tinggi',
                'variant' => 'warning',
            ];
        }

        if ($batch->status === 'release') {
            return [
                'value' => 'Bahan Di-Issue',
                'subtitle' => 'Seluruh bahan telah dilepas dari GD Ops',
                'variant' => 'primary',
            ];
        }

        return [
            'value' => 'Siap Rilis',
            'subtitle' => '100% bahan tersedia',
            'variant' => 'success',
        ];
    }

    private function buildSelesaiAudits(BatchProduksi $batch, \Illuminate\Support\Collection $bahanIds): array
    {
        $issueKartuStok = $bahanIds->isEmpty()
            ? collect()
            : KartuStok::where('referensi_tipe', 'batch_produksi')
                ->where('referensi_id', $batch->id)
                ->where('tipe', 'out')
                ->where(fn ($q) => $q->whereNull('catatan')->orWhere('catatan', 'not like', 'Bahan tambahan %'))
                ->whereIn('produk_id', $bahanIds)
                ->orderByDesc('created_at')
                ->get()
                ->keyBy('produk_id');

        $opnameByBahan = $batch->opname->keyBy('bahan_id');

        $audits = [];
        foreach ($batch->alokasi as $a) {
            $kartu = $issueKartuStok->get($a->bahan_id);
            $op = $opnameByBahan->get($a->bahan_id);

            $audits[$a->id] = [
                'qty_issued' => (float) ($kartu?->qty ?? $a->qty_dialokasikan),
                'saldo_pasca_issue' => $kartu ? (float) $kartu->saldo_setelah : null,
                'released_at' => $kartu?->created_at ?? ($a->status === 'dilepas' ? $a->updated_at : null),
                'opname_aktual' => $op ? (float) $op->pemakaian_aktual : null,
                'opname_variance' => $op ? $op->variance() : null,
                'qty_loss' => $op?->formatBaru() ? (float) $op->qty_loss : null,
                'qty_kembali' => $op?->formatBaru() ? (float) $op->qty_kembali : null,
                'has_opname' => $op !== null,
            ];
        }

        return $audits;
    }

    private function labelAudit(string $prefix, ?Produk $bahan): string
    {
        return "{$prefix} " . ($bahan?->nama ?? '-') . ' (' . ($bahan?->sku ?? '-') . ')';
    }

    private function qtyAudit(float|string $qty, ?Produk $bahan): string
    {
        return trim(\App\Helpers\NumberHelper::formatQty((float) $qty) . ' ' . ($bahan?->satuan ?? ''));
    }

    private function nilaiPemakaian(float|string $qty, ?string $keterangan, ?Produk $bahan): string
    {
        return $this->qtyAudit($qty, $bahan) . (filled($keterangan) ? " ({$keterangan})" : '');
    }

    private function nextNo(): string
    {
        $year = now()->year;
        $prefix = "B-{$year}-";

        $last = BatchProduksi::where('no_batch', 'like', $prefix . '%')
            ->orderByDesc('no_batch')
            ->value('no_batch');

        $nextSeq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        do {
            $candidate = sprintf('B-%d-%04d', $year, $nextSeq);
            if (! BatchProduksi::where('no_batch', $candidate)->exists()) {
                return $candidate;
            }
            $nextSeq++;
        } while (true);
    }
}
