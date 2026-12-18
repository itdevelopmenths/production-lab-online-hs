<?php

namespace App\Http\Controllers;

use App\Models\MasterDataAudit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class MasterDataAuditController extends Controller
{
    public function index(): View
    {
        return view('master-data-audit.index', [
            'entitas' => collect(MasterDataAudit::ENTITAS)->map(fn ($e) => $e[1]),
            'events' => MasterDataAudit::EVENT,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = MasterDataAudit::query()->latest('id');

        $entitas = MasterDataAudit::ENTITAS[$request->get('entitas')] ?? null;
        if ($entitas) {
            $query->where('auditable_type', $entitas[0]);
        }

        if (array_key_exists((string) $request->get('event'), MasterDataAudit::EVENT)) {
            $query->where('event', $request->get('event'));
        }

        if ($request->filled('date_start')) {
            $query->whereDate('created_at', '>=', $request->get('date_start'));
        }
        if ($request->filled('date_end')) {
            $query->whereDate('created_at', '<=', $request->get('date_end'));
        }

        return DataTables::eloquent($query)
            ->addColumn('waktu', fn ($a) => $a->created_at?->format('d/m/Y H:i:s') ?? '—')
            ->addColumn('entitas', fn ($a) => '<span class="text-xs font-medium text-text-active">'.e($a->entitas_label).'</span>')
            ->addColumn('item', fn ($a) => '<span class="text-xs font-semibold text-[#101828] dark:text-white">'.e(html_entity_decode((string) $a->item_name)).'</span>')
            ->addColumn('event_badge', fn ($a) => $a->event_badge)
            ->addColumn('rincian', fn ($a) => $a->formatted_diff)
            ->addColumn('pelaksana', fn ($a) => '<span class="text-xs font-medium text-text-active">'.e($a->user_name ?? 'Sistem').'</span>')
            ->addColumn('ip_address', fn ($a) => '<span class="tabular-nums text-text-muted text-[11px]">'.e($a->ip_address ?: '—').'</span>')
            ->filterColumn('item', fn ($q, $kw) => $q->where('item_name', 'like', "%{$kw}%"))
            ->filterColumn('pelaksana', fn ($q, $kw) => $q->where('user_name', 'like', "%{$kw}%"))
            ->rawColumns(['entitas', 'item', 'event_badge', 'rincian', 'pelaksana', 'ip_address'])
            ->toJson();
    }
}
