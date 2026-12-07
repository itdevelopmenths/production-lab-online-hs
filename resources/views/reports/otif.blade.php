@php
    use App\Helpers\NumberHelper;

    $persen = fn (array $nilai) => $nilai['rate'] === null ? '—' : str_replace('.', ',', (string) $nilai['rate']).'%';
    $inputClass = 'h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white w-full sm:w-auto outline-none rounded-[6px]';
@endphp

<x-app-layout title="Performa Supplier (OTIF)">
    <x-page-header
        title="Performa Supplier (OTIF)"
        subtitle="Ranking supplier berdasarkan ketepatan waktu (On Time) dan kelengkapan (In Full) penerimaan PO yang sudah diposting"
        :breadcrumbs="['Laporan' => route('reports.index'), 'Performa Supplier (OTIF)' => null]"
        :backUrl="route('reports.index')"
    />

    <form method="GET" action="{{ route('reports.otif') }}" class="mb-6 bg-white dark:bg-gray-900 p-4 rounded-[12px] border border-[#E8E8E8] dark:border-gray-800 shadow-[0_1px_2px_rgba(0,0,0,0.04)] flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="filter-dari" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Terima dari</label>
                <input type="date" name="dari" id="filter-dari" value="{{ $dari->toDateString() }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="filter-sampai" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Sampai</label>
                <input type="date" name="sampai" id="filter-sampai" value="{{ $sampai->toDateString() }}" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="filter-supplier" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Mitra Supplier</label>
                <select name="supplier_id" id="filter-supplier" class="{{ $inputClass }} min-w-40 max-w-full cursor-pointer">
                    <option value="">— Semua Supplier —</option>
                    @foreach($suppliers as $sup)
                        <option value="{{ $sup->id }}" @selected($supplierId === $sup->id)>{{ $sup->nama }}</option>
                    @endforeach
                </select>
            </div>
            <x-button type="submit" variant="primary" size="xs">Terapkan Filter</x-button>
        </div>
        <a href="{{ route('reports.otif') }}" class="text-xs text-[#667085] dark:text-gray-400 hover:text-[#101828] dark:hover:text-white font-medium transition-colors">Reset Filter</a>
        @error('sampai')
            <p class="w-full text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    </form>

    <x-card class="tbl-modern" title="Ranking Supplier" subtitle="Klik nama supplier untuk melihat invoice dan bahan per PO" :noPadding="true">
        @if($ranking->isEmpty())
            <p class="p-6 text-sm text-center text-muted-foreground">Belum ada penerimaan PO pada periode ini.</p>
        @else
            <div tabindex="0" role="region" aria-label="Ranking performa supplier" class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <caption class="sr-only">Ranking supplier berdasarkan OTIF</caption>
                    <thead class="bg-gray-50 dark:bg-gray-800/40 border-b border-border text-muted-foreground text-[10px] font-medium uppercase tracking-wider">
                        <tr>
                            <th scope="col" class="py-2.5 px-3 w-10">#</th>
                            <th scope="col" class="py-2.5 px-3">Supplier</th>
                            <th scope="col" class="py-2.5 px-3 text-right">PO</th>
                            <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap">On Time</th>
                            <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap">In Full</th>
                            <th scope="col" class="py-2.5 px-3 text-right">OTIF</th>
                        </tr>
                    </thead>
                    @foreach($ranking as $baris)
                        <tbody x-data="{ buka: false }" class="border-b border-border">
                            <tr>
                                <td class="py-2.5 px-3 tabular-nums text-muted-foreground">{{ $loop->iteration }}</td>
                                <th scope="row" class="py-2.5 px-3 text-left">
                                    <button type="button" class="inline-flex items-center gap-1.5 font-medium text-foreground hover:underline cursor-pointer text-left"
                                            x-on:click="buka = ! buka" x-bind:aria-expanded="buka" aria-expanded="false">
                                        <svg class="size-3 shrink-0 transition-transform" x-bind:class="buka && 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                        {{ $baris['supplier_nama'] }}
                                    </button>
                                </th>
                                <td class="py-2.5 px-3 text-right tabular-nums">{{ $baris['jumlah_po'] }}</td>
                                @foreach(['on_time', 'in_full', 'otif'] as $ukuran)
                                    <td class="py-2.5 px-3 text-right tabular-nums whitespace-nowrap">
                                        <span class="font-semibold text-foreground">{{ $persen($baris[$ukuran]) }}</span>
                                        @if($baris[$ukuran]['rate'] !== null)
                                            <span class="text-muted-foreground">({{ $baris[$ukuran]['memenuhi'] }}/{{ $baris[$ukuran]['dinilai'] }})</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                            <tr x-show="buka" x-cloak>
                                <td colspan="6" class="p-3 bg-gray-50 dark:bg-gray-800/30">
                                    {{-- Di ponsel panel detail selebar layar dan diam saat tabel ranking digeser. --}}
                                    <div class="space-y-3 max-sm:sticky max-sm:left-3 max-sm:w-[calc(100vw-3.75rem)]">
                                        @foreach($baris['transaksi'] as $t)
                                            <div class="rounded-lg border border-border bg-card overflow-hidden">
                                                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 border-b border-border">
                                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                        <span class="font-medium text-foreground">Invoice: {{ $t['po']->no_invoice ?: '—' }}</span>
                                                        <a href="{{ route('purchasing.show', $t['po']) }}" class="font-medium underline text-foreground">{{ $t['po']->no_po }}</a>
                                                        <span class="text-muted-foreground">ETA {{ $t['po']->eta?->format('d/m/Y') ?? '—' }}</span>
                                                        <span class="text-muted-foreground">Terima {{ $t['tanggal_terima']->format('d/m/Y') }}</span>
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        @if($t['on_time'] === null)
                                                            <x-badge variant="muted" size="sm">Tanpa ETA</x-badge>
                                                        @elseif($t['on_time'])
                                                            <x-badge variant="success" size="sm">Tepat Waktu</x-badge>
                                                        @else
                                                            <x-badge variant="danger" size="sm">Telat {{ $t['hari_telat'] }} hari</x-badge>
                                                        @endif
                                                        <x-badge :variant="$t['in_full'] ? 'success' : 'danger'" size="sm">{{ $t['in_full'] ? 'In Full' : 'Tidak In Full' }}</x-badge>
                                                    </div>
                                                </div>
                                                <div class="overflow-x-auto">
                                                    <table class="w-full text-xs text-left">
                                                        <caption class="sr-only">Bahan pada {{ $t['po']->no_po }}</caption>
                                                        <thead class="text-muted-foreground text-[10px] font-medium uppercase tracking-wider">
                                                            <tr>
                                                                <th scope="col" class="py-2 px-3">Bahan</th>
                                                                <th scope="col" class="py-2 px-3 text-right">Dipesan</th>
                                                                <th scope="col" class="py-2 px-3 text-right whitespace-nowrap">Stok bertambah</th>
                                                                <th scope="col" class="py-2 px-3">Rincian selisih</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-border border-t border-border">
                                                            @foreach($t['items'] as $item)
                                                                <tr class="align-top">
                                                                    <th scope="row" class="py-2 px-3 font-medium text-foreground text-left align-top!">{{ $item['nama'] }}</th>
                                                                    <td class="py-2 px-3 text-right align-top! tabular-nums whitespace-nowrap">{{ NumberHelper::formatQty($item['qty_po']) }} {{ $item['satuan'] }}</td>
                                                                    <td class="py-2 px-3 text-right align-top! tabular-nums whitespace-nowrap">{{ NumberHelper::formatQty($item['qty_stok']) }} {{ $item['satuan'] }}</td>
                                                                    <td class="py-2 px-3 min-w-52">
                                                                        @forelse($item['rincian'] as $r)
                                                                            <div class="flex flex-wrap items-center gap-1.5 py-0.5">
                                                                                <x-badge :variant="$r['kelompok'] === 'rugi' ? 'danger' : 'warning'" size="sm">{{ $r['label'] }}</x-badge>
                                                                                <span class="tabular-nums font-medium text-foreground">{{ NumberHelper::formatQty($r['qty']) }} {{ $item['satuan'] }}</span>
                                                                                @if($r['catatan'])
                                                                                    <span class="text-muted-foreground italic break-words">{{ $r['catatan'] }}</span>
                                                                                @endif
                                                                            </div>
                                                                        @empty
                                                                            <span class="text-muted-foreground">—</span>
                                                                        @endforelse
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
