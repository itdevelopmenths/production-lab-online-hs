@php
    $inputClass = 'h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white w-full sm:w-auto outline-none rounded-[6px]';
@endphp

<x-app-layout title="Audit Master Data">
    <x-page-header
        title="Audit Master Data"
        subtitle="Riwayat siapa membuat, mengubah, dan menghapus data master, termasuk lokasi rak"
        :breadcrumbs="['Laporan' => null, 'Audit Master Data' => null]"
    />

    <form id="filter-audit" class="mb-6 bg-white dark:bg-gray-900 p-4 rounded-[12px] border border-[#E8E8E8] dark:border-gray-800 shadow-[0_1px_2px_rgba(0,0,0,0.04)] flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="filter-entitas" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Data master</label>
                <select id="filter-entitas" class="{{ $inputClass }} min-w-40 cursor-pointer">
                    <option value="">Semua data master</option>
                    @foreach ($entitas as $slug => $label)
                        <option value="{{ $slug }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-event" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Aksi</label>
                <select id="filter-event" class="{{ $inputClass }} min-w-32 cursor-pointer">
                    <option value="">Semua aksi</option>
                    @foreach ($events as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-dari" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Dari tanggal</label>
                <input type="date" id="filter-dari" class="{{ $inputClass }}">
            </div>
            <div>
                <label for="filter-sampai" class="block text-xs font-medium text-[#667085] dark:text-gray-400 mb-1">Sampai</label>
                <input type="date" id="filter-sampai" class="{{ $inputClass }}">
            </div>
        </div>
        <button type="reset" class="text-xs text-[#667085] dark:text-gray-400 hover:text-[#101828] dark:hover:text-white font-medium transition-colors">Reset Filter</button>
    </form>

    <x-card class="tbl-modern" title="Jejak Perubahan" subtitle="Terbaru di atas. Cari berdasarkan nama data atau pelaksana." :noPadding="true">
        <div tabindex="0" role="region" aria-label="Daftar audit master data" class="overflow-x-auto">
            <table id="tbl-audit-master" class="w-full text-sm">
                <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                    <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                        <th class="px-4 py-3 text-left w-36">Waktu</th>
                        <th class="px-4 py-3 text-left">Data master</th>
                        <th class="px-4 py-3 text-left">Nama / Kode</th>
                        <th class="px-4 py-3 text-center w-24">Aksi</th>
                        <th class="px-4 py-3 text-left">Rincian perubahan</th>
                        <th class="px-4 py-3 text-left w-36">Pelaksana</th>
                        <th class="px-4 py-3 text-left w-28">IP</th>
                    </tr>
                </thead>
            </table>
        </div>
    </x-card>

    @push('scripts')
    <script>
    $(function(){
        const tabel = $('#tbl-audit-master').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            order: [],
            ajax: {
                url: '{!! route("master-data-audit.data") !!}',
                data: d => {
                    d.entitas = $('#filter-entitas').val();
                    d.event = $('#filter-event').val();
                    d.date_start = $('#filter-dari').val();
                    d.date_end = $('#filter-sampai').val();
                }
            },
            columns: [
                { data: 'waktu', name: 'created_at', className: 'tabular-nums text-xs text-text-muted whitespace-nowrap align-top' },
                { data: 'entitas', name: 'auditable_type', className: 'align-top' },
                { data: 'item', name: 'item', className: 'align-top' },
                { data: 'event_badge', name: 'event', className: 'text-center align-top' },
                { data: 'rincian', orderable: false, searchable: false, className: 'text-xs leading-relaxed align-top' },
                { data: 'pelaksana', name: 'pelaksana', className: 'align-top' },
                { data: 'ip_address', name: 'ip_address', orderable: false, className: 'align-top' }
            ]
        });

        $('#filter-audit').on('change input', 'select, input', () => tabel.ajax.reload());
        $('#filter-audit').on('reset', () => setTimeout(() => tabel.ajax.reload(), 0));
    });
    </script>
    @endpush
</x-app-layout>
