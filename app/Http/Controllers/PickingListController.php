<?php

namespace App\Http\Controllers;

use App\Models\PickingList;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Services\Authorization\LocationScopeService;
use App\Services\Picking\PickingListService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PickingListController extends Controller
{
    public function __construct(
        private readonly PickingListService $picking,
        private readonly LocationScopeService $akses,
    ) {}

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

        if (! $picking->bisaDicetak()) {
            return back()->with('error', 'Tandai Siap Ambil dulu sebelum mencetak Picking List.');
        }

        $pdf = Pdf::loadView('pdf.picking-list', ['picking' => $picking] + $this->picking->dataCetak($picking))->setPaper('a4');
        $picking->increment('jumlah_cetak', 1, ['dicetak_pada' => now()]);

        return $pdf->stream('Picking-List-'.$picking->no_picking.'.pdf');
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
