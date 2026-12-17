<?php

namespace App\Services;

use App\Models\BatchProduksi;
use App\Models\PurchaseOrder;
use App\Models\StockRequest;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Authorization\LocationScopeService;
use App\Traits\ResolvesGudangOnlyUser;

/**
 * Angka badge sidebar: dokumen yang belum selesai, dibatasi sama seperti daftar modulnya.
 */
class SidebarCounterService
{
    use ResolvesGudangOnlyUser;

    public function __construct(private readonly LocationScopeService $locationScope) {}

    /** @return array{purchasing?: int, batches?: int, requests?: int, transfers?: int} */
    public function untuk(User $user): array
    {
        $gudangIds = $this->locationScope->getAccessibleWarehouseIds($user);
        $hitung = [];

        if ($user->can('purchasing.view')) {
            $hitung['purchasing'] = PurchaseOrder::belumSelesai()
                ->when($this->isGudangOnly($user), fn ($q) => $q->visibleToGudang())
                ->count();
        }

        if ($user->can('batch.view')) {
            $hitung['batches'] = BatchProduksi::belumSelesai()->count();
        }

        if ($user->can('request.view')) {
            $hitung['requests'] = StockRequest::belumSelesai()->terlihat($gudangIds, (int) $user->id)->count();
        }

        if ($user->can('transfer.view')) {
            $hitung['transfers'] = Transfer::belumSelesai()->terlihat($gudangIds)->count();
        }

        return $hitung;
    }
}
