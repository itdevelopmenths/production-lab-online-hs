<x-app-layout title="Detail HPP Produk Jadi">
    <div>
        <x-page-header
            :title="e($produk->nama)"
            :subtitle="'SKU '.e($produk->sku).' · Riwayat produksi, sisa lapisan, dan pemakaian FIFO.'"
            :breadcrumbs="['HPP Produk Jadi' => route('stok.hpp-produk-jadi.index'), e($produk->nama) => null]"
            :backUrl="route('stok.hpp-produk-jadi.index')"
        />

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
            <x-info-tile label="Total Stok">
                <p class="text-xl font-semibold tabular-nums text-[#101828] dark:text-white">{{ $totalStok }}</p>
            </x-info-tile>
            <x-info-tile label="HPP Acuan">
                <p class="text-xl font-semibold tabular-nums text-[#101828] dark:text-white">{{ $hppAcuan }}</p>
            </x-info-tile>
            <x-info-tile label="Peringatan" :tone="$jumlahPeringatan > 0 ? 'danger' : 'default'">
                <p class="text-xl font-semibold tabular-nums text-[#101828] dark:text-white">
                    {{ $jumlahPeringatan > 0 ? $jumlahPeringatan.' batch perlu dicek' : '—' }}
                </p>
            </x-info-tile>
        </div>

        @if ($jumlahPeringatan > 0)
            <x-callout variant="warning" title="Ada batch dengan biaya belum pasti" class="mb-4">
                Batch bertanda "estimasi" memakai harga bahan perkiraan, sedangkan "biaya tidak lengkap" berarti
                sebagian bahan belum memiliki harga. HPP Acuan dapat berubah setelah biaya dilengkapi.
            </x-callout>
        @endif

        <x-card class="tbl-modern mb-4" title="Riwayat Produksi" subtitle="Satu baris per batch selesai, saldo awal, atau penyesuaian" :noPadding="true">
            <div tabindex="0" role="region" aria-label="Tabel Riwayat Produksi" class="overflow-x-auto">
                <table id="tbl-riwayat-produksi" class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                        <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                            <th scope="col" class="px-4 py-3 text-left">Tanggal Produksi</th>
                            <th scope="col" class="px-4 py-3 text-left">Kode Batch</th>
                            <th scope="col" class="px-4 py-3 text-right">Stok Hasil</th>
                            <th scope="col" class="px-4 py-3 text-right">Sisa</th>
                            <th scope="col" class="px-4 py-3 text-right">HPP Snapshot</th>
                            <th scope="col" class="px-4 py-3 text-left">Gudang</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </x-card>

        <x-card class="tbl-modern" title="Riwayat Keluar" subtitle="Pemakaian lapisan secara FIFO oleh mutasi keluar dan transfer" :noPadding="true">
            <div tabindex="0" role="region" aria-label="Tabel Riwayat Keluar" class="overflow-x-auto">
                <table id="tbl-riwayat-keluar" class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                        <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                            <th scope="col" class="px-4 py-3 text-left">Tanggal</th>
                            <th scope="col" class="px-4 py-3 text-left">Referensi</th>
                            <th scope="col" class="px-4 py-3 text-right">Qty</th>
                            <th scope="col" class="px-4 py-3 text-left">Batch / Asal Lapisan</th>
                            <th scope="col" class="px-4 py-3 text-right">HPP Satuan</th>
                            <th scope="col" class="px-4 py-3 text-right">Nilai</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </x-card>
    </div>

    @push('scripts')
    <script>
    $(function(){
        $('#tbl-riwayat-produksi').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ordering: false,
            ajax: { url: '{{ route("stok.hpp-produk-jadi.masuk-data", $produk->id) }}' },
            columns: [
                { data: 'tanggal_produksi', className: 'tabular-nums' },
                { data: 'kode_batch' },
                { data: 'stok_hasil', className: 'text-right tabular-nums' },
                { data: 'sisa', className: 'text-right tabular-nums font-medium text-[#101828] dark:text-white' },
                { data: 'hpp_snapshot', className: 'text-right tabular-nums' },
                { data: 'gudang' }
            ]
        });

        $('#tbl-riwayat-keluar').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ordering: false,
            ajax: { url: '{{ route("stok.hpp-produk-jadi.keluar-data", $produk->id) }}' },
            columns: [
                { data: 'tanggal', className: 'tabular-nums' },
                { data: 'referensi' },
                { data: 'qty', className: 'text-right tabular-nums' },
                { data: 'batch' },
                { data: 'hpp_satuan', className: 'text-right tabular-nums' },
                { data: 'nilai', className: 'text-right tabular-nums font-medium text-[#101828] dark:text-white' }
            ]
        });
    });
    </script>
    @endpush
</x-app-layout>
