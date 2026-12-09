<x-app-layout title="Lokasi Rak Gudang">
    <x-page-header
        title="Lokasi Rak: {{ $gudang->nama }}"
        subtitle="Muat saldo awal, periksa selisih, lalu aktifkan"
        :breadcrumbs="['Master Data' => null, 'Lokasi Rak' => route('lokasi-rak.index', ['gudang_id' => $gudang->id]), $gudang->nama => null]"
    />

    <div class="space-y-4">
    <x-card title="Status" :subtitle="$gudang->pakai_lokasi_rak ? 'Aktif: stok barang rak dicatat per lokasi' : 'Belum aktif'">
        <p class="text-sm">{{ number_format($jumlahLot, 0, ',', '.') }} lot tersimpan, {{ number_format($selisih->count(), 0, ',', '.') }} barang selisih.</p>

        @can('lokasi.koreksi')
        <div class="mt-3">
            @if ($gudang->pakai_lokasi_rak)
                <form method="POST" action="{{ route('gudang.lokasi.nonaktifkan', $gudang) }}" onsubmit="return confirm('Nonaktifkan lokasi rak? Isi rak dikosongkan dan harus dimuat ulang sebelum diaktifkan lagi.')">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm">Nonaktifkan</x-button>
                </form>
            @else
                <form method="POST" action="{{ route('gudang.lokasi.aktifkan', $gudang) }}" onsubmit="return confirm('Aktifkan lokasi rak untuk gudang ini?')">
                    @csrf
                    <x-button type="submit" variant="primary" size="sm" :disabled="! $aktivasiDibuka || $selisih->isNotEmpty()">Aktifkan</x-button>
                </form>
                @unless ($aktivasiDibuka)
                    <p class="mt-1 text-xs text-text-muted">Aktivasi lokasi rak sedang dikunci oleh pengaturan sistem.</p>
                @endunless
            @endif
        </div>
        @endcan
    </x-card>

    @unless ($gudang->pakai_lokasi_rak)
    <x-card title="Muat Saldo Awal" subtitle="CSV sheet STOK FIFO: Kode Barang, Tanggal FIFO, Lokasi, Sisa Stok FIFO. Memuat ulang mengganti isi sebelumnya.">
        <form method="POST" action="{{ route('gudang.lokasi.muat', $gudang) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
            @csrf
            <input type="file" name="file" accept=".csv,text/csv" required class="text-sm">
            <label class="flex flex-wrap items-center gap-2 text-sm">
                Tanggal untuk lot tanpa tanggal (opsional)
                <input type="date" name="tanggal_pengganti" max="{{ now()->toDateString() }}" value="{{ old('tanggal_pengganti') }}" class="rounded-md border border-border px-2 py-1 text-sm">
            </label>
            <x-button type="submit" variant="primary" size="sm">Muat</x-button>
        </form>
    </x-card>
    @endunless

    <x-card title="Laporan Selisih" subtitle="Stok sistem dibandingkan jumlah per lokasi. Bereskan lewat Stock Opname sebelum aktivasi." :noPadding="true">
        <div tabindex="0" role="region" aria-label="Laporan Selisih" class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border text-left text-[13px] text-text-muted">
                        <th class="px-4 py-3">Kode Barang</th>
                        <th class="px-4 py-3">Nama Barang</th>
                        <th class="px-4 py-3 text-right">Stok Sistem</th>
                        <th class="px-4 py-3 text-right">Di Rak</th>
                        <th class="px-4 py-3 text-right">Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($selisih as $baris)
                        <tr class="border-b border-border">
                            <td class="px-4 py-2 font-mono text-xs">{{ $baris['sku'] }}</td>
                            <td class="px-4 py-2">{{ $baris['nama'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($baris['stok_sistem'], 2, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($baris['saldo_rak'], 2, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right tabular-nums font-medium">{{ number_format($baris['selisih'], 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-text-muted">Tidak ada selisih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
    </div>
</x-app-layout>
