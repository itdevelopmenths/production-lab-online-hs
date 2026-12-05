{{-- Satu baris per jenis rincian. Butuh $po, $items (BarangDatangItem + rincian), $caption, $fmtQtyDisplay. --}}
<table class="w-full text-xs text-left">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead class="bg-gray-50 dark:bg-gray-800/40 border-b border-border text-muted-foreground text-[10px] font-medium uppercase tracking-wider">
        <tr>
            <th scope="col" class="py-2 px-3">Barang</th>
            <th scope="col" class="py-2 px-3 text-right whitespace-nowrap">Dipesan (PO)</th>
            <th scope="col" class="py-2 px-3">Jenis</th>
            <th scope="col" class="py-2 px-3 text-right">Qty</th>
            <th scope="col" class="py-2 px-3">Catatan</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-border bg-card">
        @foreach($items as $bItem)
            @php
                $poItem = $po->items->firstWhere('id', $bItem->po_item_id);
                $satuan = $poItem?->produk?->satuan ?? '';
                $barisJenis = $bItem->barisRincian();
            @endphp
            @foreach($barisJenis as $baris)
                <tr class="align-top">
                    @if($loop->first)
                        <th scope="rowgroup" rowspan="{{ $barisJenis->count() }}" class="py-2.5 px-3 font-medium text-foreground text-left">{{ $poItem?->produk?->nama ?? '—' }}</th>
                        <td rowspan="{{ $barisJenis->count() }}" class="py-2.5 px-3 text-right align-top! tabular-nums text-muted-foreground whitespace-nowrap">{{ $fmtQtyDisplay((float) ($poItem?->qty ?? 0)) }} {{ $satuan }}</td>
                    @endif
                    <td class="py-2.5 px-3 whitespace-nowrap">
                        <x-badge :variant="['sesuai' => 'success', 'rugi' => 'danger', 'untung' => 'warning'][$baris['kelompok']]" size="sm">{{ $baris['label'] }}</x-badge>
                    </td>
                    <td class="py-2.5 px-3 text-right tabular-nums font-medium text-foreground whitespace-nowrap">
                        {{ $fmtQtyDisplay($baris['qty']) }}
                        <span class="text-muted-foreground font-normal text-[10px]">{{ $satuan }}</span>
                    </td>
                    <td class="py-2.5 px-3 min-w-40 text-muted-foreground italic break-words">{{ $baris['catatan'] ?? '—' }}</td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table>
