@php
    $terisi = array_filter($filter);
    $pilih = 'h-9 border border-border bg-white dark:bg-gray-900 text-xs px-3 rounded-[6px]';
@endphp
<x-app-layout title="Riwayat Picking List">
    <x-page-header
        title="Riwayat Picking List"
        subtitle="Dokumen pengambilan barang rak per Transfer"
        :breadcrumbs="['Permintaan' => route('requests.index'), 'Picking List' => null]"
    >
        <x-slot:actions>
            <a href="{{ route('picking-list.export', $terisi) }}" class="text-sm font-medium underline underline-offset-4">Export CSV</a>
        </x-slot:actions>
    </x-page-header>

    @can('request.view')
        @include('picking-list._tab', ['aktif' => 'picking'])
    @endcan

    <form method="GET" action="{{ route('picking-list.index') }}" class="mb-4 flex flex-wrap items-end gap-3 text-xs">
        <label class="flex flex-col gap-1">Dari
            <input type="date" name="dari" value="{{ $filter['dari'] }}" class="{{ $pilih }}">
        </label>
        <label class="flex flex-col gap-1">Sampai
            <input type="date" name="sampai" value="{{ $filter['sampai'] }}" class="{{ $pilih }}">
        </label>
        <label class="flex flex-col gap-1">Status
            <select name="status" class="{{ $pilih }}">
                <option value="">Semua Status</option>
                @foreach (\App\Models\PickingList::STATUS as $kunci => $label)
                    <option value="{{ $kunci }}" @selected($filter['status'] === $kunci)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1">PIC
            <select name="pic" class="{{ $pilih }}">
                <option value="">Semua PIC</option>
                @foreach ($daftarPic as $id => $nama)
                    <option value="{{ $id }}" @selected($filter['pic'] === $id)>{{ $nama }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1">Kode Barang
            <input type="text" name="sku" value="{{ $filter['sku'] }}" placeholder="SKU" class="{{ $pilih }}">
        </label>
        <label class="flex items-center gap-2 h-9">
            <input type="checkbox" name="selisih" value="1" @checked($filter['selisih'])> Ada selisih
        </label>
        <x-button type="submit" variant="primary" size="sm">Terapkan</x-button>
        @if ($terisi)
            <a href="{{ route('picking-list.index') }}" class="underline h-9 flex items-center">Reset</a>
        @endif
    </form>

    <x-card class="tbl-modern" title="Picking List" :noPadding="true">
        <div tabindex="0" role="region" aria-label="Riwayat Picking List" class="overflow-x-auto">
            <table id="tbl-picking" class="w-full text-[13px]">
                <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                    <tr class="border-b border-border text-text-muted text-xs font-medium">
                        @foreach ($kolom as $judul)
                            <th class="px-4 py-2.5 text-left">{{ $judul }}</th>
                        @endforeach
                    </tr>
                </thead>
            </table>
        </div>
    </x-card>

    @push('scripts')
    <script>
    $(function(){
        $('#tbl-picking').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            ordering: false,
            searching: false,
            ajax: @js(route('picking-list.data', $terisi)),
            columns: @js(array_keys($kolom)).map(k => ({ data: k, orderable: false }))
        });
    });
    </script>
    @endpush
</x-app-layout>
