<x-app-layout title="Buat Purchase Order">
    @php
        $oldItems = old('items');
        $oldTermins = old('termins');
        $rows = [];
        $oldProductIds = is_array($oldItems) ? array_filter(array_column($oldItems, 'produk_id')) : [];
        $oldHppMap = !empty($oldProductIds) ? app(\App\Services\StokService::class)->resolveHppMap($oldProductIds) : [];
        if (is_array($oldItems)) {
            foreach ($oldItems as $item) {
                $p = \App\Models\Produk::find($item['produk_id'] ?? null);
                $qtySatuanBeli = $item['qty_satuan_beli'] ?? $item['qty'] ?? '';
                $satuanBeli = $item['satuan_beli'] ?? ($p?->satuan ?? '');
                $faktorKonversi = (float) ($item['faktor_konversi'] ?? 1);
                $baseQty = (float) ($item['qty'] ?? (($qtySatuanBeli !== '' ? (float)$qtySatuanBeli : 0) * $faktorKonversi));
                $hppLama = $p ? (float) ($oldHppMap[$p->id] ?? $p->harga_hpp ?? 0) : 0;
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
                        'harga_hpp' => $hppLama,
                    ] : null,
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
            'supplierId' => (string) old('supplier_id', ''),
            'gudangId' => (string) old('gudang_id', ''),
            'noInvoice' => old('no_invoice', ''),
            'tanggal' => old('tanggal', date('Y-m-d')),
            'eta' => old('eta', ''),
            'sumberDana' => old('sumber_dana', 'BCA Operasional'),
            'skemaBayar' => old('skema_bayar', 'cash'),
            'tanggalTempo' => old('tanggal_tempo', ''),
            'catatan' => old('catatan', ''),
            'headerDiskon' => (float) old('diskon_total', 0),
            'headerPpn' => (float) old('ppn_nominal', 0),
            'headerOngkir' => (float) old('ongkos_kirim', 0),
            'headerAdj' => (float) old('adjustment', 0),
            'rows' => $rows,
            'termins' => $termins,
            'suppliers' => $suppliers,
            'mataUang' => old('mata_uang', 'USD'),
            'kursValas' => old('kurs_valas', ''),
            'diskonValas' => old('diskon_valas', ''),
            'ppnValas' => old('ppn_valas', ''),
            'ongkirValas' => old('ongkir_valas', ''),
            'adjValas' => old('adjustment_valas', ''),
            'hasOldInput' => !empty(old()),
        ];
    @endphp

    <div class="w-full space-y-4">
        <x-page-header
            title="Buat Purchase Order"
            :breadcrumbs="['Purchasing' => route('purchasing.index'), 'Buat PO' => null]"
            :backUrl="route('purchasing.index')"
        />

        <div x-data="poForm({{ Js::from($initialData) }})" x-init="init()">
            <form method="POST" action="{{ route('purchasing.store') }}" @submit="handleSubmit($event)">
            @csrf
            <div class="space-y-4">
                {{-- Banner Pemulihan Draft Otomatis --}}
                <div
                    x-show="draftRestored"
                    x-cloak
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-lg border border-border bg-muted/60 text-xs text-foreground shadow-xs"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="flex h-2 w-2 rounded-full bg-gray-400 shrink-0"></span>
                        <div class="flex items-center gap-2 truncate">
                            <span class="font-medium text-foreground">Draft sebelumnya dipulihkan</span>
                            <span class="text-muted-foreground hidden sm:inline">· Isian terakhir otomatis dimuat</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="clearDraftConfirm()"
                            class="px-2 py-1 text-xs font-medium text-muted-foreground hover:text-destructive hover:bg-destructive/10 transition rounded-[6px]"
                        >
                            Kosongkan
                        </button>
                        <button
                            type="button"
                            @click="draftRestored = false"
                            class="p-1 text-muted-foreground hover:text-foreground transition rounded-[6px]"
                            title="Tutup"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                {{-- Card 1: Informasi Header PO & Lokasi (Blueprint AppForm Sections) --}}
                <x-card title="Informasi Purchase Order" subtitle="Identitas pengadaan, supplier rekanan, gudang tujuan, dan nomor invoice" bodyClass="bg-gray-50 dark:bg-gray-950 p-3 sm:p-4 space-y-4">
                    <x-form-section card title="Identitas Supplier & Gudang" :cols="3">
                        <x-form-field label="Supplier" name="supplier_id" :required="true" help="Daftar rekanan aktif terverifikasi">
                            <x-select name="supplier_id" variant="seamless" x-model="supplierId" placeholder="— Pilih Supplier —" :required="true">
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white" data-termin="{{ $s->termin_default }}" data-kategori="{{ $s->kategori }}" @selected(old('supplier_id') == $s->id)>
                                        {{ $s->nama }} ({{ ucfirst($s->kategori) }}){{ $s->termin_default > 0 ? ' - Tempo ' . $s->termin_default . ' hr' : '' }}
                                    </option>
                                @endforeach
                            </x-select>
                        </x-form-field>

                        <x-form-field label="Lokasi PO (Gudang Tujuan)" name="gudang_id" :required="true" labelWidth="190px" help="Gudang penerima saat barang datang">
                            <x-select name="gudang_id" variant="seamless" x-model="gudangId" placeholder="— Pilih Gudang Penerima —" :required="true">
                                @foreach($gudang as $g)
                                    <option value="{{ $g->id }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white" @selected(old('gudang_id') == $g->id)>
                                        {{ $g->nama }} ({{ ucwords(str_replace('_', ' ', $g->tipe)) }})
                                    </option>
                                @endforeach
                            </x-select>
                        </x-form-field>

                        <x-form-field label="No Invoice" name="no_invoice" help="Kosongkan jika ingin dibuat otomatis oleh sistem">
                            <x-input type="text" name="no_invoice" variant="seamless" x-model="noInvoice" value="{{ old('no_invoice') }}" placeholder="Otomatis (cth: INV/PO/202609/0001)" />
                        </x-form-field>

                        <x-form-field label="Tanggal PO" name="tanggal" :required="true">
                            <x-input type="date" name="tanggal" variant="seamless" x-model="tanggal" value="{{ old('tanggal', date('Y-m-d')) }}" :required="true" />
                        </x-form-field>

                        <x-form-field label="Estimasi (ETA)" name="eta" help="Perkiraan pesanan tiba di gudang">
                            <x-input type="date" name="eta" variant="seamless" x-model="eta" value="{{ old('eta') }}" />
                        </x-form-field>

                        <x-form-field label="Sumber Dana" name="sumber_dana">
                            <x-input type="text" name="sumber_dana" variant="seamless" x-model="sumberDana" value="{{ old('sumber_dana', 'BCA Operasional') }}" placeholder="Contoh: BCA Operasional" />
                        </x-form-field>
                    </x-form-section>

                    <x-form-section card title="Skema Pembayaran" :cols="3">
                        <x-form-field label="Skema Bayar" name="skema_bayar" :required="true">
                            <x-select name="skema_bayar" variant="seamless" x-model="skemaBayar">
                                <option value="cash" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Tunai (Cash / Transfer Penuh)</option>
                                <option value="tempo" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Tempo (Jatuh Tempo Tunggal)</option>
                                <option value="termin" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Termin (Pembayaran Bertahap / Cicil)</option>
                            </x-select>
                        </x-form-field>

                        <div x-show="skemaBayar === 'tempo'" x-cloak>
                            <x-form-field label="Jatuh Tempo" name="tanggal_tempo" :required="true" help="Batas akhir pelunasan tagihan tempo">
                                <x-input type="date" name="tanggal_tempo" variant="seamless" x-model="tanggalTempo" x-bind:required="skemaBayar === 'tempo'" value="{{ old('tanggal_tempo') }}" />
                            </x-form-field>
                        </div>
                    </x-form-section>

                    @include('purchasing.partials.impor-header', ['card' => true])
                </x-card>

                {{-- Card 2: Rincian Bahan yang Dipesan --}}
                <x-card title="Daftar Bahan Baku" subtitle="Input kuantitas dan total harga per bahan. Diskon, PPN, ongkir, dan adjustment diatur pada formulir Global di bawah dan dialokasikan ke HPP secara realtime." :noPadding="true" class="relative z-10" overflow="visible">
                    <div class="overflow-visible min-h-[220px]">
                        <table class="w-full text-xs">
                            <thead class="bg-[#f8fafb] dark:bg-gray-800/95 border-y border-[#e8e8e8] dark:border-border text-text-muted font-normal text-xs sm:text-[13px]">
                                <tr>
                                    <th class="px-4 py-2.5 text-left font-normal w-[36%]">Bahan Baku <span class="text-red-500">*</span></th>
                                    <th class="px-3 py-2.5 text-left font-normal w-64">Kuantitas & Satuan Beli <span class="text-red-500">*</span></th>
                                    <th class="px-3 py-2.5 text-right font-normal w-44">Total Harga <span x-show="isImpor()" x-cloak x-text="'(' + mataUang + ')'"></span> <span class="text-red-500">*</span></th>
                                    <th class="px-4 py-2.5 text-right font-normal w-52 text-text-active">HPP / Satuan Dasar</th>
                                    <th class="px-2 py-2.5 text-center font-normal w-12">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-card">
                                <template x-for="(row, i) in rows" :key="i">
                                    <tr
                                        class="hover:bg-muted/40 transition"
                                        :style="'position: relative; z-index: ' + (activeRow === i ? 200 : (100 - i))"
                                        @hs-dropdown-opened.window="if ($event.detail === `items[${i}][produk_id]`) activeRow = i"
                                        @hs-dropdown-closed.window="if ($event.detail === `items[${i}][produk_id]` && activeRow === i) activeRow = null"
                                        @product-selected="onProductSelected(row, $event.detail, i)"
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
                                                            <div
                                                                @click="isProductSelectedElsewhere(item.id, i) ? alertDuplicate(item) : select(item)"
                                                                :class="isProductSelectedElsewhere(item.id, i) ? 'bg-muted/30 text-muted-foreground/60 cursor-not-allowed opacity-60' : (selectedId == item.id ? 'bg-muted text-foreground font-medium' : 'text-foreground hover:bg-muted/50 cursor-pointer')"
                                                                class="px-3.5 py-2.5 transition flex items-center justify-between gap-2 select-none"
                                                            >
                                                                <div class="flex items-center gap-2 truncate pointer-events-none">
                                                                    <span class="tabular-nums text-foreground font-medium bg-muted px-1.5 py-0.5 rounded-md border border-border text-[10px]" x-text="item.sku"></span>
                                                                    <span class="truncate font-medium" :class="isProductSelectedElsewhere(item.id, i) ? 'text-muted-foreground' : 'text-foreground'" x-text="item.nama"></span>
                                                                    <template x-if="isProductSelectedElsewhere(item.id, i)">
                                                                        <span class="text-[9px] font-medium text-rose-600 dark:text-rose-400 bg-rose-500/10 px-1.5 py-0.5 rounded border border-rose-500/20">Sudah Dipilih</span>
                                                                    </template>
                                                                </div>
                                                                <div class="flex items-center gap-1.5 shrink-0 pointer-events-none">
                                                                    <template x-if="parseFloat(item.harga_hpp || 0) > 0">
                                                                        <span class="text-[9px] tabular-nums text-foreground dark:text-foreground bg-card px-1.5 py-0.5 rounded-md border border-border" x-text="'HPP: Rp ' + formatHpp(item.harga_hpp)"></span>
                                                                    </template>
                                                                    <template x-if="!parseFloat(item.harga_hpp || 0)">
                                                                        <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border italic">Belum ada HPP</span>
                                                                    </template>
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
                                                    <div class="relative flex items-center shrink-0">
                                                        <span class="absolute left-2.5 text-[10px] font-medium tabular-nums tracking-wider text-muted-foreground/70 uppercase select-none pointer-events-none">QTY</span>
                                                        <input
                                                            type="number"
                                                            step="1"
                                                            min="1"
                                                            inputmode="numeric"
                                                            pattern="[0-9]*"
                                                            :name="`items[${i}][qty_satuan_beli]`"
                                                            x-model.number="row.qty_satuan_beli"
                                                            @keydown="if (['.', ',', 'e', 'E', '+', '-'].includes($event.key) || $event.keyCode === 188 || $event.keyCode === 190 || $event.keyCode === 110 || $event.keyCode === 194) $event.preventDefault()"
                                                            @input="handleQtyInput(row, $event)"
                                                            @paste="handleQtyPaste(row, $event)"
                                                            placeholder="0"
                                                            required
                                                            class="w-28 border-2 border-primary/30 bg-background text-sm py-1.5 pl-10 pr-2.5 tabular-nums font-medium text-right text-foreground hover:border-primary/50 focus:border-primary focus:ring-2 focus:ring-primary/20 shadow-xs transition-colors rounded-[6px]"
                                                        />
                                                    </div>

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

                                                <input type="hidden" :name="`items[${i}][faktor_konversi]`" :value="row.faktor_konversi">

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
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 relative z-0">
                    <x-card title="Biaya Tambahan Global (Opsional)" subtitle="Biaya tingkat PO yang otomatis dialokasikan ke HPP bahan baku">
                        <div class="space-y-4" x-show="!isImpor()">
                            {{-- Baris 1: Diskon Global PO --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-4">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <label class="text-xs text-foreground font-medium">Diskon Global PO</label>
                                    <span class="text-[10px] text-muted-foreground tabular-nums truncate" x-show="headerDiskonMode === 'persen' && headerDiskon > 0" x-text="'(= Rp ' + formatThousand(headerDiskon) + ')'"></span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                                    <input type="hidden" name="diskon_total" :value="headerDiskon">
                                    {{-- Segmented Mode Switcher: Rp vs % --}}
                                    <div class="inline-flex p-0.5 rounded-lg bg-muted border border-border shrink-0 select-none" role="group" aria-label="Mode Diskon">
                                        <button
                                            type="button"
                                            @click="setHeaderDiskonMode('nominal')"
                                            class="px-2.5 py-1 text-xs font-medium transition cursor-pointer rounded-[6px]"
                                            :class="headerDiskonMode === 'nominal' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="Diskon dalam bentuk Nominal Rupiah"
                                        >
                                            Rp
                                        </button>
                                        <button
                                            type="button"
                                            @click="setHeaderDiskonMode('persen')"
                                            class="px-2.5 py-1 text-xs font-medium transition cursor-pointer rounded-[6px]"
                                            :class="headerDiskonMode === 'persen' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="Diskon dalam bentuk Persentase (%)"
                                        >
                                            %
                                        </button>
                                    </div>

                                    {{-- Input Diskon --}}
                                    <div class="relative w-36 sm:w-40">
                                        <template x-if="headerDiskonMode === 'persen'">
                                            <div class="relative flex items-center">
                                                <input
                                                    type="number"
                                                    step="any"
                                                    min="0"
                                                    max="100"
                                                    x-model.number="headerDiskonVal"
                                                    @input="recalcHeaderDiskon(); debounceSaveDraft();"
                                                    @keydown.enter.prevent
                                                    placeholder="0"
                                                    class="w-full text-right text-xs py-1.5 pl-2.5 pr-6 border border-input bg-background tabular-nums text-destructive font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                />
                                                <span class="absolute right-2.5 text-xs text-destructive tabular-nums font-medium pointer-events-none">%</span>
                                            </div>
                                        </template>
                                        <template x-if="headerDiskonMode !== 'persen'">
                                            <div class="relative flex items-center">
                                                <span class="absolute left-2.5 text-[10px] text-muted-foreground tabular-nums pointer-events-none">Rp</span>
                                                <input
                                                    type="text"
                                                    inputmode="numeric"
                                                    :value="formatThousand(headerDiskon)"
                                                    @input="updateHeaderField('headerDiskon', $event)"
                                                    @keydown="handleKeyDown($event)"
                                                    placeholder="0"
                                                    class="w-full text-right text-xs py-1.5 pl-7 pr-2.5 border border-input bg-background tabular-nums text-destructive font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                />
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- Baris 2: PPN Global PO --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-4">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <label class="text-xs text-foreground font-medium">PPN Global PO</label>
                                    <span class="text-[10px] text-muted-foreground tabular-nums truncate" x-show="headerPpnMode === 'persen' && headerPpn > 0" x-text="'(= Rp ' + formatThousand(headerPpn) + ')'"></span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                                    <input type="hidden" name="ppn_nominal" :value="headerPpn">
                                    {{-- Segmented Mode Switcher: Rp vs % --}}
                                    <div class="inline-flex p-0.5 rounded-lg bg-muted border border-border shrink-0 select-none" role="group" aria-label="Mode PPN">
                                        <button
                                            type="button"
                                            @click="setHeaderPpnMode('nominal')"
                                            class="px-2.5 py-1 text-xs font-medium transition cursor-pointer rounded-[6px]"
                                            :class="headerPpnMode === 'nominal' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="PPN dalam bentuk Nominal Rupiah"
                                        >
                                            Rp
                                        </button>
                                        <button
                                            type="button"
                                            @click="setHeaderPpnMode('persen')"
                                            class="px-2.5 py-1 text-xs font-medium transition cursor-pointer rounded-[6px]"
                                            :class="headerPpnMode === 'persen' ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="PPN dalam bentuk Persentase (%)"
                                        >
                                            %
                                        </button>
                                    </div>

                                    {{-- Input PPN --}}
                                    <div class="relative w-36 sm:w-40">
                                        <template x-if="headerPpnMode === 'persen'">
                                            <div class="relative flex items-center">
                                                <input
                                                    type="number"
                                                    step="any"
                                                    min="0"
                                                    max="100"
                                                    x-model.number="headerPpnVal"
                                                    @input="recalcHeaderPpn(); debounceSaveDraft();"
                                                    @keydown.enter.prevent
                                                    placeholder="0"
                                                    class="w-full text-right text-xs py-1.5 pl-2.5 pr-6 border border-input bg-background tabular-nums text-foreground font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                />
                                                <span class="absolute right-2.5 text-xs text-muted-foreground tabular-nums font-medium pointer-events-none">%</span>
                                            </div>
                                        </template>
                                        <template x-if="headerPpnMode !== 'persen'">
                                            <div class="relative flex items-center">
                                                <span class="absolute left-2.5 text-[10px] text-muted-foreground tabular-nums pointer-events-none">Rp</span>
                                                <input
                                                    type="text"
                                                    inputmode="numeric"
                                                    :value="formatThousand(headerPpn)"
                                                    @input="updateHeaderField('headerPpn', $event)"
                                                    @keydown="handleKeyDown($event)"
                                                    placeholder="0"
                                                    class="w-full text-right text-xs py-1.5 pl-7 pr-2.5 border border-input bg-background tabular-nums text-foreground font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                />
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- Baris 3: Ongkos Kirim Global --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-4">
                                <label class="text-xs text-foreground font-medium">Ongkos Kirim Global</label>
                                <div class="relative w-36 sm:w-40 self-end sm:self-auto">
                                    <input type="hidden" name="ongkos_kirim" :value="headerOngkir">
                                    <div class="relative flex items-center">
                                        <span class="absolute left-2.5 text-[10px] text-muted-foreground tabular-nums pointer-events-none">Rp</span>
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            :value="formatThousand(headerOngkir)"
                                            @input="updateHeaderField('headerOngkir', $event)"
                                            @keydown="handleKeyDown($event)"
                                            placeholder="0"
                                            class="w-full text-right text-xs py-1.5 pl-7 pr-2.5 border border-input bg-background text-foreground tabular-nums font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                        />
                                    </div>
                                </div>
                            </div>

                            {{-- Baris 4: Adjustment / Pembulatan --}}
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 sm:gap-4">
                                <label class="text-xs text-foreground font-medium">Adjustment / Pembulatan</label>
                                <div class="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                                    <input type="hidden" name="adjustment" :value="headerAdj">
                                    {{-- Segmented Sign Switcher: + Tambah vs - Kurang --}}
                                    <div class="inline-flex p-0.5 rounded-lg bg-muted border border-border shrink-0 select-none" role="group" aria-label="Arah Penyesuaian">
                                        <button
                                            type="button"
                                            @click="setHeaderAdjSign(1)"
                                            class="px-2 py-1 text-xs font-medium transition cursor-pointer flex items-center gap-1 rounded-[6px]"
                                            :class="headerAdj >= 0 ? 'bg-background text-foreground dark:text-foreground font-medium shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="Penambah"
                                        >
                                            <span class="font-medium text-xs">+</span>
                                            <span class="text-[11px]">Tambah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="setHeaderAdjSign(-1)"
                                            class="px-2 py-1 text-xs font-medium transition cursor-pointer flex items-center gap-1 rounded-[6px]"
                                            :class="headerAdj < 0 ? 'bg-background text-destructive font-medium shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            title="Pengurang"
                                        >
                                            <span class="font-medium text-xs">−</span>
                                            <span class="text-[11px]">Kurang</span>
                                        </button>
                                    </div>

                                    {{-- Input Nominal Adjustment --}}
                                    <div class="relative w-36 sm:w-40">
                                        <div class="relative flex items-center">
                                            <span
                                                class="absolute left-2.5 text-[10px] tabular-nums font-medium pointer-events-none"
                                                :class="headerAdj < 0 ? 'text-destructive' : (headerAdj > 0 ? 'text-foreground dark:text-foreground' : 'text-muted-foreground')"
                                                x-text="headerAdj < 0 ? '- Rp' : (headerAdj > 0 ? '+ Rp' : 'Rp')"
                                            ></span>
                                            <input
                                                type="text"
                                                inputmode="numeric"
                                                :value="formatThousand(Math.abs(headerAdj))"
                                                @input="updateHeaderAdj($event)"
                                                @keydown="handleKeyDown($event)"
                                                placeholder="0"
                                                class="w-full text-right text-xs py-1.5 pl-10 pr-2.5 border border-input bg-background tabular-nums font-medium focus:border-ring focus:ring-1 focus:ring-ring shadow-xs rounded-[6px]"
                                                :class="headerAdj < 0 ? 'text-destructive' : (headerAdj > 0 ? 'text-foreground dark:text-foreground' : 'text-foreground')"
                                            />
                                        </div>
                                    </div>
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
                            <div class="flex justify-between" :class="totalAdj() < 0 ? 'text-destructive' : 'text-muted-foreground'">
                                <span>Total Adjustment:</span>
                                <span class="tabular-nums font-medium" :class="totalAdj() < 0 ? 'text-destructive' : 'text-foreground'" x-text="(totalAdj() >= 0 ? '+ Rp ' : '- Rp ') + formatThousand(Math.abs(totalAdj()))"></span>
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
                <x-card title="Catatan / Instruksi Khusus PO" subtitle="Tambahkan catatan internal atau arahan pengiriman untuk supplier" :noPadding="true">
                    <div class="p-4">
                        <textarea
                            name="catatan"
                            x-model="catatan"
                            rows="3"
                            placeholder="Contoh: Pesanan mendesak dari hasil analisa stok mingguan. Mohon kirimkan COA bersamaan dengan barang fisik."
                            class="w-full text-xs border border-input bg-background text-foreground p-3 focus:ring-1 focus:ring-ring focus:border-ring shadow-xs rounded-[6px]"
                        >{{ old('catatan') }}</textarea>
                    </div>
                </x-card>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <x-button href="{{ route('purchasing.index') }}" variant="outline" size="sm">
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
            const STORAGE_KEY = 'HS_PO_CREATE_DRAFT_V1';
            let draft = null;

            // Prioritas: Jika ada input dari server (validation error / old()), gunakan server input.
            // Jika tidak ada server old input, periksa draft tersimpan di localStorage.
            if (!initial.hasOldInput) {
                try {
                    const raw = localStorage.getItem(STORAGE_KEY);
                    if (raw) {
                        const parsed = JSON.parse(raw);
                        if (parsed && typeof parsed === 'object') {
                            draft = parsed;
                        }
                    }
                } catch (e) {
                    console.warn('Gagal membaca draft PO dari localStorage:', e);
                }
            }

            const isRestored = draft !== null && (
                !!draft.supplierId ||
                !!draft.gudangId ||
                !!draft.noInvoice ||
                !!draft.eta ||
                !!draft.catatan ||
                (parseFloat(draft.headerDiskon) || 0) > 0 ||
                (parseFloat(draft.headerPpn) || 0) > 0 ||
                (parseFloat(draft.headerOngkir) || 0) > 0 ||
                (parseFloat(draft.headerAdj) || 0) !== 0 ||
                (Array.isArray(draft.rows) && draft.rows.some(r => r.produk_id || r.qty_satuan_beli || r.harga))
            );

            // Inisialisasi daftar baris bahan baku
            let rawRows = [];
            if (initial.rows && initial.rows.length > 0) {
                rawRows = initial.rows;
            } else if (isRestored && Array.isArray(draft.rows) && draft.rows.length > 0) {
                rawRows = draft.rows;
            } else {
                rawRows = [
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
            }

            // Inisialisasi daftar termin
            let rawTermins = [];
            if (initial.termins && initial.termins.length > 0) {
                rawTermins = initial.termins;
            } else if (isRestored && Array.isArray(draft.termins) && draft.termins.length > 0) {
                rawTermins = draft.termins;
            } else {
                rawTermins = [
                    { tanggal_tempo: '', nominal_tagihan: 0, keterangan: 'Termin 1' }
                ];
            }

            const rows = rawRows.map(r => ({
                ...r,
                _lockedSatuanBeli: r.satuan_beli || '',
                _lockedFaktorKonversi: (r.faktor_konversi !== undefined && r.faktor_konversi !== null && r.faktor_konversi !== '') ? r.faktor_konversi : 1,
                _lockedQtySatuanBeli: (r.qty_satuan_beli !== undefined && r.qty_satuan_beli !== null) ? r.qty_satuan_beli : '',
                _lockedQty: (r.qty !== undefined && r.qty !== null) ? r.qty : '',
                _isInitialized: false,
            }));

            const form = {
                uomList: @js($uomList ?? []),
                suppliersList: initial.suppliers || [],
                mataUang: isRestored ? (draft.mataUang || 'USD') : (initial.mataUang || 'USD'),
                kursValas: isRestored ? (draft.kursValas || '') : (initial.kursValas || ''),
                diskonValas: isRestored ? (draft.diskonValas ?? '') : (initial.diskonValas ?? ''),
                ppnValas: isRestored ? (draft.ppnValas ?? '') : (initial.ppnValas ?? ''),
                ongkirValas: isRestored ? (draft.ongkirValas ?? '') : (initial.ongkirValas ?? ''),
                adjValas: isRestored ? (draft.adjValas ?? '') : (initial.adjValas ?? ''),
                draftRestored: isRestored,
                _saveTimer: null,
                _isSubmitting: false,

                // Header Fields
                supplierId: isRestored ? (draft.supplierId || '') : (initial.supplierId || ''),
                gudangId: isRestored ? (draft.gudangId || '') : (initial.gudangId || ''),
                noInvoice: isRestored ? (draft.noInvoice || '') : (initial.noInvoice || ''),
                tanggal: isRestored ? (draft.tanggal || initial.tanggal || '{{ date('Y-m-d') }}') : (initial.tanggal || '{{ date('Y-m-d') }}'),
                eta: isRestored ? (draft.eta || '') : (initial.eta || ''),
                sumberDana: isRestored ? (draft.sumberDana || 'BCA Operasional') : (initial.sumberDana || 'BCA Operasional'),
                skemaBayar: isRestored ? (draft.skemaBayar || 'cash') : (initial.skemaBayar || 'cash'),
                tanggalTempo: isRestored ? (draft.tanggalTempo || '') : (initial.tanggalTempo || ''),
                catatan: isRestored ? (draft.catatan || '') : (initial.catatan || ''),

                // Global Cost Adjustments
                headerDiskonMode: isRestored ? (draft.headerDiskonMode || 'nominal') : 'nominal',
                headerDiskonVal: isRestored ? (draft.headerDiskonVal || 0) : 0,
                headerDiskon: isRestored ? (draft.headerDiskon || 0) : (initial.headerDiskon || 0),

                headerPpnMode: isRestored ? (draft.headerPpnMode || 'nominal') : 'nominal',
                headerPpnVal: isRestored ? (draft.headerPpnVal || 0) : 0,
                headerPpn: isRestored ? (draft.headerPpn || 0) : (initial.headerPpn || 0),

                headerOngkir: isRestored ? (draft.headerOngkir || 0) : (initial.headerOngkir || 0),
                headerAdj: isRestored ? (draft.headerAdj || 0) : (initial.headerAdj || 0),

                rows: rows,
                termins: rawTermins,
                activeRow: null,

                hasMeaningfulData(d) {
                    if (!d) return false;
                    if (d.supplierId || d.gudangId || d.noInvoice || d.eta || d.catatan || d.tanggalTempo) return true;
                    if ((parseFloat(d.headerDiskon) || 0) > 0 || (parseFloat(d.headerPpn) || 0) > 0 || (parseFloat(d.headerOngkir) || 0) > 0 || (parseFloat(d.headerAdj) || 0) !== 0) return true;
                    if (Array.isArray(d.rows) && d.rows.some(r => r.produk_id || r.qty_satuan_beli || r.harga)) return true;
                    return false;
                },

                debounceSaveDraft() {
                    clearTimeout(this._saveTimer);
                    this._saveTimer = setTimeout(() => {
                        this.saveDraft();
                    }, 300);
                },

                saveDraft() {
                    if (this._isSubmitting) return;
                    try {
                        const payload = {
                            supplierId: this.supplierId || '',
                            gudangId: this.gudangId || '',
                            noInvoice: this.noInvoice || '',
                            tanggal: this.tanggal || '',
                            eta: this.eta || '',
                            sumberDana: this.sumberDana || '',
                            skemaBayar: this.skemaBayar || 'cash',
                            tanggalTempo: this.tanggalTempo || '',
                            catatan: this.catatan || '',
                            mataUang: this.mataUang || 'USD',
                            kursValas: this.kursValas || '',
                            diskonValas: this.diskonValas,
                            ppnValas: this.ppnValas,
                            ongkirValas: this.ongkirValas,
                            adjValas: this.adjValas,

                            headerDiskonMode: this.headerDiskonMode || 'nominal',
                            headerDiskonVal: this.headerDiskonVal || 0,
                            headerDiskon: this.headerDiskon || 0,
                            headerPpnMode: this.headerPpnMode || 'nominal',
                            headerPpnVal: this.headerPpnVal || 0,
                            headerPpn: this.headerPpn || 0,
                            headerOngkir: this.headerOngkir || 0,
                            headerAdj: this.headerAdj || 0,

                            rows: (this.rows || []).map(r => ({
                                produk_id: r.produk_id || '',
                                qty_satuan_beli: r.qty_satuan_beli,
                                satuan_beli: r.satuan_beli || '',
                                faktor_konversi: r.faktor_konversi || 1,
                                qty: r.qty,
                                harga: r.harga,
                                valas: r.valas || '',
                                satuan: r.satuan || '',
                                selectedItem: r.selectedItem ? {
                                    id: r.selectedItem.id,
                                    sku: r.selectedItem.sku,
                                    nama: r.selectedItem.nama,
                                    satuan: r.selectedItem.satuan,
                                    harga_hpp: r.selectedItem.harga_hpp
                                } : null
                            })),

                            termins: (this.termins || []).map(t => ({
                                tanggal_tempo: t.tanggal_tempo || '',
                                nominal_tagihan: t.nominal_tagihan || 0,
                                valas: t.valas || '',
                                keterangan: t.keterangan || ''
                            }))
                        };

                        if (this.hasMeaningfulData(payload)) {
                            localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
                        } else {
                            localStorage.removeItem(STORAGE_KEY);
                        }
                    } catch (e) {
                        console.warn('Gagal menyimpan draft PO:', e);
                    }
                },

                clearDraftConfirm() {
                    const doClear = () => {
                        this.clearDraft();
                        window.location.reload();
                    };

                    if (window.Swal) {
                        window.Swal.fire({
                            title: 'Kosongkan Draft Formulir?',
                            text: 'Semua isian bahan baku, harga, dan rincian yang belum disimpan akan dihapus permanen.',
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#ef4444',
                            cancelButtonColor: '#64748b',
                            confirmButtonText: 'Ya, Kosongkan',
                            cancelButtonText: 'Batal'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                doClear();
                            }
                        });
                    } else {
                        appDialog.confirm('Semua isian yang belum disimpan akan dihapus.', { title: 'Kosongkan draft formulir?', tone: 'danger', confirmText: 'Kosongkan' })
                            .then((ok) => { if (ok) doClear(); });
                    }
                },

                clearDraft() {
                    try {
                        localStorage.removeItem(STORAGE_KEY);
                    } catch (e) {
                        console.warn('Gagal menghapus draft PO:', e);
                    }
                    this.draftRestored = false;
                },

                isProductSelectedElsewhere(productId, rowIndex) {
                    if (!productId) return false;
                    const pStr = String(productId);
                    const currentRows = this.rows || form.rows || [];
                    return currentRows.some((r, idx) => idx !== rowIndex && String(r.produk_id) === pStr);
                },

                alertDuplicate(item) {
                    const nama = item && item.nama ? item.nama : 'Bahan baku ini';
                    if (window.Swal) {
                        window.Swal.fire({
                            icon: 'warning',
                            title: 'Bahan Baku Sudah Dipilih',
                            text: `Bahan baku "${nama}" sudah ada di daftar baris lain. Setiap bahan baku hanya boleh diinput 1 kali per Purchase Order.`,
                            confirmButtonColor: '#111111',
                            confirmButtonText: 'Mengerti'
                        });
                    } else {
                        appDialog.alert(`Bahan baku "${nama}" sudah ada di daftar baris lain. Setiap bahan baku hanya boleh diinput 1 kali per Purchase Order.`);
                    }
                },

                handleSubmit(event) {
                    const currentRows = this.rows || form.rows || [];
                    const seen = new Set();
                    for (let idx = 0; idx < currentRows.length; idx++) {
                        const pid = currentRows[idx].produk_id;
                        if (pid) {
                            const pStr = String(pid);
                            if (seen.has(pStr)) {
                                event.preventDefault();
                                const nama = currentRows[idx].selectedItem?.nama || `Baris ke-${idx + 1}`;
                                if (window.Swal) {
                                    window.Swal.fire({
                                        icon: 'error',
                                        title: 'Duplikasi Bahan Baku',
                                        text: `Bahan baku "${nama}" diinput lebih dari satu kali. Mohon hapus atau ganti baris yang duplikat sebelum menyimpan PO.`,
                                        confirmButtonColor: '#ef4444',
                                        confirmButtonText: 'Periksa Kembali'
                                    });
                                } else {
                                    appDialog.alert(`Bahan baku "${nama}" diinput lebih dari satu kali. Mohon hapus atau ganti baris yang duplikat sebelum menyimpan PO.`);
                                }
                                return false;
                            }
                            seen.add(pStr);
                        }
                    }
                    if (this.blockTerminMismatch(event)) return false;
                    this._isSubmitting = true;
                    this.clearDraft();
                    return true;
                },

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

                init() {
                    // Watchers untuk persistensi draft otomatis
                    this.$watch('rows', () => this.debounceSaveDraft(), { deep: true });
                    this.$watch('termins', () => this.debounceSaveDraft(), { deep: true });
                    this.$watch('supplierId', (val) => {
                        this.debounceSaveDraft();
                        if (val) {
                            const found = (this.suppliersList || []).find(s => String(s.id) === String(val));
                            if (found) {
                                const termin = parseInt(found.termin_default, 10) || 0;
                                if (termin > 0) {
                                    this.skemaBayar = 'tempo';
                                    if (this.tanggal) {
                                        const dt = new Date(this.tanggal);
                                        dt.setDate(dt.getDate() + termin);
                                        this.tanggalTempo = dt.toISOString().split('T')[0];
                                    }
                                } else {
                                    this.skemaBayar = 'cash';
                                    this.tanggalTempo = '';
                                }
                            }
                        }
                    });
                    this.$watch('gudangId', () => this.debounceSaveDraft());
                    this.$watch('noInvoice', () => this.debounceSaveDraft());
                    this.$watch('tanggal', () => this.debounceSaveDraft());
                    this.$watch('eta', () => this.debounceSaveDraft());
                    this.$watch('sumberDana', () => this.debounceSaveDraft());
                    this.$watch('skemaBayar', () => this.debounceSaveDraft());
                    this.$watch('tanggalTempo', () => this.debounceSaveDraft());
                    this.$watch('catatan', () => this.debounceSaveDraft());
                    this.$watch('mataUang', () => this.debounceSaveDraft());
                    this.$watch('kursValas', () => this.debounceSaveDraft());
                    this.$watch('diskonValas', () => this.debounceSaveDraft());
                    this.$watch('ppnValas', () => this.debounceSaveDraft());
                    this.$watch('ongkirValas', () => this.debounceSaveDraft());
                    this.$watch('adjValas', () => this.debounceSaveDraft());
                    this.$watch('headerDiskonMode', () => this.debounceSaveDraft());
                    this.$watch('headerDiskonVal', () => this.debounceSaveDraft());
                    this.$watch('headerDiskon', () => this.debounceSaveDraft());
                    this.$watch('headerPpnMode', () => this.debounceSaveDraft());
                    this.$watch('headerPpnVal', () => this.debounceSaveDraft());
                    this.$watch('headerPpn', () => this.debounceSaveDraft());
                    this.$watch('headerOngkir', () => this.debounceSaveDraft());
                    this.$watch('headerAdj', () => this.debounceSaveDraft());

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
                                const parsed = parseFloat(row._lockedQtySatuanBeli);
                                row.qty_satuan_beli = !isNaN(parsed) ? Math.round(parsed) : row._lockedQtySatuanBeli;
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
                                const factorDisplay = (factor == parseInt(factor) ? parseInt(factor) : factor).toLocaleString('id-ID');
                                const label = factor > 1 
                                    ? `${u.nama} (${factorDisplay} ${baseSatuan || ''})`
                                    : (uBasis === s || uKode === s ? `${u.nama} (${u.kode} - Satuan Dasar)` : `${u.nama} (${u.kode})`);
                                options.push({
                                    code: u.kode,
                                    label: label,
                                    factor: factor,
                                    isBase: (uKode === s || (uBasis === s && factor === 1))
                                });
                            }
                        });
                    }

                    // 2. Pastikan satuan dasar produk selalu ada di opsi jika belum ada di Master UOM
                    if (!seen.has(s) && baseSatuan) {
                        seen.add(s);
                        options.unshift({ code: baseSatuan, label: `${baseSatuan} (Satuan Dasar)`, factor: 1, isBase: true });
                    }

                    // 3. Pastikan jika ada currentSatuanBeli yang sudah terpasang, tetap ada di options
                    if (curKey) {
                        const found = options.some(o => o.code.toLowerCase().trim() === curKey);
                        if (!found) {
                            seen.add(curKey);
                            const factorNum = parseFloat(currentFactor) || 1;
                            const factorDisplay = (factorNum == parseInt(factorNum) ? parseInt(factorNum) : factorNum).toLocaleString('id-ID');
                            options.push({
                                code: currentSatuanBeli,
                                label: `${currentSatuanBeli} (${factorDisplay} ${baseSatuan || ''})`,
                                factor: factorNum
                            });
                        }
                    }

                    // Urutkan opsi: Satuan dasar di paling atas, lalu urut faktor terkecil ke terbesar
                    options.sort((a, b) => {
                        const aIsBase = a.isBase || (a.code.toLowerCase().trim() === s);
                        const bIsBase = b.isBase || (b.code.toLowerCase().trim() === s);
                        if (aIsBase && !bIsBase) return -1;
                        if (!aIsBase && bIsBase) return 1;
                        return (parseFloat(a.factor) || 0) - (parseFloat(b.factor) || 0);
                    });

                    return options;
                },

                onProductSelected(row, product, rowIndex) {
                    if (product) {
                        // Cegah memilih bahan baku yang sudah ada di baris lain
                        if (this.isProductSelectedElsewhere(product.id, rowIndex)) {
                            this.alertDuplicate(product);
                            row.produk_id = '';
                            row.satuan = '';
                            row.selectedItem = null;
                            row.satuan_beli = '';
                            row.faktor_konversi = 1;
                            row.qty = 0;
                            row.qty_satuan_beli = '';
                            row._lockedSatuanBeli = '';
                            row._lockedFaktorKonversi = 1;
                            this.recalcAll();
                            this.debounceSaveDraft();
                            return;
                        }

                        const isSameProduct = (row.produk_id && String(row.produk_id) === String(product.id));
                        row.produk_id = product.id;
                        row.satuan = product.satuan;
                        row.selectedItem = product;

                        if (row._isInitialized && !isSameProduct) {
                            row.satuan_beli = product.satuan || 'UNIT';
                            row.faktor_konversi = 1;
                            row._lockedSatuanBeli = row.satuan_beli;
                            row._lockedFaktorKonversi = 1;
                            this.updateRowQty(row);
                        } else if (!row.satuan_beli) {
                            row.satuan_beli = product.satuan || 'UNIT';
                            row.faktor_konversi = 1;
                            row._lockedSatuanBeli = row.satuan_beli;
                            row._lockedFaktorKonversi = 1;
                            this.updateRowQty(row);
                        }
                    } else {
                        row.produk_id = '';
                        row.satuan = '';
                        row.selectedItem = null;
                        row.satuan_beli = '';
                        row.faktor_konversi = 1;
                        row.qty = 0;
                        row.qty_satuan_beli = '';
                        row._lockedSatuanBeli = '';
                        row._lockedFaktorKonversi = 1;
                        this.recalcAll();
                    }
                    this.debounceSaveDraft();
                },

                onSatuanBeliChange(row) {
                    const options = this.getUomOptions(row.satuan, row.satuan_beli, row.faktor_konversi);
                    const opt = options.find(o => o.code === row.satuan_beli || o.code.toLowerCase() === (row.satuan_beli || '').toLowerCase());
                    if (opt && opt.factor !== null && opt.factor !== undefined) {
                        row.faktor_konversi = opt.factor;
                    }
                    row._lockedSatuanBeli = row.satuan_beli;
                    row._lockedFaktorKonversi = row.faktor_konversi;
                    this.updateRowQty(row);
                    this.debounceSaveDraft();
                },

                handleQtyInput(row, event) {
                    if (event && event.target) {
                        let raw = event.target.value;
                        if (typeof raw === 'string' && (raw.includes('.') || raw.includes(',') || /\D/.test(raw))) {
                            const clean = raw.replace(/\D/g, '');
                            event.target.value = clean;
                            row.qty_satuan_beli = clean ? parseInt(clean, 10) : '';
                        }
                    }
                    if (row.qty_satuan_beli !== '' && row.qty_satuan_beli !== null && row.qty_satuan_beli !== undefined) {
                        const num = parseFloat(row.qty_satuan_beli);
                        if (!isNaN(num) && num !== Math.round(num)) {
                            row.qty_satuan_beli = Math.round(num);
                        }
                    }
                    this.updateRowQty(row);
                    this.debounceSaveDraft();
                },

                handleQtyPaste(row, event) {
                    event.preventDefault();
                    const pasteText = (event.clipboardData || window.clipboardData)?.getData('text') || '';
                    const clean = pasteText.replace(/\D/g, '');
                    if (clean) {
                        const val = parseInt(clean, 10);
                        row.qty_satuan_beli = val > 0 ? val : '';
                    } else {
                        row.qty_satuan_beli = '';
                    }
                    this.updateRowQty(row);
                    this.debounceSaveDraft();
                },

                updateRowQty(row) {
                    const qtyBeli = parseInt(row.qty_satuan_beli, 10) || 0;
                    const factor = parseFloat(row.faktor_konversi) || 1;
                    row.qty = Math.round(qtyBeli * factor * 100) / 100;
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                formatQty(val) {
                    if (val === '' || val === null || val === undefined || isNaN(val)) return '0';
                    const num = Number(val);
                    if (Math.abs(num - Math.round(num)) < 0.00001) {
                        return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                    }
                    return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                },

                calculateRowHppPerSatuanBeli(row) {
                    const qBeli = parseFloat(row.qty_satuan_beli) || 0;
                    if (qBeli <= 0) return 0;
                    const net = this.calculateRowNet(row);
                    return Math.round((net / qBeli) * 100) / 100;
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
                        _lockedSatuanBeli: '',
                        _lockedFaktorKonversi: 1,
                        _lockedQtySatuanBeli: '',
                        _lockedQty: '',
                        _isInitialized: true
                    });
                    this.debounceSaveDraft();
                },

                @include('purchasing.partials.impor-js')

                recalcAll() {
                    if (this.isImpor()) return;
                    if (this.headerDiskonMode === 'persen') this.recalcHeaderDiskon();
                    if (this.headerPpnMode === 'persen') this.recalcHeaderPpn();
                },

                setHeaderDiskonMode(mode) {
                    if (this.headerDiskonMode === mode) return;
                    this.headerDiskonMode = mode;
                    if (mode === 'persen') {
                        const sub = this.subtotalProduk();
                        if (!this.headerDiskonVal && this.headerDiskon > 0 && sub > 0) {
                            this.headerDiskonVal = Math.round(((parseFloat(this.headerDiskon) || 0) / sub) * 10000) / 100;
                        }
                    }
                    this.recalcHeaderDiskon();
                    this.debounceSaveDraft();
                },

                toggleHeaderDiskonMode() {
                    this.setHeaderDiskonMode(this.headerDiskonMode === 'persen' ? 'nominal' : 'persen');
                },

                recalcHeaderDiskon() {
                    if (this.isImpor()) return;
                    if (this.headerDiskonMode === 'persen') {
                        const sub = this.subtotalProduk();
                        const pct = parseFloat(this.headerDiskonVal) || 0;
                        this.headerDiskon = Math.round((sub * pct) / 100);
                    }
                    if (this.headerPpnMode === 'persen') {
                        this.recalcHeaderPpn();
                    }
                },

                setHeaderPpnMode(mode) {
                    if (this.headerPpnMode === mode) return;
                    this.headerPpnMode = mode;
                    if (mode === 'persen') {
                        const dpp = Math.max(0, this.subtotalProduk() - this.totalDiskon());
                        if (!this.headerPpnVal && this.headerPpn > 0 && dpp > 0) {
                            this.headerPpnVal = Math.round(((parseFloat(this.headerPpn) || 0) / dpp) * 10000) / 100;
                        } else if (!this.headerPpnVal) {
                            this.headerPpnVal = 11;
                        }
                    }
                    this.recalcHeaderPpn();
                    this.debounceSaveDraft();
                },

                toggleHeaderPpnMode() {
                    this.setHeaderPpnMode(this.headerPpnMode === 'persen' ? 'nominal' : 'persen');
                },

                recalcHeaderPpn() {
                    if (this.isImpor()) return;
                    if (this.headerPpnMode === 'persen') {
                        const dpp = Math.max(0, this.subtotalProduk() - this.totalDiskon());
                        const pct = parseFloat(this.headerPpnVal) || 0;
                        this.headerPpn = Math.round((dpp * pct) / 100);
                    }
                },

                formatThousand(val) {
                    if (val === '' || val === null || val === undefined) return '';
                    if (typeof val === 'number') {
                        return Math.round(val).toLocaleString('id-ID');
                    }
                    const str = val.toString().trim();
                    if (str.includes('.')) {
                        const num = parseFloat(str);
                        if (!isNaN(num)) {
                            return Math.round(num).toLocaleString('id-ID');
                        }
                    }
                    const clean = str.replace(/\D/g, '');
                    if (!clean) return '';
                    return clean.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                },

                formatHpp(val) {
                    if (val === '' || val === null || val === undefined || isNaN(val)) return '0';
                    const num = Number(val);
                    if (Math.abs(num - Math.round(num)) < 0.00001) {
                        return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                    }
                    return num.toLocaleString('id-ID', {
                        minimumFractionDigits: 0,
                        maximumFractionDigits: 2
                    });
                },

                updateRowField(row, field, event) {
                    const input = event.target;
                    const oldVal = input.value;
                    const oldPos = input.selectionEnd || 0;
                    const digitsBeforeCursor = (oldVal.slice(0, oldPos).match(/\d/g) || []).length;
                    
                    let rawDigits = oldVal.replace(/\D/g, '');
                    if (rawDigits === '') {
                        row[field] = 0;
                        input.value = '';
                        this.recalcAll();
                        this.debounceSaveDraft();
                        return;
                    }
                    if (rawDigits.length > 1 && rawDigits.startsWith('0')) {
                        rawDigits = String(parseInt(rawDigits, 10) || 0);
                    }
                    
                    const num = parseInt(rawDigits, 10);
                    row[field] = isNaN(num) ? 0 : num;
                    
                    const formatted = this.formatThousand(rawDigits);
                    input.value = formatted;
                    this.repositionCursor(input, formatted, digitsBeforeCursor);
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                updateHeaderField(field, event) {
                    const input = event.target;
                    const oldVal = input.value;
                    const oldPos = input.selectionEnd || 0;
                    const digitsBeforeCursor = (oldVal.slice(0, oldPos).match(/\d/g) || []).length;
                    
                    let rawDigits = oldVal.replace(/\D/g, '');
                    if (rawDigits === '') {
                        this[field] = 0;
                        input.value = '';
                        this.recalcAll();
                        this.debounceSaveDraft();
                        return;
                    }
                    if (rawDigits.length > 1 && rawDigits.startsWith('0')) {
                        rawDigits = String(parseInt(rawDigits, 10) || 0);
                    }
                    
                    const num = parseInt(rawDigits, 10);
                    this[field] = isNaN(num) ? 0 : num;
                    
                    const formatted = this.formatThousand(rawDigits);
                    input.value = formatted;
                    this.repositionCursor(input, formatted, digitsBeforeCursor);
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                setHeaderAdjSign(sign) {
                    const currentAbs = Math.abs(parseFloat(this.headerAdj) || 0);
                    this.headerAdj = sign >= 0 ? currentAbs : -currentAbs;
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                toggleHeaderAdjSign() {
                    this.headerAdj = -1 * (parseFloat(this.headerAdj) || 0);
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                updateHeaderAdj(event) {
                    const input = event.target;
                    const oldVal = input.value;
                    const oldPos = input.selectionEnd || 0;
                    const digitsBeforeCursor = (oldVal.slice(0, oldPos).match(/\d/g) || []).length;
                    
                    const isNegative = oldVal.includes('-') || (this.headerAdj < 0 && !oldVal.includes('+'));
                    let rawDigits = oldVal.replace(/\D/g, '');
                    if (rawDigits === '') {
                        this.headerAdj = 0;
                        input.value = '';
                        this.recalcAll();
                        this.debounceSaveDraft();
                        return;
                    }
                    if (rawDigits.length > 1 && rawDigits.startsWith('0')) {
                        rawDigits = String(parseInt(rawDigits, 10) || 0);
                    }
                    
                    const num = parseInt(rawDigits, 10);
                    const absNum = isNaN(num) ? 0 : num;
                    this.headerAdj = isNegative ? -absNum : absNum;
                    
                    const formatted = this.formatThousand(absNum);
                    input.value = formatted;
                    this.repositionCursor(input, formatted, digitsBeforeCursor);
                    this.recalcAll();
                    this.debounceSaveDraft();
                },

                updateTerminNominal(tm, event) {
                    const input = event.target;
                    const oldVal = input.value;
                    const oldPos = input.selectionEnd || 0;
                    const digitsBeforeCursor = (oldVal.slice(0, oldPos).match(/\d/g) || []).length;
                    
                    let rawDigits = oldVal.replace(/\D/g, '');
                    if (rawDigits === '') {
                        tm.nominal_tagihan = 0;
                        input.value = '';
                        this.debounceSaveDraft();
                        return;
                    }
                    if (rawDigits.length > 1 && rawDigits.startsWith('0')) {
                        rawDigits = String(parseInt(rawDigits, 10) || 0);
                    }
                    
                    const num = parseInt(rawDigits, 10);
                    tm.nominal_tagihan = isNaN(num) ? 0 : num;
                    
                    const formatted = this.formatThousand(rawDigits);
                    input.value = formatted;
                    this.repositionCursor(input, formatted, digitsBeforeCursor);
                    this.debounceSaveDraft();
                },

                repositionCursor(input, formatted, digitsBeforeCursor) {
                    let newPos = 0;
                    let countedDigits = 0;
                    for (let i = 0; i < formatted.length; i++) {
                        if (/\d/.test(formatted[i])) countedDigits++;
                        if (countedDigits === digitsBeforeCursor) {
                            newPos = i + 1;
                            break;
                        }
                    }
                    if (countedDigits < digitsBeforeCursor || newPos > formatted.length) {
                        newPos = formatted.length;
                    }
                    try { input.setSelectionRange(newPos, newPos); } catch (e) {}
                },

                handleKeyDown(event) {
                    if (event.key === 'Backspace') {
                        const input = event.target;
                        if (input.selectionStart === input.selectionEnd && input.selectionStart > 0) {
                            if (input.value[input.selectionStart - 1] === '.') {
                                event.preventDefault();
                                const pos = input.selectionStart - 1;
                                const val = input.value;
                                input.value = val.slice(0, pos - 1) + val.slice(pos);
                                input.dispatchEvent(new Event('input'));
                            }
                        }
                    } else if (event.key === 'Delete') {
                        const input = event.target;
                        if (input.selectionStart === input.selectionEnd && input.selectionStart < input.value.length) {
                            if (input.value[input.selectionStart] === '.') {
                                event.preventDefault();
                                const pos = input.selectionStart;
                                const val = input.value;
                                input.value = val.slice(0, pos) + val.slice(pos + 2);
                                input.dispatchEvent(new Event('input'));
                            }
                        }
                    }
                },

                calculateRowNet(row) {
                    const h = parseFloat(row.harga) || 0;
                    if (h <= 0) return 0;

                    const sub = this.subtotalProduk();
                    const diskonTotal = parseFloat(this.headerDiskon) || 0;
                    const ppnTotal = parseFloat(this.headerPpn) || 0;
                    const ongkirTotal = parseFloat(this.headerOngkir) || 0;
                    const adjTotal = parseFloat(this.headerAdj) || 0;

                    const ratio = sub > 0 ? (h / sub) : (this.rows.length > 0 ? (1 / this.rows.length) : 0);

                    const d = diskonTotal * ratio;
                    const p = ppnTotal * ratio;
                    const o = ongkirTotal * ratio;
                    const a = adjTotal * ratio;

                    return Math.max(0, Math.round((h - d + p + o + a) * 100) / 100);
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
                    this.debounceSaveDraft();
                }
            };
            return form;
        }
    </script>
    @endpush
</x-app-layout>
