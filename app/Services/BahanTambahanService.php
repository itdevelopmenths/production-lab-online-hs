<?php

namespace App\Services;

use App\Helpers\NumberHelper;
use App\Models\BatchProduksi;
use App\Models\Produk;
use App\Models\StockRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bahan tambahan batch di tahap Release & Issue (penguapan, tumpah, dll.):
 * apa yang diminta, apa yang sudah diterima, dan apa yang masih mengunci penyelesaian batch.
 */
class BahanTambahanService
{
    public const ALASAN = [
        'penguapan' => 'Penguapan',
        'tumpah' => 'Tumpah',
        'susut' => 'Susut / selisih takar',
        'rusak' => 'Bahan rusak / tidak layak',
        'lainnya' => 'Lainnya',
    ];

    private const EPS = 0.0001;

    /**
     * Request bahan tambahan = flag `is_bahan_tambahan` atau tercatat di audit `adjust_bahan` batch (data lama).
     *
     * @return array<int,string>
     */
    public function requestIds(BatchProduksi $batch): array
    {
        $ids = StockRequest::query()
            ->where('referensi_batch_id', $batch->id)
            ->where('jenis', 'request_bahan')
            ->where('is_bahan_tambahan', true)
            ->pluck('id')
            ->all();

        foreach ($batch->operationalAudits()->where('event', 'adjust_bahan')->get() as $audit) {
            $id = $audit->metadata['request_id'] ?? null;
            if (is_string($id) && Str::isUuid($id)) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Qty baik bahan tambahan yang sudah diterima (transfer pemenuhan `selesai`).
     *
     * @return array<int,float> keyed by bahan_id
     */
    public function diterima(BatchProduksi $batch): array
    {
        $ids = $this->requestIds($batch);
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('transfers as t')
            ->join('transfer_items as ti', 'ti.transfer_id', '=', 't.id')
            ->whereIn('t.request_id', $ids)
            ->where('t.jenis', 'pemenuhan_request_bahan')
            ->where('t.status', 'selesai')
            ->groupBy('ti.produk_id')
            ->select('ti.produk_id', DB::raw('SUM(COALESCE(ti.qty_baik, ti.qty_diterima, 0)) as total'))
            ->get();

        return $rows->mapWithKeys(fn ($r) => [(int) $r->produk_id => (float) $r->total])->all();
    }

    /**
     * Qty yang sedang ditunggu: request tambahan yang belum ditutup dan belum punya penerimaan selesai.
     *
     * @return array<int,float> keyed by bahan_id
     */
    public function menunggu(BatchProduksi $batch): array
    {
        $ids = $this->requestIds($batch);
        if ($ids === []) {
            return [];
        }

        return StockRequest::with('items')
            ->whereIn('id', $ids)
            ->whereNotIn('status', ['selesai', 'ditolak', 'dibatalkan'])
            ->whereDoesntHave('transfers', fn ($q) => $q->where('status', 'selesai'))
            ->get()
            ->flatMap->items
            ->groupBy('produk_id')
            ->map(fn (Collection $items) => (float) $items->sum('qty_diminta'))
            ->all();
    }

    /**
     * Pemakaian aktual (opname) di atas resep.
     *
     * @return array<int,float> keyed by bahan_id
     */
    public function kelebihanOpname(BatchProduksi $batch): array
    {
        return $batch->opname()->get()
            ->mapWithKeys(fn ($op) => [(int) $op->bahan_id => round($op->variance(), 4)])
            ->filter(fn (float $lebih) => $lebih > self::EPS)
            ->all();
    }

    /**
     * Kekurangan opname yang belum diminta sama sekali (belum diterima dan belum ada request berjalan).
     *
     * @return array<int,float> keyed by bahan_id
     */
    public function perluDiminta(BatchProduksi $batch): array
    {
        $diterima = $this->diterima($batch);
        $menunggu = $this->menunggu($batch);

        return collect($this->kelebihanOpname($batch))
            ->map(fn (float $lebih, int $id) => round($lebih - ($diterima[$id] ?? 0) - ($menunggu[$id] ?? 0), 4))
            ->filter(fn (float $qty) => $qty > self::EPS)
            ->all();
    }

    /**
     * Alasan batch belum boleh diselesaikan, satu kalimat per bahan. Kosong = boleh selesai.
     *
     * @return array<int,string> keyed by bahan_id
     */
    public function belumTerpenuhi(BatchProduksi $batch): array
    {
        $menunggu = $this->menunggu($batch);
        $perlu = $this->perluDiminta($batch);
        $ids = array_unique(array_merge(array_keys($menunggu), array_keys($perlu)));
        if ($ids === []) {
            return [];
        }

        $bahan = Produk::whereIn('id', $ids)->get(['id', 'nama', 'satuan'])->keyBy('id');

        $hasil = [];
        foreach ($ids as $id) {
            $bagian = [];
            if (isset($menunggu[$id])) {
                $bagian[] = $this->qty($menunggu[$id], $bahan->get($id)).' menunggu pemenuhan request';
            }
            if (isset($perlu[$id])) {
                $bagian[] = $this->qty($perlu[$id], $bahan->get($id)).' belum diminta';
            }
            $hasil[$id] = ($bahan->get($id)?->nama ?? '-').': '.implode(', ', $bagian);
        }

        return $hasil;
    }

    /**
     * Rekap progres khusus bahan tambahan (batch Release): resepnya sudah di-issue, jadi tidak dibandingkan lagi.
     *
     * @return array<int, array{bahan_id:int, nama:string, sku:string, satuan:string, kebutuhan:float, diminta:float, diterima:float}>
     */
    public function rekap(BatchProduksi $batch): array
    {
        $diterima = $this->diterima($batch);
        $menunggu = $this->menunggu($batch);
        $perlu = $this->perluDiminta($batch);
        $ids = array_unique(array_merge(array_keys($diterima), array_keys($menunggu), array_keys($perlu)));
        if ($ids === []) {
            return [];
        }

        return Produk::whereIn('id', $ids)->orderBy('nama')->get(['id', 'nama', 'sku', 'satuan'])
            ->map(function (Produk $bahan) use ($diterima, $menunggu, $perlu) {
                $diminta = ($diterima[$bahan->id] ?? 0) + ($menunggu[$bahan->id] ?? 0);

                return [
                    'bahan_id' => (int) $bahan->id,
                    'nama' => $bahan->nama,
                    'sku' => $bahan->sku,
                    'satuan' => $bahan->satuan,
                    'kebutuhan' => (float) ($diminta + ($perlu[$bahan->id] ?? 0)),
                    'diminta' => (float) $diminta,
                    'diterima' => (float) ($diterima[$bahan->id] ?? 0),
                ];
            })
            ->all();
    }

    /**
     * Waktu penerimaan tambahan terakhir per bahan, untuk tahu apakah angka opname sudah ketinggalan.
     *
     * @return array<int,\Illuminate\Support\Carbon> keyed by bahan_id
     */
    public function terakhirDiterima(BatchProduksi $batch): array
    {
        $ids = $this->requestIds($batch);
        if ($ids === []) {
            return [];
        }

        return DB::table('transfers as t')
            ->join('transfer_items as ti', 'ti.transfer_id', '=', 't.id')
            ->whereIn('t.request_id', $ids)
            ->where('t.jenis', 'pemenuhan_request_bahan')
            ->where('t.status', 'selesai')
            ->whereNotNull('t.waktu_diterima')
            ->groupBy('ti.produk_id')
            ->select('ti.produk_id', DB::raw('MAX(t.waktu_diterima) as waktu'))
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->produk_id => Carbon::parse($r->waktu)])
            ->all();
    }

    /** Alasan penambahan terakhir yang tercatat (dipakai Request yang dibuat lewat form). */
    public function alasanTerakhir(BatchProduksi $batch): string
    {
        return $batch->operationalAudits()->whereIn('event', ['opname', 'adjust_bahan'])->get()
            ->map(fn ($a) => $a->metadata['alasan'] ?? null)
            ->first(fn ($alasan) => isset(self::ALASAN[$alasan])) ?? 'lainnya';
    }

    /**
     * Tandai request sebagai bahan tambahan dan catat di audit batch kenapa bahan ditambah.
     *
     * @param  array<int,string>  $catatanPerBahan  keyed by bahan_id (item request tidak menyimpan keterangan)
     */
    public function tandaiDanCatat(BatchProduksi $batch, StockRequest $request, string $alasan, string $catatan, string $sumber, array $catatanPerBahan = []): void
    {
        // Total yang sudah diminta sebelumnya, untuk angka "sebelum -> sesudah".
        $sebelumnya = StockRequest::with('items')
            ->whereIn('id', $this->requestIds($batch))
            ->whereKeyNot($request->id)
            ->whereNotIn('status', ['ditolak', 'dibatalkan'])
            ->get()
            ->flatMap->items
            ->groupBy('produk_id')
            ->map(fn (Collection $items) => (float) $items->sum('qty_diminta'));

        // Lewat query builder agar tidak menambah audit 'updated'.
        StockRequest::whereKey($request->id)->update(['is_bahan_tambahan' => true]);
        $request->forceFill(['is_bahan_tambahan' => true])->syncOriginalAttribute('is_bahan_tambahan');

        $items = $request->items()->with('produk:id,sku,nama,satuan')->get();
        $perubahan = [];
        foreach ($items->groupBy('produk_id') as $bahanId => $rows) {
            $bahan = $rows->first()->produk;
            $awal = (float) ($sebelumnya[$bahanId] ?? 0);
            $perubahan['Tambahan ' . ($bahan?->nama ?? '-') . ' (' . ($bahan?->sku ?? '-') . ')'] = [
                $this->qty($awal, $bahan),
                $this->qty($awal + (float) $rows->sum('qty_diminta'), $bahan),
            ];
        }

        $rincian = $items->map(fn ($it) => ($it->produk?->nama ?? '-') . ' +' . $this->qty((float) $it->qty_diminta, $it->produk)
            . (filled($catatanPerBahan[$it->produk_id] ?? null) ? " ({$catatanPerBahan[$it->produk_id]})" : ''))->implode(', ');
        $alasanLabel = self::ALASAN[$alasan] ?? ucfirst($alasan);

        $batch->recordAudit(
            event: 'adjust_bahan',
            actionTitle: "Penambahan bahan Batch {$batch->no_batch} karena {$alasanLabel}: Request {$request->no_request}",
            customChanges: $perubahan,
            metadata: [
                'request_id' => $request->id,
                'no_request' => $request->no_request,
                'alasan' => $alasan,
                'catatan' => $catatan,
                'sumber' => $sumber,
                'rincian' => $rincian,
                'total_bahan' => count($perubahan),
            ]
        );
    }

    /** Riwayat "kenapa bahan ditambah" untuk audit: nomor request, bahan, qty, alasan, catatan. */
    public function rincianAlasan(BatchProduksi $batch): string
    {
        $audits = $batch->operationalAudits()->where('event', 'adjust_bahan')->get()
            ->keyBy(fn ($a) => $a->metadata['request_id'] ?? '');

        return StockRequest::with('items.produk:id,nama,satuan')
            ->whereIn('id', $this->requestIds($batch))
            ->where('status', 'selesai')
            ->orderBy('no_request')
            ->get()
            ->map(function (StockRequest $request) use ($audits) {
                $meta = $audits->get($request->id)?->metadata ?? [];
                $alasan = self::ALASAN[$meta['alasan'] ?? ''] ?? 'Tanpa alasan tercatat';
                $items = $request->items
                    ->map(fn ($it) => ($it->produk?->nama ?? '-').' +'.$this->qty((float) $it->qty_diminta, $it->produk))
                    ->implode(', ');
                $catatan = filled($meta['catatan'] ?? null) ? ": {$meta['catatan']}" : '';

                return "{$request->no_request} {$items} ({$alasan}{$catatan})";
            })
            ->implode('; ');
    }

    private function qty(float $qty, ?Produk $bahan): string
    {
        return trim(NumberHelper::formatQty($qty).' '.($bahan?->satuan ?? ''));
    }
}
