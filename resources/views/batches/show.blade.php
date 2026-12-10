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
    <dl class="card-elevated rounded-[14px] border border-border bg-border grid grid-cols-2 lg:grid-cols-4 gap-px overflow-hidden mb-5">
        <div class="bg-card p-4 min-w-0">
            <dt class="text-[12px] text-muted-foreground">Target Rencana</dt>
            <dd class="mt-1 tabular-nums text-foreground"><span class="text-[20px] font-semibold tracking-[-0.02em]">{{ \App\Helpers\NumberHelper::formatQty($batch->qty_rencana) }}</span> <span class="text-[13px] text-muted-foreground">{{ $satuanBatch }}</span></dd>
            <dd class="text-[12px] text-muted-foreground">{{ $batch->alokasi->count() }} komponen resep</dd>
        </div>
        <div class="bg-card p-4 min-w-0">
            <dt class="text-[12px] text-muted-foreground">Rute Gudang</dt>
            <dd class="mt-1 text-[13px] font-semibold text-foreground leading-snug">{{ $batch->gudangOperasional?->nama ?? 'Belum Ditentukan' }}</dd>
            <dd class="text-[12px] text-muted-foreground leading-snug">produk jadi ke {{ $batch->gudangTujuan?->nama ?? 'Fulfillment Pusat' }}</dd>
        </div>
        <div class="bg-card p-4 min-w-0">
            <dt class="text-[12px] text-muted-foreground">Kesiapan Bahan</dt>
            <dd class="mt-1 text-[16px] font-semibold leading-snug {{ $readinessTone === 'danger' ? 'text-rose-600 dark:text-rose-400' : 'text-foreground' }}">{{ $readinessSummary['value'] }}</dd>
            <dd class="text-[12px] text-muted-foreground">{{ $readinessSummary['subtitle'] }}</dd>
        </div>
        <div class="bg-card p-4 min-w-0">
            <dt class="text-[12px] text-muted-foreground">Hasil Produksi</dt>
            @if($batch->qty_baik !== null)
                <dd class="mt-1 tabular-nums text-foreground"><span class="text-[20px] font-semibold tracking-[-0.02em]">{{ $batch->yield() !== null ? number_format($batch->yield(), 1) . '%' : '-' }}</span> <span class="text-[13px] text-muted-foreground">yield</span></dd>
                <dd class="text-[12px] text-muted-foreground tabular-nums">Baik {{ \App\Helpers\NumberHelper::formatQty($batch->qty_baik) }} · Rusak {{ \App\Helpers\NumberHelper::formatQty($batch->qty_rusak ?? 0) }} · Loss Rate {{ $batch->lossRate() !== null ? number_format($batch->lossRate(), 1) . '%' : '-' }}</dd>
            @else
                <dd class="mt-1 text-[16px] font-semibold leading-snug text-muted-foreground">Belum ada</dd>
                <dd class="text-[12px] text-muted-foreground">Dicatat saat batch diselesaikan</dd>
            @endif
        </div>
    </dl>

    @php
        $requestMenunggu = $batch->stockRequests
            ->where('jenis', 'request_bahan')
            ->whereNotIn('status', ['selesai', 'ditolak', 'dibatalkan']);
        [$langkahJudul, $langkahIsi] = match (true) {
            $batch->status === 'rencana' && $releaseTerkunci => ['Lengkapi bahan dulu', 'Stok fisik di ' . ($batch->gudangOperasional?->nama ?? 'Gudang Operasional') . ' belum cukup. Menunggu pemenuhan bahan yang kurang.'],
            $batch->status === 'rencana' => ['Release & Issue bahan', 'Stok bahan ditarik dari gudang operasional.'],
            $batch->status === 'release' => ['Catat pemakaian bahan, lalu selesaikan batch', null],
            $batch->status === 'selesai' && $batch->transferKirim !== null => ['Pengiriman Selesai', 'Produk jadi telah dikirim ke ' . ($batch->gudangTujuan?->nama ?? 'Fulfillment') . '.'],
            $batch->status === 'selesai' => ['Kirim produk jadi', 'Buat dokumen transfer produk jadi ke fulfillment hub.'],
            default => [null, null],
        };
    @endphp

    @if($batch->status === 'dibatalkan')
    <section class="mb-5 p-4 sm:p-5 bg-red-50/90 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 rounded-[14px] text-xs">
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
    </section>
    @else
    <section aria-label="Langkah berikut" class="mb-5 card-elevated rounded-[14px] border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 p-4 sm:px-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="min-w-0">
            <h2 class="text-[15px] font-semibold text-text-active tracking-[-0.01em]">{{ $langkahJudul }}</h2>
            @if($langkahIsi)<p class="mt-0.5 text-xs text-text-muted max-w-[68ch]">{{ $langkahIsi }}</p>@endif
            @if($batch->status === 'rencana' && $releaseTerkunci)
                @forelse($requestMenunggu as $sr)
                <p class="mt-0.5 text-xs text-text-muted">
                    <a href="{{ route('requests.show', $sr) }}" class="tabular-nums font-medium text-text-active hover:underline">{{ $sr->no_request }}</a>
                    &middot; {{ ucfirst(str_replace('_', ' ', $sr->status)) }}
                </p>
                @empty
                <p class="mt-0.5 text-xs text-text-muted">Belum ada Request Bahan yang berjalan.</p>
                @endforelse
            @endif
        </div>

        <div class="flex flex-wrap items-center md:justify-end gap-2 shrink-0">
            @if($batch->status === 'rencana')
                    @can('batch.cancel')
                    <div x-data="{ cancelOpen: {{ $errors->has('alasan') ? 'true' : 'false' }}, submitting: false }"
                         @keydown.escape.window="cancelOpen = false">
                        <button type="button" @click="cancelOpen = true" class="px-2 py-2 text-xs font-medium text-rose-600 hover:text-rose-800 dark:text-rose-400 dark:hover:text-rose-300 transition cursor-pointer">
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
                @can('request.bahan.create')
                <x-button href="{{ route('requests.create', ['batch_id' => $batch->id]) }}" :variant="$hasDeficitFisik ? 'danger' : 'secondary'" size="sm">
                    {{ $hasDeficitFisik ? 'Buat Request Bahan (Kurang Stok)' : 'Buat Request Bahan' }}
                </x-button>
                @endcan

                @can('batch.release')
                @if($releaseTerkunci)
                <x-button type="button" variant="primary" size="sm" disabled>
                    Release terkunci
                </x-button>
                @else
                <form method="POST" action="{{ route('batches.release', $batch) }}">
                    @csrf
                    <x-button type="submit" variant="primary" size="sm">
                        Release & Issue Bahan
                    </x-button>
                </form>
                @endif
                @endcan
            @endif

            @if($batch->status === 'release')
                    @can('request.bahan.create')
                    @php
                        $adjustOldQty = collect(old('items', []))->mapWithKeys(fn ($row) => [(int) ($row['bahan_id'] ?? 0) => $row['qty'] ?? ''])->all();
                        $adjustHasErrors = $errors->has('items') || $errors->has('alasan') || $errors->has('catatan') || $errors->has('items.*') || $errors->has('evidence');
                    @endphp
                    <div x-data="{
                            adjustOpen: {{ $adjustHasErrors ? 'true' : 'false' }},
                            submitting: false,
                            qty: @js((object) $barisRekonsiliasi->mapWithKeys(fn ($r) => [$r->bahan_id => $adjustOldQty[$r->bahan_id] ?? ''])->all()),
                            get filled() { return Object.values(this.qty).filter(v => parseFloat(v) > 0).length; }
                         }"
                         @keydown.escape.window="adjustOpen = false">
                        <x-button type="button" variant="secondary" size="sm" @click="adjustOpen = true">
                            <x-slot:icon>
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                            </x-slot:icon>
                            Penyesuaian Bahan
                        </x-button>

                        <template x-teleport="body">
                            <div x-effect="if (adjustOpen) $nextTick(() => document.getElementById('adjust-alasan')?.focus())">
                                <x-modal name="adjustOpen" maxWidth="2xl" :title="'Penyesuaian Bahan Batch ' . e($batch->no_batch)" :subtitle="'Request ke ' . e($gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat') . ' langsung diajukan ke Manajer.'" bodyClass="bg-white dark:bg-gray-900 p-3.5 sm:p-5 flex flex-col gap-4 overflow-y-auto custom-scrollbar flex-1 text-sm text-text-base">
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
                                            <table class="tbl-rapi">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Bahan</th>
                                                        <th scope="col" class="num">Total</th>
                                                        <th scope="col" class="num w-40">Tambahan</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($barisRekonsiliasi->values() as $i => $r)
                                                    <tr class="baris">
                                                        <td class="font-medium">
                                                            <input type="hidden" name="items[{{ $i }}][bahan_id]" value="{{ $r->bahan_id }}">
                                                            {{ $r->bahan?->nama }}
                                                            <span class="sub">{{ $r->bahan?->sku }}</span>
                                                        </td>
                                                        <td class="num redup">
                                                            {{ \App\Helpers\NumberHelper::formatQty($r->total) }} {{ $r->bahan?->satuan }}
                                                        </td>
                                                        <td>
                                                            <div class="flex items-center gap-1.5">
                                                                <input type="number" step="1" min="0" inputmode="decimal"
                                                                       name="items[{{ $i }}][qty]"
                                                                       x-model="qty[{{ $r->bahan_id }}]"
                                                                       placeholder="0"
                                                                       aria-label="Tambahan {{ $r->bahan?->nama }}"
                                                                       class="w-full h-8 text-right border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-text-active text-xs px-2 focus:outline-none focus:border-[#111111] dark:focus:border-white tabular-nums rounded-[6px]">
                                                                <span class="text-text-muted w-8 shrink-0">{{ $r->bahan?->satuan }}</span>
                                                            </div>
                                                            @isset($perluDiminta[$r->bahan_id])
                                                            <p data-kurang="{{ $r->bahan_id }}" class="mt-1 text-right text-[11px] font-medium text-amber-600 dark:text-amber-400">Kurang {{ \App\Helpers\NumberHelper::formatQty($perluDiminta[$r->bahan_id]) }} {{ $r->bahan?->satuan }}</p>
                                                            @endisset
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
                    <x-badge :variant="$batch->transferKirim->status" size="xs">{{ ucfirst($batch->transferKirim->status) }}</x-badge>
                    <x-button href="{{ route('transfers.show', $batch->transferKirim) }}" variant="secondary" size="sm">
                        Transfer {{ $batch->transferKirim->no_transaksi }}
                    </x-button>
                @else
                    @can('transfer.produk_jadi.create')
                    <x-button href="{{ route('transfers.create', ['jenis' => 'kirim_produk_jadi', 'batch_id' => $batch->id]) }}" variant="secondary" size="sm">
                        Buat Transfer Produk Jadi
                    </x-button>
                    <form method="POST" action="{{ route('batches.kirim', $batch) }}">
                        @csrf
                        <x-button type="submit" variant="primary" size="sm">
                            Kirim ke Fulfillment
                        </x-button>
                    </form>
                    @endcan
                @endif
            @endif
        </div>
    </section>
    @endif


    @php
        $isBatchSelesai = $batch->status === 'selesai';
        $isBatchRelease = $batch->status === 'release';
        $sudahDiissue = $isBatchRelease || $isBatchSelesai;
    @endphp

    <div class="space-y-5 min-w-0">
        <!-- Tabel Produk Jadi Luaran (Multi-Output Batch) -->
        @if($batch->outputs->count() > 1 || (! $batch->produk && $batch->outputs->isNotEmpty()))
        <x-card variant="elevated" title="Produk Jadi Luaran" :noPadding="true">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Produk Jadi Luaran">
                <table class="tbl-rapi">
                    <thead>
                        <tr>
                            <th scope="col">Produk</th>
                            <th scope="col" class="num">Target</th>
                            <th scope="col" class="num">Baik</th>
                            <th scope="col" class="num">Rusak</th>
                            <th scope="col" class="num">Yield</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($batch->outputs as $out)
                        <tr class="baris">
                            <td class="font-medium">{{ $out->produk?->nama }}<span class="sub">{{ $out->produk?->sku }} · {{ $out->produk?->satuan }}</span></td>
                            <td class="num">{{ \App\Helpers\NumberHelper::formatQty($out->qty_rencana) }}</td>
                            <td class="num">{{ $out->qty_baik !== null ? \App\Helpers\NumberHelper::formatQty($out->qty_baik) : '-' }}</td>
                            <td class="num {{ (float) $out->qty_rusak > 0 ? 'text-rose-700 dark:text-rose-400' : '' }}">{{ $out->qty_rusak !== null ? \App\Helpers\NumberHelper::formatQty($out->qty_rusak) : '-' }}</td>
                            <td class="num">{{ $out->yield() !== null ? number_format($out->yield(), 1) . '%' : '-' }}</td>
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
        <x-card variant="elevated" title="Rekonsiliasi Bahan Baku" subtitle="Terpakai + Loss + Kembali = Total" :noPadding="true">
            @if($bisaIsi)
            <form id="rekonsiliasi-form" method="POST" action="{{ route('batches.opname', $batch) }}" oninput="window.rekonsiliasiBelumDisimpan = true" >
                @csrf
                @if($errors->has('items') || $errors->has('items.*') || $errors->has('items.*.*'))
                <div role="alert" class="m-4 p-3 rounded-[8px] bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/20 text-rose-700 dark:text-rose-300 text-xs">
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
            <div>
            @endif
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Tabel Rekonsiliasi Bahan Baku">
<table class="tbl-rapi">
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2" class="lekat align-bottom">Bahan</th>
                                <th scope="colgroup" colspan="3" class="mid sela">Pembanding transfer</th>
                                <th scope="colgroup" colspan="6" class="mid sela">Pemakaian</th>
                                <th scope="col" rowspan="2" class="sela align-bottom">Alasan &amp; Keterangan</th>
                            </tr>
                            <tr>
                                <th scope="col" class="num sela">Resep</th>
                                <th scope="col" class="num" title="Transfer awal untuk batch ini, qty baik">Diterima</th>
                                <th scope="col" class="num" title="Diterima di atas resep, tetap di Gudang Operasional">Lebih</th>
                                <th scope="col" class="num sela">Tambahan</th>
                                <th scope="col" class="num">Total</th>
                                <th scope="col" class="num">Terpakai</th>
                                <th scope="col" class="num">Loss</th>
                                <th scope="col" class="num">Kembali</th>
                                <th scope="col" class="num">Selisih</th>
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
                                $jejak = $jejakBahan[$r->bahan_id];
                            @endphp
                            <tbody @if($bisaIsi) x-data="{
                                    menunggu: {{ $menunggu }},
                                    total: {{ $r->total }},
                                    terpakai: {{ (float) $terpakai }},
                                    loss: {{ (float) $loss }},
                                    kembali: {{ (float) $kembali }},
                                    get selisih() {
                                        const s = this.total - (Number(this.terpakai) || 0) - (Number(this.loss) || 0) - (Number(this.kembali) || 0);
                                        return Math.abs(s) < (Number.isInteger(this.total) ? 0.0001 : 1) ? 0 : s;
                                    },
                                    get perluAlasan() { return Number(this.loss) > 0 || this.selisih < 0; },
                                    angka(v) { return Number(v || 0).toLocaleString('id-ID'); }
                                }" @endif>
                            <tr>
                                <td class="lekat font-medium">{{ $r->bahan?->nama }}<span class="sub">{{ $satuanBahan }}</span></td>
                                <td class="num sela redup">{{ $qty($r->resep) }}</td>
                                <td class="num redup">{{ $jejak->diterima > 0 ? $qty($jejak->diterima) : '-' }}</td>
                                <td class="num {{ $jejak->lebih > 0 ? 'font-semibold' : 'redup' }}">{{ $jejak->lebih > 0 ? '+' . $qty($jejak->lebih) : '-' }}</td>
                                <td class="num sela redup">{{ $r->tambahan > 0 ? '+' . $qty($r->tambahan) : '-' }}</td>
                                <td class="num font-semibold">{{ $qty($r->total) }}</td>
                                @if($bisaIsi)
                                <td class="num">
                                    <input type="hidden" name="items[{{ $index }}][bahan_id]" value="{{ $r->bahan_id }}">
                                    <input type="number" step="1" min="0" name="items[{{ $index }}][pemakaian_aktual]" value="{{ $terpakai }}" x-model="terpakai" aria-label="Terpakai {{ $r->bahan?->nama }}" class="{{ $inputKelas }}" required>
                                </td>
                                <td class="num">
                                    <input type="number" step="1" min="0" name="items[{{ $index }}][qty_loss]" value="{{ $loss }}" x-model="loss" aria-label="Loss {{ $r->bahan?->nama }}" class="{{ $inputKelas }}">
                                </td>
                                <td class="num">
                                    <input type="number" step="1" min="0" name="items[{{ $index }}][qty_kembali]" value="{{ $kembali }}" x-model="kembali" aria-label="Kembali {{ $r->bahan?->nama }}" class="{{ $inputKelas }}">
                                </td>
                                <td class="num font-semibold" :class="selisih === 0 ? '' : 'text-rose-600 dark:text-rose-400'">
                                    <span x-text="selisih.toLocaleString('id-ID')">{{ $qty($selisihAwal) }}</span>
                                </td>
                                <td class="sela min-w-44">
                                    @php $perluAlasan = (float) $loss > 0 || $selisihAwal < 0; @endphp
                                    <span class="redup" x-show="! perluAlasan" @if($perluAlasan) style="display: none" @endif>-</span>
                                    <div class="space-y-1.5" x-show="perluAlasan" @if(! $perluAlasan) style="display: none" @endif>
                                        <select name="items[{{ $index }}][alasan]" aria-label="Alasan {{ $r->bahan?->nama }}" class="w-full min-w-32 {{ $teksKelas }}">
                                            <option value="">Pilih alasan</option>
                                            @foreach(\App\Services\BahanTambahanService::ALASAN as $val => $label)
                                            <option value="{{ $val }}" @selected(old("items.{$index}.alasan", $op?->alasan ?? $tercatat?->alasan) === $val)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="items[{{ $index }}][keterangan]" value="{{ old("items.{$index}.keterangan", $op?->keterangan ?? $tercatat?->keterangan) }}" placeholder="Keterangan" aria-label="Keterangan {{ $r->bahan?->nama }}" class="w-full {{ $teksKelas }}">
                                    </div>
                                </td>
                                @else
                                <td class="num">{{ $op ? $qty($op->pemakaian_aktual) : '-' }}</td>
                                <td class="num">{{ $baru ? $qty($op->qty_loss) : '-' }}</td>
                                <td class="num">{{ $baru ? $qty($op->qty_kembali) : '-' }}</td>
                                <td class="num">{{ $selisihAwal === null ? '-' : $qty($selisihAwal) }}</td>
                                <td class="sela redup">
                                    {{ \App\Services\BahanTambahanService::ALASAN[$op?->alasan] ?? '-' }}
                                    @if(filled($op?->keterangan))<span class="sub">{{ $op->keterangan }}</span>@endif
                                </td>
                                @endif
                            </tr>
                            @if($bisaIsi)
                            @php
                                $kurang = (float) $kembali <= 0 && $selisihAwal < 0 ? -$selisihAwal : 0;
                                $sembunyi = fn (bool $tampil) => $tampil ? '' : ' style="display: none"';
                            @endphp
                            <tr class="ket" x-show="selisih !== 0"{!! $sembunyi($selisihAwal != 0) !!}>
                                <td colspan="11" aria-live="polite">
                                    <p class="text-rose-600 dark:text-rose-400" x-show="selisih > 0" data-info="sisa"{!! $sembunyi($selisihAwal > 0) !!}>
                                        <span x-text="angka(selisih)">{{ $qty(max(0, $selisihAwal)) }}</span> {{ $satuanBahan }} belum jelas ke mana.
                                    </p>
                                    <p class="text-rose-600 dark:text-rose-400" x-show="selisih < 0 && Number(kembali) > 0" data-info="lebih"{!! $sembunyi($selisihAwal < 0 && (float) $kembali > 0) !!}>
                                        Melebihi total <span x-text="angka(-selisih)">{{ $qty(max(0, -$selisihAwal)) }}</span> {{ $satuanBahan }}. Kurangi Kembali.
                                    </p>
                                    <p class="text-amber-700 dark:text-amber-400" x-show="selisih < 0 && ! Number(kembali) && -selisih > menunggu" data-info="request"{!! $sembunyi($kurang > $menunggu) !!}>
                                        Kurang <span x-text="angka(-selisih - menunggu)">{{ $qty(max(0, $kurang - $menunggu)) }}</span> {{ $satuanBahan }}.
                                        @can('request.bahan.create')
                                        Simpan, lalu buat Request lewat Penyesuaian Bahan.
                                        @else
                                        Simpan, lalu minta rekan yang berizin membuat Request.
                                        @endcan
                                    </p>
                                    <p class="text-amber-700 dark:text-amber-400" x-show="selisih < 0 && ! Number(kembali) && -selisih <= menunggu" data-info="menunggu"{!! $sembunyi($kurang > 0 && $kurang <= $menunggu) !!}>
                                        {{ $qty($menunggu) }} {{ $satuanBahan }} sudah diminta, menunggu diterima.
                                    </p>
                                </td>
                            </tr>
                            @endif
                        </tbody>
                        @empty
                        <tbody><tr><td colspan="11" class="mid redup">Tidak ada bahan pada batch ini.</td></tr></tbody>
                        @endforelse
                    </table>
                </div>
            @if($bisaIsi)
                <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-3 border-t border-[#e8e8e8] dark:border-border">
                    <details class="text-xs text-text-muted min-w-0">
                        <summary class="cursor-pointer py-1 w-fit rounded-[4px] hover:text-text-active focus-visible:outline-2 focus-visible:outline-current">Aturan pengisian</summary>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5 max-w-[75ch]">
                            <li>Diterima dan Lebih hanya pembanding; kelebihan tetap di stok Gudang Operasional.</li>
                            @if($bisaIsi)
                            <li>Selisih harus 0 agar batch bisa diselesaikan.</li>
                            <li>Terpakai + Loss di atas Total: batch terkunci sampai Request Bahan dibuat dan diterima.</li>
                            <li>Loss wajib beralasan, masuk Barang Rusak, tidak masuk HPP.</li>
                            <li>Kembali masuk stok saat batch diselesaikan.</li>
                            @endif
                        </ul>
                    </details>
                    <x-button type="submit" variant="primary" size="sm" class="ml-auto">
                        Simpan Rekonsiliasi
                    </x-button>
                </div>
            </form>
            @else
                <div class="px-5 py-2 border-t border-[#e8e8e8] dark:border-border">
                    <details class="text-xs text-text-muted min-w-0">
                        <summary class="cursor-pointer py-1 w-fit rounded-[4px] hover:text-text-active focus-visible:outline-2 focus-visible:outline-current">Aturan pengisian</summary>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5 max-w-[75ch]">
                            <li>Diterima dan Lebih hanya pembanding; kelebihan tetap di stok Gudang Operasional.</li>
                            @if($bisaIsi)
                            <li>Selisih harus 0 agar batch bisa diselesaikan.</li>
                            <li>Terpakai + Loss di atas Total: batch terkunci sampai Request Bahan dibuat dan diterima.</li>
                            <li>Loss wajib beralasan, masuk Barang Rusak, tidak masuk HPP.</li>
                            <li>Kembali masuk stok saat batch diselesaikan.</li>
                            @endif
                        </ul>
                    </details>
                </div>
            </div>
            @endif
            {{-- Di luar tabel rekonsiliasi supaya rincian tidak ikut terpotong saat tabel digeser. --}}
            @if($barisRekonsiliasi->isNotEmpty())
            <div class="border-t border-[#e8e8e8] dark:border-border divide-y divide-[#e8e8e8] dark:divide-gray-800/60 px-5">
                @foreach($barisRekonsiliasi as $r)
                    @include('batches._jejak-bahan', [
                        'jejak' => $jejakBahan[$r->bahan_id],
                        'opname' => $r->opname?->formatBaru() ? $r->opname : null,
                        'namaBahan' => $r->bahan?->nama,
                        'satuan' => $r->bahan?->satuan,
                    ])
                @endforeach
            </div>
            @endif
        </x-card>
        @endif

        <!-- Form Selesaikan Batch (Khusus status release) -->
        @can('batch.complete')
        @if($batch->status === 'release')
        <x-card variant="elevated" title="Selesaikan Batch Produksi" :noPadding="true">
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
                    @if($perluDiminta)
                    <p class="mt-1 font-medium">
                        @can('request.bahan.create')
                        Buat Request Bahan lewat tombol Penyesuaian Bahan.
                        @else
                        Minta rekan yang berizin membuat Request lewat Penyesuaian Bahan.
                        @endcan
                    </p>
                    @endif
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
                <table class="tbl-rapi mb-3">
                    <thead>
                        <tr>
                            <th scope="col">Produk Jadi</th>
                            <th scope="col" class="num">Target</th>
                            <th scope="col" class="num w-36">Qty Baik <span class="text-red-500">*</span></th>
                            <th scope="col" class="num w-36">Qty Rusak</th>
                            <th scope="col" class="mid w-28">Imbang</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($batch->outputs as $index => $out)
                        @php
                            $targetOut = (int) round((float) $out->qty_rencana);
                            $defaultBaikOut = old("outputs.{$index}.qty_baik", $targetOut);
                            $defaultRusakOut = old("outputs.{$index}.qty_rusak", 0);
                        @endphp
                        <tr class="baris" x-data="batchOutputSync({{ $targetOut }}, {{ (int) $defaultBaikOut }}, {{ (int) $defaultRusakOut }})">
                            <td class="font-medium">
                                <input type="hidden" name="outputs[{{ $index }}][id]" value="{{ $out->id }}">
                                {{ $out->produk?->nama }}
                                <span class="sub">{{ $out->produk?->sku }} · {{ $out->produk?->satuan }}</span>
                            </td>
                            <td class="num redup">
                                {{ \App\Helpers\NumberHelper::formatQty($out->qty_rencana) }}
                            </td>
                            <td class="num">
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
                            <td class="num">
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
                            <td class="mid whitespace-nowrap">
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

        <!-- Tabel Alokasi Bahan Baku (BOM Explode) -->
        @php
            $isBatchSelesai = $batch->status === 'selesai';
            $isBatchRelease = $batch->status === 'release';
            $sudahDiissue = $isBatchRelease || $isBatchSelesai;
            $jumlahKolom = $isBatchSelesai ? 11 : ($isBatchRelease ? 7 : 6);
            $angkaQty = fn ($v) => \App\Helpers\NumberHelper::formatQty($v);
        @endphp
        <x-lipat title="Alokasi Bahan Baku & Stok Gudang" :hint="$batch->alokasi->count() . ' komponen'" :open="! $sudahDiissue">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Tabel Alokasi Bahan Baku">
                <table class="tbl-rapi">
                    <thead>
                        <tr>
                            <th scope="col" class="lekat">Bahan</th>
                            @if($sudahDiissue)
                                <th scope="col" class="num">Di-Issue (BOM)</th>
                                <th scope="col" class="num">Tambahan</th>
                                <th scope="col" class="num">Total Bahan</th>
                                @if($isBatchSelesai)
                                    <th scope="col" class="num">Saldo Pasca-Issue</th>
                                    <th scope="col">Waktu Dilepas</th>
                                    <th scope="col" class="num">Terpakai</th>
                                    <th scope="col" class="num">Loss</th>
                                    <th scope="col" class="num">Kembali</th>
                                    <th scope="col">Status</th>
                                @else
                                    <th scope="col" class="num">Stok Fisik Ops</th>
                                    <th scope="col" class="num" title="Stok fisik di {{ $gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat' }}">Stok GD BB Pusat</th>
                                @endif
                            @else
                                <th scope="col" class="num">Kebutuhan</th>
                                <th scope="col" class="num">Stok Fisik Ops</th>
                                <th scope="col" class="num" title="Stok fisik di {{ $gudangPusat?->nama ?? 'Gudang Bahan Baku Pusat' }}">Stok GD BB Pusat</th>
                                <th scope="col">Status</th>
                            @endif
                            <th scope="col"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($batch->alokasi as $a)
                        @php
                            $w = $earlyWarnings[$a->id] ?? null;
                            $audit = $selesaiAudits[$a->id] ?? null;
                            $satuan = $a->bahan->satuan ?? '';
                        @endphp
                        <tr class="baris">
                            <td class="lekat font-medium">{{ $a->bahan->nama }}<span class="sub">{{ $a->bahan->sku }} · {{ $satuan }}</span></td>
                            @if($sudahDiissue)
                                @php
                                    $qtyIssued = (float) ($audit['qty_issued'] ?? $a->qty_dialokasikan);
                                    $qtyTambahan = (float) ($tambahanDiterima[$a->bahan_id] ?? 0);
                                    $qtyMenunggu = (float) ($tambahanMenunggu[$a->bahan_id] ?? 0);
                                @endphp
                                <td class="num">{{ $angkaQty($qtyIssued) }}</td>
                                <td class="num">
                                    @if($qtyTambahan > 0) +{{ $angkaQty($qtyTambahan) }} @endif
                                    @if($qtyMenunggu > 0)<span class="sub text-amber-600 dark:text-amber-400">{{ $angkaQty($qtyMenunggu) }} {{ $satuan }} menunggu</span>@endif
                                    @if($qtyTambahan <= 0 && $qtyMenunggu <= 0)<span class="redup">-</span>@endif
                                </td>
                                <td class="num font-semibold">{{ $angkaQty($qtyIssued + $qtyTambahan) }}</td>
                                @if($isBatchSelesai)
                                    <td class="num">{{ $audit && $audit['saldo_pasca_issue'] !== null ? $angkaQty($audit['saldo_pasca_issue']) : '-' }}</td>
                                    <td class="whitespace-nowrap tabular-nums redup">{{ $audit && $audit['released_at'] ? $audit['released_at']->format('d/m/Y H:i') : '-' }}</td>
                                    <td class="num">
                                        @if($audit && $audit['has_opname'])
                                            {{ $angkaQty($audit['opname_aktual']) }}
                                            @php $variance = (float) ($audit['opname_variance'] ?? 0); @endphp
                                            <span class="sub">{{ abs($variance) < 0.0001 ? 'Sesuai BOM' : ($variance > 0 ? '+' : '-') . $angkaQty(abs($variance)) . ' ' . $satuan }}</span>
                                        @else
                                            <span class="redup">Belum opname</span>
                                        @endif
                                    </td>
                                    @foreach(['qty_loss', 'qty_kembali'] as $kolom)
                                        <td class="num">{{ ($audit[$kolom] ?? null) !== null ? $angkaQty($audit[$kolom]) : '-' }}</td>
                                    @endforeach
                                    <td>
                                        @if($a->status === 'dilepas')
                                            <x-badge variant="success" size="sm" :pill="true">Dilepas · Selesai</x-badge>
                                        @else
                                            <x-badge variant="neutral" :pill="true">{{ ucfirst($a->status) }}</x-badge>
                                        @endif
                                    </td>
                                @else
                                    <td class="num">{{ $angkaQty($w['stok_fisik_op'] ?? 0) }}</td>
                                    <td class="num redup">{{ $angkaQty($w['stok_pusat'] ?? 0) }}</td>
                                @endif
                            @else
                                <td class="num font-semibold">{{ $angkaQty($a->qty_dialokasikan) }}</td>
                                <td class="num">{{ $w ? $angkaQty($w['stok_fisik_op']) : '-' }}</td>
                                <td class="num redup">{{ $w ? $angkaQty($w['stok_pusat']) : '-' }}</td>
                                <td>
                                    @if($batch->status !== 'rencana')
                                        <x-badge variant="gray">{{ ucfirst($a->status) }}</x-badge>
                                    @elseif($w && $w['is_cukup_fisik'])
                                        <x-badge variant="success" size="xs">Cukup</x-badge>
                                    @else
                                        <x-badge variant="danger" size="xs">Kurang {{ $angkaQty($w['kurang_fisik'] ?? 0) }}</x-badge>
                                    @endif
                                </td>
                            @endif
                            <td class="num"><a href="{{ route('stok.ledger', $a->bahan_id) }}" class="text-xs font-medium hover:underline" aria-label="Kartu Stok {{ $a->bahan->nama }}">Kartu Stok</a></td>
                        </tr>
                        @empty
                        <tr><td colspan="{{ $jumlahKolom }}" class="mid redup">Resep BOM untuk produk ini belum dikonfigurasi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-lipat>

        <!-- Rekap Pemenuhan Bahan per Batch (FR-PRD-05, TC-41) -->
        @if($showProgresPemenuhan ?? !empty($rekapBahan))
        <x-card variant="elevated" title="Progres Pemenuhan Bahan Baku" :noPadding="true">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Progres Pemenuhan Bahan Baku">
                <table class="tbl-rapi">
                    <thead>
                        <tr>
                            <th scope="col">Bahan</th>
                            <th scope="col" class="num">{{ $batch->status === 'release' ? 'Kebutuhan Tambahan' : 'Kebutuhan BOM' }}</th>
                            <th scope="col" class="num">Diminta</th>
                            <th scope="col" class="num">Diterima</th>
                            <th scope="col" class="num">Kekurangan</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rekapBahan as $rb)
                        @php $sisa = max(0, $rb['kebutuhan'] - $rb['diterima']); @endphp
                        <tr class="baris">
                            <td class="font-medium">{{ $rb['nama'] }}<span class="sub">{{ $rb['sku'] }} · {{ $rb['satuan'] }}</span></td>
                            <td class="num">{{ \App\Helpers\NumberHelper::formatQty($rb['kebutuhan']) }}</td>
                            <td class="num">{{ \App\Helpers\NumberHelper::formatQty($rb['diminta']) }}</td>
                            <td class="num">{{ \App\Helpers\NumberHelper::formatQty($rb['diterima']) }}</td>
                            <td class="num {{ $sisa > 0 ? 'font-semibold' : 'redup' }}">{{ $sisa > 0 ? \App\Helpers\NumberHelper::formatQty($sisa) : '-' }}</td>
                            <td>
                                @if($rb['diterima'] >= $rb['kebutuhan'])
                                    <x-badge variant="success" size="xs">Lengkap</x-badge>
                                @elseif($rb['diminta'] >= $rb['kebutuhan'])
                                    <x-badge variant="primary" size="xs">{{ $batch->status === 'release' ? 'Menunggu' : 'Dikirim' }}</x-badge>
                                @else
                                    <x-badge variant="warning" size="xs">Kurang diminta</x-badge>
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
        <x-lipat title="Dokumen Request & Transfer Terkait" :hint="($batch->stockRequests->count() + $batch->modernTransfers->count()) . ' dokumen'">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Dokumen Request dan Transfer">
                <table class="tbl-rapi">
                    <thead>
                        <tr>
                            <th scope="col">Dokumen</th>
                            <th scope="col">Dari</th>
                            <th scope="col">Ke</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($batch->stockRequests as $sr)
                        <tr class="baris">
                            <td class="whitespace-nowrap">
                                <a href="{{ route('requests.show', $sr) }}" class="tabular-nums font-medium hover:underline">{{ $sr->no_request }}</a>
                                <span class="sub">Request</span>
                            </td>
                            <td class="redup">{{ $sr->gudangPemohon?->nama ?? '-' }}</td>
                            <td class="redup">{{ $sr->gudangTujuan?->nama ?? '-' }}</td>
                            <td><x-badge :variant="$sr->status" size="xs">{{ ucfirst(str_replace('_', ' ', $sr->status)) }}</x-badge></td>
                        </tr>
                        @endforeach
                        @foreach($batch->modernTransfers as $trf)
                        <tr class="baris">
                            <td class="whitespace-nowrap">
                                <a href="{{ route('transfers.show', $trf) }}" class="tabular-nums font-medium hover:underline">{{ $trf->no_transaksi }}</a>
                                <span class="sub">Transfer</span>
                            </td>
                            <td class="redup">{{ $trf->gudangAsal?->nama ?? '-' }}</td>
                            <td class="redup">{{ $trf->gudangTujuan?->nama ?? '-' }}</td>
                            <td><x-badge :variant="$trf->status" size="xs">{{ ucfirst($trf->status) }}</x-badge></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-lipat>
        @endif

        {{-- Riwayat Penyesuaian Bahan (penguapan, tumpah, dll.) --}}
        @if(!empty($riwayatPenyesuaian))
        @php
            $alasanLabels = ['penguapan' => 'Penguapan', 'tumpah' => 'Tumpah', 'susut' => 'Susut / selisih takar', 'rusak' => 'Bahan rusak', 'lainnya' => 'Lainnya'];
        @endphp
        <x-lipat title="Riwayat Penyesuaian Bahan" :hint="count($riwayatPenyesuaian) . ' penyesuaian'">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Riwayat Penyesuaian Bahan">
                <table class="tbl-rapi">
                    <thead>
                        <tr>
                            <th scope="col">Waktu</th>
                            <th scope="col">Alasan</th>
                            <th scope="col">Bahan Tambahan</th>
                            <th scope="col">Request</th>
                            <th scope="col">Evidence</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($riwayatPenyesuaian as $adj)
                        <tr class="baris">
                            <td class="whitespace-nowrap tabular-nums">
                                {{ $adj['waktu']?->format('d/m/Y H:i') }}
                                <span class="sub">{{ $adj['oleh'] }}</span>
                            </td>
                            <td class="max-w-64 wrap-break-word">
                                {{ $alasanLabels[$adj['alasan']] ?? ucfirst((string) $adj['alasan']) }}
                                @if(filled($adj['catatan']))<span class="sub">{{ $adj['catatan'] }}</span>@endif
                            </td>
                            <td>
                                @forelse($adj['items'] as $it)
                                    <div class="tabular-nums whitespace-nowrap">{{ $it->produk?->nama ?? '-' }} <span class="redup">+{{ \App\Helpers\NumberHelper::formatQty($it->qty_diminta) }} {{ $it->produk?->satuan }}</span></div>
                                @empty
                                    <span class="redup">-</span>
                                @endforelse
                            </td>
                            <td class="whitespace-nowrap">
                                @if($adj['request'])
                                    <a href="{{ route('requests.show', $adj['request']) }}" class="tabular-nums font-medium hover:underline">{{ $adj['request']->no_request }}</a>
                                    <span class="sub">{{ ucfirst(str_replace('_', ' ', $adj['request']->status)) }}</span>
                                @else
                                    <span class="redup">-</span>
                                @endif
                            </td>
                            <td>
                                @php $evidences = $adj['items']->filter(fn ($it) => filled($it->evidence_path)); @endphp
                                @if($adj['request']?->evidence_path)
                                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($adj['request']->evidence_path) }}" target="_blank" rel="noopener" class="block whitespace-nowrap font-medium hover:underline">Lihat file</a>
                                @endif
                                @foreach($evidences as $it)
                                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($it->evidence_path) }}" target="_blank" rel="noopener" class="block whitespace-nowrap font-medium hover:underline">{{ $it->produk?->nama }}</a>
                                @endforeach
                                @if(! $adj['request']?->evidence_path && $evidences->isEmpty())
                                    <span class="redup">-</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-lipat>
        @endif
    </div>

    <!-- Log & Jejak Riwayat Audit Dokumen Batch -->
    @canany(['batch.audit', 'audit.view'])
    <div class="mt-6">
        <x-operational-audit-history :abilities="['batch.audit', 'audit.view']" :auditable="$batch" title="Jejak Riwayat Audit Dokumen Batch {{ $batch->no_batch }}" />
    </div>
    @endcanany
</x-app-layout>
