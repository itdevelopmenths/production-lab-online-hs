@php
    $angka = fn ($n) => number_format($n, 0, ',', '.');
    $tab = fn (string $nama) => route('stok.lokasi.index', ['tab' => $nama]);
    $kartu = [
        'Bin Terisi' => [$angka($ringkasanRak['bin_terisi']).' / '.$angka($ringkasanRak['total_bin']), $tab('lokasi')],
        'Bin Kosong' => [$angka($ringkasanRak['bin_kosong']), $tab('lokasi')],
        'Jenis Barang' => [$angka($ringkasanRak['jenis_barang']), $tab('lokasi')],
        'SKU Belum Ditempatkan' => [$angka($ringkasanRak['belum_ditempatkan']), $tab('belum')],
        'Di RCV > 1 Hari' => [$angka($ringkasanRak['rcv_lebih_sehari']), $tab('belum')],
    ];
    if (auth()->user()->can('transfer.view')) {
        $kartu['Picking List Siap Ambil'] = [$angka($ringkasanRak['picking_siap_ambil']), route('picking-list.index', ['status' => 'siap_ambil'])];
    }
@endphp
<section aria-label="Ringkasan Lokasi Rak" class="space-y-2">
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
        @foreach ($kartu as $judul => [$nilai, $tautan])
            <a href="{{ $tautan }}"
               class="block rounded-[12px] border border-border bg-white dark:bg-gray-900 px-4 py-3">
                <span class="block text-xs text-text-muted">{{ $judul }}</span>
                <span class="block text-lg font-semibold tabular-nums text-text-active">{{ $nilai }}</span>
            </a>
        @endforeach
    </div>
    @if ($ringkasanRak['total_per_satuan'])
        <p class="text-xs text-text-muted">
            Total stok di rak:
            {{ collect($ringkasanRak['total_per_satuan'])->map(fn ($qty, $satuan) => $angka($qty).' '.$satuan)->implode(', ') }}
        </p>
    @endif
</section>
