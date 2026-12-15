<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Traits\ResolvesGudangOnlyUser;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PurchasingCetakController extends Controller
{
    use ResolvesGudangOnlyUser;

    /** Cetak PO sebagai PDF (memuat harga beli). Supplier impor memakai template USD. */
    public function __invoke(PurchaseOrder $purchaseOrder): Response
    {
        $this->authorize('purchasing.price.view');

        abort_if(
            $this->isGudangOnly(auth()->user()) && ! $purchaseOrder->isVisibleToGudang(),
            403,
            'Anda tidak memiliki akses ke PO ini pada tahap saat ini.'
        );

        $purchaseOrder->load(PurchaseOrder::relasiCetak());

        $alasan = $purchaseOrder->alasanTidakBisaCetakPo();
        abort_if($alasan !== null, 403, (string) $alasan);

        $view = $purchaseOrder->supplier->kategori === 'impor' ? 'pdf.po-impor' : 'pdf.po-lokal';

        return Pdf::loadView($view, ['po' => $purchaseOrder])
            ->setPaper('a4')
            ->stream(str_replace(['/', '\\'], '-', $purchaseOrder->no_po).'.pdf');
    }
}
