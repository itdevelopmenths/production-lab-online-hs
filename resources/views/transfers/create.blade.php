<x-app-layout title="Buat Transfer Barang">
    @php
        $productsById = $products->keyBy('id');
        $prefilledByReqItemId = collect($prefilledItems)->filter(fn ($p) => !empty($p['request_item_id']))->keyBy('request_item_id');
        $prefilledByProdukId = collect($prefilledItems)->keyBy('produk_id');

        $buildSelectedItem = function ($prodId, $prod, $prefill = null) {
            if ($prod) {
                return [
                    'id' => $prod->id,
                    'sku' => $prod->sku,
                    'nama' => $prod->nama,
                    'satuan' => $prod->satuan,
                    'tipe' => $prod->tipe,
                ];
            }
            if (!empty($prodId) && is_array($prefill)) {
                return [
                    'id' => (int) $prodId,
                    'sku' => $prefill['sku'] ?? '',
                    'nama' => $prefill['nama'] ?? '',
                    'satuan' => $prefill['satuan'] ?? '-',
                    'tipe' => $prefill['tipe'] ?? null,
                ];
            }
            return null;
        };

        $rawItems = old('items');
        if (is_array($rawItems) && !empty($rawItems)) {
            $initialItems = collect($rawItems)->values()->map(function ($it, $idx) use ($productsById, $prefilledByReqItemId, $prefilledByProdukId, $buildSelectedItem) {
                $reqItemId = $it['request_item_id'] ?? null;
                $prodId = $it['produk_id'] ?? '';
                $prefill = ($reqItemId && $prefilledByReqItemId->has($reqItemId))
                    ? $prefilledByReqItemId->get($reqItemId)
                    : (!empty($prodId) ? $prefilledByProdukId->get($prodId) : null);
                $prod = !empty($prodId) ? $productsById->get($prodId) : null;

                return [
                    '_uid' => $idx + 1,
                    'request_item_id' => $reqItemId ?? ($prefill['request_item_id'] ?? null),
                    'produk_id' => $prodId,
                    'sku' => $prefill['sku'] ?? ($prod?->sku ?? ''),
                    'nama' => $prefill['nama'] ?? ($prod?->nama ?? ''),
                    'satuan' => $prefill['satuan'] ?? ($prod?->satuan ?? '-'),
                    'qty_diminta' => $prefill['qty_diminta'] ?? null,
                    'stok_tersedia' => $prefill['stok_tersedia'] ?? null,
                    'stok_loading' => false,
                    'stok_error' => false,
                    'qty_dikirim' => $it['qty_dikirim'] ?? ($prefill['qty_dikirim'] ?? 1),
                    'keterangan' => $it['keterangan'] ?? ($prefill['keterangan'] ?? ''),
                    'selectedItem' => $buildSelectedItem($prodId, $prod, $prefill),
                ];
            })->values()->toArray();
        } elseif (!empty($prefilledItems)) {
            $initialItems = collect($prefilledItems)->values()->map(function ($prefill, $idx) use ($productsById, $buildSelectedItem) {
                $prodId = $prefill['produk_id'] ?? '';
                $prod = !empty($prodId) ? $productsById->get($prodId) : null;

                return [
                    '_uid' => $idx + 1,
                    'request_item_id' => $prefill['request_item_id'] ?? null,
                    'produk_id' => $prodId,
                    'sku' => $prefill['sku'] ?? ($prod?->sku ?? ''),
                    'nama' => $prefill['nama'] ?? ($prod?->nama ?? ''),
                    'satuan' => $prefill['satuan'] ?? ($prod?->satuan ?? '-'),
                    'qty_diminta' => $prefill['qty_diminta'] ?? null,
                    'stok_tersedia' => $prefill['stok_tersedia'] ?? null,
                    'stok_loading' => false,
                    'stok_error' => false,
                    'qty_dikirim' => $prefill['qty_dikirim'] ?? 1,
                    'keterangan' => $prefill['keterangan'] ?? '',
                    'selectedItem' => $buildSelectedItem($prodId, $prod, $prefill),
                ];
            })->values()->toArray();
        } else {
            $initialItems = [
                [
                    '_uid' => 1,
                    'request_item_id' => null,
                    'produk_id' => '',
                    'sku' => '',
                    'nama' => '',
                    'satuan' => '-',
                    'qty_diminta' => null,
                    'stok_tersedia' => null,
                    'stok_loading' => false,
                    'stok_error' => false,
                    'qty_dikirim' => 1,
                    'keterangan' => '',
                    'selectedItem' => null,
                ],
            ];
        }
    @endphp

    <script>
        function transferCreateData() {
            return {
                requestId: @js($stockRequest?->id ?? ''),
                gudangAsalId: @js((string) old('gudang_asal_id', $defaultGudangAsalId ?? '')),
                gudangTujuanId: @js((string) old('gudang_tujuan_id', $defaultGudangTujuanId ?? '')),
                jenis: @js(old('jenis', $defaultJenis ?? 'antar_fulfillment')),
                canTransferBahan: @js($canTransferBahan ?? true),
                canTransferProdukJadi: @js($canTransferProdukJadi ?? true),
                operasionalIds: @js($warehouses->where('tipe', 'operasional')->pluck('id')->map(fn ($id) => (string) $id)->values()),
                nextUid: {{ count($initialItems) + 1 }},
                items: @js($initialItems),
                products: @js($products),
                activeRow: null,
                gudangBerlokasi: @js($gudangBerlokasi->values()),
                produkRak: @js($produkRak->values()),
                // Sama dengan syarat server: gudang asal berlokasi DAN ada barang yang dicatat di rak.
                butuhPicking() {
                    return this.gudangBerlokasi.includes(String(this.gudangAsalId))
                        && this.items.some(item => this.produkRak.includes(String(item.produk_id)));
                },
                submitAction: 'save_draft',
                submittedAttempt: false,
                submitting: false,
                validationMessage: '',
                butuhTujuanOperasional() {
                    return this.jenis === 'pemenuhan_request_bahan' && !this.requestId;
                },
                sesuaikanTujuan() {
                    if (!this.butuhTujuanOperasional()) return;
                    if (this.gudangTujuanId && !this.operasionalIds.includes(String(this.gudangTujuanId))) {
                        this.gudangTujuanId = '';
                    }
                    if (!this.gudangTujuanId && this.operasionalIds.length === 1) {
                        this.gudangTujuanId = this.operasionalIds[0];
                    }
                },
                init() {
                    this.$nextTick(() => this.sesuaikanTujuan());
                    this.$watch('gudangAsalId', () => {
                        this.validationMessage = '';
                        this.refreshAllStock();
                    });
                    this.$watch('gudangTujuanId', () => {
                        this.validationMessage = '';
                    });
                    if (this.gudangAsalId) {
                        this.items.forEach(item => {
                            if (item.produk_id && (item.stok_tersedia === null || item.stok_tersedia === undefined)) {
                                this.updateStock(item);
                            }
                        });
                    }
                },
                getFilterTipe() {
                    const bahanTipes = ['bahan', 'kemas', 'bahan_baku', 'kemasan'];
                    const pjTipes = ['produk_jadi'];
                    if (this.jenis === 'pemenuhan_request_bahan' || this.jenis === 'retur_bahan') {
                        return bahanTipes;
                    }
                    if (this.jenis === 'kirim_produk_jadi' || this.jenis === 'retur_produk_jadi') {
                        return pjTipes;
                    }
                    if (this.canTransferBahan && this.canTransferProdukJadi) {
                        return null;
                    }
                    if (this.canTransferBahan) {
                        return bahanTipes;
                    }
                    if (this.canTransferProdukJadi) {
                        return pjTipes;
                    }
                    return [];
                },
                onJenisChange() {
                    this.validationMessage = '';
                    this.sesuaikanTujuan();
                    const allowedTipes = this.getFilterTipe();
                    this.items.forEach(item => {
                        const hasSelectedMismatch = item.selectedItem && item.selectedItem.tipe && Array.isArray(allowedTipes) && !allowedTipes.includes(item.selectedItem.tipe);
                        if (hasSelectedMismatch) {
                            item.produk_id = '';
                            item.sku = '';
                            item.nama = '';
                            item.satuan = '-';
                            item.stok_tersedia = null;
                            item.stok_error = false;
                            item.selectedItem = null;
                            if (this.activeRow === item._uid) {
                                this.activeRow = null;
                            }
                            item._uid = ++this.nextUid;
                        } else if (!item.produk_id) {
                            item._uid = ++this.nextUid;
                        }
                    });
                },
                makeEmptyRow() {
                    return {
                        _uid: ++this.nextUid,
                        request_item_id: null,
                        produk_id: '',
                        sku: '',
                        nama: '',
                        satuan: '-',
                        qty_diminta: null,
                        stok_tersedia: null,
                        stok_loading: false,
                        stok_error: false,
                        qty_dikirim: 1,
                        keterangan: '',
                        selectedItem: null,
                    };
                },
                addItem() {
                    this.items.push(this.makeEmptyRow());
                    this.validationMessage = '';
                },
                removeItem(index) {
                    if (this.items.length > 1) {
                        const removed = this.items[index];
                        this.items.splice(index, 1);
                        if (removed && this.activeRow === removed._uid) {
                            this.activeRow = null;
                        }
                        this.validationMessage = '';
                    }
                },
                getSatuan(prodId) {
                    const p = this.products.find(x => x.id == prodId);
                    return p ? (p.satuan || '-') : '-';
                },
                displaySatuan(item) {
                    if (item.satuan && item.satuan !== '-') {
                        return item.satuan;
                    }
                    return this.getSatuan(item.produk_id);
                },
                formatQty(val) {
                    const num = Number(val);
                    if (!Number.isFinite(num)) return '-';
                    return num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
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
                    this.validationMessage = '';
                    if (product) {
                        if (this.isProductSelectedElsewhere(product.id, index)) {
                            this.alertDuplicate(product);
                            item.produk_id = '';
                            item.sku = '';
                            item.nama = '';
                            item.satuan = '-';
                            item.stok_tersedia = null;
                            item.stok_error = false;
                            item.selectedItem = null;
                            return;
                        }
                        item.produk_id = product.id;
                        item.sku = product.sku || '';
                        item.nama = product.nama || '';
                        item.satuan = product.satuan || '-';
                        item.selectedItem = product;
                        this.updateStock(item);
                    } else {
                        item.produk_id = '';
                        item.sku = '';
                        item.nama = '';
                        item.satuan = '-';
                        item.stok_tersedia = null;
                        item.stok_error = false;
                        item.selectedItem = null;
                    }
                },
                async updateStock(item) {
                    if (!item.produk_id || !this.gudangAsalId) {
                        item.stok_tersedia = null;
                        item.stok_loading = false;
                        item.stok_error = false;
                        return;
                    }
                    item.stok_loading = true;
                    item.stok_error = false;
                    const requestedProdukId = item.produk_id;
                    const requestedGudangId = this.gudangAsalId;
                    try {
                        const url = `{{ route('stok.current-stock', [], false) }}?produk_id=${encodeURIComponent(requestedProdukId)}&gudang_id=${encodeURIComponent(requestedGudangId)}`;
                        const res = await fetch(url, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (item.produk_id != requestedProdukId || this.gudangAsalId != requestedGudangId) {
                            return;
                        }
                        if (res.ok) {
                            const data = await res.json();
                            const qty = Number(data.qty ?? data.stok_tersedia ?? data.saldo ?? 0);
                            item.stok_tersedia = Number.isFinite(qty) ? qty : 0;
                        } else {
                            item.stok_tersedia = null;
                            item.stok_error = true;
                        }
                    } catch (e) {
                        if (item.produk_id == requestedProdukId && this.gudangAsalId == requestedGudangId) {
                            item.stok_tersedia = null;
                            item.stok_error = true;
                        }
                    } finally {
                        if (item.produk_id == requestedProdukId && this.gudangAsalId == requestedGudangId) {
                            item.stok_loading = false;
                        }
                    }
                },
                refreshAllStock() {
                    this.items.forEach(item => this.updateStock(item));
                },
                isExceedingStock(item) {
                    if (!this.gudangAsalId || !item.produk_id) return false;
                    if (item.stok_tersedia === null || item.stok_tersedia === undefined) return false;
                    const qty = Number(item.qty_dikirim || 0);
                    return Number.isFinite(qty) && qty > Number(item.stok_tersedia);
                },
                isSameWarehouse() {
                    return Boolean(this.gudangAsalId && this.gudangTujuanId && String(this.gudangAsalId) === String(this.gudangTujuanId));
                },
                hasInsufficientStockItems() {
                    return this.items.some(item => this.isExceedingStock(item));
                },
                onSubmit(event) {
                    if (this.submitting) {
                        event.preventDefault();
                        return;
                    }
                    const action = (event.submitter && event.submitter.value) ? event.submitter.value : this.submitAction;
                    this.submittedAttempt = true;
                    this.validationMessage = '';

                    if (this.isSameWarehouse()) {
                        event.preventDefault();
                        this.validationMessage = 'Gudang tujuan harus berbeda dengan gudang asal.';
                        this.$nextTick(() => document.getElementById('transfer-gudang-tujuan')?.focus());
                        return;
                    }

                    const missingProduk = this.items.find(it => !it.produk_id);
                    if (missingProduk) {
                        event.preventDefault();
                        this.validationMessage = 'Pilih produk pada setiap baris transfer sebelum menyimpan.';
                        this.$nextTick(() => document.querySelector(`[data-product-trigger="${missingProduk._uid}"]`)?.focus());
                        return;
                    }

                    const invalidQty = this.items.find(it => {
                        const qty = Number(it.qty_dikirim);
                        return !Number.isFinite(qty) || qty <= 0;
                    });
                    if (invalidQty) {
                        event.preventDefault();
                        this.validationMessage = 'Kuantitas kirim pada setiap baris harus lebih besar dari 0.';
                        this.$nextTick(() => document.getElementById(`transfer-qty-${invalidQty._uid}`)?.focus());
                        return;
                    }

                    if (action === 'ship') {
                        const loadingItem = this.items.find(it => it.stok_loading);
                        if (loadingItem) {
                            event.preventDefault();
                            this.validationMessage = 'Sedang memeriksa ketersediaan stok gudang asal. Silakan tunggu sebentar lalu coba lagi.';
                            return;
                        }

                        const exceedItem = this.items.find(it => this.isExceedingStock(it));
                        if (exceedItem) {
                            event.preventDefault();
                            const labelNama = exceedItem.nama || exceedItem.selectedItem?.nama || 'produk terpilih';
                            const satuan = this.displaySatuan(exceedItem);
                            this.validationMessage = `Stok gudang asal tidak mencukupi untuk "${labelNama}" (tersedia: ${this.formatQty(exceedItem.stok_tersedia)} ${satuan}, dikirim: ${this.formatQty(exceedItem.qty_dikirim)} ${satuan}). Kurangi kuantitas atau simpan sebagai draft.`;
                            this.$nextTick(() => document.getElementById(`transfer-qty-${exceedItem._uid}`)?.focus());
                            return;
                        }
                    }

                    // Ditunda: tombol yang sudah disabled saat form disusun tidak ikut terkirim (action=ship hilang).
                    setTimeout(() => { this.submitting = true; });
                }
            };
        }
    </script>

    <div x-data="transferCreateData()" class="space-y-4">
        <x-page-header
            title="Buat Transfer Barang"
            subtitle="Inisiasi pengiriman / mutasi fisik barang antar gudang"
            :breadcrumbs="['Transfer' => route('transfers.index'), 'Buat Baru' => null]"
            :backUrl="route('transfers.index')"
        />

        <form method="POST" action="{{ route('transfers.store') }}" @submit="onSubmit($event)" class="space-y-4">
            @csrf
            @if($stockRequest)
                <input type="hidden" name="request_id" value="{{ $stockRequest->id }}">
            @endif
            @if(!empty($referensiBatchId))
                <input type="hidden" name="referensi_batch_id" value="{{ $referensiBatchId }}">
            @endif

            <x-card title="Formulir Transfer / Mutasi Barang" subtitle="Penetapan gudang pengirim, gudang tujuan, dan pemotongan stok pada pengiriman" bodyClass="bg-gray-50 dark:bg-gray-950 p-3 sm:p-4 space-y-4">
                @if($stockRequest)
                <div class="p-4 rounded-[10px] bg-card dark:bg-card border border-border dark:border-border text-foreground dark:text-foreground text-xs flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="size-8 rounded-[8px] bg-card dark:bg-card text-foreground dark:text-foreground flex items-center justify-center font-medium shrink-0">
                            RT
                        </div>
                        <div>
                            <span class="font-medium">Memproses Dokumen Permintaan:</span>
                            <span class="tabular-nums bg-white dark:bg-gray-900 text-[#101828] dark:text-white px-2 py-0.5 rounded-[5px] border border-border dark:border-border font-medium ml-1">{{ $stockRequest->no_request }}</span>
                            <div class="text-[11px] text-foreground dark:text-foreground mt-0.5">Permintaan dari {{ $stockRequest->gudangPemohon?->nama }} ke {{ $stockRequest->gudangTujuan?->nama }}</div>
                        </div>
                    </div>
                    <x-badge variant="completed" :pill="true">Disetujui</x-badge>
                </div>
                @endif

                @if($batch)
                <div class="p-4 rounded-[10px] bg-card dark:bg-card border border-border dark:border-border text-foreground dark:text-foreground text-xs flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="size-8 rounded-[8px] bg-card dark:bg-card text-foreground dark:text-foreground flex items-center justify-center font-medium shrink-0">
                            BP
                        </div>
                        <div>
                            <span class="font-medium">Kirim Produk Jadi dari Batch Produksi:</span>
                            <span class="tabular-nums bg-white dark:bg-gray-900 text-[#101828] dark:text-white px-2 py-0.5 rounded-[5px] border border-border dark:border-border font-medium ml-1">{{ $batch->no_batch }}</span>
                            <div class="text-[11px] text-foreground dark:text-foreground mt-0.5">Pengiriman hasil produksi dari {{ $batch->gudangOperasional?->nama }} ke {{ $batch->gudangTujuan?->nama ?? 'Fulfillment Pusat' }}</div>
                        </div>
                    </div>
                    <x-badge variant="completed" :pill="true">{{ ucfirst($batch->status) }}</x-badge>
                </div>
                @endif

                @if($errors->any())
                <div class="p-4 rounded-[10px] bg-red-50/90 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 text-red-700 dark:text-red-300 text-xs" role="alert">
                    <div class="font-medium mb-1">Terdapat kesalahan input:</div>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <div x-show="validationMessage" x-cloak role="alert" class="p-3.5 rounded-[10px] bg-red-50/90 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 text-red-700 dark:text-red-300 text-xs flex items-start gap-2">
                    <svg class="size-4 shrink-0 mt-0.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span class="font-medium" x-text="validationMessage"></span>
                </div>

                <x-form-section card title="Rute Pengiriman & Jenis" :cols="3">
                    <x-form-field label="Jenis Transfer" name="jenis" :required="true">
                        <x-select id="transfer-jenis" name="jenis" variant="seamless" x-model="jenis" @change="onJenisChange()" :required="true">
                            @foreach(\App\Models\Transfer::JENIS_LABELS as $key => $label)
                                @if(in_array($key, $allowedJenis ?? \App\Models\Transfer::JENIS, true))
                                    <option value="{{ $key }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $label }}</option>
                                @endif
                            @endforeach
                        </x-select>
                    </x-form-field>

                    <x-form-field label="Gudang Asal" name="gudang_asal_id" :required="true">
                        <x-select id="transfer-gudang-asal" name="gudang_asal_id" variant="seamless" x-model="gudangAsalId" placeholder="-- Pilih Gudang Asal --" :required="true">
                            @foreach($warehousesAsal as $w)
                                <option value="{{ $w->id }}" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $w->nama }} ({{ $w->kode }})</option>
                            @endforeach
                        </x-select>
                    </x-form-field>

                    <x-form-field label="Gudang Tujuan" name="gudang_tujuan_id" :required="true">
                        <select id="transfer-gudang-tujuan" name="gudang_tujuan_id" x-model="gudangTujuanId" :aria-invalid="isSameWarehouse() ? 'true' : 'false'" class="w-full bg-transparent border-0 p-0 shadow-none outline-none text-[14px] font-medium text-text-active cursor-pointer" required>
                            <option value="" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">-- Pilih Gudang Tujuan --</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" @if($w->tipe !== 'operasional') :disabled="butuhTujuanOperasional()" @endif class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $w->nama }} ({{ $w->kode }})</option>
                            @endforeach
                        </select>
                    </x-form-field>
                </x-form-section>
                <p x-show="isSameWarehouse()" x-cloak class="text-[11px] font-medium text-red-600 dark:text-red-400 px-1">Gudang tujuan tidak boleh sama dengan gudang asal.</p>

                @if($canTransferBahan)
                <div x-show="jenis === 'pemenuhan_request_bahan'" x-cloak>
                    <x-form-section card title="Referensi Request" :cols="1">
                        <x-form-field label="Referensi Request (Opsional)" name="request_id">
                            <select id="transfer-referensi-request" class="w-full bg-transparent border-0 p-0 shadow-none outline-none text-[14px] font-medium text-text-active cursor-pointer"
                                onchange="window.location = @js(route('transfers.create', [], false)) + (this.value ? '?request_id=' + encodeURIComponent(this.value) : '?jenis=pemenuhan_request_bahan')">
                                <option value="" class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">Tanpa Request (kirim langsung ke gudang operasional)</option>
                                @foreach($requestOptions as $opt)
                                    <option value="{{ $opt->id }}" @selected($stockRequest?->id === $opt->id) class="bg-white dark:bg-gray-900 text-[#101828] dark:text-white">{{ $opt->no_request }} - {{ $opt->gudangPemohon?->nama }}</option>
                                @endforeach
                            </select>
                        </x-form-field>
                    </x-form-section>
                </div>
                @endif

                <x-form-section card title="Catatan Pengiriman" :cols="1">
                    <x-form-field label="Catatan" name="catatan" align="top">
                        <x-textarea id="transfer-catatan" name="catatan" variant="seamless" rows="2" placeholder="Catatan ekspedisi, armada angkut, atau instruksi serah terima...">{{ old('catatan') }}</x-textarea>
                    </x-form-field>
                </x-form-section>
            </x-card>

            <x-card class="relative z-10" overflow="visible">
                <x-slot:header>
                    <div class="flex items-center justify-between w-full">
                        <div>
                            <h2 class="text-lg font-medium text-foreground tracking-tight">Rincian Barang Dikirim</h2>
                            <p class="text-xs text-muted-foreground mt-0.5">Pastikan kuantitas pengiriman tidak melebihi stok yang tersedia di gudang asal</p>
                        </div>
                    </div>
                </x-slot:header>

                <div class="overflow-visible min-h-[240px]">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-muted/70 border-b border-border text-muted-foreground font-medium">
                                <th class="px-4 py-2.5 text-left w-12">No</th>
                                <th class="px-4 py-2.5 text-left w-[36%]">Produk</th>
                                <th class="px-4 py-2.5 text-left w-24">Satuan</th>
                                @if($stockRequest)
                                <th class="px-4 py-2.5 text-right w-28">Qty Diminta</th>
                                @endif
                                <th class="px-4 py-2.5 text-right w-36">Stok Tersedia</th>
                                <th class="px-4 py-2.5 text-right w-44">Qty Dikirim</th>
                                <th class="px-4 py-2.5 text-left">Keterangan</th>
                                @if(!$stockRequest)
                                <th class="px-4 py-2.5 text-center w-16">Hapus</th>
                                @endif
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
                                    <td class="px-4 py-3 font-medium text-muted-foreground text-center align-top pt-4" x-text="index + 1"></td>
                                    <td class="px-4 py-3 align-top" :style="activeRow === item._uid ? 'position: relative; z-index: 200;' : ''">
                                        @if($stockRequest)
                                            <input type="hidden" :name="`items[${index}][request_item_id]`" :value="item.request_item_id">
                                            <input type="hidden" :name="`items[${index}][produk_id]`" :value="item.produk_id">
                                            <div class="font-medium text-foreground" x-text="item.nama"></div>
                                            <div class="tabular-nums text-[10px] text-muted-foreground" x-text="item.sku"></div>
                                        @else
                                            <template x-if="item.request_item_id">
                                                <input type="hidden" :name="`items[${index}][request_item_id]`" :value="item.request_item_id">
                                            </template>
                                            <div
                                                x-data="productSearchSelect({
                                                    name: `items[${item._uid}][produk_id]`,
                                                    selectedId: item.produk_id,
                                                    selectedItem: item.selectedItem,
                                                    filterTipe: () => getFilterTipe(),
                                                    placeholder: canTransferBahan && canTransferProdukJadi ? '— Cari & Pilih Produk / Bahan —' : (canTransferBahan ? '— Cari & Pilih Bahan Baku —' : '— Cari & Pilih Produk Jadi —'),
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
                                                <input type="hidden" :name="`items[${index}][produk_id]`" :value="selectedId">

                                                <div
                                                    @click="activeRow = item._uid; toggle()"
                                                    :data-product-trigger="item._uid"
                                                    role="button"
                                                    tabindex="0"
                                                    :aria-expanded="open ? 'true' : 'false'"
                                                    :aria-invalid="submittedAttempt && !item.produk_id ? 'true' : 'false'"
                                                    @keydown.enter.prevent="activeRow = item._uid; toggle()"
                                                    @keydown.space.prevent="activeRow = item._uid; toggle()"
                                                    :class="submittedAttempt && !item.produk_id ? 'border-destructive ring-1 ring-destructive/30' : 'border-input hover:border-foreground/30'"
                                                    class="w-full flex items-center justify-between text-left rounded-lg border bg-card px-3 py-2 text-xs shadow-xs focus:outline-none focus:ring-1 focus:ring-ring transition cursor-pointer select-none"
                                                >
                                                    <div class="flex items-center gap-1.5 truncate flex-1 min-w-0 pointer-events-none">
                                                        <template x-if="selectedItem">
                                                            <div class="flex items-center gap-1.5 truncate">
                                                                <span class="tabular-nums text-foreground font-medium bg-muted px-1.5 py-0.5 rounded-md border border-border text-[10px]" x-text="selectedItem.sku"></span>
                                                                <span class="font-medium text-foreground truncate" x-text="selectedItem.nama"></span>
                                                                <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border" x-text="selectedItem.satuan || '-'"></span>
                                                            </div>
                                                        </template>
                                                        <template x-if="!selectedItem">
                                                            <span class="text-muted-foreground font-normal" x-text="placeholder"></span>
                                                        </template>
                                                    </div>
                                                    <div class="flex items-center gap-1 ml-1 shrink-0">
                                                        <button
                                                            type="button"
                                                            x-show="selectedItem"
                                                            x-cloak
                                                            @click.stop="clear()"
                                                            class="p-0.5 text-muted-foreground hover:text-destructive transition cursor-pointer rounded-[6px]"
                                                            aria-label="Hapus pilihan produk"
                                                            title="Hapus pilihan"
                                                        >
                                                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                                        </button>
                                                        <svg class="w-3.5 h-3.5 text-muted-foreground transition-transform duration-150 pointer-events-none" :class="open ? 'rotate-180' : ''" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                                                    </div>
                                                </div>

                                                <div
                                                    x-show="open"
                                                    x-cloak
                                                    style="display: none; position: absolute; left: 0; top: 100%; z-index: 9999; width: 100%; box-sizing: border-box;"
                                                    class="absolute left-0 top-full z-[9999] mt-1.5 w-full min-w-64 sm:min-w-80 max-w-[calc(100vw-2rem)] bg-card rounded-xl border border-border shadow-xl text-xs overflow-hidden"
                                                >
                                                    <div class="p-2.5 border-b border-border bg-muted/50 flex items-center gap-2">
                                                        <svg class="w-3.5 h-3.5 text-muted-foreground shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                                                        <input
                                                            type="text"
                                                            x-model="search"
                                                            @input="onSearch($event)"
                                                            @keydown.enter.prevent="fetchItems(1, false)"
                                                            x-ref="searchInput"
                                                            autocorrect="off"
                                                            autocapitalize="none"
                                                            spellcheck="false"
                                                            placeholder="Cari nama / SKU produk..."
                                                            class="w-full bg-background border border-input px-2.5 py-1.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring rounded-[6px]"
                                                        />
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
                                                                    <span class="text-[9px] tabular-nums text-muted-foreground bg-muted px-1.5 py-0.5 rounded-md border border-border" x-text="p.satuan || '-'"></span>
                                                                </div>
                                                            </div>
                                                        </template>
                                                        <div x-show="loading" class="py-3 text-center text-muted-foreground">Memuat produk...</div>
                                                        <div x-show="!loading && items.length === 0" class="py-3 text-center text-muted-foreground">Tidak ada produk cocok.</div>
                                                    </div>

                                                    <template x-if="hasMore && !loading">
                                                        <div class="p-2 border-t border-border bg-muted/30 text-center">
                                                            <button type="button" @click.stop="loadMore()" class="text-xs text-primary font-medium hover:underline cursor-pointer">
                                                                Muat Lebih Banyak
                                                            </button>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                            <p x-show="submittedAttempt && !item.produk_id" x-cloak class="text-[11px] font-medium text-destructive mt-1">Produk wajib dipilih.</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top pt-3.5">
                                        <span class="inline-block px-2.5 py-1 bg-muted rounded tabular-nums font-medium text-foreground border border-border/60" x-text="displaySatuan(item)"></span>
                                    </td>
                                    @if($stockRequest)
                                    <td class="px-4 py-3 text-right font-medium text-muted-foreground align-top pt-4">
                                        <span x-text="formatQty(item.qty_diminta) + ' ' + displaySatuan(item)"></span>
                                    </td>
                                    @endif
                                    <td class="px-4 py-3 text-right align-top pt-3.5">
                                        <template x-if="!gudangAsalId && item.produk_id">
                                            <span class="text-[11px] text-foreground italic">Pilih gudang asal</span>
                                        </template>
                                        <template x-if="gudangAsalId && item.produk_id && item.stok_loading">
                                            <span class="text-[11px] text-muted-foreground">Memuat stok...</span>
                                        </template>
                                        <template x-if="gudangAsalId && item.produk_id && !item.stok_loading && item.stok_error">
                                            <span class="text-[11px] text-foreground font-medium">Gagal cek stok</span>
                                        </template>
                                        <template x-if="gudangAsalId && item.produk_id && !item.stok_loading && !item.stok_error && item.stok_tersedia !== null && item.stok_tersedia !== undefined">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full tabular-nums text-[11px] font-medium border whitespace-nowrap"
                                                :class="(isExceedingStock(item) || Number(item.stok_tersedia) <= 0) ? 'text-destructive bg-destructive/10 border-destructive/20' : 'text-foreground dark:text-foreground bg-card border-border'"
                                                x-text="formatQty(item.stok_tersedia) + ' ' + displaySatuan(item)"
                                            ></span>
                                        </template>
                                        <template x-if="!item.produk_id">
                                            <span class="text-muted-foreground">-</span>
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="relative flex items-center">
                                            <input
                                                :id="`transfer-qty-${item._uid}`"
                                                type="number"
                                                step="1"
                                                min="1"
                                                :name="`items[${index}][qty_dikirim]`"
                                                x-model="item.qty_dikirim"
                                                :aria-invalid="isExceedingStock(item) ? 'true' : 'false'"
                                                :class="isExceedingStock(item) ? 'border-destructive focus:ring-destructive/20' : 'border-border focus:ring-primary/20'"
                                                class="w-full h-9 border bg-card pl-2.5 pr-16 text-xs text-right tabular-nums font-medium focus:ring-2 rounded-[6px]"
                                                required
                                            >
                                            <span class="absolute right-2 px-1.5 py-0.5 text-[10px] tabular-nums font-medium text-muted-foreground bg-muted border border-border rounded pointer-events-none max-w-[54px] truncate"
                                                  x-text="displaySatuan(item) !== '-' ? displaySatuan(item) : 'Unit'"></span>
                                        </div>
                                        <template x-if="isExceedingStock(item)">
                                            <p class="mt-1 inline-flex items-center gap-1 text-[10px] font-medium text-destructive">
                                                <svg class="size-3 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                                <span>Melebihi stok tersedia!</span>
                                            </p>
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <input type="text" :name="`items[${index}][keterangan]`" x-model="item.keterangan" placeholder="Keterangan opsional" class="w-full h-9 border border-border bg-card px-2.5 text-xs rounded-[6px]">
                                    </td>
                                    @if(!$stockRequest)
                                    <td class="px-4 py-3 text-center align-top pt-3.5">
                                        <button type="button" @click="removeItem(index)" :disabled="items.length <= 1" class="text-destructive hover:opacity-80 disabled:opacity-30 transition p-1 cursor-pointer disabled:cursor-not-allowed" title="Hapus baris" aria-label="Hapus baris">
                                            <svg class="size-4" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </td>
                                    @endif
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="p-4 bg-muted/20 border-t border-border flex items-center justify-between gap-3">
                    <div>
                        @if(!$stockRequest)
                        <button type="button" @click="addItem()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 transition cursor-pointer rounded-[6px]">
                            <svg class="size-3.5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Tambah Baris
                        </button>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="submit" name="action" value="save_draft" @click="submitAction = 'save_draft'" :disabled="submitting" class="px-4 py-2 text-xs font-medium border border-border bg-card hover:bg-muted text-foreground transition cursor-pointer disabled:opacity-50 rounded-[6px]">
                            Simpan Sebagai Draft
                        </button>
                        <span x-show="butuhPicking()" x-cloak class="text-[11px] text-muted-foreground">Kirim setelah Picking List Siap Ambil.</span>
                        <button x-show="!butuhPicking()" type="submit" name="action" value="ship" @click="submitAction = 'ship'" :disabled="submitting" class="px-4 py-2 text-xs font-medium bg-primary hover:bg-primary/90 text-primary-foreground transition shadow-xs cursor-pointer disabled:opacity-50 rounded-[6px]">
                            Kirim Sekarang (In Transit - Potong Stok)
                        </button>
                    </div>
                </div>
            </x-card>
        </form>
    </div>
</x-app-layout>
