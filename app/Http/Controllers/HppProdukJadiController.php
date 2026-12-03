<?php

namespace App\Http\Controllers;

use App\Helpers\NumberHelper;
use App\Models\Produk;
use App\Services\Authorization\LocationScopeService;
use App\Support\UiTableHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Yajra\DataTables\Facades\DataTables;

/**
 * Menu "HPP Produk Jadi": daftar produk jadi dengan total sisa lapisan FIFO dan HPP Acuan
 * (rata-rata tertimbang sisa stok), dan halaman detail riwayat produksi / keluar per produk.
 */
class HppProdukJadiController extends Controller
{
    /** Toleransi qty (qty_sisa disimpan 4 desimal), sama dengan LapisanBiayaService. */
    private const EPS = 0.00005;

    public function __construct(
        private readonly LocationScopeService $locationScope,
    ) {}

    public function index()
    {
        return view('stok.hpp-produk-jadi.index');
    }

    public function data(Request $request): JsonResponse
    {
        $allowedGudangIds = $this->locationScope->getAccessibleWarehouseIds($request->user());
        $agregat = $this->agregatLapisan($allowedGudangIds);

        $query = Produk::query()
            ->where('tipe', 'produk_jadi')
            ->where('is_active', true)
            ->select(['id', 'sku', 'nama', 'satuan'])
            ->orderBy('sku');

        return DataTables::eloquent($query)
            ->addColumn('total_stok', function (Produk $p) use ($agregat) {
                $qty = (float) ($agregat[$p->id]->qty ?? 0);

                return NumberHelper::formatQty($qty).' '.$p->satuan;
            })
            ->addColumn('hpp_acuan', function (Produk $p) use ($agregat) {
                $row = $agregat[$p->id] ?? null;
                $qty = (float) ($row->qty ?? 0);
                if ($qty <= self::EPS) {
                    return '—';
                }

                return 'Rp '.number_format(round((float) $row->nilai / $qty, 4), 2, ',', '.');
            })
            ->addColumn('peringatan', function (Produk $p) use ($agregat) {
                $jumlah = (int) ($agregat[$p->id]->peringatan ?? 0);

                return $jumlah > 0
                    ? UiTableHelper::statusPill($jumlah.' batch perlu dicek', 'pending')
                    : '—';
            })
            ->addColumn('action', function (Produk $p) {
                return UiTableHelper::actionGroup([
                    UiTableHelper::actionLink(route('stok.hpp-produk-jadi.show', $p->id), 'Detail', 'eye', 'default'),
                ]);
            })
            ->rawColumns(['peringatan', 'action'])
            ->toJson();
    }

    public function show(Request $request, Produk $produk)
    {
        $this->pastikanProdukJadi($produk);

        $allowedGudangIds = $this->locationScope->getAccessibleWarehouseIds($request->user());

        $query = DB::table('stok_lapisan as sl')
            ->leftJoin('batch_produksi as bp', 'bp.id', '=', 'sl.batch_id')
            ->where('sl.produk_id', $produk->id)
            ->where('sl.qty_sisa', '>', 0)
            ->selectRaw(
                'SUM(sl.qty_sisa) as qty,
                SUM(sl.qty_sisa * sl.hpp_satuan) as nilai,
                COUNT(DISTINCT CASE WHEN bp.biaya_lengkap = FALSE OR bp.biaya_estimasi = TRUE THEN sl.batch_id END) as peringatan'
            );
        if ($allowedGudangIds !== null) {
            $query->whereIn('sl.gudang_id', $allowedGudangIds);
        }
        $ringkas = $query->first();

        $totalStok = (float) ($ringkas->qty ?? 0);
        $hppAcuan = $totalStok > self::EPS
            ? 'Rp '.number_format((float) $ringkas->nilai / $totalStok, 2, ',', '.')
            : '—';

        return view('stok.hpp-produk-jadi.show', [
            'produk' => $produk,
            'totalStok' => NumberHelper::formatQty($totalStok).' '.$produk->satuan,
            'hppAcuan' => $hppAcuan,
            'jumlahPeringatan' => (int) ($ringkas->peringatan ?? 0),
        ]);
    }

    /**
     * Riwayat Produksi: satu baris per output batch Selesai ber-hpp_snapshot untuk produk ini,
     * ditambah satu baris per lapisan saldo awal / penyesuaian. `sisa` dan `gudang` hanya dari
     * gudang yang boleh diakses pengguna.
     */
    public function masukData(Request $request, Produk $produk): JsonResponse
    {
        $this->pastikanProdukJadi($produk);

        $allowedGudangIds = $this->locationScope->getAccessibleWarehouseIds($request->user());

        $lapisanQuery = DB::table('stok_lapisan as sl')
            ->join('gudang as g', 'g.id', '=', 'sl.gudang_id')
            ->where('sl.produk_id', $produk->id)
            ->select('sl.id', 'sl.gudang_id', 'sl.batch_id', 'sl.sumber', 'sl.tanggal_produksi', 'sl.qty_awal', 'sl.qty_sisa', 'sl.hpp_satuan', 'g.nama as gudang_nama')
            ->orderBy('sl.tanggal_produksi')
            ->orderBy('sl.id');
        $semuaLapisan = $lapisanQuery->get();
        $dapatDiakses = fn (object $l): bool => $allowedGudangIds === null
            || in_array((int) $l->gudang_id, $allowedGudangIds, true);

        $outputs = DB::table('batch_produksi_outputs as o')
            ->join('batch_produksi as bp', 'bp.id', '=', 'o.batch_id')
            ->where('o.produk_id', $produk->id)
            ->where('bp.status', 'selesai')
            ->whereNotNull('o.hpp_snapshot')
            ->select('o.id', 'o.batch_id', 'o.qty_baik', 'o.hpp_snapshot', 'bp.no_batch', 'bp.tanggal', 'bp.waktu_selesai', 'bp.biaya_lengkap', 'bp.biaya_estimasi')
            ->get();

        $rows = [];
        foreach ($outputs as $o) {
            $lapisanBatch = $semuaLapisan->where('batch_id', $o->batch_id);
            $tanggal = $lapisanBatch->min('tanggal_produksi')
                ?? ($o->waktu_selesai ? substr((string) $o->waktu_selesai, 0, 10) : substr((string) $o->tanggal, 0, 10));
            $sisaLapisan = $lapisanBatch->filter($dapatDiakses)->filter(fn ($l) => (float) $l->qty_sisa > self::EPS);

            $badges = '';
            if ($o->biaya_estimasi) {
                $badges .= ' '.UiTableHelper::statusPill('estimasi', 'pending');
            }
            if ($o->biaya_lengkap !== null && ! (bool) $o->biaya_lengkap) {
                $badges .= ' '.UiTableHelper::statusPill('biaya tidak lengkap', 'danger');
            }

            $rows[] = [
                'sort_tanggal' => $tanggal,
                'sort_id' => (string) $o->id,
                'tanggal_produksi' => $this->formatTanggal($tanggal),
                'kode_batch' => $this->linkBatch($o->batch_id, $o->no_batch).$badges,
                'stok_hasil' => NumberHelper::formatQty((float) $o->qty_baik),
                'sisa' => NumberHelper::formatQty((float) $sisaLapisan->sum('qty_sisa')),
                'hpp_snapshot' => $this->formatRupiah2((float) $o->hpp_snapshot),
                'gudang' => $this->daftarGudang($sisaLapisan),
            ];
        }

        foreach ($semuaLapisan as $l) {
            if (! in_array($l->sumber, ['saldo_awal', 'penyesuaian'], true) || ! $dapatDiakses($l)) {
                continue;
            }
            $sisa = collect([$l])->filter(fn ($x) => (float) $x->qty_sisa > self::EPS);
            $rows[] = [
                'sort_tanggal' => substr((string) $l->tanggal_produksi, 0, 10),
                'sort_id' => sprintf('%012d', $l->id),
                'tanggal_produksi' => $this->formatTanggal($l->tanggal_produksi),
                'kode_batch' => e($l->sumber === 'saldo_awal' ? 'Saldo awal' : 'Penyesuaian'),
                'stok_hasil' => NumberHelper::formatQty((float) $l->qty_awal),
                'sisa' => NumberHelper::formatQty((float) $l->qty_sisa),
                'hpp_snapshot' => $this->formatRupiah2((float) $l->hpp_satuan),
                'gudang' => $this->daftarGudang($sisa),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$a['sort_tanggal'], $a['sort_id']] <=> [$b['sort_tanggal'], $b['sort_id']]);

        return DataTables::of(collect($rows))
            ->rawColumns(['kode_batch', 'gudang'])
            ->toJson();
    }

    /**
     * Riwayat Keluar: pemakaian lapisan oleh mutasi keluar. Pemakaian yang sudah dipulihkan
     * (transfer dibatalkan) dan pemakaian tanpa lapisan (defisit) tidak ditampilkan.
     */
    public function keluarData(Request $request, Produk $produk): JsonResponse
    {
        $this->pastikanProdukJadi($produk);

        $allowedGudangIds = $this->locationScope->getAccessibleWarehouseIds($request->user());

        $query = DB::table('stok_lapisan_pemakaian as p')
            ->join('kartu_stok as k', 'k.id', '=', 'p.kartu_stok_id')
            ->join('stok_lapisan as sl', 'sl.id', '=', 'p.lapisan_id')
            ->join('gudang as g', 'g.id', '=', 'sl.gudang_id')
            ->leftJoin('batch_produksi as bp', 'bp.id', '=', 'sl.batch_id')
            ->whereNull('p.dipulihkan_pada')
            ->whereNotNull('p.lapisan_id')
            ->where('sl.produk_id', $produk->id)
            ->select([
                'p.id as pemakaian_id',
                'p.qty as qty_pakai',
                'p.hpp_satuan as hpp_pakai',
                'k.tanggal as kartu_tanggal',
                'k.referensi_tipe',
                'k.referensi_id',
                'sl.sumber',
                'sl.batch_id',
                'sl.tanggal_produksi',
                'sl.hpp_satuan as hpp_lapisan',
                'bp.no_batch',
                'g.nama as gudang_nama',
            ])
            ->orderByDesc('k.tanggal')
            ->orderByDesc('k.created_at')
            ->orderBy('p.id');

        if ($allowedGudangIds !== null) {
            $query->whereIn('sl.gudang_id', $allowedGudangIds);
        }

        return DataTables::query($query)
            ->addColumn('tanggal', fn ($r) => $this->formatTanggal($r->kartu_tanggal))
            ->addColumn('referensi', fn ($r) => $this->linkReferensi($r->referensi_tipe, $r->referensi_id))
            ->addColumn('qty', fn ($r) => NumberHelper::formatQty((float) $r->qty_pakai))
            ->addColumn('batch', function ($r) {
                $asal = $r->batch_id
                    ? $this->linkBatch($r->batch_id, $r->no_batch)
                    : e(match ($r->sumber) {
                        'saldo_awal' => 'Saldo awal',
                        'penyesuaian' => 'Penyesuaian',
                        default => 'Tanpa batch',
                    });

                return $asal.'<div class="text-[11px] text-text-muted">'.e($r->gudang_nama).'</div>';
            })
            ->addColumn('hpp_satuan', fn ($r) => $this->formatRupiah2((float) ($r->hpp_pakai ?? $r->hpp_lapisan)))
            ->addColumn('nilai', fn ($r) => $this->formatRupiah2(
                (float) $r->qty_pakai * (float) ($r->hpp_pakai ?? $r->hpp_lapisan)
            ))
            ->filter(fn () => null)
            ->rawColumns(['referensi', 'batch'])
            ->toJson();
    }

    private function pastikanProdukJadi(Produk $produk): void
    {
        abort_unless($produk->tipe === 'produk_jadi', 404);
    }

    /** Rupiah 2 desimal; pembulatan hanya di sini (sekali, di akhir). */
    private function formatRupiah2(float $nilai): string
    {
        return 'Rp '.number_format($nilai, 2, ',', '.');
    }

    private function formatTanggal(mixed $tanggal): string
    {
        return $tanggal ? Carbon::parse($tanggal)->format('d/m/Y') : '—';
    }

    private function linkBatch(?string $batchId, ?string $noBatch): string
    {
        $label = e($noBatch ?? '—');
        if (! $batchId || ! Route::has('batches.show')) {
            return $label;
        }

        return '<a href="'.e(route('batches.show', $batchId)).'" class="text-[#101828] dark:text-white hover:underline">'.$label.'</a>';
    }

    /** @param  Collection<int, object>  $lapisan */
    private function daftarGudang($lapisan): string
    {
        $nama = $lapisan->pluck('gudang_nama')->unique()->values();
        if ($nama->isEmpty()) {
            return '—';
        }

        return $nama->map(fn ($n) => e($n))->implode(', ');
    }

    /** Pola yang sama dengan StokController::formatReferenceLink. */
    private function linkReferensi(?string $tipe, string|int|null $id): string
    {
        if (! $tipe) {
            return '—';
        }
        $label = ucwords(str_replace('_', ' ', $tipe));
        $idShort = $id ? ' #'.substr((string) $id, 0, 8) : '';

        $url = null;
        if ($id) {
            if ($tipe === 'transfer' && Route::has('transfers.show')) {
                $url = route('transfers.show', $id);
            } elseif ($tipe === 'request_transfer' && Route::has('transfers.show')
                && DB::table('transfers')->where('id', $id)->exists()) {
                $url = route('transfers.show', $id);
            } elseif ($tipe === 'batch_produksi' && Route::has('batches.show')) {
                $url = route('batches.show', $id);
            }
        }

        $isi = e($label).'<span class="text-text-muted text-[11px] tabular-nums">'.e($idShort).'</span>';

        return $url
            ? '<a href="'.e($url).'" class="text-[#101828] dark:text-white hover:underline text-[13px]">'.$isi.'</a>'
            : '<div class="text-[13px]">'.$isi.'</div>';
    }

    /**
     * Satu query agregasi untuk seluruh halaman: sisa lapisan per produk (di gudang yang boleh diakses),
     * nilai tertimbang, dan jumlah batch ber-biaya tidak lengkap / estimasi yang masih punya sisa.
     *
     * @param  array<int>|null  $gudangIds  null = semua gudang
     * @return Collection<int, object{qty: float, nilai: float, peringatan: int}>
     */
    private function agregatLapisan(?array $gudangIds)
    {
        $query = DB::table('stok_lapisan as sl')
            ->leftJoin('batch_produksi as bp', 'bp.id', '=', 'sl.batch_id')
            ->where('sl.qty_sisa', '>', 0)
            ->groupBy('sl.produk_id')
            ->selectRaw(
                'sl.produk_id,
                SUM(sl.qty_sisa) as qty,
                SUM(sl.qty_sisa * sl.hpp_satuan) as nilai,
                COUNT(DISTINCT CASE WHEN bp.biaya_lengkap = FALSE OR bp.biaya_estimasi = TRUE THEN sl.batch_id END) as peringatan'
            );

        if ($gudangIds !== null) {
            $query->whereIn('sl.gudang_id', $gudangIds);
        }

        return $query->get()->keyBy('produk_id');
    }
}
