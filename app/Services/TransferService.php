<?php

namespace App\Services;

use App\Models\BarangDatangRincian;
use App\Models\BatchProduksi;
use App\Models\Gudang;
use App\Models\PickingList;
use App\Models\OperationalAudit;
use App\Models\Produk;
use App\Models\StockOpname;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\Purchasing\RincianPenerimaanService;
use App\Services\Lokasi\LokasiKonteks;
use App\Services\Picking\PickingListService;
use App\Services\Stok\LapisanKonteks;
use App\Support\KunciNomor;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransferService
{
    protected StokService $stokService;

    public function __construct(StokService $stokService, private readonly PickingListService $picking)
    {
        $this->stokService = $stokService;
    }

    /**
     * Generate next nomor transaksi transfer unik (e.g. TRF-202611-0001).
     */
    public function nextNoTransaksi(): string
    {
        $prefix = 'TRF-' . date('Ym') . '-';
        KunciNomor::ambil($prefix);
        $last = Transfer::where('no_transaksi', 'like', $prefix . '%')
            ->orderByDesc('no_transaksi')
            ->value('no_transaksi');

        $nextSeq = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Buat Transfer baru (FR-TRF-01..07, TC-20, TC-25, TC-38, TC-39).
     */
    public function create(array $data, User $actor): Transfer
    {
        $jenis = $data['jenis'];
        $requestId = $data['request_id'] ?? null;
        $batchId = $data['referensi_batch_id'] ?? null;

        // 1. Validasi jenis & referensi request
        if ($jenis === 'pemenuhan_request_bahan') {
            // Request bersifat opsional: tanpa Request, bahan hanya boleh dikirim ke gudang operasional.
            if ($requestId) {
                $request = StockRequest::findOrFail($requestId);
                if ($request->jenis !== 'request_bahan' || $request->status !== 'disetujui') {
                    throw ValidationException::withMessages([
                        'request_id' => 'Request yang dipilih harus berupa Request Bahan Baku yang telah disetujui Manager.',
                    ]);
                }
            } elseif (Gudang::find($data['gudang_tujuan_id'] ?? null)?->tipe !== 'operasional') {
                throw ValidationException::withMessages([
                    'gudang_tujuan_id' => 'Transfer Bahan Baku tanpa Request hanya dapat ditujukan ke gudang operasional.',
                ]);
            }
        } elseif ($jenis === 'kirim_produk_jadi') {
            // Dapat merujuk request produk jadi disetujui ATAU batch selesai (TC-38)
            if ($requestId) {
                $request = StockRequest::findOrFail($requestId);
                if ($request->jenis !== 'request_produk_jadi' || $request->status !== 'disetujui') {
                    throw ValidationException::withMessages([
                        'request_id' => 'Request yang dipilih harus berupa Request Produk Jadi yang telah disetujui Manager.',
                    ]);
                }
            } elseif ($batchId) {
                $batch = BatchProduksi::findOrFail($batchId);
                if ($batch->status !== 'selesai') {
                    throw ValidationException::withMessages([
                        'referensi_batch_id' => 'Transfer kirim produk jadi dari batch hanya dapat dibuat untuk batch yang sudah selesai.',
                    ]);
                }
            }
        } else {
            // Jenis lain (retur, antar fulfillment) tidak merujuk request (TC-25)
            $requestId = null;
        }

        // 2. Penegakan 1:1 Active Transfer per Request (TC-39)
        if ($requestId) {
            $hasActiveTransfer = Transfer::where('request_id', $requestId)
                ->where('status', '!=', 'dibatalkan')
                ->lockForUpdate()
                ->exists();

            if ($hasActiveTransfer) {
                throw ValidationException::withMessages([
                    'request_id' => 'Request ini sudah memiliki dokumen Transfer aktif yang sedang berjalan.',
                ]);
            }
        }

        if (empty($data['items']) || ! is_array($data['items'])) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu item produk wajib dimasukkan.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $jenis, $requestId, $batchId) {
            $transfer = Transfer::create([
                'no_transaksi' => $this->nextNoTransaksi(),
                'jenis' => $jenis,
                'gudang_asal_id' => $data['gudang_asal_id'] ?? null,
                'gudang_tujuan_id' => $data['gudang_tujuan_id'],
                'request_id' => $requestId,
                'referensi_batch_id' => $batchId,
                'status' => 'draft',
                'catatan' => $data['catatan'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($data['items'] as $item) {
                $qty = (float) ($item['qty_dikirim'] ?? 0);
                if ($qty <= 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Kuantitas kirim harus lebih besar dari 0.',
                    ]);
                }

                $transfer->items()->create([
                    'produk_id' => $item['produk_id'],
                    'request_item_id' => $requestId ? ($item['request_item_id'] ?? null) : null,
                    'qty_dikirim' => $qty,
                    'qty_diminta' => $qty,
                    'qty_rusak' => 0,
                ]);
            }

            // Jika merujuk Request, ubah status Request menjadi diproses (FR-TRF-07)
            if ($requestId) {
                StockRequest::where('id', $requestId)->update(['status' => 'diproses']);
            }

            // Gudang asal berlokasi: rekomendasi lot dan cadangannya dibuat sekarang.
            $this->picking->buat($transfer);

            return $transfer;
        }, 3);
    }

    /**
     * Batal Draft Transfer (FR-TRF-07, TC-39).
     * Jika merujuk Request, kembalikan status Request dari 'diproses' ke 'disetujui' agar dapat dibuatkan Transfer pengganti.
     */
    public function cancelDraft(Transfer $transfer, User $actor, string $alasan): void
    {
        if ($transfer->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Hanya transfer berstatus draft yang dapat dibatalkan melalui aksi ini.',
            ]);
        }

        $this->executeCancellation($transfer, $alasan, ['draft']);
    }

    /**
     * Batalkan Transfer berstatus 'draft' atau 'dikirim' (In Transit).
     * Jika status sebelumnya 'dikirim' (In Transit), kembalikan stok fisik ke gudang asal + catat kartu stok masuk.
     */
    public function cancel(Transfer $transfer, User $actor, string $alasan): void
    {
        if (! in_array($transfer->status, ['draft', 'dikirim'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya transfer berstatus draft atau In Transit (dikirim) yang dapat dibatalkan.',
            ]);
        }

        $this->executeCancellation($transfer, $alasan, ['draft', 'dikirim']);
    }

    /**
     * @param  array<string>  $allowedStatuses
     */
    private function executeCancellation(Transfer $transfer, string $alasan, array $allowedStatuses): void
    {
        if (trim($alasan) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan pembatalan transfer wajib diisi.',
            ]);
        }

        DB::transaction(function () use ($transfer, $alasan, $allowedStatuses) {
            $lockedTransfer = Transfer::with('items')->lockForUpdate()->findOrFail($transfer->id);

            if (! in_array($lockedTransfer->status, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Status transfer sudah berubah dan tidak dapat dibatalkan.',
                ]);
            }

            $wasInTransit = $lockedTransfer->status === 'dikirim';

            // Kembalikan stok asal apabila transfer sudah sempat dikirim (In Transit)
            if ($wasInTransit && $lockedTransfer->gudang_asal_id) {
                foreach ($lockedTransfer->items as $item) {
                    // Barang tanpa stok rak tidak ikut dikirim, jadi tidak ada yang dikembalikan.
                    if ((float) $item->qty_dikirim <= 0) {
                        continue;
                    }

                    $this->stokService->masuk(
                        $item->produk_id,
                        $lockedTransfer->gudang_asal_id,
                        (float) $item->qty_dikirim,
                        'transfer',
                        $lockedTransfer->id,
                        "Pembatalan Transfer In Transit {$lockedTransfer->no_transaksi} (Stok Kembali)",
                        lapisan: LapisanKonteks::transferBatal($item->id),
                        lokasi: LokasiKonteks::batalTransfer((string) $item->id),
                    );
                }
            }

            $lockedTransfer->update([
                'status' => 'dibatalkan',
                'alasan_batal' => $alasan,
            ]);

            // Draft yang batal melepas cadangannya. Picking List yang sudah selesai tetap sebagai riwayat.
            PickingList::aktif()->where('transfer_id', $lockedTransfer->id)->get()
                ->each(fn (PickingList $picking) => $picking->update(['status' => 'dibatalkan', 'alasan_batal' => Str::limit($alasan, 250)]));

            // Kembalikan status request ke disetujui jika ada agar dapat dibuatkan Transfer pengganti
            if ($lockedTransfer->request_id) {
                $req = StockRequest::find($lockedTransfer->request_id);
                if ($req && $req->status === 'diproses') {
                    $req->update(['status' => 'disetujui']);
                }
            }
        });
    }

    /**
     * Gudang berlokasi hanya boleh mengirim lewat Picking List Siap Ambil. Statusnya diubah
     * sebelum stok dipotong supaya cadangannya sendiri tidak menghalangi.
     *
     * @return array<string, array<int, float>> [transfer_item_id => [stok_lokasi_id => qty]]
     */
    private function selesaikanPicking(Transfer $transfer): array
    {
        $picking = PickingList::with('items')->where('transfer_id', $transfer->id)->lockForUpdate()->first();

        if ($this->picking->perlu($transfer)) {
            if ($picking?->status !== 'siap_ambil') {
                throw ValidationException::withMessages([
                    'status' => 'Transfer dari gudang berlokasi baru dapat dikirim setelah Picking List Siap Ambil.',
                ]);
            }
            if ($tanpaLot = $this->picking->skuTanpaLot($picking, $transfer)) {
                throw ValidationException::withMessages([
                    'status' => 'Barang '.implode(', ', $tanpaLot).' belum punya lot di Picking List. Tekan "Hitung ulang FIFO" pada barang itu.',
                ]);
            }
            if ((float) $transfer->items->sum('qty_dikirim') <= 0) {
                throw ValidationException::withMessages([
                    'status' => 'Tidak ada barang yang dikirim: semua qty ambil 0.',
                ]);
            }
        }

        if (! $picking?->bisaDiubah()) {
            return [];
        }

        $picking->update(['status' => 'selesai']);

        return $picking->items->where('qty_ambil', '>', 0)
            ->groupBy('transfer_item_id')
            ->map(fn ($baris) => $baris->pluck('qty_ambil', 'stok_lokasi_id')->all())
            ->all();
    }

    /**
     * Kirim Transfer (FR-TRF-04..05, TC-21, TC-23).
     * Memotong stok fisik gudang asal dan mencatat kartu stok keluar.
     */
    public function ship(Transfer $transfer, User $actor): void
    {
        if ($transfer->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Hanya transfer dengan status draft yang dapat dikirim.',
            ]);
        }

        $transfer->loadMissing(['items.produk', 'gudangAsal']);

        // Cek kecukupan stok di gudang asal (kecuali kirim produk jadi langsung dari batch tanpa gudang asal)
        if ($transfer->gudang_asal_id) {
            foreach ($transfer->items as $item) {
                $saldo = $this->stokService->saldo($item->produk_id, $transfer->gudang_asal_id);
                if ($saldo < (float) $item->qty_dikirim) {
                    throw ValidationException::withMessages([
                        'stok' => sprintf(
                            "Stok tidak mencukupi untuk item '%s' di gudang '%s'. Saldo saat ini: %s, jumlah yang akan dikirim: %s.",
                            $item->produk?->nama ?? $item->produk_id,
                            $transfer->gudangAsal?->nama ?? $transfer->gudang_asal_id,
                            \App\Helpers\NumberHelper::formatQty($saldo),
                            \App\Helpers\NumberHelper::formatQty((float) $item->qty_dikirim)
                        ),
                    ]);
                }
            }
        }

        $terkirim = DB::transaction(function () use ($transfer) {
            // Kunci baris transfer & cek ulang status agar kirim ganda (double-submit) tidak memotong stok dua kali
            $locked = Transfer::with('items')->lockForUpdate()->findOrFail($transfer->id);
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya transfer dengan status draft yang dapat dikirim.',
                ]);
            }

            $barisAmbil = $this->selesaikanPicking($locked);

            // Potong stok asal
            if ($locked->gudang_asal_id) {
                foreach ($locked->items as $item) {
                    // Item tanpa stok rak tetap ada di dokumen dengan qty 0.
                    if ((float) $item->qty_dikirim <= 0) {
                        continue;
                    }

                    $this->stokService->keluar(
                        $item->produk_id,
                        $locked->gudang_asal_id,
                        (float) $item->qty_dikirim,
                        'transfer',
                        $locked->id,
                        "Transfer Keluar {$locked->no_transaksi}",
                        lapisan: LapisanKonteks::transferKirim($item->id),
                        lokasi: isset($barisAmbil[$item->id]) ? LokasiKonteks::dariLot($barisAmbil[$item->id]) : null,
                    );
                }
            }

            // Bukan $transfer milik pemanggil: setelah rollback ia masih menganggap dirinya 'dikirim',
            // sehingga percobaan ulang tidak menyimpan status.
            $locked->update([
                'status' => 'dikirim',
                'waktu_dikirim' => now(),
            ]);

            return $locked;
        }, 3);

        $transfer->setRawAttributes($terkirim->getAttributes(), true);
    }

    /**
     * Penerimaan & QC Anti-Fraud Transfer (FR-TRF-08, TC-22, TC-24, user override).
     * Invarian ketat: qty_baik + qty_rusak === qty_dikirim.
     * Hanya qty_baik yang masuk ke saldo stok gudang tujuan.
     */
    public function receive(Transfer $transfer, array $receivingData, User $actor): void
    {
        if ($transfer->status !== 'dikirim') {
            throw ValidationException::withMessages([
                'status' => 'Hanya transfer yang sedang dalam status dikirim yang dapat diterima.',
            ]);
        }

        // Segregation of Duties: Penerima tidak boleh sama dengan pembuat/pengirim, kecuali Manager/Admin
        $roleNames = array_map('strtolower', $actor->getRoleNames()->toArray());
        $isManagerOrAdmin = in_array('manager', $roleNames, true) || in_array('super admin', $roleNames, true) || in_array('admin', $roleNames, true);

        if (! $isManagerOrAdmin && $transfer->created_by === $actor->id) {
            throw ValidationException::withMessages([
                'penerima' => 'Prinsip Segregation of Duties: Penerima barang di gudang tujuan tidak boleh merupakan pengguna yang sama dengan pembuat/pengirim transfer.',
            ]);
        }

        $transfer->loadMissing('items.produk');
        $itemsPayload = isset($receivingData['items']) && is_array($receivingData['items'])
            ? $receivingData['items']
            : (array) $receivingData;

        // Validasi invarian QC per item
        foreach ($transfer->items as $item) {
            $input = collect($itemsPayload)->firstWhere('id', $item->id)
                ?? collect($itemsPayload)->firstWhere('item_id', $item->id)
                ?? [];

            $qtyBaik = (float) ($input['qty_baik'] ?? 0);
            $qtyRusak = (float) ($input['qty_rusak'] ?? 0);
            $qtyDikirim = (float) $item->qty_dikirim;

            if ($qtyBaik < 0 || $qtyRusak < 0) {
                throw ValidationException::withMessages([
                    'items' => "Kuantitas baik atau rusak pada item '{$item->produk?->nama}' tidak boleh negatif.",
                ]);
            }

            // Invarian anti-fraud bulat eksak: qty_baik + qty_rusak === qty_dikirim
            if (abs(($qtyBaik + $qtyRusak) - $qtyDikirim) > 0.0001) {
                throw ValidationException::withMessages([
                    'items' => sprintf(
                        "Invarian QC Gagal pada item '%s': Total Qty Baik (%s) + Qty Rusak (%s) harus sama persis dengan Qty Dikirim (%s).",
                        $item->produk?->nama ?? $item->produk_id,
                        \App\Helpers\NumberHelper::formatQty($qtyBaik),
                        \App\Helpers\NumberHelper::formatQty($qtyRusak),
                        \App\Helpers\NumberHelper::formatQty($qtyDikirim)
                    ),
                ]);
            }

            // Keterangan rusak wajib diisi jika ada barang rusak
            $keteranganRusak = trim((string) ($input['keterangan_rusak'] ?? ''));
            if ($qtyRusak > 0 && $keteranganRusak === '') {
                throw ValidationException::withMessages([
                    'items' => "Keterangan kerusakan wajib diisi untuk item '{$item->produk?->nama}' yang mengalami kerusakan.",
                ]);
            }
        }

        DB::transaction(function () use ($transfer, $itemsPayload, $actor) {
            $waktuSelesai = now();

            // Kunci baris transfer & cek ulang status agar terima ganda / terima setelah batal tidak memproses ulang
            $locked = Transfer::with('items')->lockForUpdate()->findOrFail($transfer->id);
            if ($locked->status !== 'dikirim') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya transfer yang sedang dalam status dikirim yang dapat diterima.',
                ]);
            }

            foreach ($locked->items as $item) {
                $input = collect($itemsPayload)->firstWhere('id', $item->id)
                    ?? collect($itemsPayload)->firstWhere('item_id', $item->id)
                    ?? [];

                $qtyBaik = (float) ($input['qty_baik'] ?? 0);
                $qtyRusak = (float) ($input['qty_rusak'] ?? 0);
                $keterangan = $input['keterangan_rusak'] ?? null;

                $item->update([
                    'qty_diterima' => $qtyBaik, // Diterima fisik bagus
                    'qty_baik' => $qtyBaik,
                    'qty_rusak' => $qtyRusak,
                    'keterangan_rusak' => $keterangan,
                ]);

                // Hanya kuantitas baik yang masuk ke saldo stok gudang tujuan
                if ($qtyBaik > 0) {
                    $this->stokService->masuk(
                        $item->produk_id,
                        $locked->gudang_tujuan_id,
                        $qtyBaik,
                        'transfer',
                        $locked->id,
                        "Penerimaan Transfer {$locked->no_transaksi}",
                        lapisan: LapisanKonteks::transferTerima($item->id, (float) $item->qty_dikirim),
                        lokasi: LokasiKonteks::penerimaan(now()->toDateString(), 'transfer_item', (string) $item->id),
                    );
                }
            }

            $transfer->update([
                'status' => 'selesai',
                'waktu_diterima' => $waktuSelesai,
                'diterima_oleh' => $actor->id,
            ]);

            // Jika memiliki request_id, otomatis selesaikan StockRequest (TC-24)
            if ($transfer->request_id) {
                StockRequest::where('id', $transfer->request_id)->update(['status' => 'selesai']);
            }
        });
    }

    /**
     * Daftar Barang Rusak dari QC penerimaan Transfer, diakumulasi per barang per lokasi (gudang tujuan
     * tempat kerusakan dicatat), lengkap dengan rincian transfer pembentuknya.
     *
     * @param  array<int>|null  $gudangIds  null = semua gudang
     * @return Collection<int, object{produk_id:int, sku:string, produk_nama:string, satuan:?string, gudang_id:int, gudang_nama:string, total_rusak:float, jumlah_transfer:int, terakhir:string, details:Collection}>
     */
    public function barangRusakList(?array $gudangIds, CarbonInterface $start, CarbonInterface $end): Collection
    {
        $eventExpr = 'COALESCE(t.waktu_diterima, t.updated_at, t.created_at)';

        $rows = DB::table('transfer_items as ti')
            ->join('transfers as t', 't.id', '=', 'ti.transfer_id')
            ->join('produk as p', 'p.id', '=', 'ti.produk_id')
            ->join('gudang as gt', 'gt.id', '=', 't.gudang_tujuan_id')
            ->leftJoin('gudang as ga', 'ga.id', '=', 't.gudang_asal_id')
            ->where('t.status', 'selesai')
            ->where('ti.qty_rusak', '>', 0)
            ->whereBetween(DB::raw($eventExpr), [
                $start->copy()->startOfDay()->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ])
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('t.gudang_tujuan_id', $gudangIds))
            ->orderByRaw("{$eventExpr} DESC")
            ->get([
                'ti.id as item_id',
                't.id as transfer_id',
                't.no_transaksi',
                't.jenis',
                'ti.produk_id',
                'p.sku',
                'p.nama as produk_nama',
                'p.satuan',
                't.gudang_tujuan_id as gudang_id',
                'gt.nama as gudang_nama',
                'ga.nama as gudang_asal_nama',
                'ti.qty_dikirim',
                'ti.qty_rusak',
                'ti.keterangan_rusak',
                DB::raw("{$eventExpr} as tanggal"),
            ]);

        $transferDetails = $rows->map(fn ($r) => (object) [
            'sumber' => 'transfer',
            'doc_key' => 'transfer:' . $r->transfer_id,
            'doc_id' => $r->transfer_id,
            'transfer_id' => $r->transfer_id,
            'no_dokumen' => $r->no_transaksi,
            'jenis' => $r->jenis,
            'jenis_label' => Transfer::JENIS_LABELS[$r->jenis] ?? $r->jenis,
            'produk_id' => (int) $r->produk_id,
            'sku' => $r->sku,
            'produk_nama' => $r->produk_nama,
            'satuan' => $r->satuan,
            'gudang_id' => (int) $r->gudang_id,
            'gudang_nama' => $r->gudang_nama,
            'asal_nama' => $r->gudang_asal_nama,
            'qty_dikirim' => (float) $r->qty_dikirim,
            'qty_rusak' => (float) $r->qty_rusak,
            'keterangan' => $r->keterangan_rusak,
            'tanggal' => (string) $r->tanggal,
        ]);

        $denominators = $this->barangRusakDenominators($gudangIds, $start, $end);

        return $transferDetails
            ->concat($this->barangRusakPurchasingRows($gudangIds, $start, $end))
            ->concat($this->barangRusakPenyesuaianRows($gudangIds, $start, $end))
            ->concat($this->barangRusakOpnameRows($gudangIds, $start, $end))
            ->concat($this->barangRusakRekonsiliasiRows($gudangIds, $start, $end))
            ->sortByDesc(fn ($d) => Carbon::parse($d->tanggal)->getTimestamp())
            ->groupBy(fn ($r) => $r->produk_id . '_' . $r->gudang_id)
            ->map(function (Collection $group, string $key) use ($denominators) {
                $first = $group->first();
                $totalRusak = (float) $group->sum('qty_rusak');
                // Pembagi dari semua dokumen periode (termasuk yang tanpa rusak); fallback ke dokumen rusak saja.
                // Bahan di-issue ke batch adalah barang yang sama dengan yang diterima, jadi tidak dijumlahkan
                // ke pembagi dokumen, dan satu batch hanya dihitung sekali walau disesuaikan berkali-kali.
                [$batchRows, $dokumenRows] = $group->partition(fn ($r) => $r->sumber === 'batch');
                $totalDikirim = max(
                    (float) ($denominators[$key] ?? 0),
                    (float) $dokumenRows->sum('qty_dikirim'),
                    (float) $batchRows->unique('doc_key')->sum('qty_dikirim'),
                );

                return (object) [
                    'total_dikirim' => $totalDikirim,
                    'loss_rate' => $totalDikirim > 0 ? round(($totalRusak / $totalDikirim) * 100, 2) : 0.0,
                    'produk_id' => (int) $first->produk_id,
                    'sku' => $first->sku,
                    'produk_nama' => $first->produk_nama,
                    'satuan' => $first->satuan,
                    'gudang_id' => (int) $first->gudang_id,
                    'gudang_nama' => $first->gudang_nama,
                    'total_rusak' => (float) $group->sum('qty_rusak'),
                    'jumlah_dokumen' => $group->pluck('doc_key')->unique()->count(),
                    'terakhir' => (string) $first->tanggal,
                    'details' => $group->values(),
                ];
            })
            ->sortByDesc('total_rusak')
            ->values();
    }

    /**
     * Total qty dikirim/dipesan per "produk_gudang" untuk semua dokumen selesai pada periode
     * (termasuk yang tanpa rusak), dipakai sebagai pembagi loss rate.
     *
     * @param  array<int>|null  $gudangIds
     * @return array<string, float>
     */
    private function barangRusakDenominators(?array $gudangIds, CarbonInterface $start, CarbonInterface $end): array
    {
        $range = [
            $start->copy()->startOfDay()->toDateTimeString(),
            $end->copy()->endOfDay()->toDateTimeString(),
        ];
        $totals = [];

        $trfEvent = 'COALESCE(t.waktu_diterima, t.updated_at, t.created_at)';
        $transfers = DB::table('transfer_items as ti')
            ->join('transfers as t', 't.id', '=', 'ti.transfer_id')
            ->where('t.status', 'selesai')
            ->whereBetween(DB::raw($trfEvent), $range)
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('t.gudang_tujuan_id', $gudangIds))
            ->groupBy('ti.produk_id', 't.gudang_tujuan_id')
            ->get([
                'ti.produk_id',
                't.gudang_tujuan_id as gudang_id',
                DB::raw('SUM(ti.qty_dikirim) as total'),
            ]);
        foreach ($transfers as $r) {
            $key = (int) $r->produk_id . '_' . (int) $r->gudang_id;
            $totals[$key] = ($totals[$key] ?? 0) + (float) $r->total;
        }

        $poEvent = 'COALESCE(bd.waktu_tiba, bd.created_at)';
        $totalExpr = $this->totalPenerimaanExpr();
        $purchasing = DB::table('barang_datang_items as bdi')
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->join('purchase_order_items as poi', 'poi.id', '=', 'bdi.po_item_id')
            ->leftJoinSub($this->lossPenerimaanSub(), 'loss', 'loss.bardat_item_id', '=', 'bdi.id')
            ->where('po.status', '!=', 'dibatalkan')
            ->whereBetween(DB::raw($poEvent), $range)
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('po.gudang_id', $gudangIds))
            ->groupBy('poi.produk_id', 'po.gudang_id')
            ->get([
                'poi.produk_id',
                'po.gudang_id',
                DB::raw("SUM({$totalExpr}) as total"),
            ]);
        foreach ($purchasing as $r) {
            $key = (int) $r->produk_id . '_' . (int) $r->gudang_id;
            $totals[$key] = ($totals[$key] ?? 0) + (float) $r->total;
        }

        return $totals;
    }

    /**
     * Total qty loss (rusak, susut, reject) per item Barang Datang yang punya rincian selisih.
     * Item dengan rincian tanpa loss tetap muncul dengan qty_loss 0.
     */
    private function lossPenerimaanSub(): Builder
    {
        $jenisLoss = BarangDatangRincian::JENIS_LOSS;
        $placeholder = implode(',', array_fill(0, count($jenisLoss), '?'));

        return DB::table('barang_datang_rincian')
            ->select('bardat_item_id')
            ->selectRaw("SUM(CASE WHEN jenis IN ({$placeholder}) THEN qty ELSE 0 END) as qty_loss", $jenisLoss)
            ->groupBy('bardat_item_id');
    }

    /**
     * Qty rusak per item penerimaan PO, dipakai bersama leftJoinSub lossPenerimaanSub() sebagai "loss".
     * Item dengan rincian: qty loss, hanya setelah diposting. Item tanpa rincian (data lama): selisih kurang.
     */
    private function rusakPenerimaanExpr(): string
    {
        return "CASE WHEN loss.bardat_item_id IS NOT NULL
                THEN (CASE WHEN bd.status_posting = 'diposting' THEN loss.qty_loss ELSE 0 END)
                WHEN bdi.selisih < 0 THEN ABS(bdi.selisih)
                ELSE 0 END";
    }

    /**
     * Pembagi loss rate per item penerimaan PO: yang terbesar antara qty PO dan barang baik ditambah
     * loss terposting. Dipakai bersama leftJoinSub lossPenerimaanSub() sebagai "loss".
     */
    private function totalPenerimaanExpr(): string
    {
        $datang = "(COALESCE(bdi.qty_diterima, bdi.qty_fisik, 0)
                + CASE WHEN bd.status_posting = 'diposting' THEN COALESCE(loss.qty_loss, 0) ELSE 0 END)";

        return "CASE WHEN poi.qty >= {$datang} THEN poi.qty ELSE {$datang} END";
    }

    /**
     * Keterangan barang rusak per item penerimaan yang punya rincian: hanya catatan rusak, susut, dan reject.
     * Item tanpa rincian (data lama) tidak ada di hasil.
     *
     * @return Collection<string, string>  kunci: id item Barang Datang
     */
    private function keteranganLossPenerimaan(Collection $bardatItemIds): Collection
    {
        $rincianService = app(RincianPenerimaanService::class);

        return BarangDatangRincian::query()
            ->whereIn('bardat_item_id', $bardatItemIds)
            ->whereIn('jenis', BarangDatangRincian::JENIS_LOSS)
            ->orderBy('id')
            ->get()
            ->groupBy('bardat_item_id')
            ->map(fn ($baris) => $rincianService->ringkasan($baris));
    }

    /**
     * Barang rusak, susut, dan reject pada penerimaan Purchase Order (Barang Datang), dicatat pada
     * gudang tujuan PO. Penerimaan lama tanpa rincian selisih memakai selisih kurang
     * (qty fisik diterima − qty PO, satuan dasar).
     *
     * @param  array<int>|null  $gudangIds
     * @return Collection<int, object>
     */
    private function barangRusakPurchasingRows(?array $gudangIds, CarbonInterface $start, CarbonInterface $end): Collection
    {
        $eventExpr = 'COALESCE(bd.waktu_tiba, bd.created_at)';
        $rusakExpr = $this->rusakPenerimaanExpr();

        $rows = DB::table('barang_datang_items as bdi')
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->join('purchase_order_items as poi', 'poi.id', '=', 'bdi.po_item_id')
            ->join('produk as p', 'p.id', '=', 'poi.produk_id')
            ->join('gudang as g', 'g.id', '=', 'po.gudang_id')
            ->leftJoin('supplier as s', 's.id', '=', 'po.supplier_id')
            ->leftJoinSub($this->lossPenerimaanSub(), 'loss', 'loss.bardat_item_id', '=', 'bdi.id')
            ->where('po.status', '!=', 'dibatalkan')
            ->whereRaw("{$rusakExpr} > 0")
            ->whereBetween(DB::raw($eventExpr), [
                $start->copy()->startOfDay()->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ])
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('po.gudang_id', $gudangIds))
            ->get([
                'po.id as po_id',
                'po.no_po',
                'poi.produk_id',
                'p.sku',
                'p.nama as produk_nama',
                'p.satuan',
                'po.gudang_id',
                'g.nama as gudang_nama',
                's.nama as supplier_nama',
                'poi.qty as qty_po',
                DB::raw("{$rusakExpr} as qty_rusak"),
                'bdi.id as bardat_item_id',
                'bdi.keterangan_selisih',
                DB::raw("{$eventExpr} as tanggal"),
            ]);

        $keterangan = $this->keteranganLossPenerimaan($rows->pluck('bardat_item_id'));

        return $rows->map(fn ($r) => (object) [
                'sumber' => 'purchasing',
                'doc_key' => 'po:' . $r->po_id,
                'doc_id' => $r->po_id,
                'transfer_id' => null,
                'no_dokumen' => $r->no_po,
                'jenis' => 'purchasing',
                'jenis_label' => 'Penerimaan PO',
                'produk_id' => (int) $r->produk_id,
                'sku' => $r->sku,
                'produk_nama' => $r->produk_nama,
                'satuan' => $r->satuan,
                'gudang_id' => (int) $r->gudang_id,
                'gudang_nama' => $r->gudang_nama,
                'asal_nama' => $r->supplier_nama ? 'Supplier ' . $r->supplier_nama : 'Supplier',
                'qty_dikirim' => (float) $r->qty_po,
                'qty_rusak' => (float) $r->qty_rusak,
                'keterangan' => $keterangan->get($r->bardat_item_id) ?? $r->keterangan_selisih,
                'tanggal' => (string) $r->tanggal,
            ]);
    }

    /**
     * Penyesuaian Bahan batch (alasan apa pun) beserta Request-nya. Penyesuaian yang Request-nya
     * ditolak atau dibatalkan tidak ikut.
     *
     * @param  array{0: CarbonInterface, 1: CarbonInterface}  $periode
     * @return Collection<int, object{audit: OperationalAudit, request: StockRequest}>
     */
    private function penyesuaianBahan(array $periode, ?string $batchId = null): Collection
    {
        $audits = OperationalAudit::query()
            ->where('event', 'adjust_bahan')
            ->where('auditable_type', BatchProduksi::class)
            ->when($batchId !== null, fn ($q) => $q->where('auditable_id', $batchId))
            ->whereBetween('created_at', [
                $periode[0]->copy()->startOfDay()->toDateTimeString(),
                $periode[1]->copy()->endOfDay()->toDateTimeString(),
            ])
            ->get()
            // request_id tersimpan di metadata JSON; disaring di PHP agar portabel PostgreSQL/SQLite.
            ->filter(fn ($a) => Str::isUuid($a->metadata['request_id'] ?? ''));

        if ($audits->isEmpty()) {
            return collect();
        }

        $requests = StockRequest::with('items.produk:id,sku,nama,satuan')
            ->whereIn('id', $audits->map(fn ($a) => $a->metadata['request_id'])->unique()->values())
            ->whereNotIn('status', ['ditolak', 'dibatalkan'])
            ->get()
            ->keyBy('id');

        return $audits
            ->map(fn ($a) => (object) ['audit' => $a, 'request' => $requests->get($a->metadata['request_id'])])
            ->filter(fn ($p) => $p->request !== null)
            ->values();
    }

    /**
     * Bahan loss yang dicatat lewat Penyesuaian Bahan / Request bahan tambahan pada batch Release.
     * Qty = tambahan bahan yang diisi; pembagi = qty bahan yang di-issue ke batch.
     *
     * @param  array<int>|null  $gudangIds
     * @return Collection<int, object>
     */
    private function barangRusakPenyesuaianRows(?array $gudangIds, CarbonInterface $start, CarbonInterface $end, ?string $batchId = null): Collection
    {
        $penyesuaian = $this->penyesuaianBahan([$start, $end], $batchId);
        if ($penyesuaian->isEmpty()) {
            return collect();
        }

        $batches = BatchProduksi::with(['gudangOperasional:id,nama', 'alokasi'])
            ->whereIn('id', $penyesuaian->map(fn ($p) => $p->audit->auditable_id)->unique()->values())
            ->whereNotNull('gudang_operasional_id')
            ->whereDoesntHave('opname', fn ($q) => $q->whereNotNull('qty_loss'))
            ->when($gudangIds !== null, fn ($q) => $q->whereIn('gudang_operasional_id', $gudangIds))
            ->get()
            ->keyBy('id');

        return $penyesuaian->flatMap(function ($p) use ($batches) {
            $batch = $batches->get($p->audit->auditable_id);
            if (! $batch) {
                return [];
            }

            $alasan = $p->audit->metadata['alasan'] ?? null;

            return $p->request->items->map(fn ($item) => $this->barisBahanHilang(
                $batch,
                $item->produk,
                $alasan,
                'Batch',
                (float) $batch->alokasi
                    ->where('bahan_id', $item->produk_id)
                    ->where('status', '!=', 'dibatalkan')
                    ->sum('qty_dialokasikan'),
                (float) $item->qty_diminta,
                trim(($p->audit->metadata['catatan'] ?? '').' · '.$p->request->no_request, ' ·'),
                $p->audit->created_at->toDateTimeString(),
            ));
        });
    }

    /**
     * Bahan loss yang ditemukan saat Opname Batch dan belum punya Request: pemakaian aktual dikurangi teoritis,
     * dikurangi seluruh bahan tambahan yang sudah diminta batch itu (bagian itu tampil lewat baris Penyesuaian).
     * Alasan apa pun ikut, termasuk baris tanpa alasan.
     *
     * @param  array<int>|null  $gudangIds
     * @return Collection<int, object>
     */
    private function barangRusakOpnameRows(?array $gudangIds, CarbonInterface $start, CarbonInterface $end, ?string $batchId = null): Collection
    {
        $opnames = StockOpname::with(['bahan:id,sku,nama,satuan', 'batch.gudangOperasional:id,nama'])
            ->whereNull('qty_loss')
            ->when($batchId !== null, fn ($q) => $q->where('batch_id', $batchId))
            ->whereColumn('pemakaian_aktual', '>', 'pemakaian_teoritis')
            // Baris lama belum punya tanggal temuan: pakai tanggal simpan.
            ->whereBetween(DB::raw('COALESCE(ditemukan_pada, created_at)'), [
                $start->copy()->startOfDay()->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ])
            ->whereHas('batch', fn ($q) => $q->whereNotNull('gudang_operasional_id')
                ->when($gudangIds !== null, fn ($w) => $w->whereIn('gudang_operasional_id', $gudangIds)))
            ->get();

        if ($opnames->isEmpty()) {
            return collect();
        }

        $bahanTambahan = app(BahanTambahanService::class);
        $sudahDiminta = [];
        foreach ($opnames->pluck('batch')->unique('id') as $batch) {
            $requests = StockRequest::with('items')
                ->whereIn('id', $bahanTambahan->requestIds($batch))
                ->whereNotIn('status', ['ditolak', 'dibatalkan'])
                ->get();
            foreach ($requests->flatMap->items as $item) {
                $key = $batch->id.'_'.$item->produk_id;
                $sudahDiminta[$key] = ($sudahDiminta[$key] ?? 0.0) + (float) $item->qty_diminta;
            }
        }

        return $opnames->map(function (StockOpname $o) use ($sudahDiminta) {
            $hilang = round($o->variance() - ($sudahDiminta[$o->batch_id.'_'.$o->bahan_id] ?? 0.0), 2);
            if ($hilang <= 0) {
                return null;
            }

            return $this->barisBahanHilang(
                $o->batch,
                $o->bahan,
                $o->alasan,
                'Opname Batch',
                (float) $o->pemakaian_teoritis,
                $hilang,
                $o->keterangan,
                ($o->ditemukan_pada ?? $o->created_at)->toDateTimeString(),
            );
        })->filter()->values();
    }

    /**
     * Loss dari rekonsiliasi bahan batch (kolom qty_loss), tercatat sejak disimpan.
     * Pembaginya total bahan batch itu: resep + loss (aturan BOM), atau resep + bahan tambahan diterima (baris lama).
     *
     * @param  array<int>|null  $gudangIds
     * @return Collection<int, object>
     */
    private function barangRusakRekonsiliasiRows(?array $gudangIds, CarbonInterface $start, CarbonInterface $end): Collection
    {
        $opnames = StockOpname::with(['bahan:id,sku,nama,satuan', 'batch.gudangOperasional:id,nama'])
            ->where('qty_loss', '>', 0)
            ->whereBetween(DB::raw('COALESCE(ditemukan_pada, created_at)'), [
                $start->copy()->startOfDay()->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ])
            ->whereHas('batch', fn ($q) => $q->whereNotNull('gudang_operasional_id')
                ->when($gudangIds !== null, fn ($w) => $w->whereIn('gudang_operasional_id', $gudangIds)))
            ->get();

        $bahanTambahan = app(BahanTambahanService::class);
        $diterima = $opnames->pluck('batch')->unique('id')
            ->mapWithKeys(fn (BatchProduksi $batch) => [$batch->id => $bahanTambahan->diterima($batch)]);

        return $opnames->map(fn (StockOpname $o) => $this->barisBahanHilang(
            $o->batch,
            $o->bahan,
            $o->alasan,
            'Rekonsiliasi Batch',
            (float) $o->pemakaian_teoritis + ($o->ikutBom() ? (float) $o->qty_loss : (float) ($diterima[$o->batch_id][$o->bahan_id] ?? 0)),
            (float) $o->qty_loss,
            $o->keterangan,
            ($o->ditemukan_pada ?? $o->created_at)->toDateTimeString(),
        ))->values();
    }

    /**
     * Loss yang saat ini tampil di Barang Rusak untuk batch yang belum direkonsiliasi. Dipakai sebagai isian awal
     * form rekonsiliasi, supaya menyimpannya tidak menghapus loss yang sudah tercatat.
     *
     * @return array<int, object{qty:float, alasan:?string, keterangan:?string}> keyed by bahan_id
     */
    public function lossTercatatBatch(BatchProduksi $batch): array
    {
        $awal = Carbon::create(2000);
        $akhir = now();

        return $this->barangRusakPenyesuaianRows(null, $awal, $akhir, $batch->id)
            ->concat($this->barangRusakOpnameRows(null, $awal, $akhir, $batch->id))
            ->groupBy('produk_id')
            ->map(fn (Collection $rows) => (object) [
                'qty' => (float) $rows->sum('qty_rusak'),
                'alasan' => $rows->pluck('jenis')->first(fn ($jenis) => isset(BahanTambahanService::ALASAN[$jenis])),
                'keterangan' => mb_substr($rows->pluck('keterangan')->filter()->unique()->implode(', '), 0, 255) ?: null,
            ])
            ->all();
    }

    private function barisBahanHilang(BatchProduksi $batch, ?Produk $bahan, ?string $alasan, string $sumber, float $diIssue, float $hilang, ?string $keterangan, string $tanggal): object
    {
        $label = (BahanTambahanService::ALASAN[$alasan] ?? 'Tanpa alasan')." ({$sumber})";

        return (object) [
            'sumber' => 'batch',
            'doc_key' => 'batch:'.$batch->id,
            'doc_id' => $batch->id,
            'transfer_id' => null,
            'no_dokumen' => $batch->no_batch,
            'jenis' => $alasan ?? 'tanpa_alasan',
            'jenis_label' => $label,
            'produk_id' => (int) $bahan?->id,
            'sku' => $bahan?->sku,
            'produk_nama' => $bahan?->nama,
            'satuan' => $bahan?->satuan,
            'gudang_id' => (int) $batch->gudang_operasional_id,
            'gudang_nama' => $batch->gudangOperasional?->nama,
            'asal_nama' => 'Proses produksi',
            'qty_dikirim' => $diIssue,
            'qty_rusak' => $hilang,
            'keterangan' => $keterangan,
            'tanggal' => $tanggal,
        ];
    }

    /**
     * Alias method untuk getMonthlyWarehouseDefectAnalytics untuk konsistensi pelaporan defect.
     */
    public function getMonthlyDefectAnalytics(int $year, ?int $month = null, ?int $gudangId = null): array
    {
        return $this->getMonthlyWarehouseDefectAnalytics($year, $month, $gudangId);
    }

    /**
     * Engine Kalkulasi & Rekapitulasi Barang Rusak Bulanan per Gudang — Khusus Transfer (TC-42, User Override).
     */
    public function getMonthlyWarehouseDefectAnalytics(int $year, ?int $month = null, ?int $gudangId = null): array
    {
        return $this->buildWarehouseDefectAnalytics($year, $month, $gudangId, false, false);
    }

    /**
     * Rekapitulasi Barang Rusak Gabungan untuk Dashboard: Transfer + Purchasing (PO) + Batch Produksi.
     */
    public function getCombinedMonthlyWarehouseDefectAnalytics(int $year, ?int $month = null, ?int $gudangId = null): array
    {
        return $this->buildWarehouseDefectAnalytics($year, $month, $gudangId, true, true);
    }

    /**
     * Daftar ringkas barang rusak terbaru dari Transfer, Purchasing (Barang Datang), dan Batch Produksi.
     *
     * @return Collection<int, object>
     */
    public function getRecentDefectLogs(int $limit = 5): Collection
    {
        $transferLogs = DB::table('transfer_items as ti')
            ->join('transfers as t', 't.id', '=', 'ti.transfer_id')
            ->join('produk as p', 'p.id', '=', 'ti.produk_id')
            ->leftJoin('gudang as g', 'g.id', '=', 't.gudang_tujuan_id')
            ->where('t.status', 'selesai')
            ->where('ti.qty_rusak', '>', 0)
            ->orderByRaw('COALESCE(t.waktu_diterima, t.updated_at, ti.updated_at, ti.created_at) DESC')
            ->limit($limit)
            ->select([
                't.id as doc_id',
                't.no_transaksi as nomor',
                'p.nama as produk_nama',
                'p.satuan as satuan',
                'g.nama as gudang_nama',
                'ti.qty_rusak as qty_rusak',
                'ti.keterangan_rusak as keterangan',
                DB::raw('COALESCE(t.waktu_diterima, t.updated_at, ti.updated_at, ti.created_at) as sort_at'),
            ])
            ->get()
            ->map(fn ($row) => $this->formatDefectLogItem(
                sourceBadge: 'Transfer',
                nomor: $row->nomor,
                produkNama: $row->produk_nama,
                satuan: $row->satuan,
                gudangNama: $row->gudang_nama,
                qtyRusak: (float) $row->qty_rusak,
                keterangan: $row->keterangan ?: 'Kerusakan fisik transfer',
                url: route('transfers.show', $row->doc_id),
                sortAt: $row->sort_at
            ));

        $rusakExpr = $this->rusakPenerimaanExpr();

        $purchasingRows = DB::table('barang_datang_items as bdi')
            ->join('barang_datang as bd', 'bd.id', '=', 'bdi.bardat_id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->join('purchase_order_items as poi', 'poi.id', '=', 'bdi.po_item_id')
            ->join('produk as p', 'p.id', '=', 'poi.produk_id')
            ->leftJoin('gudang as g', 'g.id', '=', 'po.gudang_id')
            ->leftJoinSub($this->lossPenerimaanSub(), 'loss', 'loss.bardat_item_id', '=', 'bdi.id')
            ->where('po.status', '!=', 'dibatalkan')
            ->whereRaw("{$rusakExpr} > 0")
            ->orderByRaw('COALESCE(bd.waktu_tiba, bd.created_at, bd.tanggal_terima) DESC')
            ->limit($limit)
            ->select([
                'po.id as doc_id',
                'po.no_po as nomor',
                'p.nama as produk_nama',
                'p.satuan as satuan',
                'g.nama as gudang_nama',
                DB::raw("{$rusakExpr} as qty_rusak"),
                'bdi.id as bardat_item_id',
                'bdi.keterangan_selisih as keterangan',
                DB::raw('COALESCE(bd.waktu_tiba, bd.created_at, bd.tanggal_terima) as sort_at'),
            ])
            ->get();

        $keteranganLoss = $this->keteranganLossPenerimaan($purchasingRows->pluck('bardat_item_id'));

        $purchasingLogs = $purchasingRows
            ->map(fn ($row) => $this->formatDefectLogItem(
                sourceBadge: 'Purchasing',
                nomor: $row->nomor,
                produkNama: $row->produk_nama,
                satuan: $row->satuan,
                gudangNama: $row->gudang_nama ?? 'Gudang PO',
                qtyRusak: (float) $row->qty_rusak,
                keterangan: $keteranganLoss->get($row->bardat_item_id) ?? ($row->keterangan ?: 'Selisih/rusak penerimaan PO'),
                url: route('purchasing.show', $row->doc_id),
                sortAt: $row->sort_at
            ));

        $batchLogs = DB::table('batch_produksi as bp')
            ->leftJoin('batch_produksi_outputs as bpo', 'bpo.batch_id', '=', 'bp.id')
            ->join('produk as p', function ($join) {
                $join->on('p.id', '=', DB::raw('COALESCE(bpo.produk_id, bp.produk_id)'));
            })
            ->leftJoin('gudang as g', function ($join) {
                $join->on('g.id', '=', DB::raw('COALESCE(bp.gudang_operasional_id, bp.gudang_tujuan_rencana_id)'));
            })
            ->where('bp.status', 'selesai')
            ->whereRaw('COALESCE(bpo.qty_rusak, bp.qty_rusak, 0) > 0')
            ->orderByRaw('COALESCE(bp.updated_at, bp.created_at, bp.tanggal) DESC')
            ->limit($limit)
            ->select([
                'bp.id as doc_id',
                'bp.no_batch as nomor',
                'p.nama as produk_nama',
                'p.satuan as satuan',
                'g.nama as gudang_nama',
                DB::raw('COALESCE(bpo.qty_rusak, bp.qty_rusak, 0) as qty_rusak'),
                'bpo.catatan as keterangan',
                DB::raw('COALESCE(bp.updated_at, bp.created_at, bp.tanggal) as sort_at'),
            ])
            ->get()
            ->map(fn ($row) => $this->formatDefectLogItem(
                sourceBadge: 'Batch',
                nomor: $row->nomor,
                produkNama: $row->produk_nama,
                satuan: $row->satuan,
                gudangNama: $row->gudang_nama ?? 'Lab Produksi',
                qtyRusak: (float) $row->qty_rusak,
                keterangan: $row->keterangan ?: 'Reject QC hasil produksi',
                url: route('batches.show', $row->doc_id),
                sortAt: $row->sort_at
            ));

        return $transferLogs
            ->concat($purchasingLogs)
            ->concat($batchLogs)
            ->sortByDesc('sort_ts')
            ->take($limit)
            ->values();
    }

    private function formatDefectLogItem(
        string $sourceBadge,
        string $nomor,
        ?string $produkNama,
        ?string $satuan,
        ?string $gudangNama,
        float $qtyRusak,
        string $keterangan,
        string $url,
        mixed $sortAt
    ): object {
        $ts = $sortAt ? Carbon::parse($sortAt)->getTimestamp() : 0;

        return (object) [
            'is_defect_log' => true,
            'source_badge' => $sourceBadge,
            'nomor' => $nomor,
            'produk_nama' => $produkNama ?? 'Item Rusak',
            'satuan' => $satuan ?? 'pcs',
            'gudang_nama' => $gudangNama ?? 'Gudang',
            'qty_rusak' => $qtyRusak,
            'keterangan' => $keterangan,
            'url' => $url,
            'sort_ts' => $ts,
        ];
    }

    private function buildWarehouseDefectAnalytics(
        int $year,
        ?int $month,
        ?int $gudangId,
        bool $includePurchasing,
        bool $includeBatches
    ): array {
        $entries = $this->fetchTransferDefectEntries($year, $gudangId);

        if ($includePurchasing) {
            $entries = $entries->concat($this->fetchPurchasingDefectEntries($year, $gudangId));
        }
        if ($includeBatches) {
            $entries = $entries->concat($this->fetchBatchDefectEntries($year, $gudangId));
        }

        // Lampirkan bulan integer sekali saja untuk menyederhanakan agregasi KPI & matriks
        $entries = $entries->map(function ($row) {
            $row->month_num = $row->event_at ? (int) Carbon::parse($row->event_at)->month : 1;
            $row->qty_total = (float) $row->qty_total;
            $row->qty_baik = (float) $row->qty_baik;
            $row->qty_rusak = (float) $row->qty_rusak;
            return $row;
        });

        $filtered = $month !== null
            ? $entries->filter(fn ($r) => $r->month_num === $month)
            : $entries;

        $totalRusak = (float) $filtered->sum('qty_rusak');
        $totalDikirim = (float) $filtered->sum('qty_total');
        $totalTransfer = $filtered->pluck('doc_key')->unique()->count();
        $transferTerdampak = $filtered->filter(fn ($r) => $r->qty_rusak > 0)->pluck('doc_key')->unique()->count();
        $lossRatePercent = $totalDikirim > 0 ? round(($totalRusak / $totalDikirim) * 100, 2) : 0.0;

        $bySource = [
            'transfer' => (float) $filtered->where('source', 'transfer')->sum('qty_rusak'),
            'purchasing' => (float) $filtered->where('source', 'purchasing')->sum('qty_rusak'),
            'batch' => (float) $filtered->where('source', 'batch')->sum('qty_rusak'),
        ];

        $topGudang = $filtered
            ->filter(fn ($r) => $r->qty_rusak > 0)
            ->groupBy('gudang_nama')
            ->map(fn ($group, $nama) => (object) ['nama' => $nama, 'total_rusak' => (float) $group->sum('qty_rusak')])
            ->sortByDesc('total_rusak')
            ->first();

        $warehousesQuery = Gudang::active()->orderBy('nama');
        if ($gudangId) {
            $warehousesQuery->where('id', $gudangId);
        }
        $allWarehouses = $warehousesQuery->get(['id', 'nama', 'kode']);

        $monthlyByWarehouse = [];
        foreach ($allWarehouses as $wh) {
            $whEntries = $entries->where('gudang_id', $wh->id);
            $months = array_fill(1, 12, 0.0);
            $totalTahunan = 0.0;

            foreach ($whEntries->groupBy('month_num') as $m => $group) {
                $val = (float) $group->sum('qty_rusak');
                $months[(int) $m] = $val;
                $totalTahunan += $val;
            }

            $skuList = $whEntries
                ->filter(fn ($r) => $r->qty_rusak > 0)
                ->groupBy(fn ($r) => $r->sku . '||' . $r->produk_nama)
                ->map(function ($group) {
                    $first = $group->first();
                    return [
                        'sku' => $first->sku,
                        'nama' => $first->produk_nama,
                        'qty_rusak' => (float) $group->sum('qty_rusak'),
                    ];
                })
                ->sortByDesc('qty_rusak')
                ->values()
                ->toArray();

            $monthlyByWarehouse[] = [
                'gudang_id' => $wh->id,
                'nama' => $wh->nama,
                'kode' => $wh->kode,
                'months' => $months,
                'total_tahunan' => $totalTahunan,
                'sku_rusak_list' => $skuList,
            ];
        }

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $entriesByMonth = $entries->groupBy('month_num');
        $monthlyMatrix = [];
        for ($m = 1; $m <= 12; $m++) {
            $mEntries = $entriesByMonth->get($m, collect());
            $mQtyKirim = (float) $mEntries->sum('qty_total');
            $mQtyBaik = (float) $mEntries->sum('qty_baik');
            $mQtyRusak = (float) $mEntries->sum('qty_rusak');
            $mTrfCount = $mEntries->pluck('doc_key')->unique()->count();
            $mRate = $mQtyKirim > 0 ? round(($mQtyRusak / $mQtyKirim) * 100, 2) : 0.0;

            $warehouses = $mEntries
                ->groupBy(fn ($r) => ($r->gudang_id ?? 'none') . '||' . $r->gudang_nama)
                ->map(function ($group) {
                    $first = $group->first();
                    return [
                        'gudang_id' => $first->gudang_id,
                        'gudang_nama' => $first->gudang_nama,
                        'qty_dikirim' => (float) $group->sum('qty_total'),
                        'qty_baik' => (float) $group->sum('qty_baik'),
                        'qty_rusak' => (float) $group->sum('qty_rusak'),
                    ];
                })
                ->values()
                ->toArray();

            $monthlyMatrix[] = [
                'month' => $m,
                'month_name' => $monthNames[$m],
                'transfers_count' => $mTrfCount,
                'qty_dikirim' => $mQtyKirim,
                'qty_baik' => $mQtyBaik,
                'qty_rusak' => $mQtyRusak,
                'loss_rate_percent' => $mRate,
                'warehouses' => $warehouses,
            ];
        }

        return [
            'year' => $year,
            'month' => $month,
            'summary' => [
                'total_transfers' => $totalTransfer,
                'total_transfer_count' => $totalTransfer,
                'total_qty_dikirim' => $totalDikirim,
                'total_dikirim_bulan_ini' => $totalDikirim,
                'total_qty_rusak' => $totalRusak,
                'total_rusak_bulan_ini' => $totalRusak,
                'loss_rate_percent' => $lossRatePercent,
                'transfer_terdampak_count' => $transferTerdampak,
                'gudang_tertinggi_nama' => $topGudang?->nama ?? '—',
                'gudang_tertinggi_qty' => (float) ($topGudang?->total_rusak ?? 0),
                'by_source' => $bySource,
            ],
            'monthly_matrix' => $monthlyMatrix,
            'monthly_by_warehouse' => $monthlyByWarehouse,
        ];
    }

    private function fetchTransferDefectEntries(int $year, ?int $gudangId): Collection
    {
        $receivedAtExpr = 'COALESCE(t.waktu_diterima, t.updated_at, t.created_at)';

        return DB::table('transfers as t')
            ->join('transfer_items as ti', 'ti.transfer_id', '=', 't.id')
            ->join('gudang as g', 'g.id', '=', 't.gudang_tujuan_id')
            ->join('produk as p', 'p.id', '=', 'ti.produk_id')
            ->where('t.status', 'selesai')
            ->whereYear(DB::raw($receivedAtExpr), $year)
            ->when($gudangId, fn ($q) => $q->where('t.gudang_tujuan_id', $gudangId))
            ->select([
                DB::raw("'transfer' as source"),
                't.id as doc_id',
                't.gudang_tujuan_id as gudang_id',
                'g.nama as gudang_nama',
                'p.sku',
                'p.nama as produk_nama',
                DB::raw("{$receivedAtExpr} as event_at"),
                'ti.qty_dikirim as qty_total',
                DB::raw('COALESCE(ti.qty_baik, ti.qty_diterima, 0) as qty_baik'),
                'ti.qty_rusak as qty_rusak',
            ])
            ->get()
            ->map(function ($row) {
                $row->doc_key = 'transfer:' . $row->doc_id;
                return $row;
            });
    }

    private function fetchPurchasingDefectEntries(int $year, ?int $gudangId): Collection
    {
        $eventExpr = 'COALESCE(bd.waktu_tiba, bd.tanggal_terima, bd.created_at)';
        $goodExpr = 'COALESCE(bdi.qty_diterima, bdi.qty_fisik, 0)';
        $totalExpr = $this->totalPenerimaanExpr();
        $rusakExpr = $this->rusakPenerimaanExpr();

        return DB::table('barang_datang as bd')
            ->join('barang_datang_items as bdi', 'bdi.bardat_id', '=', 'bd.id')
            ->join('purchase_orders as po', 'po.id', '=', 'bd.po_id')
            ->join('purchase_order_items as poi', 'poi.id', '=', 'bdi.po_item_id')
            ->join('produk as p', 'p.id', '=', 'poi.produk_id')
            ->leftJoin('gudang as g', 'g.id', '=', 'po.gudang_id')
            ->leftJoinSub($this->lossPenerimaanSub(), 'loss', 'loss.bardat_item_id', '=', 'bdi.id')
            ->where('po.status', '!=', 'dibatalkan')
            ->whereYear(DB::raw($eventExpr), $year)
            ->when($gudangId, fn ($q) => $q->where('po.gudang_id', $gudangId))
            ->select([
                DB::raw("'purchasing' as source"),
                'bd.id as doc_id',
                'po.gudang_id as gudang_id',
                DB::raw("COALESCE(g.nama, 'Gudang PO') as gudang_nama"),
                'p.sku',
                'p.nama as produk_nama',
                DB::raw("{$eventExpr} as event_at"),
                DB::raw("{$totalExpr} as qty_total"),
                DB::raw("{$goodExpr} as qty_baik"),
                DB::raw("{$rusakExpr} as qty_rusak"),
            ])
            ->get()
            ->map(function ($row) {
                $row->doc_key = 'purchasing:' . $row->doc_id;
                return $row;
            });
    }

    private function fetchBatchDefectEntries(int $year, ?int $gudangId): Collection
    {
        $eventExpr = 'COALESCE(bp.tanggal, bp.updated_at, bp.created_at)';
        $gudangExpr = 'COALESCE(bp.gudang_operasional_id, bp.gudang_tujuan_rencana_id)';
        $baikExpr = 'COALESCE(bpo.qty_baik, bp.qty_baik, 0)';
        $rusakExpr = 'COALESCE(bpo.qty_rusak, bp.qty_rusak, 0)';
        $totalExpr = "CASE WHEN ({$baikExpr} + {$rusakExpr}) > 0 THEN ({$baikExpr} + {$rusakExpr}) ELSE COALESCE(bpo.qty_rencana, bp.qty_rencana, 0) END";

        return DB::table('batch_produksi as bp')
            ->leftJoin('batch_produksi_outputs as bpo', 'bpo.batch_id', '=', 'bp.id')
            ->join('produk as p', function ($join) {
                $join->on('p.id', '=', DB::raw('COALESCE(bpo.produk_id, bp.produk_id)'));
            })
            ->leftJoin('gudang as g', function ($join) use ($gudangExpr) {
                $join->on('g.id', '=', DB::raw($gudangExpr));
            })
            ->where('bp.status', 'selesai')
            ->whereYear(DB::raw($eventExpr), $year)
            ->when($gudangId, fn ($q) => $q->whereRaw("{$gudangExpr} = ?", [$gudangId]))
            ->select([
                DB::raw("'batch' as source"),
                'bp.id as doc_id',
                DB::raw("{$gudangExpr} as gudang_id"),
                DB::raw("COALESCE(g.nama, 'Lab Produksi') as gudang_nama"),
                'p.sku',
                'p.nama as produk_nama',
                DB::raw("{$eventExpr} as event_at"),
                DB::raw("{$totalExpr} as qty_total"),
                DB::raw("{$baikExpr} as qty_baik"),
                DB::raw("{$rusakExpr} as qty_rusak"),
            ])
            ->get()
            ->map(function ($row) {
                $row->doc_key = 'batch:' . $row->doc_id;
                return $row;
            });
    }
}
