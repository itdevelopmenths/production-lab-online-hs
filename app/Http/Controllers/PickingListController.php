<?php

namespace App\Http\Controllers;

use App\Models\PickingList;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\User;
use App\Services\Authorization\LocationScopeService;
use App\Services\Lokasi\BacaCsv;
use App\Services\Picking\PickingListService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Status\StatusBadge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class PickingListController extends Controller
{
    /** Kolom layar dan export: kunci data => judul. */
    private const KOLOM = [
        'tanggal' => 'Tanggal', 'no_picking' => 'No. PL', 'no_transfer' => 'No. Transfer', 'no_request' => 'No. Request',
        'gudang' => 'Gudang Asal', 'pic' => 'PIC', 'status' => 'Status', 'selisih' => 'Selisih',
    ];

    public function __construct(
        private readonly PickingListService $picking,
        private readonly LocationScopeService $akses,
    ) {}

    public function index(Request $request): View
    {
        $filter = $this->filter($request);
        $pic = $this->terlihat($request)->whereNotNull('pic_user_id')->distinct()->pluck('pic_user_id');

        return view('picking-list.index', [
            'kolom' => self::KOLOM,
            'filter' => $filter,
            'daftarPic' => User::whereIn('id', $pic)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $table = DataTables::eloquent($this->kueri($request));

        foreach (array_keys(self::KOLOM) as $kunci) {
            $table->addColumn($kunci, fn (PickingList $pl) => $this->nilai($pl, $kunci));
        }

        return $table
            ->editColumn('status', fn (PickingList $pl) => StatusBadge::html('picking', $pl->status))
            ->editColumn('no_picking', fn (PickingList $pl) => '<a class="font-medium underline underline-offset-4" href="'.e(route('transfers.show', $pl->transfer_id)).'">'.e($pl->no_picking).'</a>')
            ->only(array_keys(self::KOLOM))
            ->rawColumns(['no_picking', 'status'])
            ->toJson();
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->kueri($request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            // Pemisah ';' agar Excel berbahasa Indonesia langsung membagi kolom.
            fputcsv($out, array_values(self::KOLOM), ';', '"', '');

            foreach ($query->get() as $pl) {
                fputcsv($out, array_map(fn (string $kunci) => BacaCsv::amankan($this->nilai($pl, $kunci)), array_keys(self::KOLOM)), ';', '"', '');
            }

            fclose($out);
        }, 'picking-list-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function buat(Transfer $transfer): RedirectResponse
    {
        $this->pastikanAkses($transfer);

        return $this->picking->buat($transfer)
            ? back()->with('success', 'Picking List dibuat.')
            : back()->with('error', 'Transfer ini tidak berisi barang yang dicatat di rak.');
    }

    public function pic(Request $request, Transfer $transfer): RedirectResponse
    {
        $this->pastikanAkses($transfer);
        $data = $request->validate(['pic_user_id' => 'nullable|integer']);

        $this->picking->pilihPic($this->milik($transfer), isset($data['pic_user_id']) ? (int) $data['pic_user_id'] : null);

        return back()->with('success', 'PIC disimpan.');
    }

    public function siapAmbil(Transfer $transfer): RedirectResponse
    {
        $this->pastikanAkses($transfer);
        $this->picking->siapAmbil($this->milik($transfer));

        return back()->with('success', 'Picking List Siap Ambil.');
    }

    public function item(Request $request, Transfer $transfer, TransferItem $item): RedirectResponse
    {
        abort_unless($item->transfer_id === $transfer->id, 404);
        $this->pastikanAkses($transfer);

        $data = $request->validate([
            'metode' => 'required|in:fifo,non_fifo',
            'ambil' => 'array',
            'ambil.*' => 'nullable|numeric|min:0',
            'alasan' => 'nullable|string|max:255',
        ]);

        if ($data['metode'] === 'non_fifo') {
            $this->authorize('picking.override');
            $this->picking->nonFifo($this->milik($transfer), $item, $data['ambil'] ?? [], (string) ($data['alasan'] ?? ''));
        } else {
            $this->picking->kembaliFifo($this->milik($transfer), $item);
        }

        return back()->with('success', 'Picking List diperbarui.');
    }

    public function qty(Request $request, Transfer $transfer): RedirectResponse
    {
        $this->pastikanAkses($transfer);
        $data = $request->validate([
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:0',
            'alasan' => 'nullable|string|max:255',
        ]);

        $this->picking->ubahQty($this->milik($transfer), $data['qty'], $data['alasan'] ?? null);

        return back()->with('success', 'Qty ambil disimpan.');
    }

    public function cetak(Transfer $transfer)
    {
        $this->pastikanAkses($transfer);
        $picking = $this->milik($transfer)->load(['transfer', 'stockRequest', 'pic']);

        if ($transfer->status === 'dibatalkan') {
            return back()->with('error', 'Transfer ini sudah dibatalkan; Picking List-nya tidak dapat dicetak.');
        }
        if (! $picking->bisaDicetak()) {
            return back()->with('error', 'Tandai Siap Ambil dulu sebelum mencetak Picking List.');
        }

        $pdf = Pdf::loadView('pdf.picking-list', ['picking' => $picking] + $this->picking->dataCetak($picking))->setPaper('a4');
        $picking->increment('jumlah_cetak', 1, ['dicetak_pada' => now()]);

        return $pdf->stream('Picking-List-'.$picking->no_picking.'.pdf');
    }

    /** Picking List di gudang yang boleh dilihat user. */
    private function terlihat(Request $request): Builder
    {
        $ids = $this->akses->getAccessibleWarehouseIds($request->user());

        return PickingList::query()->when($ids !== null, fn ($q) => $q->whereIn('gudang_id', $ids));
    }

    private function kueri(Request $request): Builder
    {
        $filter = $this->filter($request);

        return $this->terlihat($request)
            ->with(['transfer', 'stockRequest', 'gudang', 'pic'])
            ->withExists(['items as ada_selisih' => fn ($q) => $q->whereColumn('qty_ambil', '<', 'qty_rekomendasi')])
            ->when($filter['dari'], fn ($q, $tanggal) => $q->whereDate('created_at', '>=', $tanggal))
            ->when($filter['sampai'], fn ($q, $tanggal) => $q->whereDate('created_at', '<=', $tanggal))
            ->when($filter['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filter['pic'], fn ($q, $id) => $q->where('pic_user_id', $id))
            ->when($filter['sku'], fn ($q, $sku) => $q->whereHas('transfer.items.produk', fn ($q) => $q->whereRaw('LOWER(sku) LIKE ?', ['%'.mb_strtolower($sku).'%'])))
            ->when($filter['selisih'], fn ($q) => $q->whereHas('items', fn ($q) => $q->whereColumn('qty_ambil', '<', 'qty_rekomendasi')))
            ->latest('created_at')->orderByDesc('no_picking');
    }

    /** Nilai yang tidak sah dianggap kosong, supaya URL yang diketik salah tidak menjadi error database. */
    private function filter(Request $request): array
    {
        $tanggal = fn (string $kunci) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $request->query($kunci), $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[0] : null;
        $status = (string) $request->query('status');

        return [
            'dari' => $tanggal('dari'),
            'sampai' => $tanggal('sampai'),
            'status' => array_key_exists($status, PickingList::STATUS) ? $status : null,
            'pic' => $request->integer('pic') ?: null,
            'sku' => trim((string) $request->query('sku')) ?: null,
            'selisih' => $request->boolean('selisih') ? 1 : null,
        ];
    }

    /** Nilai satu sel, sama untuk layar dan export. */
    private function nilai(PickingList $pl, string $kunci): string
    {
        return match ($kunci) {
            'tanggal' => $pl->created_at->format('d/m/Y'),
            'no_picking' => $pl->no_picking,
            'no_transfer' => $pl->transfer->no_transfer,
            'no_request' => $pl->stockRequest?->no_request ?? '-',
            'gudang' => $pl->gudang?->nama ?? '-',
            'pic' => $pl->pic?->name ?? '-',
            'status' => PickingList::STATUS[$pl->status],
            'selisih' => $pl->ada_selisih ? 'Ada selisih' : '-',
        };
    }

    private function pastikanAkses(Transfer $transfer): void
    {
        abort_unless($this->akses->canAccessWarehouse(auth()->user(), (int) $transfer->gudang_asal_id), 403);
    }

    private function milik(Transfer $transfer): PickingList
    {
        return PickingList::where('transfer_id', $transfer->id)->firstOrFail();
    }
}
