<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\LokasiRak;
use App\Support\Status\StatusBadge;
use App\Support\UiTableHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class GudangController extends Controller
{
    public function index()
    {
        $this->authorize('gudang.view');

        $parents = Gudang::active()->orderBy('nama')->pluck('nama', 'id');

        return view('gudang.index', compact('parents'));
    }

    public function data(): JsonResponse
    {
        $this->authorize('gudang.view');

        // Cek izin sekali per request, bukan per baris
        $canEdit = auth()->user()->can('gudang.edit');
        $canDelete = auth()->user()->can('gudang.delete');
        $canLokasi = auth()->user()->can('lokasi.kelola');

        $query = Gudang::query()->select('gudang.*')->with('parent:id,nama');

        return DataTables::eloquent($query)
            ->editColumn('nama', function ($g) {
                $html = '<span class="font-medium text-[#101828] dark:text-white">' . e($g->nama) . '</span>';
                if ($g->isPusat()) {
                    $html .= ' <span class="inline-flex items-center px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold bg-amber-100 dark:bg-amber-500/15 text-amber-800 dark:text-amber-400 border border-amber-300 dark:border-amber-500/30 ml-1">Pusat</span>';
                }
                return $html;
            })
            ->editColumn('tipe', function ($g) {
                $label = match ($g->tipe) {
                    'bahan_baku' => 'Bahan Baku',
                    'operasional' => 'Operasional',
                    'fulfillment', 'fulfillment_pusat', 'fulfillment_cabang' => 'Fulfillment',
                    default => ucwords(str_replace('_', ' ', $g->tipe)),
                };
                return '<span class="text-xs text-text-active">' . e($label) . '</span>';
            })
            ->addColumn('parent', fn ($g) => $g->parent?->nama ?? '-')
            ->editColumn('status', fn ($g) => StatusBadge::html('master', $g->status))
            ->addColumn('action', function ($g) use ($canEdit, $canDelete, $canLokasi) {
                $buttons = [];
                if ($canLokasi) {
                    $buttons[] = UiTableHelper::actionLink(route('gudang.lokasi.show', $g), 'Lokasi Rak', 'eye', 'default');
                }
                if ($canEdit) {
                    $buttons[] = UiTableHelper::actionLink(route('gudang.edit', $g), 'Edit', 'pencil', 'default');
                }
                if ($canDelete) {
                    $buttons[] = UiTableHelper::actionButton("hapus('" . e(route('gudang.destroy', $g)) . "')", 'Hapus', 'trash', 'danger');
                }

                return UiTableHelper::actionGroup($buttons);
            })
            ->rawColumns(['nama', 'tipe', 'status', 'action'])
            ->toJson();
    }

    public function create()
    {
        $this->authorize('gudang.create');
        $parents = Gudang::active()->orderBy('nama')->pluck('nama', 'id');

        return view('gudang.create', compact('parents'));
    }

    public function store(Request $request)
    {
        $this->authorize('gudang.create');
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            if ($data['is_pusat']) {
                $data['parent_gudang_id'] = null;
                // Pastikan hanya 1 pusat aktif per kategori tipe
                Gudang::where('tipe', $data['tipe'])->update(['is_pusat' => false]);
            }

            Gudang::create($data);
        });

        return redirect()->route('gudang.index')->with('success', 'Gudang berhasil ditambahkan.');
    }

    public function edit(Gudang $gudang)
    {
        $this->authorize('gudang.edit');
        $parents = Gudang::active()->where('id', '!=', $gudang->id)->orderBy('nama')->pluck('nama', 'id');

        return view('gudang.edit', compact('gudang', 'parents'));
    }

    public function update(Request $request, Gudang $gudang)
    {
        $this->authorize('gudang.edit');
        $data = $this->validated($request, $gudang->id);

        DB::transaction(function () use ($gudang, $data) {
            if ($data['is_pusat']) {
                $data['parent_gudang_id'] = null;
                // Jika diset sebagai pusat, lepas status pusat gudang lain pada tipe yang sama
                Gudang::where('tipe', $data['tipe'])
                    ->where('id', '!=', $gudang->id)
                    ->update(['is_pusat' => false]);
            }

            $gudang->update($data);
        });

        return redirect()->route('gudang.index')->with('success', 'Gudang berhasil diperbarui.');
    }

    public function destroy(Gudang $gudang): JsonResponse
    {
        $this->authorize('gudang.delete');

        if ($reason = $this->deletionBlocker($gudang)) {
            return response()->json([
                'message' => "Gudang '{$gudang->nama}' tidak dapat dihapus karena {$reason}. Nonaktifkan gudang jika sudah tidak dipakai.",
            ], 422);
        }

        DB::transaction(function () use ($gudang) {
            // Master lokasi tanpa riwayat boleh ikut terhapus bersama gudangnya.
            // Per model, bukan massal, supaya tiap lokasi tercatat di audit master data.
            LokasiRak::where('gudang_id', $gudang->id)->get()->each->delete();
            $gudang->delete();
        });

        return response()->json(['message' => 'Gudang berhasil dihapus.']);
    }

    /**
     * Seluruh FK ke gudang bersifat cascade/null-on-delete, jadi penghapusan
     * akan diam-diam menghapus stok, kartu stok, dan request/transfer terkait.
     * Blokir bila gudang sudah punya jejak transaksi.
     */
    private function deletionBlocker(Gudang $gudang): ?string
    {
        if ($gudang->children()->exists()) {
            return 'masih menjadi induk gudang lain';
        }

        $checks = [
            ['stok_lokasi', 'gudang_id', 'memiliki riwayat lokasi rak'],
            ['mutasi_lokasi', 'gudang_id', 'memiliki riwayat lokasi rak'],
            ['stok', 'gudang_id', 'masih memiliki data stok'],
            ['kartu_stok', 'gudang_id', 'memiliki riwayat kartu stok'],
            ['requests', 'gudang_asal_id', 'terikat pada request'],
            ['requests', 'gudang_tujuan_id', 'terikat pada request'],
            ['transfers', 'gudang_asal_id', 'terikat pada transfer'],
            ['transfers', 'gudang_tujuan_id', 'terikat pada transfer'],
            ['batch_produksi', 'gudang_operasional_id', 'terikat pada batch produksi'],
            ['batch_produksi', 'gudang_tujuan_rencana_id', 'terikat pada batch produksi'],
            ['purchase_orders', 'gudang_id', 'terikat pada Purchase Order'],
        ];

        foreach ($checks as [$table, $column, $reason]) {
            if (DB::table($table)->where($column, $gudang->id)->exists()) {
                return $reason;
            }
        }

        return null;
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('gudang', 'kode')->ignore($id)],
            'nama' => ['required', 'string', 'max:150'],
            'tipe' => ['required', Rule::in(Gudang::TIPE_ALL)],
            'parent_gudang_id' => ['nullable', 'exists:gudang,id'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'is_pusat' => ['sometimes', 'boolean'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'pic_nama' => ['nullable', 'string', 'max:100'],
            'pic_telepon' => ['nullable', 'string', 'max:30'],
            'jam_bongkar' => ['nullable', 'string', 'max:100'],
        ], [], [
            'kode' => 'Kode',
            'nama' => 'Nama',
            'tipe' => 'Tipe',
            'parent_gudang_id' => 'Gudang Induk',
            'alamat' => 'Alamat',
            'pic_nama' => 'Nama PIC',
            'pic_telepon' => 'Telepon PIC',
            'jam_bongkar' => 'Jam Bongkar',
        ]);

        $validated['is_pusat'] = $request->boolean('is_pusat');
        $validated['allow_negative_stock'] = $request->boolean('allow_negative_stock');

        if ($validated['allow_negative_stock'] && $id && Gudang::whereKey($id)->where('pakai_lokasi_rak', true)->exists()) {
            throw ValidationException::withMessages([
                'allow_negative_stock' => 'Gudang yang memakai lokasi rak tidak boleh mengizinkan stok negatif.',
            ]);
        }

        return $validated;
    }
}
