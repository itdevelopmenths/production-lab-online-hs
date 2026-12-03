<?php

namespace App\Http\Controllers;

use App\Helpers\NumberHelper;
use App\Models\Produk;
use App\Services\Authorization\LocationScopeService;
use App\Support\UiTableHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Menu "HPP Produk Jadi": daftar produk jadi dengan total sisa lapisan FIFO dan HPP Acuan
 * (rata-rata tertimbang sisa stok). Halaman detail ditambahkan di tugas berikutnya.
 */
class HppProdukJadiController extends Controller
{
    /** Toleransi qty (qty_sisa disimpan 4 desimal), sama dengan LapisanBiayaService. */
    private const EPS = 0.00005;

    public function __construct(
        private readonly LocationScopeService $locationScope,
    ) {
    }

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

    /** Placeholder sampai halaman detail dibangun. */
    public function show(Produk $produk): never
    {
        abort(404);
    }

    /** Placeholder sampai halaman detail dibangun. */
    public function masukData(Request $request, Produk $produk): never
    {
        abort(404);
    }

    /** Placeholder sampai halaman detail dibangun. */
    public function keluarData(Request $request, Produk $produk): never
    {
        abort(404);
    }

    /**
     * Satu query agregasi untuk seluruh halaman: sisa lapisan per produk (di gudang yang boleh diakses),
     * nilai tertimbang, dan jumlah batch ber-biaya tidak lengkap / estimasi yang masih punya sisa.
     *
     * @param  array<int>|null  $gudangIds  null = semua gudang
     * @return \Illuminate\Support\Collection<int, object{qty: float, nilai: float, peringatan: int}>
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
