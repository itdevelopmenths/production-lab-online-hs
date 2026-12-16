<x-app-layout title="Buat Draft Purchase Order">
    @php
        $oldItems = old('items');
        $oldTermins = old('termins');
        $rows = [];
        if (is_array($oldItems)) {
            foreach ($oldItems as $item) {
                $p = \App\Models\Produk::find($item['produk_id'] ?? null);
                $qtySatuanBeli = $item['qty_satuan_beli'] ?? $item['qty'] ?? '';
                $satuanBeli = $item['satuan_beli'] ?? ($p?->satuan ?? '');
                $faktorKonversi = (float) ($item['faktor_konversi'] ?? 1);
                $baseQty = (float) ($item['qty'] ?? (($qtySatuanBeli !== '' ? (float)$qtySatuanBeli : 0) * $faktorKonversi));
                $rows[] = [
                    'produk_id' => $item['produk_id'] ?? '',
                    'qty_satuan_beli' => $qtySatuanBeli,
                    'satuan_beli' => $satuanBeli,
                    'faktor_konversi' => $faktorKonversi,
                    'qty' => $baseQty,
                    'harga' => $item['harga_total'] ?? '',
                    'valas' => $item['harga_total_valas'] ?? '',
                    'satuan' => $p?->satuan ?? '',
                    'selectedItem' => $p ? [
                        'id' => $p->id,
                        'sku' => $p->sku,
                        'nama' => $p->nama,
                        'satuan' => $p->satuan,
                        'harga_hpp' => (float) $p->harga_hpp,
                    ] : null,
                ];
            }
        } elseif (!empty($prefilledItems)) {
            foreach ($prefilledItems as $item) {
                $p = \App\Models\Produk::find($item['produk_id'] ?? null);
                $qtySatuanBeli = $item['qty_satuan_beli'] ?? $item['qty'] ?? '';
                $satuanBeli = $item['satuan_beli'] ?? ($item['satuan_dasar'] ?? ($p?->satuan ?? ''));
                $faktorKonversi = (float) ($item['faktor_konversi'] ?? 1);
                $baseQty = (float) ($item['qty'] ?? (($qtySatuanBeli !== '' ? (float)$qtySatuanBeli : 0) * $faktorKonversi));
                $hargaTotal = (float) ($item['harga_total'] ?? 0);
                if ($hargaTotal <= 0 && $baseQty > 0 && (float)($item['harga_satuan'] ?? 0) > 0) {
                    $hargaTotal = round($baseQty * (float)$item['harga_satuan'], 2);
                }
                $rows[] = [
                    'produk_id' => $item['produk_id'] ?? '',
                    'qty_satuan_beli' => $qtySatuanBeli,
                    'satuan_beli' => $satuanBeli,
                    'faktor_konversi' => $faktorKonversi,
                    'qty' => $baseQty,
                    'harga' => $hargaTotal ?: '',
                    'satuan' => $p?->satuan ?? ($item['satuan_dasar'] ?? ''),
                    'selectedItem' => $p ? [
                        'id' => $p->id,
                        'sku' => $p->sku,
                        'nama' => !empty($item['nama_varian']) ? ($p->nama . ' - Varian: ' . $item['nama_varian']) : ($item['nama'] ?? $p->nama),
                        'satuan' => $p->satuan,
                        'harga_hpp' => (float) $p->harga_hpp,
                    ] : [
                        'id' => $item['produk_id'] ?? '',
                        'sku' => $item['sku'] ?? '',
                        'nama' => $item['nama'] ?? '',
                        'satuan' => $item['satuan_dasar'] ?? '',
                        'harga_hpp' => (float) ($item['harga_hpp'] ?? 0),
                    ],
                ];
            }
        }

        $termins = [];
        if (is_array($oldTermins)) {
            foreach ($oldTermins as $tm) {
                $termins[] = [
                    'tanggal_tempo' => $tm['tanggal_tempo'] ?? '',
                    'nominal_tagihan' => (float) ($tm['nominal_tagihan'] ?? 0),
                    'valas' => $tm['nominal_valas'] ?? '',
                    'keterangan' => $tm['keterangan'] ?? '',
                ];
            }
        }

        $initialData = [
            'supplierId' => (string) old('supplier_id', $defaultSupplierId ?? ''),
            'skemaBayar' => old('skema_bayar', 'cash'),
            'headerDiskon' => (float) old('diskon_total', 0),
            'headerPpn' => (float) old('ppn_nominal', 0),
            'headerOngkir' => (float) old('ongkos_kirim', 0),
            'headerAdj' => (float) old('adjustment', 0),
            'mataUang' => old('mata_uang', 'USD'),
            'kursValas' => old('kurs_valas', ''),
            'diskonValas' => old('diskon_valas', ''),
            'ppnValas' => old('ppn_valas', ''),
            'ongkirValas' => old('ongkir_valas', ''),
            'adjValas' => old('adjustment_valas', ''),
            'rows' => $rows,
            'termins' => $termins,
        ];
    @endphp

    <div class="w-full space-y-4">
        <x-page-header
            title="Buat Draft Purchase Order"
            :breadcrumbs="['Inventori' => null, 'Analisa Stok' => route('analisa.index'), 'Buat Draft PO' => null]"
            :backUrl="route('analisa.index')"
        />

        {{-- Banner Panduan Rekomendasi --}}
        <div class="rounded-[12px] border border-[#E8E8E8] dark:border-gray-800 bg-white dark:bg-gray-900 p-4 sm:p-5 flex flex-wrap items-start justify-between gap-4 shadow-[0_1px_2px_rgba(0,0,0,0.04)]">
            <div class="flex items-start gap-3.5">
                <div class="size-10 rounded-[10px] border border-[#E8E8E8] dark:border-gray-700 bg-[#fafafa] dark:bg-gray-800 text-[#111111] dark:text-white flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                </div>
                <div>
                    <h4 class="text-sm font-medium text-[#101828] dark:text-white">Formulir Pengadaan dari Analisa Stok</h4>
                    <p class="text-xs text-[#667085] dark:text-gray-400 mt-0.5 leading-relaxed">
                        Daftar bahan baku di bawah ini dimuat berdasarkan rekomendasi perhitungan batas minimum & rumus MOQ. Anda dapat memilih supplier rekanan, menyesuaikan kuantitas beli, atau menambah dan menghapus baris item sesuai kebutuhan.
                    </p>
                </div>
            </div>
            <div class="text-right shrink-0">
                <span class="text-xs text-[#667085] dark:text-gray-400 block">Total Baris Terisi</span>
                <span class="text-base font-medium text-[#101828] dark:text-white tabular-nums">{{ count($rows) }} Bahan</span>
            </div>
        </div>

        <div x-data="poForm({{ Js::from($initialData) }})" x-init="init()">
            <form method="POST" action="{{ route('analisa.create-po.store') }}" @submit="if(submitting) { $event.preventDefault(); return false; } if(blockTerminMismatch($event)) return false; submitting = true">
            @csrf
            <div class="bg-gray-50 dark:bg-gray-950 border border-[#E8E8E8] dark:border-gray-800 rounded-[12px] p-3 sm:p-4 space-y-3">
                {{-- Section 1: Informasi Header PO & Lokasi --}}
                <x-form-section card title="Informasi Purchase Order" subtitle="Identitas pengadaan, supplier rekanan, gudang tujuan, dan nomor invoice">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-x-4 gap-y-3">
                        <x-form-field name="supplier_id" label="Pemasok / Supplier" :required="true" help="Daftar rekanan aktif terverifikasi">
                            <x-select name="supplier_id" variant="seamless" placeholder="— Pilih Supplier —" :required="true" x-model="supplierId">
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" @selected(old('supplier_id', $defaultSupplierId ?? '') == $s->id)>
                                        {{ $s->nama }} ({{ ucfirst($s->kategori) }})
                                    </option>
                                @endforeach
                            </x-select>
                        </x-form-field>

                        <x-form-field name="gudang_id" label="Lokasi PO (Gudang Tujuan)" help="Gudang penerima saat barang datang">
                            <x-select name="gudang_id" variant="seamless" placeholder="— Pilih Gudang Penerima —">
                                @foreach($gudang as $g)
                                    <option value="{{ $g->id }}" @selected(old('gudang_id') == $g->id)>
                                        {{ $g->nama }} ({{ ucwords(str_replace('_', ' ', $g->tipe)) }})
                                    </option>
                                @endforeach
                            </x-select>
                        </x-form-field>

                        <x-form-field name="no_invoice" label="No Invoice / Vendor Ref" help="Kosongkan jika ingin dibuat otomatis oleh sistem">
                            <x-input type="text" name="no_invoice" variant="seamless" value="{{ old('no_invoice') }}" placeholder="Otomatis (cth: INV/PO/202609/0001)" />
                        </x-form-field>

                        <x-form-field name="tanggal" label="Tanggal PO" :required="true">
                            <x-input type="date" name="tanggal" variant="seamless" value="{{ old('tanggal', date('Y-m-d')) }}" :required="true" />
                        </x-form-field>

                        <x-form-field name="eta" label="Estimasi Kedatangan (ETA)" help="Perkiraan pesanan tiba di gudang">
                            <x-input type="date" name="eta" variant="seamless" value="{{ old('eta') }}" />
                        </x-form-field>

                        <x-form-field name="sumber_dana" label="Sumber Dana / Rekening">
                            <x-input type="text" name="sumber_dana" variant="seamless" value="{{ old('sumber_dana', 'BCA Operasional') }}" placeholder="Contoh: BCA Operasional" />
                        </x-form-field>

                        <x-form-field name="skema_bayar" label="Skema Pembayaran" :required="true">
                            <x-select name="skema_bayar" x-model="skemaBayar" variant="seamless">
                                <option value="cash">Tunai (Cash / Transfer Penuh)</option>
                                <option value="tempo">Tempo (Jatuh Tempo Tunggal)</option>
                                <option value="termin">Termin (Pembayaran Bertahap / Cicil)</option>
                            </x-select>
                        </x-form-field>

                        <div x-show="skemaBayar === 'tempo'" x-cloak>
                            <x-form-field name="tanggal_tempo" label="Jatuh Tempo Pembayaran (Deadline)" :required="true" help="Batas akhir pelunasan tagihan tempo">
                                <x-input type="date" name="tanggal_tempo" variant="seamless" x-bind:required="skemaBayar === 'tempo'" value="{{ old('tanggal_tempo') }}" />
                            </x-form-field>
                        </div>
                    </div>
                </x-form-section>

                @include('purchasing.partials.impor-header', ['card' => true])

                {{-- Card 2: Rincian Bahan yang Dipesan --}}
                <x-card title="Daftar Bahan Baku" subtitle="Input kuantitas dan total harga per bahan. Diskon, PPN, ongkir, dan adjustment diatur pada formulir Global di bawah dan dialokasikan ke HPP secara realtime." :noPadding="true" class="relative z-20" overflow="visible">
                    <x-slot:icon>
                        <svg class="size-5 text-[#111111] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    </x-slot:icon>
                    <div class="overflow-visible min-h-[220px]">
                        <table class="w-full text-sm">
                            <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 font-medium text-[13px]">
                                <tr>
                                    <th class="px-4 py-3 text-left w-[36%]">Bahan Baku <span class="text-rose-500">*</span></th>
                                    <th class="px-3 py-3 text-left w-56">Kuantitas & Satuan Beli <span class="text-rose-500">*</span></th>
                                    <th class="px-3 py-3 text-right w-44">Total Harga <span x-show="isImpor()" x-cloak x-text="'(' + mataUang + ')'"></span> <span class="text-rose-500">*</span></th>
                                    <th class="px-4 py-3 text-right w-52 bg-gray-100/70 dark:bg-gray-800 text-[#101828] dark:text-white font-medium">HPP / Satuan Dasar</th>
                                    <th class="px-2 py-3 text-center w-12">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E8E8E8] dark:divide-gray-800 bg-white dark:bg-gray-900">
                                <template x-for="(row, i) in rows" :key="i">
                                    <tr
                                        class="hover:bg-muted/40 transition"
                                        :style="'position: relative; z-index: ' + (activeRow === i ? 200 : (100 - i))"
                                        @hs-dropdown-opened.window="if ($event.detail === `items[${i}][produk_id]`) activeRow = i"
                                        @hs-dropdown-closed.window="if ($event.detail === `items[${i}][produk_id]` && activeRow === i) activeRow = null"
                                        @product-selected="onProductSelected(row, $event.detail)"
                                    >
                                        {{-- Kolom 1: Produk Search Select --}}
                                        <td class="px-4 py-3" :style="activeRow === i ? 'position: relative; z-index: 200;' : ''">
                                             <div
                                                x-data="productSearchSelect({
                                                    name: `items[${i}][produk_id]`,
                                                    selectedId: row.produk_id,
                                                    selectedItem: row.selectedItem,
                                                    filterTipe: ['bahan', 'kemas'],
                                                    supplierId: () => supplierId,
                                                    placeholder: '— Pilih Bahan / Kemasan —',
                                                    url: '{{ route('produk.select-data', [], false) }}'
                                                })"
                                                x-init="init()"
                                                class="relative w-full"
                                                :class="open ? 'z-[9999]' : 'z-10'"
                                                style="position: relative;"
                                                @click.outside="open = false; if (activeRow === i) activeRow = null"
                                                @keydown.escape.window="open = false; if (activeRow === i) activeRow = null"
                                                @hs-dropdown-opened.window="if ($event.detail && $event.detail !== `items[${i}][produk_id]`) open = false"
                                            >
                                                <input type="hidden" :name="`items[${i}][produk_id]`" :value="selectedId" required>

                                                <div
                                                    @click="activeRow = i; toggle()"
                                                    role="button"
                                                    tabindex="0"
                                                    @keydown.enter.prevent="activeRow = i; toggle()"
                                                    @keydown.space.prevent="activeRow = i; toggle()"
                                                    class="w-full flex items-center justify-between text-left rounded-lg border border-input bg-background px-3 py-2 text-xs shadow-xs hover:border-foreground/30 focus:outline-none focus:ring-1 focus:ring-ring transition cursor-pointer select-none"
                                                >
                                                    <div class="flex items-center gap-1.5 truncate flex-1 min-w-0 pointer-events-none">
                                                        <template x-if="selectedItem">
                                                            <div class="flex items-center gap-1.5 truncate">
                                                                <span class="tabular-nums text-foreground font-medium bg-muted px-1.5 py-0.5 rounded-md border border-border text-[10px]" x-text="selectedItem.sku"></span>
                                                                <span class="font-medium text-foreground truncate" x-text="selectedItem.nama"></span>
                                                                <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border" x-text="selectedItem.satuan"></span>
                                                            </div>
                                                        </template>
                                                        <template x-if="!selectedItem">
                                                            <span class="text-muted-foreground font-normal" x-text="placeholder"></span>
                                                        </template>
                                                    </div>
                                                    <div class="flex items-center gap-1 ml-1 shrink-0 pointer-events-none">
                                                        <svg class="w-3.5 h-3.5 text-muted-foreground transition-transform duration-150" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                                                    </div>
                                                </div>

                                                <template x-if="selectedItem">
                                                    <div class="mt-1 flex items-center gap-1.5 text-[10px] tabular-nums">
                                                        <span class="text-muted-foreground">HPP Lama:</span>
                                                        <template x-if="parseFloat(selectedItem.harga_hpp || 0) > 0">
                                                            <span class="font-medium text-foreground dark:text-foreground bg-card px-1.5 py-0.5 rounded-md border border-border" x-text="'Rp ' + formatHpp(selectedItem.harga_hpp) + (selectedItem.satuan ? ' / ' + selectedItem.satuan : '')"></span>
                                                        </template>
                                                        <template x-if="!parseFloat(selectedItem.harga_hpp || 0)">
                                                            <span class="text-muted-foreground italic bg-muted px-1.5 py-0.5 rounded-md border border-border">Belum ada HPP</span>
                                                        </template>
                                                    </div>
                                                </template>

                                                <div
                                                    x-show="open"
                                                    x-cloak
                                                    style="display: none; position: absolute; left: 0; top: 100%; z-index: 9999; width: 100%; box-sizing: border-box;"
                                                    class="absolute left-0 top-full z-[9999] mt-1.5 w-full min-w-64 sm:min-w-80 max-w-[calc(100vw-2rem)] bg-card rounded-xl border border-border shadow-xl text-xs overflow-hidden"
                                                >
                                                    <div class="p-2.5 border-b border-border bg-muted/50 flex items-center gap-2">
                                                        <svg class="w-3.5 h-3.5 text-muted-foreground shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                                        <input type="text" x-model="search" @input="onSearch($event)" @keydown.enter.prevent="fetchItems(1, false)" x-ref="searchInput" placeholder="Cari nama / SKU bahan..." class="w-full bg-background border border-input px-2.5 py-1.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring rounded-[6px]" />
                                                    </div>

                                                    <div class="max-h-48 overflow-y-auto divide-y divide-border">
                                                        <template x-for="item in items" :key="item.id">
                                                            <div @click="select(item)" :class="selectedId == item.id ? 'bg-muted text-foreground font-medium' : 'text-foreground hover:bg-muted/50'" class="px-3.5 py-2.5 cursor-pointer transition flex items-center justify-between gap-2 select-none">
                                                                <div class="flex items-center gap-2 truncate pointer-events-none">
                                                                    <span class="tabular-nums text-foreground font-medium bg-muted px-1.5 py-0.5 rounded-md border border-border text-[10px]" x-text="item.sku"></span>
                                                                    <span class="truncate font-medium text-foreground" x-text="item.nama"></span>
                                                                </div>
                                                                <div class="flex items-center gap-1.5 shrink-0 pointer-events-none">
                                                                    <span class="text-[9px] tabular-nums text-foreground dark:text-foreground bg-card px-1.5 py-0.5 rounded-md border border-border" x-text="'HPP: Rp ' + formatHpp(item.harga_hpp || 0)"></span>
                                                                    <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border" x-text="item.satuan"></span>
                                                                </div>
                                                            </div>
                                                        </template>
                                                        <div x-show="!loading && items.length === 0" class="py-3 text-center text-muted-foreground">Tidak ada produk cocok.</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        {{-- Kolom 2: Qty Satuan Beli & Konversi --}}
                                        <td class="px-4 py-3">
                                            <div class="space-y-1.5">
                                                <div class="flex items-center gap-1.5">
                                                    {{-- Input Qty Satuan Beli --}}
                                                    <input
                                                        type="number"
                                                        step="1"
                                                        min="1"
                                                        :name="`items[${i}][qty_satuan_beli]`"
                                                        x-model.number="row.qty_satuan_beli"
                                                        @input="updateRowQty(row)"
                                                        placeholder="Qty"
                                                        required
                                                        class="w-24 border border-input bg-background text-xs py-2 px-2.5 tabular-nums text-right text-foreground focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                    />

                                                    {{-- Dropdown Satuan Beli --}}
                                                    <select
                                                        :name="`items[${i}][satuan_beli]`"
                                                        x-model="row.satuan_beli"
                                                        @change="onSatuanBeliChange(row)"
                                                        class="flex-1 border border-input bg-background text-xs py-2 px-2 text-foreground focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                    >
                                                        <template x-for="opt in getUomOptions(row.satuan, row.satuan_beli, row.faktor_konversi)" :key="opt.code">
                                                            <option :value="opt.code" x-text="opt.label" :selected="opt.code === row.satuan_beli || opt.code.toLowerCase() === (row.satuan_beli || '').toLowerCase()"></option>
                                                        </template>
                                                    </select>
                                                </div>

                                                {{-- Custom Factor Input --}}
                                                <template x-if="row.satuan_beli === 'custom'">
                                                    <div class="flex items-center gap-1 mt-1 text-[10px] bg-card p-1.5 rounded-md border border-border">
                                                        <span class="text-foreground dark:text-foreground font-medium">1 unit =</span>
                                                        <input
                                                            type="number"
                                                            step="any"
                                                            min="0.0001"
                                                            :name="`items[${i}][faktor_konversi]`"
                                                            x-model.number="row.faktor_konversi"
                                                            @input="updateRowQty(row)"
                                                            class="w-16 text-right py-0.5 px-1.5 text-xs border border-input bg-background tabular-nums text-foreground rounded-[6px]"
                                                            placeholder="Faktor"
                                                            required
                                                        />
                                                        <span class="text-foreground dark:text-foreground tabular-nums" x-text="row.satuan"></span>
                                                    </div>
                                                </template>
                                                <template x-if="row.satuan_beli !== 'custom'">
                                                    <input type="hidden" :name="`items[${i}][faktor_konversi]`" :value="row.faktor_konversi">
                                                </template>

                                                {{-- Live Indicator Kuantitas Fisik Masuk Gudang --}}
                                                <div class="text-[10px] tabular-nums text-foreground bg-muted px-2 py-0.5 rounded-md border border-border flex items-center justify-between mt-1 select-none" x-show="row.qty > 0 && row.satuan_beli && row.satuan_beli.toLowerCase() !== (row.satuan || '').toLowerCase()">
                                                    <span class="text-muted-foreground">Masuk fisik:</span>
                                                    <span class="font-medium text-foreground" x-text="formatQty(row.qty) + ' ' + (row.satuan || '')"></span>
                                                </div>

                                                {{-- Hidden Base Qty Input Sent to Backend --}}
                                                <input type="hidden" :name="`items[${i}][qty]`" :value="row.qty">
                                            </div>
                                        </td>

                                        {{-- Kolom 3: Total Harga Kotor --}}
                                        <td class="px-4 py-3">
                                            <div class="relative flex items-center">
                                                <input type="hidden" :name="`items[${i}][harga_total]`" :value="row.harga">
                                                <input
                                                    type="text"
                                                    inputmode="numeric"
                                                    :value="formatThousand(row.harga)"
                                                    @input="updateRowField(row, 'harga', $event)"
                                                    x-show="!isImpor()"
                                                    :required="!isImpor()"
                                                    @keydown="handleKeyDown($event)"
                                                    placeholder="0"
                                                    class="w-full border border-input bg-background text-xs py-2 px-2.5 tabular-nums text-right text-foreground focus:border-ring focus:ring-1 focus:ring-ring shadow-xs font-medium rounded-[6px]"
                                                />
                                            </div>
                                            @include('purchasing.partials.impor-row')
                                        </td>

                                        {{-- Kolom 4: Live HPP / Satuan Dasar (Hasil Alokasi Biaya Global) --}}
                                        <td class="px-4 py-3 text-right bg-muted/20">
                                            <template x-if="calculateRowHpp(row) > 0">
                                                <div>
                                                    <div class="tabular-nums font-medium text-xs text-foreground" x-text="'Rp ' + formatHpp(calculateRowHpp(row)) + ' / ' + (row.satuan || 'unit')"></div>
                                                    <div class="text-[10px] text-muted-foreground tabular-nums mt-0.5" x-text="'Net: Rp ' + formatHpp(calculateRowNet(row))"></div>
                                                </div>
                                            </template>
                                            <template x-if="!calculateRowHpp(row) || calculateRowHpp(row) <= 0">
                                                <span class="text-muted-foreground italic text-[11px]">—</span>
                                            </template>
                                        </td>

                                        {{-- Kolom 5: Hapus --}}
                                        <td class="px-3 py-3 text-center">
                                            <button type="button" @click="if(rows.length > 1) { rows.splice(i,1); recalcAll(); }" :disabled="rows.length <= 1"
                                                    class="p-1.5 text-muted-foreground hover:text-destructive hover:bg-destructive/10 disabled:opacity-30 disabled:cursor-not-allowed transition rounded-[6px]"
                                                    title="Hapus baris">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="px-4 py-3 bg-muted/30 border-t border-border flex items-center justify-between">
                        <x-button type="button" @click="addRow()" variant="outline" size="sm">
                            <x-slot:icon>
                                <svg class="w-3.5 h-3.5 text-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            </x-slot:icon>
                            Tambah Baris Bahan
                        </x-button>

                        <div class="text-xs text-muted-foreground tabular-nums">
                            Total Baris: <span class="font-medium text-foreground" x-text="rows.length"></span> item
                        </div>
                    </div>
                </x-card>

                {{-- Card 3: Rekapitulasi Biaya & Grand Total --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 relative z-10">
                    <x-card title="Biaya Tambahan Global (Opsional)" subtitle="Biaya tingkat PO yang otomatis dialokasikan ke HPP bahan baku">
                        <div class="space-y-3.5" x-show="!isImpor()">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <label class="text-xs text-foreground font-medium">Diskon Global PO</label>
                                    <span class="text-[10px] text-muted-foreground tabular-nums truncate" x-show="headerDiskonMode === 'persen' && headerDiskon > 0" x-text="'(= Rp ' + formatThousand(headerDiskon) + ')'"></span>
                                </div>
                                <div class="w-48">
                                    <input type="hidden" name="diskon_total" :value="headerDiskon">
                                    <div class="relative flex rounded-lg shadow-xs overflow-hidden border border-input">
                                        <button
                                            type="button"
                                            @click="toggleHeaderDiskonMode()"
                                            class="px-2.5 py-1.5 text-[10px] tabular-nums font-medium transition cursor-pointer select-none shrink-0"
                                            :class="headerDiskonMode === 'persen' ? 'bg-destructive/15 text-destructive' : 'bg-muted text-muted-foreground'"
                                            :title="'Klik untuk ganti mode: ' + (headerDiskonMode === 'persen' ? 'Persentase (%)' : 'Nominal (Rp)')"
                                        >
                                            <span x-text="headerDiskonMode === 'persen' ? '%' : 'Rp'"></span>
                                        </button>
                                        <template x-if="headerDiskonMode === 'persen'">
                                            <input
                                                type="number"
                                                step="any"
                                                min="0"
                                                max="100"
                                                x-model.number="headerDiskonVal"
                                                @input="recalcHeaderDiskon()"
                                                @keydown.enter.prevent
                                                placeholder="0"
                                                class="w-full text-right text-xs py-1.5 px-2 bg-background tabular-nums text-destructive border-0 focus:ring-0"
                                            />
                                        </template>
                                        <template x-if="headerDiskonMode !== 'persen'">
                                            <input
                                                type="text"
                                                inputmode="numeric"
                                                :value="formatThousand(headerDiskon)"
                                                @input="updateHeaderField('headerDiskon', $event)"
                                                @keydown="handleKeyDown($event)"
                                                placeholder="0"
                                                class="w-full text-right text-xs py-1.5 px-2 bg-background tabular-nums text-destructive border-0 focus:ring-0"
                                            />
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <label class="text-xs text-foreground font-medium">PPN Global PO</label>
                                    <span class="text-[10px] text-muted-foreground tabular-nums truncate" x-show="headerPpnMode === 'persen' && headerPpn > 0" x-text="'(= Rp ' + formatThousand(headerPpn) + ')'"></span>
                                </div>
                                <div class="w-48">
                                    <input type="hidden" name="ppn_nominal" :value="headerPpn">
                                    <div class="relative flex rounded-lg shadow-xs overflow-hidden border border-input">
                                        <button
                                            type="button"
                                            @click="toggleHeaderPpnMode()"
                                            class="px-2.5 py-1.5 text-[10px] tabular-nums font-medium transition cursor-pointer select-none shrink-0"
                                            :class="headerPpnMode === 'persen' ? 'bg-primary/15 text-primary' : 'bg-muted text-muted-foreground'"
                                            :title="'Klik untuk ganti mode: ' + (headerPpnMode === 'persen' ? 'Persentase (%)' : 'Nominal (Rp)')"
                                        >
                                            <span x-text="headerPpnMode === 'persen' ? '%' : 'Rp'"></span>
                                        </button>
                                        <template x-if="headerPpnMode === 'persen'">
                                            <input
                                                type="number"
                                                step="any"
                                                min="0"
                                                max="100"
                                                x-model.number="headerPpnVal"
                                                @input="recalcHeaderPpn()"
                                                @keydown.enter.prevent
                                                placeholder="0"
                                                class="w-full text-right text-xs py-1.5 px-2 bg-background tabular-nums text-foreground border-0 focus:ring-0"
                                            />
                                        </template>
                                        <template x-if="headerPpnMode !== 'persen'">
                                            <input
                                                type="text"
                                                inputmode="numeric"
                                                :value="formatThousand(headerPpn)"
                                                @input="updateHeaderField('headerPpn', $event)"
                                                @keydown="handleKeyDown($event)"
                                                placeholder="0"
                                                class="w-full text-right text-xs py-1.5 px-2 bg-background tabular-nums text-foreground border-0 focus:ring-0"
                                            />
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <label class="text-xs text-foreground font-medium">Ongkos Kirim Global (Rp)</label>
                                <div class="w-48">
                                    <input type="hidden" name="ongkos_kirim" :value="headerOngkir">
                                    <input type="text" inputmode="numeric" :value="formatThousand(headerOngkir)" @input="updateHeaderField('headerOngkir', $event)" @keydown="handleKeyDown($event)" placeholder="0" class="w-full text-right text-xs py-1.5 px-2.5 border border-input bg-background text-foreground tabular-nums focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]">
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <label class="text-xs text-foreground font-medium">Adjustment / Pembulatan (Rp)</label>
                                <div class="w-48">
                                    <input type="hidden" name="adjustment" :value="headerAdj">
                                    <input type="text" inputmode="numeric" :value="(headerAdj < 0 ? '-' : '') + formatThousand(Math.abs(headerAdj))" @input="updateHeaderAdj($event)" @keydown="handleKeyDown($event, true)" placeholder="0" class="w-full text-right text-xs py-1.5 px-2.5 border border-input bg-background tabular-nums focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]" :class="headerAdj < 0 ? 'text-destructive' : 'text-foreground'">
                                </div>
                            </div>
                        </div>

                        @include('purchasing.partials.impor-biaya')
                    </x-card>

                    <x-card title="Ringkasan Nilai Pengadaan">
                        <div class="space-y-3 text-xs">
                            <div class="flex justify-between text-muted-foreground">
                                <span>Subtotal Bahan (Kotor):</span>
                                <span class="tabular-nums font-medium text-foreground" x-text="'Rp ' + formatThousand(subtotalProduk())"></span>
                            </div>
                            <div class="flex justify-between text-destructive">
                                <span>Total Diskon:</span>
                                <span class="tabular-nums font-medium" x-text="'- Rp ' + formatThousand(totalDiskon())"></span>
                            </div>
                            <div class="flex justify-between text-muted-foreground">
                                <span>Total PPN:</span>
                                <span class="tabular-nums font-medium text-foreground" x-text="'+ Rp ' + formatThousand(totalPpn())"></span>
                            </div>
                            <div class="flex justify-between text-muted-foreground">
                                <span>Total Ongkos Kirim:</span>
                                <span class="tabular-nums font-medium text-foreground" x-text="'+ Rp ' + formatThousand(totalOngkir())"></span>
                            </div>
                            <div class="flex justify-between text-muted-foreground">
                                <span>Total Adjustment:</span>
                                <span class="tabular-nums font-medium text-foreground" x-text="'+ Rp ' + formatThousand(totalAdj())"></span>
                            </div>
                            <div class="pt-3 border-t border-border flex justify-between items-center text-sm">
                                <span class="font-medium text-foreground">Grand Total Tagihan:</span>
                                <span class="tabular-nums font-medium text-foreground text-lg" x-text="'Rp ' + formatThousand(grandTotal())"></span>
                            </div>
                        </div>
                    </x-card>
                </div>

                {{-- Card 4: Jadwal Pembayaran Termin (Hanya aktif jika skema_bayar == termin) --}}
                <div x-show="skemaBayar === 'termin'" x-cloak class="transition-all duration-200">
                    <fieldset :disabled="skemaBayar !== 'termin'" class="border-0 p-0 m-0 min-w-0">
                        <x-card title="Jadwal Pembayaran Termin (Cicilan)" subtitle="Tentukan periode pembayaran dan tanggal jatuh tempo tiap termin" :noPadding="true">
                            <div class="p-4 border-b border-border flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-muted-foreground font-medium">Bagi Cepat:</span>
                                    <button type="button" @click="generateEqualTermins(2)" class="px-2.5 py-1 bg-muted hover:bg-muted/80 text-xs text-foreground transition font-medium rounded-[6px]">2 Termin (50:50)</button>
                                    <button type="button" @click="generateEqualTermins(3)" class="px-2.5 py-1 bg-muted hover:bg-muted/80 text-xs text-foreground transition font-medium rounded-[6px]">3 Termin</button>
                                    <button type="button" @click="generateEqualTermins(4)" class="px-2.5 py-1 bg-muted hover:bg-muted/80 text-xs text-foreground transition font-medium rounded-[6px]">4 Termin</button>
                                </div>

                                <button type="button" @click="termins.push({tanggal_tempo:'',nominal_tagihan:0,keterangan:''})" class="text-xs font-medium text-foreground hover:underline">
                                    + Tambah Termin Manual
                                </button>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-xs">
                                    <thead class="bg-muted/70 border-b border-border text-muted-foreground font-medium uppercase text-[11px] tracking-wider">
                                        <tr>
                                            <th class="px-4 py-3 text-center w-16">Termin</th>
                                            <th class="px-4 py-3 text-left w-44">Jatuh Tempo <span class="text-destructive">*</span></th>
                                            <th class="px-4 py-3 text-right w-52">Nominal Tagihan (<span x-text="isImpor() ? mataUang : 'Rp'"></span>) <span class="text-destructive">*</span></th>
                                            <th class="px-4 py-3 text-left">Keterangan</th>
                                            <th class="px-4 py-3 text-center w-12">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border bg-card">
                                        <template x-for="(tm, idx) in termins" :key="idx">
                                            <tr class="hover:bg-muted/40 transition">
                                                <td class="px-4 py-2.5 text-center tabular-nums font-medium text-foreground" x-text="idx + 1"></td>
                                                <td class="px-4 py-2.5">
                                                    <input type="date" :name="`termins[${idx}][tanggal_tempo]`" x-model="tm.tanggal_tempo" :required="skemaBayar === 'termin'" :disabled="skemaBayar !== 'termin'" class="w-full text-xs py-2 px-2.5 border border-input bg-background text-foreground focus:border-ring focus:ring-1 focus:ring-ring rounded-[6px]">
                                                </td>
                                                <td class="px-4 py-2.5">
                                                    <input type="hidden" :name="`termins[${idx}][nominal_tagihan]`" :value="tm.nominal_tagihan" :disabled="skemaBayar !== 'termin' || isImpor()">
                                                    <input type="text" inputmode="numeric" :value="formatThousand(tm.nominal_tagihan)" @input="updateTerminNominal(tm, $event)" @keydown="handleKeyDown($event)" x-show="!isImpor()" :required="skemaBayar === 'termin' && !isImpor()" :disabled="skemaBayar !== 'termin' || isImpor()" placeholder="0" class="w-full text-right tabular-nums text-xs py-2 px-2.5 border border-input bg-background focus:border-ring focus:ring-1 focus:ring-ring font-medium text-foreground rounded-[6px]">
                                                    @include('purchasing.partials.impor-termin')
                                                </td>
                                                <td class="px-4 py-2.5">
                                                    <input type="text" :name="`termins[${idx}][keterangan]`" x-model="tm.keterangan" :disabled="skemaBayar !== 'termin'" placeholder="Contoh: DP 30% / Pelunasan" class="w-full text-xs py-2 px-2.5 border border-input bg-background text-foreground focus:border-ring focus:ring-1 focus:ring-ring rounded-[6px]">
                                                </td>
                                                <td class="px-4 py-2.5 text-center">
                                                    <button type="button" @click="if(termins.length > 1) termins.splice(idx,1)" :disabled="termins.length <= 1" class="p-1.5 text-muted-foreground hover:text-destructive hover:bg-destructive/10 transition disabled:opacity-30 rounded-[6px]">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            <div class="p-4 bg-muted/30 border-t border-border flex items-center justify-between text-xs">
                                <div class="font-medium text-foreground">
                                    Akumulasi Termin: <span class="tabular-nums font-medium text-foreground" x-text="uangTermin(totalTermins())"></span>
                                </div>
                                <div>
                                    <template x-if="selisihTermin() === 0">
                                        <span class="text-foreground dark:text-foreground font-medium bg-card px-2.5 py-1 rounded-full border border-border">✓ Sesuai dengan Grand Total</span>
                                    </template>
                                    <template x-if="selisihTermin() !== 0">
                                        <span class="text-foreground dark:text-foreground font-medium bg-card px-2.5 py-1 rounded-full border border-border" x-text="'Selisih: ' + uangTermin(Math.abs(selisihTermin())) + (selisihTermin() > 0 ? ' (Kurang)' : ' (Lebih)')"></span>
                                    </template>
                                </div>
                            </div>
                        </x-card>
                    </fieldset>
                </div>

                {{-- Card 5: Catatan / Instruksi Khusus PO --}}
                <x-form-section card title="Catatan / Instruksi Khusus PO" subtitle="Tambahkan catatan internal atau arahan pengiriman untuk supplier">
                    <x-form-field name="catatan" label="Catatan Tambahan PO">
                        <x-textarea
                            name="catatan"
                            rows="3"
                            variant="seamless"
                            placeholder="Contoh: Pesanan mendesak dari hasil analisa stok mingguan. Mohon kirimkan COA bersamaan dengan barang fisik."
                            :value="old('catatan')"
                        />
                    </x-form-field>
                </x-form-section>

                <div class="flex items-center justify-end gap-3 px-4 py-3.5 bg-white dark:bg-gray-900 border border-[#E8E8E8] dark:border-gray-800 rounded-[12px]">
                    <x-button href="{{ route('analisa.index') }}" variant="secondary" size="sm">
                        Batal
                    </x-button>
                    <x-button type="submit" variant="primary" size="sm">
                        <x-slot:icon>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        </x-slot:icon>
                        Simpan Draft PO
                    </x-button>
                </div>
            </div>
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        function poForm(initial = {}) {
            const rawRows = (initial.rows && initial.rows.length > 0) ? initial.rows : [
                {
                    produk_id: '',
                    qty_satuan_beli: '',
                    satuan_beli: '',
                    faktor_konversi: 1,
                    qty: '',
                    harga: '',
                    valas: '',
                    satuan: '',
                    selectedItem: null
                }
            ];

            const rows = rawRows.map(r => ({
                ...r,
                _lockedSatuanBeli: r.satuan_beli || '',
                _lockedFaktorKonversi: (r.faktor_konversi !== undefined && r.faktor_konversi !== null && r.faktor_konversi !== '') ? r.faktor_konversi : 1,
                _lockedQtySatuanBeli: (r.qty_satuan_beli !== undefined && r.qty_satuan_beli !== null) ? r.qty_satuan_beli : '',
                _lockedQty: (r.qty !== undefined && r.qty !== null) ? r.qty : '',
                _isInitialized: false,
            }));

            return {
                supplierId: initial.supplierId || '',
                suppliersList: @js($suppliers),
                mataUang: initial.mataUang || 'USD',
                kursValas: initial.kursValas || '',
                diskonValas: initial.diskonValas ?? '',
                ppnValas: initial.ppnValas ?? '',
                ongkirValas: initial.ongkirValas ?? '',
                adjValas: initial.adjValas ?? '',
                uomList: @js($uomList ?? []),
                skemaBayar: initial.skemaBayar || 'cash',
                submitting: false,

                blockTerminMismatch(event) {
                    if (this.skemaBayar !== 'termin' || !Array.isArray(this.termins) || this.termins.length === 0) return false;
                    const diff = -this.selisihTermin();
                    if (Math.abs(diff) <= (this.isImpor() ? 0 : 1)) return false;
                    event.preventDefault();
                    const msg = `Akumulasi jadwal termin (${this.uangTermin(this.totalTermins())}) ${diff > 0 ? 'melebihi' : 'kurang dari'} Grand Total PO (${this.uangTermin(this.targetTermin())}). Selisih ${this.uangTermin(Math.abs(diff))}. Sesuaikan nominal termin sebelum menyimpan PO.`;
                    if (window.Swal) {
                        window.Swal.fire({ icon: 'error', title: 'Jadwal Termin Tidak Sesuai', text: msg, confirmButtonColor: '#ef4444', confirmButtonText: 'Periksa Kembali' });
                    } else {
                        window.alert(msg);
                    }
                    return true;
                },

                headerDiskonMode: 'nominal',
                headerDiskonVal: 0,
                headerDiskon: initial.headerDiskon || 0,

                headerPpnMode: 'nominal',
                headerPpnVal: 0,
                headerPpn: initial.headerPpn || 0,

                headerOngkir: initial.headerOngkir || 0,
                headerAdj: initial.headerAdj || 0,
                rows: rows,
                termins: (initial.termins && initial.termins.length > 0) ? initial.termins : [
                    { tanggal_tempo: '', nominal_tagihan: 0, keterangan: 'Termin 1' }
                ],
                activeRow: null,

                init() {
                    this.$nextTick(() => {
                        this.rows.forEach(row => {
                            const targetSatuanBeli = row._lockedSatuanBeli || row.satuan_beli;
                            const targetFaktor = row._lockedFaktorKonversi !== undefined ? row._lockedFaktorKonversi : row.faktor_konversi;

                            if (targetSatuanBeli && row.satuan) {
                                const options = this.getUomOptions(row.satuan, targetSatuanBeli, targetFaktor);
                                const match = options.find(o => o.code === targetSatuanBeli || o.code.toLowerCase() === targetSatuanBeli.toLowerCase());
                                if (match) {
                                    row.satuan_beli = match.code;
                                    row.faktor_konversi = (targetFaktor !== undefined && targetFaktor !== null && targetFaktor !== '')
                                        ? targetFaktor
                                        : (match.factor || 1);
                                } else {
                                    row.satuan_beli = targetSatuanBeli;
                                    row.faktor_konversi = targetFaktor || 1;
                                }
                            }

                            if (row._lockedQtySatuanBeli !== '' && row._lockedQtySatuanBeli !== null && row._lockedQtySatuanBeli !== undefined) {
                                row.qty_satuan_beli = row._lockedQtySatuanBeli;
                            }
                            if (row._lockedQty !== '' && row._lockedQty !== null && row._lockedQty !== undefined) {
                                row.qty = row._lockedQty;
                            } else {
                                this.updateRowQty(row);
                            }

                            row._isInitialized = true;
                        });
                        this.recalcAll();
                    });
                },

                getUomOptions(baseSatuan, currentSatuanBeli = null, currentFactor = null) {
                    const s = (baseSatuan || '').toLowerCase().trim();
                    const curKey = (currentSatuanBeli || '').toLowerCase().trim();
                    const options = [];
                    const seen = new Set();

                    // 1. Ambil dari database Master UOM yang cocok dengan satuan dasar produk
                    if (Array.isArray(this.uomList)) {
                        this.uomList.forEach(u => {
                            const uKode = (u.kode || '').toLowerCase().trim();
                            const uBasis = (u.satuan_dasar || '').toLowerCase().trim();
                            const uKat = (u.kategori || '').toLowerCase().trim();
                            const factor = parseFloat(u.faktor_konversi) || 1;

                            let isMatch = (uBasis === s) || (uKode === s);
                            if (!isMatch && (s === 'ml' || s === 'l' || s === 'liter' || s === 'mililiter')) {
                                isMatch = (uBasis === 'ml' || uBasis === 'l' || uKat === 'volume' || uKode === 'galon' || uKode === 'drum');
                            } else if (!isMatch && (s === 'gr' || s === 'g' || s === 'gram' || s === 'kg' || s === 'kilogram')) {
                                isMatch = (uBasis === 'gr' || uBasis === 'kg' || uKat === 'massa');
                            } else if (!isMatch && (s === 'pcs' || s === 'unit' || s === 'botol' || s === 'box')) {
                                isMatch = (uBasis === 'pcs' || uKat === 'satuan hitung' || uKat === 'kemasan');
                            }

                            if (isMatch && !seen.has(uKode)) {
                                seen.add(uKode);
                                options.push({
                                    code: u.kode,
                                    label: `${u.nama} (${u.kode})` + (factor !== 1 ? ` [1 ${u.kode} = ${factor} ${u.satuan_dasar || s}]` : ''),
                                    factor: factor
                                });
                            }
                        });
                    }

                    // 2. Default standard options jika master UOM belum lengkap di database
                    if (s === 'ml' || s === 'l' || s === 'liter') {
                        if (!seen.has('ml')) { options.push({ code: 'ml', label: 'Mililiter (ml)', factor: 1 }); seen.add('ml'); }
                        if (!seen.has('l')) { options.push({ code: 'l', label: 'Liter (l) [1 l = 1.000 ml]', factor: 1000 }); seen.add('l'); }
                        if (!seen.has('galon')) { options.push({ code: 'galon', label: 'Galon (galon) [1 galon = 5.000 ml]', factor: 5000 }); seen.add('galon'); }
                        if (!seen.has('drum')) { options.push({ code: 'drum', label: 'Drum (drum) [1 drum = 200.000 ml]', factor: 200000 }); seen.add('drum'); }
                    } else if (s === 'gr' || s === 'g' || s === 'gram' || s === 'kg') {
                        if (!seen.has('gr') && !seen.has('g')) { options.push({ code: 'gr', label: 'Gram (gr)', factor: 1 }); seen.add('gr'); }
                        if (!seen.has('kg')) { options.push({ code: 'kg', label: 'Kilogram (kg) [1 kg = 1.000 gr]', factor: 1000 }); seen.add('kg'); }
                        if (!seen.has('sak')) { options.push({ code: 'sak', label: 'Sak (sak) [1 sak = 25.000 gr]', factor: 25000 }); seen.add('sak'); }
                        if (!seen.has('zak')) { options.push({ code: 'zak', label: 'Zak (zak) [1 zak = 25.000 gr]', factor: 25000 }); seen.add('zak'); }
                        if (!seen.has('drum')) { options.push({ code: 'drum', label: 'Drum (drum) [1 drum = 25.000 gr]', factor: 25000 }); seen.add('drum'); }
                        if (!seen.has('karton')) { options.push({ code: 'karton', label: 'Karton (karton) [1 karton = 20.000 gr]', factor: 20000 }); seen.add('karton'); }
                    } else if (s === 'pcs' || s === 'unit' || s === 'botol' || s === 'buah') {
                        if (!seen.has('pcs')) { options.push({ code: 'pcs', label: 'Pieces (pcs)', factor: 1 }); seen.add('pcs'); }
                        if (!seen.has('lusin')) { options.push({ code: 'lusin', label: 'Lusin [1 lusin = 12 pcs]', factor: 12 }); seen.add('lusin'); }
                        if (!seen.has('gross')) { options.push({ code: 'gross', label: 'Gross [1 gross = 144 pcs]', factor: 144 }); seen.add('gross'); }
                        if (!seen.has('box')) { options.push({ code: 'box', label: 'Box / Kotak [1 box = 100 pcs]', factor: 100 }); seen.add('box'); }
                        if (!seen.has('karton')) { options.push({ code: 'karton', label: 'Karton [1 karton = 500 pcs]', factor: 500 }); seen.add('karton'); }
                        if (!seen.has('rim')) { options.push({ code: 'rim', label: 'Rim [1 rim = 500 pcs]', factor: 500 }); seen.add('rim'); }
                    }

                    // 3. Pastikan satuan dasar produk selalu ada di list
                    if (baseSatuan && !seen.has(s)) {
                        options.unshift({ code: baseSatuan, label: `${baseSatuan} (Satuan Dasar)`, factor: 1 });
                        seen.add(s);
                    }

                    // 4. Jika satuan beli saat ini belum masuk (misal data import/legacy), masukkan agar select tidak blank
                    if (currentSatuanBeli && !seen.has(curKey) && curKey !== 'custom') {
                        options.push({
                            code: currentSatuanBeli,
                            label: `${currentSatuanBeli} [1 ${currentSatuanBeli} = ${currentFactor || 1} ${baseSatuan || ''}]`,
                            factor: currentFactor || 1
                        });
                        seen.add(curKey);
                    }

                    // 5. Opsi konversi manual kustom
                    options.push({ code: 'custom', label: '⚙️ Konversi Lainnya (Kustom Faktor)', factor: null });

                    return options;
                },

                onProductSelected(row, product) {
                    row.produk_id = product.id;
                    row.satuan = product.satuan || '';
                    row.selectedItem = {
                        id: product.id,
                        sku: product.sku,
                        nama: product.nama,
                        satuan: product.satuan,
                        harga_hpp: parseFloat(product.harga_hpp) || 0
                    };

                    const options = this.getUomOptions(row.satuan);
                    if (options.length > 0 && (!row.satuan_beli || row.satuan_beli === 'custom')) {
                        row.satuan_beli = options[0].code;
                        row.faktor_konversi = options[0].factor || 1;
                    }
                    this.updateRowQty(row);
                },

                onSatuanBeliChange(row) {
                    if (row.satuan_beli === 'custom') {
                        row.faktor_konversi = 1;
                    } else {
                        const options = this.getUomOptions(row.satuan, row.satuan_beli, row.faktor_konversi);
                        const match = options.find(o => o.code === row.satuan_beli || o.code.toLowerCase() === (row.satuan_beli || '').toLowerCase());
                        if (match && match.factor !== null) {
                            row.faktor_konversi = match.factor;
                        } else {
                            row.faktor_konversi = 1;
                        }
                    }
                    this.updateRowQty(row);
                },

                updateRowQty(row) {
                    const qBeli = parseFloat(row.qty_satuan_beli) || 0;
                    const faktor = parseFloat(row.faktor_konversi) || 1;
                    row.qty = Math.round(qBeli * faktor * 10000) / 10000;
                    this.recalcAll();
                },

                addRow() {
                    this.rows.push({
                        produk_id: '',
                        qty_satuan_beli: '',
                        satuan_beli: '',
                        faktor_konversi: 1,
                        qty: '',
                        harga: '',
                        valas: '',
                        satuan: '',
                        selectedItem: null,
                        _isInitialized: true
                    });
                },

                formatThousand(v) {
                    if (v === '' || v === null || v === undefined) return '';
                    const num = Math.round(parseFloat(v) || 0);
                    return num.toLocaleString('id-ID');
                },

                formatHpp(v) {
                    if (v === '' || v === null || v === undefined) return '0';
                    const num = parseFloat(v) || 0;
                    return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 });
                },

                formatQty(v) {
                    if (v === '' || v === null || v === undefined) return '0';
                    const num = parseFloat(v) || 0;
                    return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                },

                handleKeyDown(e, allowNegative = false) {
                    if ([46, 8, 9, 27, 13].indexOf(e.keyCode) !== -1 ||
                        (e.keyCode === 65 && (e.ctrlKey || e.metaKey)) ||
                        (e.keyCode === 67 && (e.ctrlKey || e.metaKey)) ||
                        (e.keyCode === 86 && (e.ctrlKey || e.metaKey)) ||
                        (e.keyCode === 88 && (e.ctrlKey || e.metaKey)) ||
                        (e.keyCode >= 35 && e.keyCode <= 40)) {
                        return;
                    }
                    if (allowNegative && (e.key === '-' || e.keyCode === 189 || e.keyCode === 109)) {
                        return;
                    }
                    if ((e.shiftKey || (e.keyCode < 48 || e.keyCode > 57)) && (e.keyCode < 96 || e.keyCode > 105)) {
                        e.preventDefault();
                    }
                },

                updateHeaderAdj(event) {
                    const input = event.target;
                    const oldVal = input.value;
                    const isNegative = oldVal.includes('-') || (this.headerAdj < 0 && !oldVal.includes('+'));
                    let rawDigits = oldVal.replace(/\D/g, '');
                    if (rawDigits === '') {
                        this.headerAdj = 0;
                        input.value = '';
                        this.recalcAll();
                        return;
                    }
                    if (rawDigits.length > 1 && rawDigits.startsWith('0')) {
                        rawDigits = String(parseInt(rawDigits, 10) || 0);
                    }
                    const num = parseInt(rawDigits, 10);
                    const absNum = isNaN(num) ? 0 : num;
                    this.headerAdj = isNegative ? -absNum : absNum;
                    input.value = (isNegative ? '-' : '') + this.formatThousand(absNum);
                    this.recalcAll();
                },

                updateRowField(row, field, event) {
                    const clean = event.target.value.replace(/\D/g, '');
                    row[field] = clean === '' ? '' : parseInt(clean, 10);
                    event.target.value = this.formatThousand(row[field]);
                    this.recalcAll();
                },

                updateHeaderField(field, event) {
                    const clean = event.target.value.replace(/\D/g, '');
                    this[field] = clean === '' ? 0 : parseInt(clean, 10);
                    event.target.value = this.formatThousand(this[field]);
                    this.recalcAll();
                },

                updateTerminNominal(tm, event) {
                    const clean = event.target.value.replace(/\D/g, '');
                    tm.nominal_tagihan = clean === '' ? 0 : parseInt(clean, 10);
                    event.target.value = this.formatThousand(tm.nominal_tagihan);
                },

                toggleHeaderDiskonMode() {
                    const subtotal = this.subtotalProduk();
                    if (this.headerDiskonMode === 'nominal') {
                        this.headerDiskonMode = 'persen';
                        if (subtotal > 0 && this.headerDiskon > 0) {
                            this.headerDiskonVal = Math.round((this.headerDiskon / subtotal) * 10000) / 100;
                        } else {
                            this.headerDiskonVal = 0;
                        }
                    } else {
                        this.headerDiskonMode = 'nominal';
                        this.recalcHeaderDiskon();
                    }
                },

                recalcHeaderDiskon() {
                    if (this.isImpor()) return;
                    if (this.headerDiskonMode === 'persen') {
                        const subtotal = this.subtotalProduk();
                        const pct = Math.max(0, Math.min(100, parseFloat(this.headerDiskonVal) || 0));
                        this.headerDiskon = Math.round((subtotal * (pct / 100)) * 100) / 100;
                    }
                    this.recalcAll();
                },

                toggleHeaderPpnMode() {
                    const subtotal = this.subtotalProduk();
                    const d = parseFloat(this.headerDiskon) || 0;
                    const dpp = Math.max(0, subtotal - d);
                    if (this.headerPpnMode === 'nominal') {
                        this.headerPpnMode = 'persen';
                        if (dpp > 0 && this.headerPpn > 0) {
                            this.headerPpnVal = Math.round((this.headerPpn / dpp) * 10000) / 100;
                        } else {
                            this.headerPpnVal = 11;
                            this.recalcHeaderPpn();
                        }
                    } else {
                        this.headerPpnMode = 'nominal';
                        this.recalcHeaderPpn();
                    }
                },

                recalcHeaderPpn() {
                    if (this.isImpor()) return;
                    if (this.headerPpnMode === 'persen') {
                        const subtotal = this.subtotalProduk();
                        const d = parseFloat(this.headerDiskon) || 0;
                        const dpp = Math.max(0, subtotal - d);
                        const pct = Math.max(0, parseFloat(this.headerPpnVal) || 0);
                        this.headerPpn = Math.round((dpp * (pct / 100)) * 100) / 100;
                    }
                    this.recalcAll();
                },

                @include('purchasing.partials.impor-js')

                recalcAll() {
                    if (this.isImpor()) return;
                    if (this.headerDiskonMode === 'persen') {
                        this.recalcHeaderDiskon();
                    }
                    if (this.headerPpnMode === 'persen') {
                        this.recalcHeaderPpn();
                    }
                },

                calculateRowNet(row) {
                    const raw = parseFloat(row.harga) || 0;
                    if (raw <= 0) return 0;
                    const subtotal = this.subtotalProduk();
                    if (subtotal <= 0) return raw;

                    const ratio = raw / subtotal;
                    const d = (parseFloat(this.headerDiskon) || 0) * ratio;
                    const p = (parseFloat(this.headerPpn) || 0) * ratio;
                    const o = (parseFloat(this.headerOngkir) || 0) * ratio;
                    const a = (parseFloat(this.headerAdj) || 0) * ratio;

                    return Math.max(0, Math.round((raw - d + p + o + a) * 100) / 100);
                },

                calculateRowHpp(row) {
                    const q = parseFloat(row.qty) || 0;
                    if (q <= 0) return 0;
                    const net = this.calculateRowNet(row);
                    return Math.round((net / q) * 10000) / 10000;
                },

                subtotalProduk() {
                    return this.rows.reduce((acc, r) => acc + (parseFloat(r.harga) || 0), 0);
                },

                totalDiskon() {
                    return Math.round((parseFloat(this.headerDiskon) || 0) * 100) / 100;
                },

                totalPpn() {
                    return Math.round((parseFloat(this.headerPpn) || 0) * 100) / 100;
                },

                totalOngkir() {
                    return Math.round((parseFloat(this.headerOngkir) || 0) * 100) / 100;
                },

                totalAdj() {
                    return Math.round((parseFloat(this.headerAdj) || 0) * 100) / 100;
                },

                grandTotal() {
                    const gt = this.subtotalProduk() - this.totalDiskon() + this.totalPpn() + this.totalOngkir() + this.totalAdj();
                    return Math.max(0, Math.round(gt));
                },

                totalTermins() {

                    if (this.isImpor()) {

                        return Math.round(this.termins.reduce((acc, tm) => acc + (parseFloat(tm.valas) || 0), 0) * 100) / 100;

                    }
                    return this.termins.reduce((acc, tm) => acc + (parseFloat(tm.nominal_tagihan) || 0), 0);
                },

                generateEqualTermins(n) {
                    // PO impor dibagi dalam sen agar jumlahnya tepat.
                    const impor = this.isImpor();
                    const total = impor ? Math.round(this.targetTermin() * 100) : this.grandTotal();
                    if (total <= 0) return;
                    const perTerm = Math.floor(total / n);
                    const remainder = total - (perTerm * n);

                    this.termins = [];
                    for (let i = 0; i < n; i++) {
                        const nom = (i === n - 1) ? (perTerm + remainder) : perTerm;
                        this.termins.push({
                            tanggal_tempo: '',
                            nominal_tagihan: impor ? 0 : nom,
                            valas: impor ? nom / 100 : '',
                            keterangan: `Termin ${i + 1} (${Math.round((nom / total) * 100)}%)`
                        });
                    }
                }
            };
        }
    </script>
    @endpush
</x-app-layout>
