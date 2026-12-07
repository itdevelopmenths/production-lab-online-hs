<x-app-layout title="Detail Batch {{ $batch->no_batch }}">
    <!-- Page Header & Action Tools -->
    <x-page-header
        :title="$batch->no_batch"
        :subtitle="($batch->produk ? $batch->produk->nama . ' (' . $batch->produk->sku . ')' : ($batch->outputs->count() > 0 ? $batch->outputs->count() . ' Varian Produk Jadi' : 'Multi-Produk')) . ' · Tanggal ' . $batch->tanggal->format('d M Y') . ($batch->creator ? ' · Oleh ' . $batch->creator->name : '')"
        :breadcrumbs="[
            'Produksi' => route('batches.index'),
            'Batch' => route('batches.index'),
            $batch->no_batch => null,
        ]"
        :backUrl="route('batches.index')"
    >
        <x-slot:actions>
            @php
                $statusVariant = match($batch->status) {
                    'rencana' => 'warning',
                    'release' => 'info',
                    'selesai' => 'success',
                    'dibatalkan' => 'danger',
                    default => 'gray',
                };
            @endphp
            <x-badge :variant="$statusVariant" :dot="true" size="sm">
                {{ $batch->status === 'release' ? 'Release (Berjalan)' : ucfirst($batch->status) }}
            </x-badge>

            @can('batch.release')
            @if($batch->status === 'rencana' && $releaseTerkunci)
            <x-button type="button" variant="primary" size="xs" disabled>
                Release terkunci
            </x-button>
            @elseif($batch->status === 'rencana')
            <form method="POST" action="{{ route('batches.release', $batch) }}" class="inline">
                @csrf
                <x-button type="submit" variant="primary" size="xs">
                    <x-slot:icon>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    </x-slot:icon>
                    Release & Issue
                </x-button>
            </form>
            @endif
            @endcan

            @if($batch->status === 'selesai')
                @if($batch->transferKirim)
                <x-button href="{{ route('transfers.show', $batch->transferKirim) }}" variant="secondary" size="xs">
                    <x-slot:icon>
                        <svg class="w-3.5 h-3.5 text-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </x-slot:icon>
                    Transfer: {{ $batch->transferKirim->no_transaksi }}
                </x-button>
                @else
                    @can('transfer.produk_jadi.create')
                    <form method="POST" action="{{ route('batches.kirim', $batch) }}" class="inline">
                        @csrf
                        <x-button type="submit" variant="primary" size="xs">
                            <x-slot:icon>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l3-3m-3 3L9 8m-5 5h2.586a1 1 0 01.707.293l2.414 2.414a1 1 0 00.707.293h3.172a1 1 0 00.707-.293l2.414-2.414a1 1 0 01.707-.293H20"/></svg>
                            </x-slot:icon>
                            Kirim ke Fulfillment
                        </x-button>
                    </form>
                    <x-button href="{{ route('transfers.create', ['jenis' => 'kirim_produk_jadi', 'batch_id' => $batch->id]) }}" variant="secondary" size="xs">
                        Buat Transfer Produk Jadi
                    </x-button>
                    @endcan
                @endif
            @endif
        </x-slot:actions>
    </x-page-header>

    @php
        $batchSteps = [
            ['label' => 'Rencana', 'hint' => 'Target & BOM disusun'],
            ['label' => 'Release & Issue', 'hint' => 'Bahan ditarik dari gudang'],
            ['label' => 'Selesai', 'hint' => 'Hasil QC dicatat'],
        ];
        $batchPos = match($batch->status) { 'rencana' => 1, 'release' => 2, 'selesai' => 3, default => 1 };
        $batchTerminal = $batch->status === 'dibatalkan' ? 'Dibatalkan' : null;
        $readinessTone = match($readinessSummary['variant'] ?? 'default') {
            'danger' => 'danger',
            default => 'default',
        };
        $satuanBatch = $batch->produk?->satuan ?? 'Unit';
    @endphp

    <div class="mb-5">
        <x-flow-stepper title="Alur Produksi" :steps="$batchSteps" :current="$batchPos" :completed="$batch->status === 'selesai'" :terminal="$batchTerminal" />
    </div>

    <!-- Ringkasan batch -->
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4 mb-5">
        <x-info-tile label="Target Rencana">
            <x-slot:icon><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></x-slot:icon>
            <p class="tabular-nums leading-none text-foreground"><span class="text-[28px] font-semibold tracking-[-0.03em]">{{ \App\Helpers\NumberHelper::formatQty($batch->qty_rencana) }}</span><span class="text-[13px] font-medium text-muted-foreground"> {{ $satuanBatch }}</span></p>
            <p class="mt-1.5 text-[12px] text-muted-foreground">{{ $batch->alokasi->count() }} komponen resep</p>
        </x-info-tile>

        <x-info-tile label="Rute Gudang">
            <x-slot:icon><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg></x-slot:icon>
            <p class="text-[13px] font-semibold text-foreground leading-snug">{{ $batch->gudangOperasional?->nama ?? 'Belum Ditentukan' }}</p>
            <p class="my-0.5 text-[11px] text-muted-foreground" aria-hidden="true">↓ produk jadi ke</p>
            <p class="text-[13px] font-semibold text-foreground leading-snug">{{ $batch->gudangTujuan?->nama ?? 'Fulfillment Pusat' }}</p>
        </x-info-tile>

        <x-info-tile label="Kesiapan Bahan" :tone="$readinessTone">
            <x-slot:icon><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg></x-slot:icon>
            <p class="text-[22px] leading-tight font-semibold {{ $readinessTone === 'danger' ? 'text-rose-600 dark:text-rose-400' : 'text-foreground' }}">{{ $readinessSummary['value'] }}</p>
            <p class="mt-1.5 text-[12px] text-muted-foreground">{{ $readinessSummary['subtitle'] }}</p>
        </x-info-tile>

        <x-info-tile label="Hasil Produksi">
            <x-slot:icon><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg></x-slot:icon>
            @if($batch->qty_baik !== null)
                <p class="tabular-nums leading-none text-foreground"><span class="text-[28px] font-semibold tracking-[-0.03em]">{{ $batch->yield() !== null ? number_format($batch->yield(), 1) : '-' }}</span><span class="text-[13px] font-medium text-muted-foreground">% yield</span></p>
                <p class="mt-1.5 text-[12px] text-muted-foreground tabular-nums">Baik {{ \App\Helpers\NumberHelper::formatQty($batch->qty_baik) }} · Rusak {{ \App\Helpers\NumberHelper::formatQty($batch->qty_rusak ?? 0) }}</p>
            @else
                <p class="text-[22px] leading-tight font-semibold text-muted-foreground">Belum ada</p>
                <p class="mt-1.5 text-[12px] text-muted-foreground">Dicatat saat batch diselesaikan</p>
            @endif
        </x-info-tile>
    </div>

    <!-- Sleek Inline Alert Bar (Jika bahan fisik kurang pada status rencana) -->
    @if($batch->status === 'rencana' && $hasDeficitFisik)
    <div class="mb-5">
        <x-alert type="danger" title="Peringatan Dini:">
            Saldo fisik bahan baku di {{ $batch->gudangOperasional?->nama ?? 'Gudang Operasional' }} belum mencukupi untuk batch ini. Silakan gunakan tombol <strong>Request Bahan yang Kurang</strong> pada panel Kontrol Batch.
        </x-alert>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Kolom Kiri: Tabel Alokasi Bahan & Modul Produksi -->
        <div class="lg:col-span-2 space-y-5 min-w-0">
            <!-- Tabel Produk Jadi Luaran (Multi-Output Batch) -->
            @if($batch->outputs->isNotEmpty())
            <x-card class="tbl-modern" variant="elevated" title="Produk Jadi Luaran Batch" subtitle="Daftar varian dan kuantitas produk jadi yang dihasilkan oleh batch ini" :noPadding="true">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr>
                                <th class="py-2.5 px-3.5">Produk Jadi</th>
                                <th class="py-2.5 px-3 text-right">Target Rencana</th>
                                <th class="py-2.5 px-3 text-right">Hasil Baik</th>
                                <th class="py-2.5 px-3 text-right">Hasil Rusak</th>
                                <th class="py-2.5 px-3 text-center">Yield QC</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach($batch->outputs as $out)
                            <tr class="hover:bg-muted/40 transition">
                                <td class="py-2.5 px-3.5">
                                    <div class="font-medium text-foreground">{{ $out->produk?->nama }}</div>
                                    <div class="tabular-nums text-[11px] text-muted-foreground">{{ $out->produk?->sku }}</div>
                                </td>
                                <td class="py-2.5 px-3 text-right tabular-nums font-medium text-foreground">
                                    {{ \App\Helpers\NumberHelper::formatQty($out->qty_rencana) }} <span class="text-muted-foreground font-normal">{{ $out->produk?->satuan }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-right tabular-nums font-medium text-foreground dark:text-foreground">
                                    {{ $out->qty_baik !== null ? \App\Helpers\NumberHelper::formatQty($out->qty_baik) . ' ' . $out->produk?->satuan : '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-right tabular-nums font-medium text-rose-700 dark:text-rose-400">
                                    {{ $out->qty_rusak !== null ? \App\Helpers\NumberHelper::formatQty($out->qty_rusak) . ' ' . $out->produk?->satuan : '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-center tabular-nums font-medium">
                                    {{ $out->yield() !== null ? number_format($out->yield(), 1) . '%' : '-' }}
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
            @endif

            <!-- Tabel Alokasi Bahan Baku (BOM Explode) -->
            @php
                $isBatchSelesai = $batch->status === 'selesai';
                $isBatchRelease = $batch->status === 'release';
                $sudahDiissue = $isBatchRelease || $isBatchSelesai;
                $alokasiSubtitle = match (true) {
                    $isBatchSelesai => 'Realisasi bahan baku yang telah dilepas saat produksi & ringkasan hasil opname.',
                    $isBatchRelease => 'Di-Issue = resep yang dipotong saat Release. Tambahan = bahan susulan yang sudah diterima. Stok Fisik Ops = saldo gudang saat ini.',
                    default => 'Formula resep × target kuantitas. Stok fisik dipotong saat Release & Issue.',
                };
                $jumlahKolom = $isBatchSelesai ? 11 : ($isBatchRelease ? 8 : 6);
            @endphp
            <x-card class="tbl-modern" variant="elevated" title="Alokasi Bahan Baku (BOM Explode)" :subtitle="$alokasiSubtitle" :noPadding="true">
                <x-slot:tools>
                    <span class="text-xs text-muted-foreground tabular-nums font-medium">{{ $batch->alokasi->count() }} komponen resep</span>
                </x-slot:tools>

                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Tabel Alokasi Bahan Baku">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted">
                            @if($sudahDiissue)
                            <tr>
                                <th scope="col" class="py-2.5 px-3.5 font-normal">Bahan Baku</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Di-Issue (BOM)</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Tambahan</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Total Bahan</th>
                                @if($isBatchSelesai)
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Saldo Pasca-Issue</th>
                                <th scope="col" class="py-2.5 px-3 whitespace-nowrap font-normal">Waktu Dilepas</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Terpakai</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Loss</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Kembali</th>
                                @else
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal">Stok Fisik Ops</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal" title="Stok fisik di {{ $gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat' }}">Stok GD BB Pusat</th>
                                @endif
                                <th scope="col" class="py-2.5 px-3 text-center font-normal">Status</th>
                                <th scope="col" class="py-2.5 px-3.5 text-center font-normal">Aksi</th>
                            </tr>
                            @else
                            <tr>
                                <th scope="col" class="py-2.5 px-3.5 font-normal">Bahan Baku</th>
                                <th scope="col" class="py-2.5 px-3 text-right font-normal">Kebutuhan</th>
                                <th scope="col" class="py-2.5 px-3 text-right font-normal">Stok Fisik Ops</th>
                                <th scope="col" class="py-2.5 px-3 text-right whitespace-nowrap font-normal" title="Stok fisik di {{ $gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat' }}">Stok GD BB Pusat</th>
                                <th scope="col" class="py-2.5 px-3 text-center font-normal">Status</th>
                                <th scope="col" class="py-2.5 px-3.5 text-center font-normal">Aksi</th>
                            </tr>
                            @endif
                        </thead>
                        <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60 bg-white dark:bg-gray-900">
                            @forelse($batch->alokasi as $a)
                            @php
                                $w = $earlyWarnings[$a->id] ?? null;
                                $audit = $selesaiAudits[$a->id] ?? null;
                                $satuan = $a->bahan->satuan ?? '';
                            @endphp
                            <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/30 transition">
                                <td class="py-2.5 px-3.5">
                                    <div class="font-medium text-[#101828] dark:text-white">{{ $a->bahan->nama }}</div>
                                    <div class="tabular-nums text-[11px] text-text-muted">{{ $a->bahan->sku }}</div>
                                </td>
                                @if($sudahDiissue)
                                @php
                                    $qtyIssued = (float) ($audit['qty_issued'] ?? $a->qty_dialokasikan);
                                    $qtyTambahan = (float) ($tambahanDiterima[$a->bahan_id] ?? 0);
                                    $qtyMenunggu = (float) ($tambahanMenunggu[$a->bahan_id] ?? 0);
                                @endphp
                                <td class="py-2.5 px-3 text-right font-medium text-[#101828] dark:text-white whitespace-nowrap tabular-nums">
                                    {{ \App\Helpers\NumberHelper::formatQty($qtyIssued) }}
                                    <span class="text-text-muted font-sans font-normal">{{ $satuan }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap tabular-nums">
                                    @if($qtyTambahan > 0)
                                        <div class="font-medium text-[#101828] dark:text-white">+{{ \App\Helpers\NumberHelper::formatQty($qtyTambahan) }} <span class="text-text-muted font-normal">{{ $satuan }}</span></div>
                                    @endif
                                    @if($qtyMenunggu > 0)
                                        <div class="text-[11px] text-amber-600 dark:text-amber-400">{{ \App\Helpers\NumberHelper::formatQty($qtyMenunggu) }} {{ $satuan }} menunggu</div>
                                    @endif
                                    @if($qtyTambahan <= 0 && $qtyMenunggu <= 0)
                                        <span class="text-text-muted">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right font-semibold text-[#101828] dark:text-white whitespace-nowrap tabular-nums">
                                    {{ \App\Helpers\NumberHelper::formatQty($qtyIssued + $qtyTambahan) }}
                                    <span class="text-text-muted font-sans font-normal">{{ $satuan }}</span>
                                </td>
                                @if($isBatchSelesai)
                                <td class="py-2.5 px-3 text-right font-medium text-text-active whitespace-nowrap tabular-nums">
                                    @if($audit && $audit['saldo_pasca_issue'] !== null)
                                        {{ \App\Helpers\NumberHelper::formatQty($audit['saldo_pasca_issue']) }}
                                        <span class="text-text-muted font-sans font-normal">{{ $satuan }}</span>
                                    @else
                                        <span class="text-text-muted font-sans">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-text-muted whitespace-nowrap tabular-nums text-[11px]">
                                    {{ $audit && $audit['released_at'] ? $audit['released_at']->format('d/m/Y H:i') : '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    @if($audit && $audit['has_opname'])
                                        <div class="font-medium text-[#101828] dark:text-white tabular-nums">
                                            {{ \App\Helpers\NumberHelper::formatQty($audit['opname_aktual']) }}
                                            <span class="text-text-muted font-sans font-normal">{{ $satuan }}</span>
                                        </div>
                                        @php
                                            $variance = (float) ($audit['opname_variance'] ?? 0);
                                        @endphp
                                        @if(abs($variance) < 0.0001)
                                            <span class="text-[10px] font-medium text-foreground dark:text-foreground">Sesuai BOM</span>
                                        @elseif($variance > 0)
                                            <span class="text-[10px] font-medium text-foreground dark:text-foreground tabular-nums">+{{ \App\Helpers\NumberHelper::formatQty($variance) }} {{ $satuan }}</span>
                                        @else
                                            <span class="text-[10px] font-medium text-foreground dark:text-foreground tabular-nums">-{{ \App\Helpers\NumberHelper::formatQty(abs($variance)) }} {{ $satuan }}</span>
                                        @endif
                                    @else
                                        <span class="text-text-muted">Belum opname</span>
                                    @endif
                                </td>
                                @foreach(['qty_loss', 'qty_kembali'] as $kolom)
                                <td class="py-2.5 px-3 text-right font-medium text-text-active whitespace-nowrap tabular-nums">
                                    @if(($audit[$kolom] ?? null) !== null)
                                        {{ \App\Helpers\NumberHelper::formatQty($audit[$kolom]) }}
                                        <span class="text-text-muted font-sans font-normal">{{ $satuan }}</span>
                                    @else
                                        <span class="text-text-muted">-</span>
                                    @endif
                                </td>
                                @endforeach
                                @else
                                <td class="py-2.5 px-3 text-right font-medium text-text-active whitespace-nowrap tabular-nums">
                                    {{ \App\Helpers\NumberHelper::formatQty($w['stok_fisik_op'] ?? 0) }}
                                    <span class="text-text-muted font-normal">{{ $satuan }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-right text-gray-500 whitespace-nowrap tabular-nums">
                                    {{ \App\Helpers\NumberHelper::formatQty($w['stok_pusat'] ?? 0) }}
                                    <span class="text-gray-400 font-normal">{{ $satuan }}</span>
                                </td>
                                @endif
                                <td class="py-2.5 px-3 text-center">
                                    @if($isBatchRelease)
                                        <x-badge variant="gray">{{ ucfirst($a->status) }}</x-badge>
                                    @elseif($a->status === 'dilepas')
                                        <x-badge variant="success" size="sm" :pill="true">Dilepas · Selesai</x-badge>
                                    @else
                                        <x-badge variant="neutral" :pill="true">{{ ucfirst($a->status) }}</x-badge>
                                    @endif
                                </td>
                                @else
                                <td class="py-2.5 px-3 text-right font-medium text-[#101828] dark:text-white">
                                    {{ \App\Helpers\NumberHelper::formatQty($a->qty_dialokasikan) }}
                                    <span class="text-text-muted font-normal">{{ $satuan }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-text-active">
                                    @if($w)
                                        {{ \App\Helpers\NumberHelper::formatQty($w['stok_fisik_op']) }}
                                        <span class="text-text-muted font-normal">{{ $satuan }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right text-gray-500">
                                    @if($w)
                                        {{ \App\Helpers\NumberHelper::formatQty($w['stok_pusat']) }}
                                        <span class="text-gray-400 font-normal">{{ $satuan }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($batch->status === 'rencana')
                                        @if($w && $w['is_cukup_fisik'])
                                            <x-badge variant="success" size="xs">Cukup</x-badge>
                                        @else
                                            <x-badge variant="danger" size="xs">
                                                Kurang {{ \App\Helpers\NumberHelper::formatQty($w['kurang_fisik'] ?? 0) }}
                                            </x-badge>
                                        @endif
                                    @else
                                        <x-badge variant="gray">
                                            {{ ucfirst($a->status) }}
                                        </x-badge>
                                    @endif
                                </td>
                                @endif
                                <td class="py-2.5 px-3.5 text-center whitespace-nowrap">
                                    <a href="{{ route('stok.ledger', $a->bahan_id) }}" class="text-foreground hover:underline text-xs font-medium">
                                        Kartu Stok &rarr;
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="{{ $jumlahKolom }}" class="py-6 text-center text-gray-400">
                                    Resep BOM untuk produk ini belum dikonfigurasi.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>

            <!-- Rekap Pemenuhan Bahan per Batch (FR-PRD-05, TC-41) -->
            @if($showProgresPemenuhan ?? !empty($rekapBahan))
            <x-card class="tbl-modern" variant="elevated" title="Progres Pemenuhan Bahan Baku" :subtitle="$batch->status === 'release' ? 'Hanya bahan tambahan: resep sudah di-issue saat Release.' : 'Perbandingan Kebutuhan BOM vs Total Diminta (Request) vs Total Diterima (Transfer) untuk batch ini.'" :noPadding="true">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted">
                            <tr>
                                <th class="py-2.5 px-3.5 font-normal">Bahan Baku</th>
                                <th class="py-2.5 px-3 text-right font-normal">{{ $batch->status === 'release' ? 'Kebutuhan Tambahan' : 'Kebutuhan BOM' }}</th>
                                <th class="py-2.5 px-3 text-right font-normal">Total Diminta</th>
                                <th class="py-2.5 px-3 text-right font-normal">Total Diterima</th>
                                <th class="py-2.5 px-3 text-right font-normal">Sisa Kekurangan</th>
                                <th class="py-2.5 px-3 text-center font-normal">Status Pemenuhan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60 bg-white dark:bg-gray-900">
                            @foreach($rekapBahan as $rb)
                            @php
                                $sisa = max(0, $rb['kebutuhan'] - $rb['diterima']);
                                $persen = $rb['kebutuhan'] > 0 ? min(100, round(($rb['diterima'] / $rb['kebutuhan']) * 100)) : 100;
                            @endphp
                            <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/30 transition">
                                <td class="py-2.5 px-3.5">
                                    <div class="font-medium text-[#101828] dark:text-white">{{ $rb['nama'] }}</div>
                                    <div class="tabular-nums text-[11px] text-text-muted">{{ $rb['sku'] }}</div>
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-[#101828] dark:text-white">
                                    {{ \App\Helpers\NumberHelper::formatQty($rb['kebutuhan']) }} {{ $rb['satuan'] }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-foreground dark:text-foreground">
                                    {{ \App\Helpers\NumberHelper::formatQty($rb['diminta']) }} {{ $rb['satuan'] }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium text-foreground dark:text-foreground">
                                    {{ \App\Helpers\NumberHelper::formatQty($rb['diterima']) }} {{ $rb['satuan'] }}
                                </td>
                                <td class="py-2.5 px-3 text-right font-medium {{ $sisa > 0 ? 'text-foreground dark:text-foreground' : 'text-text-muted' }}">
                                    {{ $sisa > 0 ? \App\Helpers\NumberHelper::formatQty($sisa) . ' ' . $rb['satuan'] : 'Terpenuhi' }}
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($rb['diterima'] >= $rb['kebutuhan'])
                                        <x-badge variant="success" size="xs">Lengkap (100%)</x-badge>
                                    @elseif($rb['diminta'] >= $rb['kebutuhan'])
                                        <x-badge variant="primary" size="xs">{{ $batch->status === 'release' ? 'Menunggu Pemenuhan' : 'Dalam Pengiriman' }} ({{ $persen }}%)</x-badge>
                                    @else
                                        <x-badge variant="warning" size="xs">Kurang Permintaan ({{ $persen }}%)</x-badge>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
            @endif

            <!-- Card: Dokumen Request & Transfer Terkait -->
            @php
                $hasRelatedDocs = ($batch->stockRequests && $batch->stockRequests->isNotEmpty()) ||
                                  ($batch->modernTransfers && $batch->modernTransfers->isNotEmpty());
            @endphp
            @if($hasRelatedDocs)
            <x-card class="tbl-modern" variant="elevated" title="Dokumen Request & Transfer Terkait" subtitle="Daftar permintaan bahan dan mutasi pengiriman yang terhubung dengan batch ini" :noPadding="true">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="bg-[#f8fafb] dark:bg-gray-800/95 border-b border-[#e8e8e8] dark:border-border text-text-muted font-normal text-xs sm:text-[13px]">
                                <th class="py-2.5 px-3.5 font-normal">Jenis Dokumen</th>
                                <th class="py-2.5 px-3 font-normal">Nomor Transaksi</th>
                                <th class="py-2.5 px-3 font-normal">Gudang Asal</th>
                                <th class="py-2.5 px-3 font-normal">Gudang Tujuan</th>
                                <th class="py-2.5 px-3 text-center font-normal">Status</th>
                                <th class="py-2.5 px-3 text-center font-normal">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60 bg-white dark:bg-gray-900">
                            @foreach($batch->stockRequests as $sr)
                            <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/30 transition">
                                <td class="py-2 px-3.5 font-medium text-foreground dark:text-foreground">Request Permintaan</td>
                                <td class="py-2 px-3 tabular-nums font-medium text-[#101828] dark:text-white">{{ $sr->no_request }}</td>
                                <td class="py-2 px-3 text-text-muted">{{ $sr->gudangPemohon?->nama ?? '-' }}</td>
                                <td class="py-2 px-3 text-text-muted">{{ $sr->gudangTujuan?->nama ?? '-' }}</td>
                                <td class="py-2 px-3 text-center">
                                    <x-badge variant="warning" size="xs">
                                        {{ ucfirst($sr->status) }}
                                    </x-badge>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <a href="{{ route('requests.show', $sr) }}" class="text-text-active hover:underline font-medium text-xs">Detail &rarr;</a>
                                </td>
                            </tr>
                            @endforeach

                            @foreach($batch->modernTransfers as $trf)
                            <tr class="hover:bg-gray-50/80 dark:hover:bg-gray-800/30 transition">
                                <td class="py-2 px-3.5 font-medium text-foreground dark:text-foreground">Transfer Modern</td>
                                <td class="py-2 px-3 tabular-nums font-medium text-[#101828] dark:text-white">{{ $trf->no_transaksi }}</td>
                                <td class="py-2 px-3 text-text-muted">{{ $trf->gudangAsal?->nama ?? '-' }}</td>
                                <td class="py-2 px-3 text-text-muted">{{ $trf->gudangTujuan?->nama ?? '-' }}</td>
                                <td class="py-2 px-3 text-center">
                                    <x-badge variant="info" size="xs">
                                        {{ ucfirst($trf->status) }}
                                    </x-badge>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <a href="{{ route('transfers.show', $trf) }}" class="text-text-active hover:underline font-medium text-xs">Detail &rarr;</a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
            @endif

            {{-- Riwayat Penyesuaian Bahan (penguapan, tumpah, dll.) --}}
            @if(!empty($riwayatPenyesuaian))
            @php
                $alasanLabels = ['penguapan' => 'Penguapan', 'tumpah' => 'Tumpah', 'susut' => 'Susut / selisih takar', 'rusak' => 'Bahan rusak', 'lainnya' => 'Lainnya'];
            @endphp
            <x-card class="tbl-modern" variant="elevated" title="Riwayat Penyesuaian Bahan" subtitle="Tambahan bahan di luar resep BOM selama produksi (penguapan, tumpah, dll.) beserta Request Bahan yang dibuat." :noPadding="true">
                <x-slot:tools>
                    <span class="text-xs text-muted-foreground tabular-nums font-medium">{{ count($riwayatPenyesuaian) }} penyesuaian</span>
                </x-slot:tools>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Riwayat Penyesuaian Bahan">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted">
                            <tr>
                                <th scope="col" class="py-2.5 px-3.5 font-normal whitespace-nowrap">Waktu</th>
                                <th scope="col" class="py-2.5 px-3 font-normal">Alasan & Catatan</th>
                                <th scope="col" class="py-2.5 px-3 font-normal">Bahan Tambahan</th>
                                <th scope="col" class="py-2.5 px-3 font-normal">Request</th>
                                <th scope="col" class="py-2.5 px-3.5 font-normal">Evidence</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60 bg-white dark:bg-gray-900">
                            @foreach($riwayatPenyesuaian as $adj)
                            <tr class="align-top hover:bg-gray-50/80 dark:hover:bg-gray-800/30 transition">
                                <td class="py-2.5 px-3.5 whitespace-nowrap tabular-nums">
                                    <div class="font-medium text-[#101828] dark:text-white">{{ $adj['waktu']?->format('d/m/Y H:i') }}</div>
                                    <div class="text-[11px] text-text-muted">{{ $adj['oleh'] }}</div>
                                </td>
                                <td class="py-2.5 px-3 max-w-64">
                                    <x-badge variant="warning" size="xs">{{ $alasanLabels[$adj['alasan']] ?? ucfirst((string) $adj['alasan']) }}</x-badge>
                                    @if(filled($adj['catatan']))
                                        <p class="mt-1 text-text-muted leading-relaxed wrap-break-word">{{ $adj['catatan'] }}</p>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    @forelse($adj['items'] as $it)
                                        <div class="tabular-nums whitespace-nowrap">
                                            <span class="font-medium text-[#101828] dark:text-white">{{ $it->produk?->nama ?? '-' }}</span>
                                            <span class="text-text-muted">+{{ \App\Helpers\NumberHelper::formatQty($it->qty_diminta) }} {{ $it->produk?->satuan }}</span>
                                        </div>
                                    @empty
                                        <span class="text-text-muted">-</span>
                                    @endforelse
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($adj['request'])
                                        <a href="{{ route('requests.show', $adj['request']) }}" class="tabular-nums font-medium text-text-active hover:underline">{{ $adj['request']->no_request }}</a>
                                        <div class="mt-0.5"><x-badge variant="info" size="xs">{{ ucfirst($adj['request']->status) }}</x-badge></div>
                                    @else
                                        <span class="text-text-muted">-</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3.5">
                                    @php $evidences = $adj['items']->filter(fn ($it) => filled($it->evidence_path)); @endphp
                                    @if($adj['request']?->evidence_path)
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($adj['request']->evidence_path) }}" target="_blank" rel="noopener" class="block whitespace-nowrap text-text-active font-medium hover:underline">Lihat file &rarr;</a>
                                    @endif
                                    @foreach($evidences as $it)
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($it->evidence_path) }}" target="_blank" rel="noopener" class="block whitespace-nowrap text-text-active font-medium hover:underline">{{ $it->produk?->nama }} &rarr;</a>
                                    @endforeach
                                    @if(! $adj['request']?->evidence_path && $evidences->isEmpty())
                                        <span class="text-text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
            @endif

            <!-- Rekonsiliasi Bahan Baku: Total = Terpakai + Loss + Kembali (batch release atau selesai) -->
            @if(in_array($batch->status, ['release', 'selesai']))
            @php
                $bisaIsi = $batch->status === 'release' && auth()->user()->can('batch.opname');
                $qty = fn ($v) => \App\Helpers\NumberHelper::formatQty($v);
                $inputKelas = 'w-20 text-right border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none rounded-[6px]';
                $teksKelas = 'border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none rounded-[6px]';
            @endphp
            <x-card variant="elevated" title="Rekonsiliasi Bahan Baku" subtitle="Total bahan = Terpakai + Loss + Kembali. Loss tercatat di menu Barang Rusak. Sisa yang dikembalikan masuk stok Gudang Operasional saat batch diselesaikan." :noPadding="true">
                @if($bisaIsi)
                <form id="rekonsiliasi-form" method="POST" action="{{ route('batches.opname', $batch) }}" oninput="window.rekonsiliasiBelumDisimpan = true" class="p-3.5">
                    @csrf
                    @if($errors->has('items') || $errors->has('items.*') || $errors->has('items.*.*'))
                    <div role="alert" class="mb-3 p-3 rounded-[8px] bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs">
                        <ul class="list-disc pl-4">
                            @foreach(collect($errors->getMessages())->filter(fn ($pesan, $kunci) => str_starts_with($kunci, 'items'))->flatten()->unique() as $pesan)
                            <li>{{ $pesan }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                    @if(old('items'))
                    <script>window.rekonsiliasiBelumDisimpan = true;</script>
                    @endif
                @else
                <div class="p-3.5">
                @endif
                    @if($bisaIsi)
                    <div class="mb-3 p-3 rounded-[8px] bg-[#f8fafb] dark:bg-gray-800/60 border border-[#e8e8e8] dark:border-border text-xs text-text-muted">
                        <p class="font-semibold text-text-active">Yang terjadi bila angka tidak pas</p>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5">
                            <li><span class="font-medium text-text-active">Selisih lebih dari 0:</span> boleh disimpan, tetapi batch belum bisa diselesaikan.</li>
                            <li><span class="font-medium text-text-active">Terpakai + Loss melebihi Total:</span> saat disimpan, Request Bahan otomatis dibuat sebesar kekurangannya dan diajukan ke Manajer. Batch terkunci sampai bahan diterima.</li>
                            <li><span class="font-medium text-text-active">Loss:</span> wajib alasan dan keterangan, tercatat di Barang Rusak saat disimpan, dan tidak masuk HPP.</li>
                            <li><span class="font-medium text-text-active">Kembali:</span> stok Gudang Operasional baru bertambah saat batch diselesaikan. Tidak boleh membuat jumlahnya melebihi Total.</li>
                        </ul>
                    </div>
                    @endif
                    <div class="overflow-x-auto mb-3" tabindex="0" role="region" aria-label="Tabel Rekonsiliasi Bahan Baku">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted">
                                <tr>
                                    <th scope="col" class="py-2.5 px-3 font-normal">Bahan</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Resep</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Tambahan</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Total</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Terpakai</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Loss</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Kembali</th>
                                    <th scope="col" class="py-2.5 px-2 text-right font-normal">Selisih</th>
                                    <th scope="col" class="py-2.5 px-2 font-normal">Alasan</th>
                                    <th scope="col" class="py-2.5 px-3 font-normal">Keterangan</th>
                                </tr>
                            </thead>
                                @forelse($barisRekonsiliasi->values() as $index => $r)
                                @php
                                    $op = $r->opname;
                                    $baru = (bool) $op?->formatBaru();
                                    // Belum direkonsiliasi: loss yang sudah tampil di Barang Rusak ikut terisi.
                                    $tercatat = $baru ? null : ($lossTercatat[$r->bahan_id] ?? null);
                                    $dasar = $op ? (float) $op->pemakaian_aktual : $r->total;
                                    $terpakai = old("items.{$index}.pemakaian_aktual", max(0, $dasar - ($tercatat->qty ?? 0)));
                                    $loss = old("items.{$index}.qty_loss", $baru ? (float) $op->qty_loss : ($tercatat->qty ?? 0));
                                    $kembali = old("items.{$index}.qty_kembali", $baru ? (float) $op->qty_kembali : 0);
                                    $selisihAwal = $bisaIsi
                                        ? app(\App\Services\RekonsiliasiBahanService::class)->selisih($r->total, (float) $terpakai, (float) $loss, (float) $kembali)
                                        : $r->selisih;
                                    $menunggu = (float) ($tambahanMenunggu[$r->bahan_id] ?? 0);
                                    $satuanBahan = $r->bahan?->satuan;
                                @endphp
                                <tbody class="border-b border-[#e8e8e8] dark:border-gray-800/60 bg-white dark:bg-gray-900" @if($bisaIsi) x-data="{
                                        menunggu: {{ $menunggu }},
                                        total: {{ $r->total }},
                                        terpakai: {{ (float) $terpakai }},
                                        loss: {{ (float) $loss }},
                                        kembali: {{ (float) $kembali }},
                                        get selisih() {
                                            const s = this.total - (Number(this.terpakai) || 0) - (Number(this.loss) || 0) - (Number(this.kembali) || 0);
                                            return Math.abs(s) < (Number.isInteger(this.total) ? 0.0001 : 1) ? 0 : s;
                                        },
                                        angka(v) { return Number(v || 0).toLocaleString('id-ID'); }
                                    }" @endif>
                                <tr>
                                    <td class="py-2.5 px-3 font-medium text-[#101828] dark:text-white">
                                        {{ $r->bahan?->nama }} <span class="text-text-muted font-normal">{{ $r->bahan?->satuan }}</span>
                                    </td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-text-muted">{{ $qty($r->resep) }}</td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-text-muted whitespace-nowrap">{{ $r->tambahan > 0 ? '+' . $qty($r->tambahan) : '-' }}</td>
                                    <td class="py-2.5 px-2 text-right tabular-nums font-medium text-[#101828] dark:text-white">{{ $qty($r->total) }}</td>
                                    @if($bisaIsi)
                                    <td class="py-2.5 px-2 text-right">
                                        <input type="hidden" name="items[{{ $index }}][bahan_id]" value="{{ $r->bahan_id }}">
                                        <input type="number" step="1" min="0" name="items[{{ $index }}][pemakaian_aktual]" value="{{ $terpakai }}" x-model="terpakai" aria-label="Terpakai {{ $r->bahan?->nama }}" class="{{ $inputKelas }}" required>
                                    </td>
                                    <td class="py-2.5 px-2 text-right">
                                        <input type="number" step="1" min="0" name="items[{{ $index }}][qty_loss]" value="{{ $loss }}" x-model="loss" aria-label="Loss {{ $r->bahan?->nama }}" class="{{ $inputKelas }}">
                                    </td>
                                    <td class="py-2.5 px-2 text-right">
                                        <input type="number" step="1" min="0" name="items[{{ $index }}][qty_kembali]" value="{{ $kembali }}" x-model="kembali" aria-label="Kembali {{ $r->bahan?->nama }}" class="{{ $inputKelas }}">
                                    </td>
                                    <td class="py-2.5 px-2 text-right tabular-nums font-medium" :class="selisih === 0 ? 'text-[#101828] dark:text-white' : 'text-rose-600 dark:text-rose-400'">
                                        <span x-text="selisih.toLocaleString('id-ID')">{{ $qty($selisihAwal) }}</span>
                                    </td>
                                    <td class="py-2.5 px-2">
                                        <select name="items[{{ $index }}][alasan]" aria-label="Alasan {{ $r->bahan?->nama }}" class="{{ $teksKelas }}">
                                            <option value="">Pilih alasan</option>
                                            @foreach(\App\Services\BahanTambahanService::ALASAN as $val => $label)
                                            <option value="{{ $val }}" @selected(old("items.{$index}.alasan", $op?->alasan ?? $tercatat?->alasan) === $val)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <input type="text" name="items[{{ $index }}][keterangan]" value="{{ old("items.{$index}.keterangan", $op?->keterangan ?? $tercatat?->keterangan) }}" placeholder="Catatan" aria-label="Keterangan {{ $r->bahan?->nama }}" class="w-full min-w-32 {{ $teksKelas }}">
                                    </td>
                                    @else
                                    <td class="py-2.5 px-2 text-right tabular-nums font-medium text-[#101828] dark:text-white">{{ $op ? $qty($op->pemakaian_aktual) : '-' }}</td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-text-muted">{{ $baru ? $qty($op->qty_loss) : '-' }}</td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-text-muted">{{ $baru ? $qty($op->qty_kembali) : '-' }}</td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-text-muted">{{ $selisihAwal === null ? '-' : $qty($selisihAwal) }}</td>
                                    <td class="py-2.5 px-2 text-text-muted">{{ \App\Services\BahanTambahanService::ALASAN[$op?->alasan] ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-text-muted">{{ $op?->keterangan ?? '-' }}</td>
                                    @endif
                                </tr>
                                @if($bisaIsi)
                                @php
                                    $kurang = (float) $kembali <= 0 && $selisihAwal < 0 ? -$selisihAwal : 0;
                                    $sembunyi = fn (bool $tampil) => $tampil ? '' : ' style="display: none"';
                                @endphp
                                <tr>
                                    <td colspan="10" class="px-3 text-[11px] leading-relaxed" aria-live="polite">
                                        <p class="pb-2 text-rose-600 dark:text-rose-400" x-show="selisih > 0" data-info="sisa"{!! $sembunyi($selisihAwal > 0) !!}>
                                            <span x-text="angka(selisih)">{{ $qty(max(0, $selisihAwal)) }}</span> {{ $satuanBahan }} belum jelas ke mana. Masukkan ke Terpakai, Loss, atau Kembali; batch belum bisa diselesaikan.
                                        </p>
                                        <p class="pb-2 text-rose-600 dark:text-rose-400" x-show="selisih < 0 && Number(kembali) > 0" data-info="lebih"{!! $sembunyi($selisihAwal < 0 && (float) $kembali > 0) !!}>
                                            Terpakai + Loss + Kembali melebihi total <span x-text="angka(-selisih)">{{ $qty(max(0, -$selisihAwal)) }}</span> {{ $satuanBahan }}. Tidak bisa disimpan; kurangi Kembali.
                                        </p>
                                        <p class="pb-2 text-amber-600 dark:text-amber-400" x-show="selisih < 0 && ! Number(kembali) && -selisih > menunggu" data-info="request"{!! $sembunyi($kurang > $menunggu) !!}>
                                            @can('request.bahan.create')
                                            Saat disimpan, Request Bahan <span x-text="angka(-selisih - menunggu)">{{ $qty(max(0, $kurang - $menunggu)) }}</span> {{ $satuanBahan }} dibuat otomatis dan diajukan ke Manajer. Isi alasan dan keterangan.
                                            @else
                                            Kurang <span x-text="angka(-selisih - menunggu)">{{ $qty(max(0, $kurang - $menunggu)) }}</span> {{ $satuanBahan }} perlu Request Bahan, tetapi akun Anda tidak berizin membuatnya sehingga penyimpanan akan ditolak.
                                            @endcan
                                        </p>
                                        <p class="pb-2 text-amber-600 dark:text-amber-400" x-show="selisih < 0 && ! Number(kembali) && -selisih <= menunggu" data-info="menunggu"{!! $sembunyi($kurang > 0 && $kurang <= $menunggu) !!}>
                                            Kekurangan sudah diminta ({{ $qty($menunggu) }} {{ $satuanBahan }} menunggu diterima). Tidak ada Request baru; batch terkunci sampai bahan diterima.
                                        </p>
                                        <p class="pb-2 text-text-muted" x-show="Number(loss) > 0" data-info="loss"{!! $sembunyi((float) $loss > 0) !!}>
                                            Loss <span x-text="angka(loss)">{{ $qty($loss) }}</span> {{ $satuanBahan }} tercatat di Barang Rusak setelah disimpan.
                                        </p>
                                        <p class="pb-2 text-text-muted" x-show="Number(kembali) > 0 && selisih >= 0" data-info="kembali"{!! $sembunyi((float) $kembali > 0 && $selisihAwal >= 0) !!}>
                                            <span x-text="angka(kembali)">{{ $qty($kembali) }}</span> {{ $satuanBahan }} masuk stok Gudang Operasional saat batch diselesaikan.
                                        </p>
                                    </td>
                                </tr>
                                @endif
                                </tbody>
                                @empty
                                <tbody><tr><td colspan="10" class="py-3 text-center text-text-muted">Tidak ada bahan pada batch ini.</td></tr></tbody>
                                @endforelse
                        </table>
                    </div>
                @if($bisaIsi)
                    <div class="flex justify-end">
                        <x-button type="submit" variant="primary" size="sm">
                            Simpan Rekonsiliasi
                        </x-button>
                    </div>
                </form>
                @else
                </div>
                @endif
            </x-card>
            @endif

            <!-- Form Selesaikan Batch (Khusus status release) -->
            @can('batch.complete')
            @if($batch->status === 'release')
            <x-card variant="elevated" title="Selesaikan Batch Produksi" subtitle="Input hasil QC. Qty baik otomatis masuk stok gudang." :noPadding="true">
                <form method="POST" action="{{ route('batches.complete', $batch) }}" onsubmit="return ! window.rekonsiliasiBelumDisimpan || confirm('Rekonsiliasi bahan belum disimpan. Selesaikan dengan angka tersimpan?')" class="p-3.5">
                    @csrf
                    @if($tambahanBelum)
                    <div role="alert" class="mb-3 p-3 rounded-[8px] bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs">
                        <p class="font-semibold">Penyelesaian terkunci: bahan tambahan belum dipenuhi.</p>
                        <ul class="mt-1 list-disc pl-4">
                            @foreach($tambahanBelum as $baris)
                            <li>{{ $baris }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                    @if($rekonsiliasiBelum)
                    <div role="alert" class="mb-3 p-3 rounded-[8px] bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs">
                        <p class="font-semibold">Penyelesaian terkunci: rekonsiliasi bahan belum seimbang.</p>
                        <ul class="mt-1 list-disc pl-4">
                            @foreach($rekonsiliasiBelum as $baris)
                            <li>{{ $baris }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                    <script>
                        function batchOutputSync(target, defaultBaik, defaultRusak) {
                            return {
                                target: parseInt(target, 10) || 0,
                                baik: parseInt(defaultBaik, 10) || 0,
                                rusak: parseInt(defaultRusak, 10) || 0,
                                syncFromRusak() {
                                    let r = parseInt(this.rusak, 10);
                                    if (isNaN(r) || r < 0) r = 0;
                                    if (r > this.target) r = this.target;
                                    this.rusak = r;
                                    this.baik = this.target - r;
                                },
                                syncFromBaik() {
                                    let b = parseInt(this.baik, 10);
                                    if (isNaN(b) || b < 0) b = 0;
                                    if (b > this.target) b = this.target;
                                    this.baik = b;
                                    this.rusak = this.target - b;
                                }
                            };
                        }
                    </script>
                    @if($batch->outputs->count() > 1)
                    <table class="w-full text-left text-xs mb-3">
                        <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted font-normal">
                            <tr>
                                <th class="py-2.5 px-3 font-normal">Produk Jadi</th>
                                <th class="py-2.5 px-3 text-right font-normal">Target</th>
                                <th class="py-2.5 px-3 text-right w-36 font-normal">Qty Baik <span class="text-red-500">*</span></th>
                                <th class="py-2.5 px-3 text-right w-36 font-normal">Qty Rusak (Defect)</th>
                                <th class="py-2.5 px-3 text-center w-28 font-normal">Status Imbang</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60 bg-white dark:bg-gray-900">
                            @foreach($batch->outputs as $index => $out)
                            @php
                                $targetOut = (int) round((float) $out->qty_rencana);
                                $defaultBaikOut = old("outputs.{$index}.qty_baik", $targetOut);
                                $defaultRusakOut = old("outputs.{$index}.qty_rusak", 0);
                            @endphp
                            <tr x-data="batchOutputSync({{ $targetOut }}, {{ (int) $defaultBaikOut }}, {{ (int) $defaultRusakOut }})">
                                <td class="py-2.5 px-3 font-medium text-[#101828] dark:text-white">
                                    <input type="hidden" name="outputs[{{ $index }}][id]" value="{{ $out->id }}">
                                    <div class="font-medium">{{ $out->produk?->nama }}</div>
                                    <div class="tabular-nums text-[10px] text-text-muted">{{ $out->produk?->sku }}</div>
                                </td>
                                <td class="py-2.5 px-3 text-right tabular-nums text-text-muted whitespace-nowrap">
                                    {{ \App\Helpers\NumberHelper::formatQty($out->qty_rencana) }} {{ $out->produk?->satuan }}
                                </td>
                                <td class="py-2.5 px-3 text-right">
                                    <input
                                        type="number"
                                        step="1"
                                        min="0"
                                        max="{{ $targetOut }}"
                                        name="outputs[{{ $index }}][qty_baik]"
                                        x-model.number="baik"
                                        @input="syncFromBaik()"
                                        onkeydown="if(event.key === '.' || event.key === ',') event.preventDefault()"
                                        class="w-full text-right border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none tabular-nums rounded-[6px]"
                                        required
                                    >
                                </td>
                                <td class="py-2 px-3 text-right">
                                    <input
                                        type="number"
                                        step="1"
                                        min="0"
                                        max="{{ $targetOut }}"
                                        name="outputs[{{ $index }}][qty_rusak]"
                                        x-model.number="rusak"
                                        @input="syncFromRusak()"
                                        onkeydown="if(event.key === '.' || event.key === ',') event.preventDefault()"
                                        class="w-full text-right border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none tabular-nums rounded-[6px]"
                                        required
                                    >
                                </td>
                                <td class="py-2 px-3 text-center whitespace-nowrap">
                                    <span x-show="(baik + rusak) === target" class="inline-flex items-center gap-1 text-[11px] font-medium text-foreground bg-card dark:bg-card dark:text-foreground px-2 py-0.5 rounded-[6px] border border-border dark:border-border tabular-nums">
                                        &check; Pas (<span x-text="target"></span>)
                                    </span>
                                    <span x-show="(baik + rusak) !== target" class="inline-flex items-center gap-1 text-[11px] font-medium text-rose-700 bg-rose-50 dark:bg-rose-500/10 dark:text-rose-400 px-2 py-0.5 rounded-[6px] border border-rose-200 dark:border-rose-500/20 tabular-nums" x-cloak>
                                        &times; <span x-text="baik + rusak"></span>/<span x-text="target"></span>
                                    </span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @else
                    @php
                        $targetRencana = (int) round((float) $batch->qty_rencana);
                        $defaultBaik = old('qty_baik', old('outputs.0.qty_baik', $targetRencana));
                        $defaultRusak = old('qty_rusak', old('outputs.0.qty_rusak', 0));
                    @endphp
                    <div x-data="batchOutputSync({{ $targetRencana }}, {{ (int) $defaultBaik }}, {{ (int) $defaultRusak }})">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end mb-1">
                            @if($batch->outputs->isNotEmpty())
                                <input type="hidden" name="outputs[0][id]" value="{{ $batch->outputs->first()->id }}">
                            @endif
                            <div>
                                <label class="block text-xs font-medium text-text-active mb-1">
                                    Qty Baik ({{ $batch->produk?->satuan ?? 'Pcs' }}) <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="number"
                                    step="1"
                                    min="0"
                                    max="{{ $targetRencana }}"
                                    name="{{ $batch->outputs->isNotEmpty() ? 'outputs[0][qty_baik]' : 'qty_baik' }}"
                                    x-model.number="baik"
                                    @input="syncFromBaik()"
                                    onkeydown="if(event.key === '.' || event.key === ',') event.preventDefault()"
                                    class="w-full border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none tabular-nums text-right rounded-[6px]"
                                    required
                                >
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-text-active mb-1">
                                    Qty Rusak ({{ $batch->produk?->satuan ?? 'Pcs' }})
                                </label>
                                <input
                                    type="number"
                                    step="1"
                                    min="0"
                                    max="{{ $targetRencana }}"
                                    name="{{ $batch->outputs->isNotEmpty() ? 'outputs[0][qty_rusak]' : 'qty_rusak' }}"
                                    x-model.number="rusak"
                                    @input="syncFromRusak()"
                                    onkeydown="if(event.key === '.' || event.key === ',') event.preventDefault()"
                                    class="w-full border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-1.5 px-2 focus:border-[#111111] dark:focus:border-white outline-none tabular-nums text-right rounded-[6px]"
                                    required
                                >
                            </div>
                            <div>
                                <x-button type="submit" variant="primary" size="sm" class="w-full" :disabled="$tambahanBelum !== [] || $rekonsiliasiBelum !== []">
                                    Simpan Hasil Batch
                                </x-button>
                            </div>
                        </div>
                        <div class="flex items-center justify-between text-[11px] text-text-muted px-0.5 mt-1.5">
                            <span>Target Rencana: <strong class="tabular-nums text-text-active">{{ $targetRencana }} {{ $batch->produk?->satuan ?? 'Pcs' }}</strong></span>
                            <span :class="(baik + rusak) === target ? 'text-foreground dark:text-foreground font-medium' : 'text-rose-600 dark:text-rose-400 font-medium'">
                                Total Input: <span class="tabular-nums" x-text="baik + rusak"></span> / <span class="tabular-nums" x-text="target"></span>
                                <span x-show="(baik + rusak) === target" class="text-foreground dark:text-foreground ml-1">&check; Pas</span>
                                <span x-show="(baik + rusak) !== target" class="text-rose-600 dark:text-rose-400 ml-1">&times; Wajib sama dengan target</span>
                            </span>
                        </div>
                    </div>
                    @endif
                    @if($batch->outputs->count() > 1)
                    <div class="flex justify-end pt-2">
                        <x-button type="submit" variant="primary" size="sm" :disabled="$tambahanBelum !== [] || $rekonsiliasiBelum !== []">
                            Simpan Hasil Batch &amp; Selesaikan
                        </x-button>
                    </div>
                    @endif
                </form>
            </x-card>
            @endif
            @endcan
        </div>

        <!-- Kolom Kanan: Detail QC & Aksi Manajemen -->
        <div class="space-y-5 min-w-0">
            <!-- Hasil QC & Produksi (Jika selesai atau release) -->
            @if(in_array($batch->status, ['release', 'selesai']))
            <x-card variant="elevated" title="Hasil QC & Produksi">
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="bg-[#FBFBFB] dark:bg-gray-800/50 p-3 rounded-[8px] border border-[#e8e8e8] dark:border-border">
                        <p class="text-[11px] font-medium text-text-muted uppercase">Qty Baik</p>
                        <p class="text-xl font-medium text-foreground dark:text-foreground mt-0.5 tabular-nums">
                            {{ $batch->qty_baik !== null ? \App\Helpers\NumberHelper::formatQty($batch->qty_baik) : '-' }}
                        </p>
                    </div>
                    <div class="bg-[#FBFBFB] dark:bg-gray-800/50 p-3 rounded-[8px] border border-[#e8e8e8] dark:border-border">
                        <p class="text-[11px] font-medium text-text-muted uppercase">Qty Rusak</p>
                        <p class="text-xl font-medium text-red-600 dark:text-red-400 mt-0.5 tabular-nums">
                            {{ $batch->qty_rusak !== null ? \App\Helpers\NumberHelper::formatQty($batch->qty_rusak) : '-' }}
                        </p>
                    </div>
                </div>
                <div class="pt-2.5 mt-2.5 border-t border-[#e8e8e8] dark:border-border flex items-center justify-between text-xs">
                    <span class="text-text-muted">Yield QC</span>
                    <span class="font-medium text-[#101828] dark:text-white tabular-nums">
                        {{ $batch->yield() !== null ? number_format($batch->yield(), 1) . '%' : '-' }}
                    </span>
                </div>
                <div class="flex items-center justify-between text-xs pt-1">
                    <span class="text-text-muted">Loss Rate</span>
                    <span class="font-medium text-[#101828] dark:text-white tabular-nums">
                        {{ $batch->lossRate() !== null ? number_format($batch->lossRate(), 1) . '%' : '-' }}
                    </span>
                </div>
            </x-card>
            @endif

            <!-- Panel Aksi Utama -->
            <x-card variant="elevated" title="Kontrol Batch">
                @if($batch->status === 'rencana')
                    @can('batch.release')
                    @if($releaseTerkunci)
                    <x-button type="button" variant="primary" size="md" class="w-full" disabled>
                        Release terkunci
                    </x-button>
                    @php
                        $requestMenunggu = $batch->stockRequests
                            ->where('jenis', 'request_bahan')
                            ->whereNotIn('status', ['selesai', 'ditolak', 'dibatalkan']);
                    @endphp
                    <p class="text-[11px] text-rose-600 dark:text-rose-400 text-center mt-1">Menunggu pemenuhan bahan yang kurang.</p>
                    @forelse($requestMenunggu as $sr)
                    <p class="text-[11px] text-text-muted text-center mt-0.5">
                        <a href="{{ route('requests.show', $sr) }}" class="tabular-nums font-medium text-text-active hover:underline">{{ $sr->no_request }}</a>
                        &middot; {{ ucfirst(str_replace('_', ' ', $sr->status)) }}
                    </p>
                    @empty
                    <p class="text-[11px] text-text-muted text-center mt-0.5">Belum ada Request Bahan yang berjalan.</p>
                    @endforelse
                    @else
                    <form method="POST" action="{{ route('batches.release', $batch) }}">
                        @csrf
                        <x-button type="submit" variant="primary" size="md" class="w-full">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </x-slot:icon>
                            Release & Issue Bahan
                        </x-button>
                    </form>
                    <p class="text-[11px] text-gray-500 text-center mt-1">Menarik stok fisik bahan baku dari gudang operasional.</p>
                    @endif
                    @endcan

                    @can('request.bahan.create')
                    <div class="mt-2.5">
                        @if($hasDeficitFisik)
                        <x-button href="{{ route('requests.create', ['batch_id' => $batch->id]) }}" variant="danger" size="sm" class="w-full">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </x-slot:icon>
                            Buat Request Bahan (Kurang Stok)
                        </x-button>
                        <p class="text-[10px] text-rose-600 text-center mt-1 font-medium">Auto-fill bahan & kuantitas yang kurang ke Request Permintaan.</p>
                        @else
                        <x-button href="{{ route('requests.create', ['batch_id' => $batch->id]) }}" variant="secondary" size="sm" class="w-full">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            </x-slot:icon>
                            + Buat Request Bahan
                        </x-button>
                        <p class="text-[10px] text-gray-500 text-center mt-1">Buat permintaan mutasi bahan untuk batch ini.</p>
                        @endif
                    </div>
                    @endcan

                    @can('batch.cancel')
                    <div x-data="{ cancelOpen: {{ $errors->has('alasan') ? 'true' : 'false' }}, submitting: false }"
                         @keydown.escape.window="cancelOpen = false"
                         class="pt-3 mt-3 border-t border-gray-100 dark:border-border">
                        <button type="button" @click="cancelOpen = true" class="w-full py-1.5 text-xs font-medium text-rose-600 hover:text-rose-800 dark:text-rose-400 dark:hover:text-rose-300 transition cursor-pointer">
                            Batalkan Batch
                        </button>

                        <template x-teleport="body">
                            <div x-effect="if (cancelOpen) $nextTick(() => document.getElementById('batch-cancel-keep')?.focus())">
                                <x-modal name="cancelOpen" maxWidth="sm" bodyClass="bg-white dark:bg-gray-900 p-5 sm:p-6 text-sm text-text-base">
                                    <div class="flex flex-col items-center gap-4 text-center">
                                        <span class="size-11 rounded-full bg-rose-50 dark:bg-rose-500/10 border border-rose-100 dark:border-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0" aria-hidden="true">
                                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/></svg>
                                        </span>
                                        <div class="min-w-0 max-w-76 space-y-2 text-balance">
                                            <h3 id="batch-cancel-title" class="text-base font-semibold text-text-active tracking-tight leading-snug">
                                                Batalkan batch {{ $batch->no_batch }}?
                                            </h3>
                                            <p class="text-sm text-text-base leading-relaxed">
                                                Alokasi bahan ({{ $batch->alokasi->count() }} komponen) akan dilepas dan status batch menjadi Dibatalkan.
                                            </p>
                                            <p class="text-xs text-text-muted leading-relaxed">
                                                Stok fisik tidak terpengaruh, karena bahan baru ditarik saat Release &amp; Issue.
                                            </p>
                                        </div>
                                    </div>

                                    <form id="batch-cancel-form" method="POST" action="{{ route('batches.cancel', $batch) }}" @submit="submitting = true" class="mt-4 text-left">
                                        @csrf
                                        <label for="batch-cancel-alasan" class="block text-xs font-medium text-text-active mb-1">
                                            Alasan pembatalan <span class="text-rose-500">*</span>
                                        </label>
                                        <textarea
                                            id="batch-cancel-alasan"
                                            name="alasan"
                                            rows="3"
                                            maxlength="500"
                                            required
                                            placeholder="Tulis alasan batch dibatalkan"
                                            class="w-full border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white text-xs py-2 px-2.5 focus:border-[#111111] dark:focus:border-white outline-none rounded-[6px] resize-none"
                                        >{{ old('alasan') }}</textarea>
                                        @error('alasan')
                                            <p class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </form>

                                    <x-slot:footer>
                                        <div class="w-full grid grid-cols-2 gap-2">
                                        <button type="button" id="batch-cancel-keep" @click="cancelOpen = false" class="px-3.5 py-2 text-sm font-medium border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-text-active hover:bg-gray-50 dark:hover:bg-gray-800 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900/20 dark:focus-visible:ring-white/30 rounded-[6px]">
                                            Jangan batalkan
                                        </button>
                                        <button type="submit" form="batch-cancel-form" :disabled="submitting" class="px-3.5 py-2 text-sm font-medium bg-rose-600 hover:bg-rose-700 text-white transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-600/40 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900 rounded-[6px]">
                                            <span x-text="submitting ? 'Membatalkan…' : 'Batalkan batch'">Batalkan batch</span>
                                        </button>
                                        </div>
                                    </x-slot:footer>
                                </x-modal>
                            </div>
                        </template>
                    </div>
                    @endcan
                @endif

                @if($batch->status === 'release')
                    @php
                        // Hanya bila ada tambahan yang belum diminta, supaya tidak dobel request.
                        $hasKekuranganRelease = $hasDeficitFisik || collect($rekapBahan)->contains(fn ($rb) => ($rb['kebutuhan'] - $rb['diminta']) > 0.0001);
                    @endphp
                    @if($hasKekuranganRelease)
                    @can('request.bahan.create')
                    <div class="mt-2.5 mb-2.5">
                        <x-button href="{{ route('requests.create', ['batch_id' => $batch->id]) }}" variant="warning" size="sm" class="w-full">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </x-slot:icon>
                            Buat Request Bahan (Kekurangan Stok)
                        </x-button>
                        <p class="text-[10px] text-foreground text-center mt-1 font-medium">Bahan belum lengkap saat produksi berlangsung.</p>
                    </div>
                    @endcan
                    @endif

                    @can('request.bahan.create')
                    @php
                        $adjustOldQty = collect(old('items', []))->mapWithKeys(fn ($row) => [(int) ($row['bahan_id'] ?? 0) => $row['qty'] ?? ''])->all();
                        $adjustHasErrors = $errors->has('items') || $errors->has('alasan') || $errors->has('catatan') || $errors->has('items.*') || $errors->has('evidence');
                    @endphp
                    <div x-data="{
                            adjustOpen: {{ $adjustHasErrors ? 'true' : 'false' }},
                            submitting: false,
                            qty: @js((object) collect($batch->alokasi)->mapWithKeys(fn ($a) => [$a->bahan_id => $adjustOldQty[$a->bahan_id] ?? ''])->all()),
                            get filled() { return Object.values(this.qty).filter(v => parseFloat(v) > 0).length; }
                         }"
                         @keydown.escape.window="adjustOpen = false"
                         class="mt-2.5">
                        <x-button type="button" variant="secondary" size="sm" class="w-full" @click="adjustOpen = true">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                            </x-slot:icon>
                            Penyesuaian Bahan
                        </x-button>
                        <p class="text-[10px] text-text-muted text-center mt-1">Bahan terpakai lebih dari resep? Catat di sini, Request Bahan dibuat otomatis.</p>

                        <template x-teleport="body">
                            <div x-effect="if (adjustOpen) $nextTick(() => document.getElementById('adjust-alasan')?.focus())">
                                <x-modal name="adjustOpen" maxWidth="2xl" :title="'Penyesuaian Bahan Batch ' . e($batch->no_batch)" :subtitle="'Isi qty bahan tambahan, catatan, dan lampirkan evidence bila ada. Request Bahan ke ' . e($gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat') . ' dibuat dan langsung diajukan ke Manajer.'" bodyClass="bg-white dark:bg-gray-900 p-3.5 sm:p-5 flex flex-col gap-4 overflow-y-auto custom-scrollbar flex-1 text-sm text-text-base">
                                    <form id="batch-adjust-form" method="POST" action="{{ route('batches.adjust-bahan', $batch) }}" enctype="multipart/form-data" @submit="submitting = true" class="space-y-4">
                                        @csrf

                                        @if($errors->has('items') || $errors->has('items.*'))
                                        <div role="alert" class="p-3 rounded-[8px] bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs">
                                            {{ $errors->first('items') ?: collect($errors->get('items.*'))->flatten()->first() }}
                                        </div>
                                        @endif

                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                            <div>
                                                <label for="adjust-alasan" class="block text-xs font-medium text-text-active mb-1">Alasan <span class="text-rose-500">*</span></label>
                                                <select id="adjust-alasan" name="alasan" required class="w-full h-9 border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 px-2.5 text-xs text-text-active focus:outline-none focus:border-[#111111] dark:focus:border-white rounded-[6px]">
                                                    @foreach(['penguapan' => 'Penguapan', 'tumpah' => 'Tumpah', 'susut' => 'Susut / selisih takar', 'rusak' => 'Bahan rusak / tidak layak', 'lainnya' => 'Lainnya'] as $val => $label)
                                                        <option value="{{ $val }}" @selected(old('alasan', 'penguapan') === $val)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                @error('alasan')<p class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                                            </div>
                                            <div>
                                                <label for="adjust-catatan" class="block text-xs font-medium text-text-active mb-1">Catatan <span class="text-rose-500">*</span></label>
                                                <input id="adjust-catatan" type="text" name="catatan" maxlength="300" required value="{{ old('catatan') }}" placeholder="Mis. suhu ruang tinggi, botol bocor" class="w-full h-9 border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 px-2.5 text-xs text-text-active focus:outline-none focus:border-[#111111] dark:focus:border-white rounded-[6px]">
                                                @error('catatan')<p class="mt-1 text-[11px] font-medium text-rose-600">{{ $message }}</p>@enderror
                                            </div>
                                        </div>

                                        <div class="overflow-x-auto border border-[#E8E8E8] dark:border-border rounded-[8px]">
                                            <table class="w-full text-left text-xs">
                                                <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-b border-[#e8e8e8] dark:border-border text-text-muted">
                                                    <tr>
                                                        <th scope="col" class="py-2 px-3 font-normal">Bahan Baku</th>
                                                        <th scope="col" class="py-2 px-3 text-right font-normal whitespace-nowrap">Di-Issue</th>
                                                        <th scope="col" class="py-2 px-3 text-right font-normal w-40">Tambahan Dibutuhkan</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-[#e8e8e8] dark:divide-gray-800/60">
                                                    @foreach($batch->alokasi as $i => $a)
                                                    <tr>
                                                        <td class="py-2 px-3">
                                                            <input type="hidden" name="items[{{ $i }}][bahan_id]" value="{{ $a->bahan_id }}">
                                                            <div class="font-medium text-text-active">{{ $a->bahan->nama }}</div>
                                                            <div class="tabular-nums text-[11px] text-text-muted">{{ $a->bahan->sku }}</div>
                                                        </td>
                                                        <td class="py-2 px-3 text-right tabular-nums text-text-muted whitespace-nowrap">
                                                            {{ \App\Helpers\NumberHelper::formatQty($a->qty_dialokasikan) }} {{ $a->bahan->satuan }}
                                                        </td>
                                                        <td class="py-2 px-3">
                                                            <div class="flex items-center gap-1.5">
                                                                <input type="number" step="1" min="0" inputmode="decimal"
                                                                       name="items[{{ $i }}][qty]"
                                                                       x-model="qty[{{ $a->bahan_id }}]"
                                                                       placeholder="0"
                                                                       aria-label="Tambahan {{ $a->bahan->nama }}"
                                                                       class="w-full h-8 text-right border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-text-active text-xs px-2 focus:outline-none focus:border-[#111111] dark:focus:border-white tabular-nums rounded-[6px]">
                                                                <span class="text-text-muted w-8 shrink-0">{{ $a->bahan->satuan }}</span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>

                                        <x-file-dropzone name="evidence" id="adjust-evidence"
                                                         :notice="$adjustHasErrors ? 'Bila tadi sudah melampirkan file, pilih ulang.' : null" />
                                    </form>

                                    <x-slot:footer>
                                        <span class="mr-auto text-[11px] text-text-muted tabular-nums" x-text="filled > 0 ? filled + ' bahan akan diminta' : 'Belum ada qty diisi'"></span>
                                        <button type="button" @click="adjustOpen = false" class="px-3.5 py-2 text-sm font-medium border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-text-active hover:bg-gray-50 dark:hover:bg-gray-800 transition cursor-pointer rounded-[6px] focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900/20 dark:focus-visible:ring-white/30">
                                            Batal
                                        </button>
                                        <button type="submit" form="batch-adjust-form" :disabled="submitting || filled === 0" class="px-3.5 py-2 text-sm font-medium bg-[#111111] hover:bg-black text-white dark:bg-white dark:text-gray-900 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed rounded-[6px] focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900/30 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900">
                                            <span x-text="submitting ? 'Membuat request…' : 'Buat Request Bahan'">Buat Request Bahan</span>
                                        </button>
                                    </x-slot:footer>
                                </x-modal>
                            </div>
                        </template>
                    </div>
                    @endcan
                @endif

                @if($batch->status === 'selesai')
                    @if($batch->transferKirim)
                    <div class="py-3 px-3.5 bg-card dark:bg-card border border-border dark:border-border rounded-[8px] text-xs">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="font-medium text-foreground dark:text-foreground flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-foreground dark:text-foreground shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Pengiriman Selesai
                            </span>
                            <x-badge variant="success" size="xs">
                                {{ ucfirst($batch->transferKirim->status) }}
                            </x-badge>
                        </div>
                        <p class="text-[11px] text-foreground dark:text-foreground leading-relaxed">
                            Produk jadi telah dikirim ke fulfillment hub via dokumen <a href="{{ route('transfers.show', $batch->transferKirim) }}" class="tabular-nums font-medium underline hover:text-foreground dark:hover:text-foreground">{{ $batch->transferKirim->no_transaksi }}</a>.
                        </p>
                        <div class="mt-2.5 pt-2 border-t border-border dark:border-border flex items-center justify-between">
                            <span class="text-[10px] text-foreground dark:text-foreground tabular-nums">Tujuan: {{ $batch->gudangTujuan?->nama ?? 'Fulfillment' }}</span>
                            <a href="{{ route('transfers.show', $batch->transferKirim) }}" class="text-xs font-medium text-foreground dark:text-foreground hover:text-foreground dark:hover:text-foreground flex items-center gap-1">
                                Dokumen Transfer &rarr;
                            </a>
                        </div>
                    </div>
                    @else
                        @can('transfer.produk_jadi.create')
                        <form method="POST" action="{{ route('batches.kirim', $batch) }}">
                            @csrf
                            <x-button type="submit" variant="primary" size="md" class="w-full">
                                <x-slot:icon>
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l3-3m-3 3L9 8m-5 5h2.586a1 1 0 01.707.293l2.414 2.414a1 1 0 00.707.293h3.172a1 1 0 00.707-.293l2.414-2.414a1 1 0 01.707-.293H20"/></svg>
                                </x-slot:icon>
                                Kirim ke Fulfillment
                            </x-button>
                        </form>
                        <div class="mt-2 text-center">
                            <x-button href="{{ route('transfers.create', ['jenis' => 'kirim_produk_jadi', 'batch_id' => $batch->id]) }}" variant="secondary" size="sm" class="w-full">
                                Buat Transfer Produk Jadi
                            </x-button>
                        </div>
                        <p class="text-[11px] text-text-muted text-center mt-1">Buat dokumen transfer produk jadi ke fulfillment hub.</p>
                        @endcan
                    @endif
                @endif

                @if($batch->status === 'dibatalkan')
                    <div class="p-3.5 bg-red-50/90 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-[10px] text-xs">
                        <h4 class="font-semibold text-red-900 dark:text-red-200">Batch ini telah dibatalkan</h4>
                        <dl class="mt-2.5 space-y-0.5">
                            <dt class="text-[11px] text-red-700 dark:text-red-300">Alasan pembatalan</dt>
                            <dd class="text-red-950 dark:text-red-100 leading-relaxed whitespace-pre-line wrap-break-word">{{ $pembatalan['alasan'] ?? 'Tidak tercatat. Batch ini dibatalkan sebelum alasan wajib diisi.' }}</dd>
                        </dl>
                        @if(!empty($pembatalan['oleh']) || !empty($pembatalan['waktu']))
                        <p class="mt-2.5 pt-2 border-t border-red-200 dark:border-red-500/20 text-[11px] text-red-700 dark:text-red-300 tabular-nums">
                            Dibatalkan{{ !empty($pembatalan['oleh']) ? ' oleh ' . $pembatalan['oleh'] : '' }}{{ !empty($pembatalan['waktu']) ? ' pada ' . $pembatalan['waktu']->format('d/m/Y H:i') : '' }}
                        </p>
                        @endif
                    </div>
                @endif
            </x-card>

            <!-- Ringkasan Info Sistem -->
            <x-card variant="elevated" title="Informasi Sistem">
                <div class="space-y-2 text-xs text-text-muted">
                    <div class="flex justify-between">
                        <span>No Batch</span>
                        <span class="tabular-nums text-[#101828] dark:text-white font-medium">{{ $batch->no_batch }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Tipe Produk</span>
                        <span class="capitalize text-[#101828] dark:text-white font-medium">{{ $batch->produk ? str_replace('_', ' ', $batch->produk->tipe) : 'Multi-Produk' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Satuan Unit</span>
                        <span class="text-[#101828] dark:text-white font-medium">{{ $batch->produk?->satuan ?? 'Unit' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Dibuat Pada</span>
                        <span class="text-[#101828] dark:text-white font-medium">{{ $batch->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                </div>
            </x-card>
        </div>
    </div>

    <!-- Log & Jejak Riwayat Audit Dokumen Batch -->
    @canany(['batch.audit', 'audit.view'])
    <div class="mt-6">
        <x-operational-audit-history :abilities="['batch.audit', 'audit.view']" :auditable="$batch" title="Jejak Riwayat Audit Dokumen Batch {{ $batch->no_batch }}" />
    </div>
    @endcanany
</x-app-layout>
