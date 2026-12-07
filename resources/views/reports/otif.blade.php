@php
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

    <x-card class="tbl-modern" title="Ranking Supplier" subtitle="Pilih supplier untuk melihat invoice dan bahan per PO" :noPadding="true">
        @if($ranking->isEmpty())
            <p class="p-6 text-sm text-center text-muted-foreground">Belum ada penerimaan PO pada periode ini.</p>
        @else
            <div tabindex="0" role="region" aria-label="Ranking performa supplier" class="overflow-x-auto">
                <table class="w-full text-xs text-left max-sm:block">
                    <caption class="sr-only">Ranking supplier berdasarkan OTIF</caption>
                    <thead class="bg-gray-50 dark:bg-gray-800/40 border-b border-border text-muted-foreground text-[10px] font-medium uppercase tracking-wider max-sm:sr-only">
                        <tr>
                            <th scope="col" class="py-2.5 px-3 w-10">#</th>
                            <th scope="col" class="py-2.5 px-3">Supplier</th>
                            <th scope="col" class="py-2.5 px-3 text-right">PO</th>
                            <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap">On Time</th>
                            <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap">In Full</th>
                            <th scope="col" class="py-2.5 px-3 text-right">OTIF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border max-sm:block">
                        @foreach($ranking as $baris)
                            {{-- Di ponsel: nama di baris pertama, tiga rate di bawahnya, agar OTIF tidak keluar layar. --}}
                            <tr class="max-sm:grid max-sm:grid-cols-[2.5rem_1fr_1fr_1fr] max-sm:py-2">
                                <td class="py-2.5 px-3 tabular-nums text-muted-foreground max-sm:row-span-2 max-sm:py-1">{{ $loop->iteration }}</td>
                                <th scope="row" class="py-2.5 px-3 text-left max-sm:col-span-3 max-sm:py-1">
                                    <a href="{{ route('reports.otif.supplier', ['supplier' => $baris['supplier_id'], 'dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()]) }}"
                                       class="inline-flex items-center gap-1.5 font-medium text-foreground underline-offset-2 hover:underline pointer-coarse:min-h-11">
                                        {{ $baris['supplier_nama'] }}
                                        <svg class="size-3 shrink-0 text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                                    </a>
                                    <span class="sm:hidden block font-normal text-muted-foreground">{{ $baris['jumlah_po'] }} PO</span>
                                </th>
                                <td class="py-2.5 px-3 text-right tabular-nums max-sm:hidden">{{ $baris['jumlah_po'] }}</td>
                                @foreach(['on_time' => 'On Time', 'in_full' => 'In Full', 'otif' => 'OTIF'] as $ukuran => $label)
                                    <td class="py-2.5 px-3 text-right tabular-nums sm:whitespace-nowrap max-sm:text-left max-sm:py-1">
                                        <span class="sm:hidden block text-[10px] uppercase tracking-wider text-muted-foreground" aria-hidden="true">{{ $label }}</span>
                                        @include('reports.partials.otif-rate', ['nilai' => $baris[$ukuran]])
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
