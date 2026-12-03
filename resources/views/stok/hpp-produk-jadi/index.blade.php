<x-app-layout title="HPP Produk Jadi">
    <div>
        <x-page-header
            title="HPP Produk Jadi"
            subtitle="Total sisa stok dan HPP Acuan per produk jadi berdasarkan lapisan biaya FIFO."
            :breadcrumbs="['Stok & Mutasi' => null, 'HPP Produk Jadi' => null]"
        />

        <x-callout variant="info" title="Cara membaca HPP Acuan" class="mb-4">
            HPP Acuan adalah rata-rata tertimbang dari sisa stok (setiap lapisan dibobot dengan qty sisanya),
            dihitung dari gudang yang dapat Anda akses. Kolom Peringatan menunjukkan jumlah batch yang
            biayanya belum lengkap atau masih estimasi, serta lapisan tanpa batch yang belum memiliki HPP,
            selama masih memiliki sisa stok.
        </x-callout>

        <x-card class="tbl-modern" title="Daftar HPP Produk Jadi" subtitle="Satu baris per produk jadi aktif" :noPadding="true">
            <x-slot:icon>
                <svg class="size-5 text-[#111111] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
            <div tabindex="0" role="region" aria-label="Tabel HPP Produk Jadi" class="overflow-x-auto">
                <table id="tbl-hpp-produk-jadi" class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                        <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                            <th scope="col" class="px-4 py-3 text-left">SKU</th>
                            <th scope="col" class="px-4 py-3 text-left">Produk</th>
                            <th scope="col" class="px-4 py-3 text-right">Total Stok</th>
                            <th scope="col" class="px-4 py-3 text-right">HPP Acuan</th>
                            <th scope="col" class="px-4 py-3 text-center">Peringatan</th>
                            <th scope="col" class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </x-card>
    </div>

    @push('scripts')
    <script>
    $(function(){
        $('#tbl-hpp-produk-jadi').DataTable({
            processing: true,
            serverSide: true,
            ajax: { url: '{{ route("stok.hpp-produk-jadi.data") }}' },
            columns: [
                { data: 'sku', orderable: false, searchable: true },
                { data: 'nama', orderable: false, searchable: true },
                { data: 'total_stok', className: 'text-right tabular-nums font-medium text-[#101828] dark:text-white', orderable: false, searchable: false },
                { data: 'hpp_acuan', className: 'text-right tabular-nums', orderable: false, searchable: false },
                { data: 'peringatan', className: 'text-center', orderable: false, searchable: false },
                { data: 'action', className: 'text-center', orderable: false, searchable: false }
            ]
        });
    });
    </script>
    @endpush
</x-app-layout>
