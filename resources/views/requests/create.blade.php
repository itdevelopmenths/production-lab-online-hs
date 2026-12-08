<x-app-layout title="Buat Permintaan Barang">
    @php
        $productsById = $produk->keyBy('id');
        $oldItems = old('items');
        $isFromBatchPrefill = $oldItems === null && !empty($prefilledItems);
        $rawItems = $oldItems ?? (!empty($prefilledItems) ? $prefilledItems : [
            ['produk_id' => '', 'qty_diminta' => 1, 'keterangan' => '']
        ]);
        $initialItems = collect($rawItems)->values()->map(function($it, $idx) use ($productsById, $isFromBatchPrefill) {
            $prodId = $it['produk_id'] ?? '';
            $prod = !empty($prodId) ? $productsById->get($prodId) : null;
            $preSelected = is_array($it['selectedItem'] ?? null) ? $it['selectedItem'] : null;
            return [
                '_uid' => $idx + 1,
                'produk_id' => $prodId,
                'qty_diminta' => $it['qty_diminta'] ?? 1,
                'keterangan' => $it['keterangan'] ?? '',
                'satuan' => $preSelected['satuan'] ?? $prod?->satuan ?? '-',
                'fromBatch' => $isFromBatchPrefill,
                'selectedItem' => $preSelected ?? ($prod ? [
                    'id' => $prod->id,
                    'sku' => $prod->sku,
                    'nama' => $prod->nama,
                    'satuan' => $prod->satuan,
                    'tipe' => $prod->tipe,
                ] : null),
            ];
        })->values()->toArray();
    @endphp

    <script>
        function requestCreateData() {
            const initialRows = @js($initialItems);
            return {
                jenis: @js(old('jenis', $allowedJenis[0] ?? 'request_bahan')),
                batchId: @js((string) old('batch_id', $batch?->id ?? '')),
                batchPrefills: @js($batchPrefills ?? []),
                batchNotice: @js($batch ? (empty($prefilledItems) ? 'Tidak ada bahan yang perlu diminta untuk batch ' . $batch->no_batch . '.' : 'Menampilkan alokasi bahan dari batch ' . $batch->no_batch . '.') : ''),
                gudangPemohonId: @js((string) old('gudang_pemohon_id', $defaultGudangPemohonId ?? '')),
                gudangTujuanId: @js((string) old('gudang_tujuan_id', $defaultGudangTujuanId ?? '')),
                gudangPusatId: @js((string) ($gudangPusatId ?? '')),
                stokTersedia: @js((object) $stokTersedia),
                tersedia(item) {
                    if (this.jenis !== 'request_bahan' || this.gudangTujuanId !== this.gudangPusatId || ! item.produk_id) return '';
                    return 'Tersedia: ' + Number(this.stokTersedia[item.produk_id] ?? 0).toLocaleString('id-ID');
                },
                nextUid: initialRows.length + 1,
                items: initialRows,
                activeRow: null,
                makeEmptyRow() {
                    return {
                        _uid: ++this.nextUid,
                        produk_id: '',
                        qty_diminta: 1,
                        keterangan: '',
                        satuan: '-',
                        fromBatch: false,
                        selectedItem: null
                    };
                },
                onJenisChange() {
                    if (this.jenis === 'request_bahan' && ! this.gudangTujuanId) {
                        this.gudangTujuanId = this.gudangPusatId;
                    } else if (this.jenis !== 'request_bahan' && this.gudangTujuanId === this.gudangPusatId) {
                        this.gudangTujuanId = '';
                    }
                    if (this.jenis !== 'request_bahan') {
                        this.batchId = '';
                        this.batchNotice = '';
                    }
                    const allowedTipe = this.jenis === 'request_bahan'
                        ? ['bahan', 'kemas', 'bahan_baku', 'kemasan']
                        : ['produk_jadi'];
                    this.items.forEach(item => {
                        const hasSelectedMismatch = item.selectedItem && !allowedTipe.includes(item.selectedItem.tipe);
                        if (hasSelectedMismatch) {
                            item.produk_id = '';
                            item.selectedItem = null;
                            item.satuan = '-';
                            item.fromBatch = false;
                            if (this.activeRow === item._uid) {
                                this.activeRow = null;
                            }
                            item._uid = ++this.nextUid;
                        } else if (!item.produk_id) {
                            item._uid = ++this.nextUid;
                        }
                    });
                },
                onBatchChange() {
                    this.activeRow = null;
                    this.batchNotice = '';

                    if (!this.batchId) {
                        const allFromBatch = this.items.length > 0 && this.items.every(it => it.fromBatch === true);
                        if (allFromBatch) {
                            this.items = [this.makeEmptyRow()];
                        }
                        return;
                    }

                    const batchData = this.batchPrefills[String(this.batchId)];
                    if (!batchData) {
                        return;
                    }

                    this.jenis = 'request_bahan';

                    if (batchData.gudang_pemohon_id) {
                        this.gudangPemohonId = String(batchData.gudang_pemohon_id);
                    }
                    if (!this.gudangTujuanId && batchData.gudang_tujuan_id) {
                        this.gudangTujuanId = String(batchData.gudang_tujuan_id);
                    }

                    if (Array.isArray(batchData.items) && batchData.items.length > 0) {
                        this.items = batchData.items.map(it => ({
                            _uid: ++this.nextUid,
                            produk_id: it.produk_id,
                            qty_diminta: it.qty_diminta,
                            keterangan: it.keterangan || ('Alokasi batch ' + batchData.no_batch),
                            satuan: it.satuan || '-',
                            fromBatch: true,
                            selectedItem: it.selectedItem ? { ...it.selectedItem } : null
                        }));
                        this.batchNotice = `Auto-fill ${batchData.items.length} bahan baku dari batch ${batchData.no_batch}.`;
                    } else {
                        const allFromBatch = this.items.length > 0 && this.items.every(it => it.fromBatch === true);
                        if (allFromBatch || this.items.length === 0) {
                            this.items = [this.makeEmptyRow()];
                        }
                        this.batchNotice = `Tidak ada bahan yang perlu diminta untuk batch ${batchData.no_batch}.`;
                    }
                },
                addItem() {
                    this.items.push(this.makeEmptyRow());
                },
                removeItem(index) {
                    if (this.items.length > 1) {
                        const removed = this.items[index];
                        this.items.splice(index, 1);
                        if (removed && this.activeRow === removed._uid) {
                            this.activeRow = null;
                        }
                    }
                },
                isProductSelectedElsewhere(productId, rowIndex) {
                    if (!productId) return false;
                    const pStr = String(productId);
                    return this.items.some((it, idx) => idx !== rowIndex && String(it.produk_id) === pStr);
                },
                alertDuplicate(product) {
                    const nama = product && product.nama ? product.nama : 'Produk ini';
                    if (window.Swal) {
                        window.Swal.fire({
                            icon: 'warning',
                            title: 'Produk Sudah Dipilih',
                            text: `Produk "${nama}" sudah ada di baris lain. Setiap produk hanya boleh dipilih 1 kali.`,
                            confirmButtonColor: '#111111',
                            confirmButtonText: 'Mengerti'
                        });
                    } else {
                        appDialog.alert(`Produk "${nama}" sudah ada di baris lain. Setiap produk hanya boleh dipilih 1 kali.`);
                    }
                },
                onProductSelected(item, product, index) {
                    if (product) {
                        if (this.isProductSelectedElsewhere(product.id, index)) {
                            this.alertDuplicate(product);
                            item.produk_id = '';
                            item.satuan = '-';
                            item.selectedItem = null;
                            return;
                        }
                        item.produk_id = product.id;
                        item.satuan = product.satuan || '-';
                        item.selectedItem = product;
                        item.fromBatch = false;
                    } else {
                        item.produk_id = '';
                        item.satuan = '-';
                        item.selectedItem = null;
                        item.fromBatch = false;
                    }
                }
            };
        }
    </script>

    <div x-data="requestCreateData()" class="space-y-4">
        <x-page-header
            title="Buat Permintaan Barang"
            subtitle="Inisiasi pengajuan permintaan stok antar divisi/gudang"
            :breadcrumbs="['Permintaan' => route('requests.index'), 'Buat Baru' => null]"
            :backUrl="route('requests.index')"
        />

        <form method="POST" action="{{ route('requests.store') }}" class="space-y-4">
            @csrf

            <x-card title="Formulir Permintaan Barang" subtitle="Lengkapi data gudang penerima, gudang pengirim, serta rincian item yang diminta" bodyClass="bg-gray-50 dark:bg-gray-950 p-3 sm:p-4 space-y-4">
                @if($errors->any())
                <div class="p-4 rounded-[10px] bg-red-50/90 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 text-red-700 dark:text-red-300 text-xs">
                    <div class="font-medium mb-1">Terdapat kesalahan input:</div>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <x-form-section card title="Rute & Jenis Permintaan" :cols="3">
                    <x-form-field label="Jenis Permintaan" name="jenis" :required="true">
                        <x-select name="jenis" variant="seamless" x-model="jenis" @change="onJenisChange()" :required="true">
                            @if(in_array('request_bahan', $allowedJenis, true))
                                <option value="request_bahan" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Request Bahan Baku (Operasional Lab)</option>
                            @endif
                            @if(in_array('request_produk_jadi', $allowedJenis, true))
                                <option value="request_produk_jadi" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Request Produk Jadi (Fulfillment)</option>
                            @endif
                        </x-select>
                    </x-form-field>

                    <x-form-field label="Gudang Penerima" name="gudang_pemohon_id" :required="true">
                        <x-select name="gudang_pemohon_id" variant="seamless" x-model="gudangPemohonId" placeholder="-- Pilih Gudang Penerima --" :required="true">
                            @foreach($gudang as $g)
                                <option value="{{ $g->id }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $g->nama }} ({{ $g->kode }})</option>
                            @endforeach
                        </x-select>
                    </x-form-field>

                    <x-form-field label="Gudang Pengirim" name="gudang_tujuan_id" :required="true">
                        <x-select name="gudang_tujuan_id" variant="seamless" x-model="gudangTujuanId" placeholder="-- Pilih Gudang Pengirim --" :required="true">
                            @foreach($gudang as $g)
                                <option value="{{ $g->id }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $g->nama }} ({{ $g->kode }})</option>
                            @endforeach
                        </x-select>
                    </x-form-field>
                </x-form-section>

                @if(in_array('request_bahan', $allowedJenis, true))
                <div x-show="jenis === 'request_bahan'" class="p-3.5 bg-card dark:bg-card border border-border dark:border-border rounded-[10px] space-y-2">
                    <label for="request-batch-id" class="block text-xs font-medium text-foreground dark:text-foreground">
                        Pilih Batch Produksi (Opsional):
                    </label>
                    <select id="request-batch-id" name="batch_id" x-model="batchId" @change="onBatchChange()" class="w-full h-9 border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 px-3 text-xs text-text-active focus:outline-none focus:border-[#111111] dark:focus:border-white rounded-[6px]">
                        <option value="">-- Tanpa Batch (Permintaan Bebas) --</option>
                        @foreach($activeBatches as $ab)
                            <option value="{{ $ab->id }}" @selected(old('batch_id', $batch?->id) == $ab->id)>
                                {{ $ab->no_batch }} (Status: {{ ucfirst($ab->status) }})
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-foreground dark:text-foreground">Memilih batch produksi akan mengisi otomatis daftar bahan baku sesuai kebutuhan alokasi batch.</p>
                    <p x-show="batchNotice" x-cloak class="text-[11px] font-medium text-foreground dark:text-foreground" x-text="batchNotice"></p>
                </div>
                @endif

                <x-form-section card title="Catatan Tambahan" :cols="1">
                    <x-form-field label="Catatan / Keperluan" name="catatan" align="top">
                        <x-textarea name="catatan" variant="seamless" rows="2" placeholder="Catatan tambahan untuk manajer / gudang pengirim...">{{ old('catatan') }}</x-textarea>
                    </x-form-field>
                </x-form-section>
            </x-card>

            <x-card class="relative z-10" overflow="visible">
                <x-slot:header>
                    <div class="flex items-center justify-between w-full">
                        <div>
                            <h2 class="text-lg font-medium text-foreground tracking-tight">Daftar Barang yang Diminta</h2>
                            <p class="text-xs text-muted-foreground mt-0.5">Pastikan kuantitas dan satuan produk sesuai dengan kebutuhan operasional</p>
                        </div>
                    </div>
                </x-slot:header>

                <div class="overflow-visible min-h-[240px]">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-muted/70 border-b border-border text-muted-foreground font-medium">
                                <th class="px-4 py-2.5 text-left w-12">No</th>
                                <th class="px-4 py-2.5 text-left w-[42%]">Produk</th>
                                <th class="px-4 py-2.5 text-left w-24">Satuan</th>
                                <th class="px-4 py-2.5 text-left w-36">Qty Diminta</th>
                                <th class="px-4 py-2.5 text-left">Keterangan / Spesifikasi</th>
                                <th class="px-4 py-2.5 text-center w-16">Hapus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <template x-for="(item, index) in items" :key="item._uid">
                                <tr
                                    class="hover:bg-muted/30 transition"
                                    :style="'position: relative; z-index: ' + (activeRow === item._uid ? 200 : (100 - index))"
                                    @hs-dropdown-opened.window="if ($event.detail === `items[${item._uid}][produk_id]`) activeRow = item._uid"
                                    @hs-dropdown-closed.window="if ($event.detail === `items[${item._uid}][produk_id]` && activeRow === item._uid) activeRow = null"
                                    @product-selected="onProductSelected(item, $event.detail, index)"
                                >
                                    <td class="px-4 py-3 font-medium text-muted-foreground text-center" x-text="index + 1"></td>
                                    <td class="px-4 py-3" :style="activeRow === item._uid ? 'position: relative; z-index: 200;' : ''">
                                        <div
                                            x-data="productSearchSelect({
                                                name: `items[${item._uid}][produk_id]`,
                                                selectedId: item.produk_id,
                                                selectedItem: item.selectedItem,
                                                filterTipe: () => (jenis === 'request_bahan' ? ['bahan', 'kemas', 'bahan_baku', 'kemasan'] : ['produk_jadi']),
                                                placeholder: jenis === 'request_bahan' ? '— Cari Bahan / Kemasan —' : '— Cari Produk Jadi —',
                                                url: '{{ route('produk.select-data', [], false) }}'
                                            })"
                                            x-init="init()"
                                            class="relative w-full"
                                            :class="open ? 'z-[9999]' : 'z-10'"
                                            style="position: relative;"
                                            @click.outside="open = false; if (activeRow === item._uid) activeRow = null"
                                            @keydown.escape.window="open = false; if (activeRow === item._uid) activeRow = null"
                                            @hs-dropdown-opened.window="if ($event.detail && $event.detail !== `items[${item._uid}][produk_id]`) open = false"
                                        >
                                            <input type="hidden" :name="`items[${index}][produk_id]`" :value="selectedId" required>

                                            <div
                                                @click="activeRow = item._uid; toggle()"
                                                role="button"
                                                tabindex="0"
                                                @keydown.enter.prevent="activeRow = item._uid; toggle()"
                                                @keydown.space.prevent="activeRow = item._uid; toggle()"
                                                class="w-full flex items-center justify-between text-left rounded-lg border border-input bg-card px-3 py-2 text-xs shadow-xs hover:border-foreground/30 focus:outline-none focus:ring-1 focus:ring-ring transition cursor-pointer select-none"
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

                                            <div
                                                x-show="open"
                                                x-cloak
                                                style="display: none; position: absolute; left: 0; top: 100%; z-index: 9999; width: 100%; box-sizing: border-box;"
                                                class="absolute left-0 top-full z-[9999] mt-1.5 w-full min-w-64 sm:min-w-80 max-w-[calc(100vw-2rem)] bg-card rounded-xl border border-border shadow-xl text-xs overflow-hidden"
                                            >
                                                <div class="p-2.5 border-b border-border bg-muted/50 flex items-center gap-2">
                                                    <svg class="w-3.5 h-3.5 text-muted-foreground shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                                    <input type="text" x-model="search" @input="onSearch($event)" @keydown.enter.prevent="fetchItems(1, false)" x-ref="searchInput" placeholder="Cari nama / SKU produk..." class="w-full bg-background border border-input px-2.5 py-1.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring rounded-[6px]" />
                                                </div>

                                                <div class="max-h-48 overflow-y-auto divide-y divide-border">
                                                    <template x-for="p in items" :key="p.id">
                                                        <div
                                                            @click="isProductSelectedElsewhere(p.id, index) ? alertDuplicate(p) : select(p)"
                                                            :class="isProductSelectedElsewhere(p.id, index) ? 'bg-muted/30 text-muted-foreground/60 cursor-not-allowed opacity-60' : (selectedId == p.id ? 'bg-muted text-foreground font-medium' : 'text-foreground hover:bg-muted/50 cursor-pointer')"
                                                            class="px-3.5 py-2.5 transition flex items-center justify-between gap-2 select-none"
                                                        >
                                                            <div class="flex items-center gap-2 truncate pointer-events-none">
                                                                <span class="tabular-nums text-foreground font-medium bg-muted px-1.5 py-0.5 rounded-md border border-border text-[10px]" x-text="p.sku"></span>
                                                                <span class="truncate font-medium" :class="isProductSelectedElsewhere(p.id, index) ? 'text-muted-foreground' : 'text-foreground'" x-text="p.nama"></span>
                                                                <template x-if="isProductSelectedElsewhere(p.id, index)">
                                                                    <span class="text-[9px] font-medium text-rose-600 dark:text-rose-400 bg-rose-500/10 px-1.5 py-0.5 rounded border border-rose-500/20">Sudah Dipilih</span>
                                                                </template>
                                                            </div>
                                                            <div class="flex items-center gap-1.5 shrink-0 pointer-events-none">
                                                                <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border" x-text="p.satuan"></span>
                                                            </div>
                                                        </div>
                                                    </template>
                                                    <div x-show="loading" class="py-3 text-center text-muted-foreground">Memuat produk...</div>
                                                    <div x-show="!loading && items.length === 0" class="py-3 text-center text-muted-foreground">Tidak ada produk cocok.</div>
                                                </div>

                                                <template x-if="hasMore && !loading">
                                                    <div class="p-2 border-t border-border bg-muted/30 text-center">
                                                        <button type="button" @click.stop="loadMore()" class="text-xs text-primary font-medium hover:underline">
                                                            Muat Lebih Banyak
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="inline-block px-2.5 py-1 bg-muted rounded font-medium text-foreground" x-text="item.satuan"></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="number" step="1" min="1" :name="`items[${index}][qty_diminta]`" x-model="item.qty_diminta" class="w-full h-9 border border-border bg-card px-2.5 text-xs text-right font-medium focus:ring-2 focus:ring-primary/20 rounded-[6px]" required>
                                        <span class="mt-1 block text-right text-[11px] text-muted-foreground" x-show="tersedia(item)" x-text="tersedia(item)"></span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text" :name="`items[${index}][keterangan]`" x-model="item.keterangan" placeholder="Keterangan opsional" class="w-full h-9 border border-border bg-card px-2.5 text-xs focus:ring-2 focus:ring-primary/20 rounded-[6px]">
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <button type="button" @click="removeItem(index)" :disabled="items.length <= 1" class="text-destructive hover:opacity-80 disabled:opacity-30 transition p-1" title="Hapus Baris">
                                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="p-4 bg-muted/20 border-t border-border flex items-center justify-between gap-3">
                    <button type="button" @click="addItem()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 transition cursor-pointer rounded-[6px]">
                        <svg class="size-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Tambah Baris
                    </button>
                    <div class="flex items-center gap-3">
                        <button type="submit" name="action" value="save_draft" class="px-4 py-2 text-xs font-medium border border-border bg-card hover:bg-muted text-foreground transition rounded-[6px]">
                            Simpan Sebagai Draft
                        </button>
                        <button type="submit" name="action" value="submit" class="px-4 py-2 text-xs font-medium bg-primary hover:bg-primary/90 text-primary-foreground transition shadow-xs rounded-[6px]">
                            Simpan & Langsung Ajukan
                        </button>
                    </div>
                </div>
            </x-card>
        </form>
    </div>
</x-app-layout>
