@php
    use App\Helpers\NumberHelper;
    use Illuminate\Support\HtmlString;

    // Layout dan page-header mencetak judul apa adanya, jadi nama supplier di-escape di sini.
    $nama = e($supplier->nama);
    $periode = ['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()];
    $inputClass = 'h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white w-full sm:w-auto outline-none rounded-[6px]';
    // Di ponsel tiap bahan ditumpuk; label kolom ikut di dalam sel.
    $labelPonsel = 'sm:hidden block text-[10px] uppercase tracking-wider text-muted-foreground';
@endphp

<x-app-layout :title="new HtmlString($nama)">
    <x-page-header
        :title="new HtmlString($nama)"
        :subtitle="'Detail OTIF, penerimaan '.$dari->format('d/m/Y').' sampai '.$sampai->format('d/m/Y')"
        :breadcrumbs="['Laporan' => route('reports.index'), 'Performa Supplier (OTIF)' => route('reports.otif', $periode), $nama => null]"
        :backUrl="route('reports.otif', $periode)"
    />

    <form method="GET" action="{{ route('reports.otif.supplier', $supplier) }}" class="mb-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 sm:flex-none">
            <label for="filter-dari" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Terima dari</label>
            <input type="date" name="dari" id="filter-dari" value="{{ $periode['dari'] }}" class="{{ $inputClass }}">
        </div>
        <div class="flex-1 sm:flex-none">
            <label for="filter-sampai" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Sampai</label>
            <input type="date" name="sampai" id="filter-sampai" value="{{ $periode['sampai'] }}" class="{{ $inputClass }}">
        </div>
        <x-button type="submit" variant="primary" size="xs">Terapkan Filter</x-button>
        @error('sampai')
            <p class="w-full text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    </form>

    @if(! $ringkasan)
        <x-card>
            <p class="text-sm text-center text-muted-foreground">Belum ada penerimaan PO pada periode ini.</p>
        </x-card>
    @else
        <dl class="mb-6 grid grid-cols-2 sm:grid-cols-4 gap-px overflow-hidden rounded-[12px] border border-border bg-border">
            <div class="bg-card px-4 py-3">
                <dt class="text-xs text-muted-foreground">Jumlah PO</dt>
                <dd class="mt-0.5 text-lg font-semibold tabular-nums text-foreground">{{ $ringkasan['jumlah_po'] }}</dd>
            </div>
            @foreach(['on_time' => 'On Time', 'in_full' => 'In Full', 'otif' => 'OTIF'] as $ukuran => $label)
                <div class="bg-card px-4 py-3">
                    <dt class="text-xs text-muted-foreground">{{ $label }}</dt>
                    <dd class="mt-0.5 text-lg tabular-nums">
                        @include('reports.partials.otif-rate', ['nilai' => $ringkasan[$ukuran]])
                    </dd>
                </div>
            @endforeach
        </dl>

        <div class="space-y-4">
            @foreach($ringkasan['transaksi'] as $t)
                <x-card :noPadding="true">
                    <x-slot:header>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-foreground break-words">Invoice: {{ $t['po']->no_invoice ?: '—' }}</h2>
                            <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground tabular-nums">
                                <a href="{{ route('purchasing.show', $t['po']) }}" class="font-medium text-foreground underline underline-offset-2">{{ $t['po']->no_po }}</a>
                                <span>ETA {{ $t['po']->eta?->format('d/m/Y') ?? '—' }}</span>
                                <span>Terima {{ $t['tanggal_terima']->format('d/m/Y') }}</span>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            @if($t['on_time'] === null)
                                <x-badge variant="muted" size="sm">Tanpa ETA</x-badge>
                            @elseif($t['on_time'])
                                <x-badge variant="success" size="sm">Tepat Waktu</x-badge>
                            @else
                                <x-badge variant="danger" size="sm">Telat {{ $t['hari_telat'] }} hari</x-badge>
                            @endif
                            <x-badge :variant="$t['in_full'] ? 'success' : 'danger'" size="sm">{{ $t['in_full'] ? 'In Full' : 'Tidak In Full' }}</x-badge>
                        </div>
                    </x-slot:header>

                    <table class="w-full text-xs text-left max-sm:block">
                        <caption class="sr-only">Bahan pada {{ $t['po']->no_po }}</caption>
                        <thead class="bg-gray-50 dark:bg-gray-800/40 border-b border-border text-muted-foreground text-[10px] font-medium uppercase tracking-wider max-sm:sr-only">
                            <tr>
                                <th scope="col" class="py-2 px-5 w-1/4">Bahan</th>
                                <th scope="col" class="py-2 px-3 text-right">Dipesan</th>
                                <th scope="col" class="py-2 px-3 text-right whitespace-nowrap">Stok bertambah</th>
                                <th scope="col" class="py-2 px-5 w-1/2">Rincian selisih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border max-sm:block">
                            @foreach($t['items'] as $item)
                                <tr class="align-top max-sm:grid max-sm:grid-cols-2 max-sm:gap-y-2 max-sm:py-3">
                                    <th scope="row" class="py-2.5 px-5 font-medium text-foreground text-left align-top max-sm:col-span-2 max-sm:py-0">{{ $item['nama'] }}</th>
                                    <td class="py-2.5 px-3 sm:text-right align-top tabular-nums whitespace-nowrap max-sm:px-5 max-sm:py-0">
                                        <span class="{{ $labelPonsel }}" aria-hidden="true">Dipesan</span>
                                        {{ NumberHelper::formatQty($item['qty_po']) }} {{ $item['satuan'] }}
                                    </td>
                                    <td class="py-2.5 px-3 sm:text-right align-top tabular-nums whitespace-nowrap max-sm:py-0">
                                        <span class="{{ $labelPonsel }}" aria-hidden="true">Stok bertambah</span>
                                        {{ NumberHelper::formatQty($item['qty_stok']) }} {{ $item['satuan'] }}
                                    </td>
                                    <td class="py-2.5 px-5 align-top max-sm:col-span-2 max-sm:py-0 {{ $item['rincian'] ? '' : 'max-sm:hidden' }}">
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
                </x-card>
            @endforeach
        </div>
    @endif
</x-app-layout>
