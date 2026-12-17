<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Services\Authorization\LocationScopeService;
use App\Services\Lokasi\LokasiRakService;
use App\Support\Status\StatusBadge;
use App\Support\UiTableHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class LokasiRakController extends Controller
{
    public function __construct(private LokasiRakService $service, private LocationScopeService $scope) {}

    public function index(Request $request): View
    {
        $ids = $this->scope->getAccessibleWarehouseIds($request->user());
        $gudangs = Gudang::active()
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('nama')
            ->get(['id', 'nama', 'is_pusat', 'tipe', 'pakai_lokasi_rak']);

        $dipilih = $gudangs->firstWhere('id', $request->integer('gudang_id') ?: (int) old('gudang_id'))
            ?? $gudangs->firstWhere('pakai_lokasi_rak', true)
            ?? $gudangs->first(fn (Gudang $g) => $g->is_pusat && $g->tipe === 'bahan_baku')
            ?? $gudangs->first();

        return view('lokasi-rak.index', compact('gudangs', 'dipilih'));
    }

    public function data(Request $request): JsonResponse
    {
        $gudangId = $request->integer('gudang_id');
        $this->pastikanAkses($gudangId);

        $bolehEdit = auth()->user()->can('lokasi.master.edit');
        $bolehHapus = auth()->user()->can('lokasi.master.delete');

        $query = LokasiRak::query()
            ->select('lokasi_rak.*')
            ->where('gudang_id', $gudangId)
            ->withSum('lot', 'qty_sisa');

        return DataTables::eloquent($query)
            ->addColumn('tipe_label', fn (LokasiRak $l) => UiTableHelper::tag(ucfirst($l->tipe)))
            ->addColumn('isi', fn (LokasiRak $l) => (float) $l->lot_sum_qty_sisa > 0
                ? StatusBadge::html('master', 'terisi')
                : StatusBadge::html('master', 'kosong'))
            ->addColumn('aktif', fn (LokasiRak $l) => $l->is_active
                ? StatusBadge::html('master', 'aktif')
                : StatusBadge::html('master', 'nonaktif'))
            ->addColumn('action', function (LokasiRak $l) use ($bolehEdit, $bolehHapus) {
                if ($l->areaPenerimaan()) {
                    return UiTableHelper::actionGroup([]);
                }

                $detail = json_encode([
                    'id' => $l->id,
                    'url' => route('lokasi-rak.update', $l),
                    'rak' => $l->rak,
                    'level' => $l->level,
                    'bin' => $l->bin,
                    'is_active' => $l->is_active,
                    'keterangan' => $l->keterangan,
                ], JSON_THROW_ON_ERROR);

                $tombol = [];
                if ($bolehEdit) {
                    $tombol[] = UiTableHelper::actionButton("window.dispatchEvent(new CustomEvent('ubah-lokasi', {detail: {$detail}}))", 'Edit', 'pencil', 'default');
                }
                if ($bolehHapus) {
                    $tombol[] = UiTableHelper::actionButton("hapus('".route('lokasi-rak.destroy', $l)."')", 'Hapus', 'trash', 'danger');
                }

                return UiTableHelper::actionGroup($tombol);
            })
            ->rawColumns(['tipe_label', 'isi', 'aktif', 'action'])
            ->toJson();
    }

    public function store(Request $request): RedirectResponse
    {
        $gudangId = (int) $request->validate(['gudang_id' => ['required', 'exists:gudang,id']])['gudang_id'];
        $this->pastikanAkses($gudangId);

        $lokasi = $this->service->simpan($gudangId, $this->validated($request));

        return redirect()->route('lokasi-rak.index', ['gudang_id' => $gudangId])->with('success', "Lokasi {$lokasi->kode} berhasil ditambahkan.");
    }

    public function update(Request $request, LokasiRak $lokasi): RedirectResponse
    {
        $this->pastikanAkses($lokasi->gudang_id);

        $data = $this->validated($request) + ['is_active' => $request->boolean('is_active')];
        $lokasi = $this->service->simpan($lokasi->gudang_id, $data, $lokasi);

        return redirect()->route('lokasi-rak.index', ['gudang_id' => $lokasi->gudang_id])->with('success', "Lokasi {$lokasi->kode} berhasil diperbarui.");
    }

    public function destroy(LokasiRak $lokasi): JsonResponse
    {
        $this->pastikanAkses($lokasi->gudang_id);
        $this->service->hapus($lokasi);

        return response()->json(['message' => 'Lokasi berhasil dihapus.']);
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gudang_id' => ['required', 'exists:gudang,id'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ], [], ['file' => 'File CSV']);

        $this->pastikanAkses((int) $data['gudang_id']);
        $hasil = $this->service->importCsv((int) $data['gudang_id'], $request->file('file')->getRealPath());

        return redirect()->route('lokasi-rak.index', ['gudang_id' => $data['gudang_id']])
            ->with('success', "Import selesai: {$hasil['dibuat']} lokasi dibuat, {$hasil['dilewati']} sudah ada.");
    }

    private function pastikanAkses(int $gudangId): void
    {
        abort_unless($this->scope->canAccessWarehouse(auth()->user(), $gudangId), 403, 'Anda tidak memiliki akses ke gudang ini.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'rak' => ['required', 'string', 'max:10'],
            'level' => ['required', 'string', 'max:10'],
            'bin' => ['required', 'string', 'max:10'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [], ['rak' => 'Rak', 'level' => 'Level', 'bin' => 'Bin', 'keterangan' => 'Keterangan']);
    }
}
