<x-app-layout title="Lokasi Rak Gudang">
    <x-page-header
        title="Lokasi Rak: {{ $gudang->nama }}"
        subtitle="Aktifkan lokasi rak. Muat saldo awal bila punya data FIFO per lokasi."
        :breadcrumbs="['Lokasi Rak' => null, 'Master Lokasi' => route('lokasi-rak.index', ['gudang_id' => $gudang->id]), $gudang->nama => null]"
    />

    <div class="space-y-3">
    <x-card :noPadding="true">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-2.5">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                <x-badge :variant="$gudang->pakai_lokasi_rak ? 'success' : 'muted'">{{ $gudang->pakai_lokasi_rak ? 'Aktif' : 'Belum aktif' }}</x-badge>
                <span><span class="font-semibold tabular-nums">{{ number_format($jumlahLot, 0, ',', '.') }}</span> lot tersimpan</span>
                <span><span class="font-semibold tabular-nums">{{ number_format($selisih->count(), 0, ',', '.') }}</span> barang selisih</span>
                @if ($gudang->pakai_lokasi_rak)
                    <span class="text-xs text-text-muted">Stok barang rak dicatat per lokasi.</span>
                @endif
            </div>

            @can('lokasi.koreksi')
                @if ($gudang->pakai_lokasi_rak)
                    <form method="POST" action="{{ route('gudang.lokasi.nonaktifkan', $gudang) }}" onsubmit="return confirm('Nonaktifkan lokasi rak? Isi rak dikosongkan. Saat diaktifkan lagi, semua stok masuk RCV.')">
                        @csrf
                        <x-button type="submit" variant="secondary" size="sm">Nonaktifkan</x-button>
                    </form>
                @else
                    <form method="POST" action="{{ route('gudang.lokasi.aktifkan', $gudang) }}" class="flex flex-wrap items-center gap-3" onsubmit="return confirm('Aktifkan lokasi rak? {{ $rencana['masuk']->count() }} barang masuk RCV, {{ $rencana['dikurangi']->count() }} barang lotnya dikurangi. Stok gudang tidak berubah.')">
                        @csrf
                        <label class="flex flex-wrap items-center gap-2 text-sm">
                            Tanggal FIFO
                            <input type="date" name="tanggal_fifo" required max="{{ now()->toDateString() }}" value="{{ old('tanggal_fifo', now()->toDateString()) }}" class="rounded-md border border-border px-2 py-1 text-sm">
                        </label>
                        <x-button type="submit" variant="primary" size="sm" :disabled="! $aktivasiDibuka || $rencana['minus']->isNotEmpty()">Aktifkan</x-button>
                    </form>
                @endif
            @else
                @unless ($gudang->pakai_lokasi_rak)
                    <p class="text-xs text-text-muted">Aktivasi butuh izin Aktivasi Lokasi Rak</p>
                @endunless
            @endcan
        </div>

        @unless ($gudang->pakai_lokasi_rak)
            <div class="space-y-1 border-t border-border px-4 py-2 text-sm">
                <p>Saat diaktifkan: {{ $rencana['masuk']->count() }} barang masuk RCV, {{ $rencana['dikurangi']->count() }} barang lotnya dikurangi. Stok gudang tidak berubah.</p>
                @if ($rencana['minus']->isNotEmpty())
                    <p class="break-words font-medium">Stok minus, bereskan lewat Stock Opname: {{ $rencana['minus']->take(20)->pluck('sku')->implode(', ') }}</p>
                @endif
                @unless ($aktivasiDibuka)
                    <p class="text-xs text-text-muted">Aktivasi lokasi rak sedang dikunci oleh pengaturan sistem.</p>
                @endunless
            </div>
        @endunless

        @if (session('ringkasan_saldo'))
            <div class="border-t border-border px-4 py-2 text-sm">
                <p class="break-words"><span class="font-medium">Hasil Muat Terakhir:</span> {{ session('ringkasan_saldo') }}</p>
            </div>
        @endif
    </x-card>

    @unless ($gudang->pakai_lokasi_rak)
    <x-card title="Muat Saldo Awal (opsional)" subtitle="Isi rak dari file CSV. Memuat ulang mengganti isi rak sebelumnya." overflow="visible" :noPadding="true" class="[&>div:first-child]:px-4 [&>div:first-child]:py-2.5">
        <form method="POST" action="{{ route('gudang.lokasi.muat', $gudang) }}" enctype="multipart/form-data">
            @csrf
            <div @class(['grid divide-y divide-border lg:divide-x lg:divide-y-0', 'lg:grid-cols-3' => $bolehLengkap, 'lg:grid-cols-2' => ! $bolehLengkap])>
                <div class="flex flex-col gap-2 px-4 py-3">
                    <div>
                        <label for="file" class="block text-sm font-medium text-text-active">File CSV</label>
                        <p class="mt-0.5 text-xs text-text-muted">Sheet STOK FIFO dengan kolom: Kode Barang, Tanggal FIFO, Nama Barang, Lokasi, Sisa Stok FIFO.</p>
                    </div>
                    <input type="file" id="file" name="file" accept=".csv,text/csv" required class="w-full rounded-md border border-dashed border-border p-1 text-sm text-text-muted file:mr-3 file:cursor-pointer file:rounded-md file:border file:border-solid file:border-border file:bg-transparent file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-text-active">
                </div>

                <div class="flex flex-col gap-2 px-4 py-3">
                    <div>
                        <label for="tanggal_pengganti" class="block text-sm font-medium text-text-active">Tanggal pengganti <span class="font-normal text-text-muted">(opsional)</span></label>
                        <p class="mt-0.5 text-xs text-text-muted">Dipakai untuk lot tanpa tanggal.</p>
                    </div>
                    <div>
                        <x-input type="date" name="tanggal_pengganti" max="{{ now()->toDateString() }}" />
                    </div>
                </div>

                @if ($bolehLengkap)
                <div class="flex flex-col gap-2 px-4 py-3" x-data="{ lengkap: {{ old('lengkap') ? 'true' : 'false' }} }">
                    <div>
                        <p class="text-sm font-medium text-text-active">Barang dan stok <span class="font-normal text-text-muted">(opsional)</span></p>
                        <p class="mt-0.5 text-xs text-text-muted">Untuk file yang berisi barang belum terdaftar.</p>
                    </div>
                    <div class="space-y-2">
                        <label class="flex items-start gap-2.5 text-sm text-text-active">
                            <input type="checkbox" name="lengkap" value="1" x-model="lengkap" @checked(old('lengkap')) class="mt-0.5 size-4 accent-black dark:accent-white">
                            Buat barang baru dan isi stok gudang dari file
                        </label>
                        <div x-show="lengkap" x-cloak class="space-y-2 pl-6.5">
                            @if ($kategoriRak->isEmpty())
                                <p class="text-xs text-text-muted">Centang "Dicatat di rak" pada kategori di Master Kategori dulu.</p>
                            @else
                                <div>
                                    <label for="kategori_id" class="mb-1 block text-xs font-medium text-text-active">Kategori barang baru</label>
                                    <x-select name="kategori_id" placeholder="-- pilih --">
                                        @foreach ($kategoriRak as $kategori)
                                            <option value="{{ $kategori->id }}" @selected(old('kategori_id') == $kategori->id)>{{ $kategori->nama }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                            @endif
                            <p class="text-xs text-text-muted">Muat ulang menolkan stok barang yang sudah tidak ada di file, bila stoknya terakhir diubah oleh saldo awal. Barang yang salah ketik tetap ada; nonaktifkan di Master Produk.</p>
                        </div>
                    </div>
                </div>
                @endif
            </div>

            <div class="flex justify-end border-t border-border px-4 py-2">
                <x-button type="submit" variant="primary" size="sm">Muat</x-button>
            </div>
        </form>
    </x-card>
    @endunless

    <x-card title="Laporan Selisih" :subtitle="$gudang->pakai_lokasi_rak ? 'Stok sistem dibandingkan jumlah per lokasi.' : 'Stok sistem dibandingkan jumlah per lokasi. Selisih disamakan saat Aktifkan.'" :noPadding="true" class="tbl-modern [&>div:first-child]:px-4 [&>div:first-child]:py-2.5">
        @if ($gudang->pakai_lokasi_rak && $selisih->contains(fn ($baris) => $baris['selisih'] > 0))
            <form method="POST" action="{{ route('gudang.lokasi.isi-rcv', $gudang) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-border px-4 py-2" onsubmit="return confirm('Masukkan semua selisih lebih ke RCV? Stok gudang tidak berubah.')">
                @csrf
                <label class="flex flex-wrap items-center gap-2 text-sm">
                    Tanggal FIFO
                    <input type="date" name="tanggal_fifo" required max="{{ now()->toDateString() }}" value="{{ old('tanggal_fifo', now()->toDateString()) }}" class="rounded-md border border-border px-2 py-1 text-sm">
                </label>
                <x-button type="submit" variant="secondary" size="sm">Masukkan selisih ke RCV</x-button>
                <p class="min-w-64 flex-1 text-xs text-text-muted">Hanya selisih lebih. Qty desimal ikut masuk RCV.</p>
            </form>
        @endif
        @if ($selisih->isEmpty())
            <p class="px-4 py-3 text-center text-sm text-text-muted">Tidak ada selisih.</p>
        @else
            @php
                // Desimal hanya ditampilkan bila ada, supaya kolom angka tidak penuh ",00".
                $angka = fn (float $nilai) => number_format($nilai, floor($nilai) == $nilai ? 0 : 2, ',', '.');
            @endphp
            <div role="region" aria-label="Laporan Selisih">
                <table id="tbl-selisih" class="w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">Barang</th>
                            <th scope="col" class="w-32 text-right max-sm:!hidden">Stok Sistem</th>
                            <th scope="col" class="w-32 text-right max-sm:!hidden">Di Rak</th>
                            <th scope="col" class="w-32 text-right">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($selisih as $baris)
                            <tr>
                                <td class="!py-1.5 max-sm:!whitespace-normal" data-order="{{ $baris['sku'] }}">
                                    <span class="block">{{ $baris['nama'] }}</span>
                                    <span class="block font-mono text-xs text-text-muted">{{ $baris['sku'] }}</span>
                                    <span class="block text-xs text-text-muted sm:hidden">Sistem {{ $angka($baris['stok_sistem']) }}, di rak {{ $angka($baris['saldo_rak']) }}</span>
                                </td>
                                <td class="!py-1.5 text-right max-sm:!hidden" data-order="{{ $baris['stok_sistem'] }}">{{ $angka($baris['stok_sistem']) }}</td>
                                <td class="!py-1.5 text-right max-sm:!hidden" data-order="{{ $baris['saldo_rak'] }}">{{ $angka($baris['saldo_rak']) }}</td>
                                <td class="!py-1.5 text-right !font-semibold" data-order="{{ $baris['selisih'] }}">{{ $angka($baris['selisih']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
    </div>

    @if ($selisih->isNotEmpty())
        @push('scripts')
        <script>
        $(function () {
            $('#tbl-selisih').DataTable({
                order: [],
                pageLength: 10,
                // Tanpa pilihan jumlah baris: cukup kolom cari.
                dom: "<'dt-layout-header !justify-end !px-4 !py-2'f><'overflow-x-auto't><'dt-layout-footer'ip>",
                language: { searchPlaceholder: 'Cari kode atau nama...' },
                columnDefs: [{ targets: [1, 2, 3], className: 'text-right', searchable: false }]
            });
        });
        </script>
        @endpush
    @endif
</x-app-layout>
