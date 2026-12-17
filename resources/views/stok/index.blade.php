<x-app-layout title="Stok & Mutasi">
    <div x-data="{ openMutasi: false }">
        <x-page-header
            title="Stok & Mutasi"
            :breadcrumbs="['Stok & Mutasi' => null]"
        >
            <x-slot:actions>
                @can('stok.opname')
                <x-button href="{{ route('stok.opname') }}" variant="secondary" size="sm">
                    Opname Fisik
                </x-button>
                @endcan
                @can('stok.mutasi')
                <x-button @click="openMutasi = true" variant="primary" size="sm">
                    <x-slot:icon>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    </x-slot:icon>
                    Mutasi Manual
                </x-button>
                @endcan
            </x-slot:actions>
        </x-page-header>

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-gray-900 px-4 py-3 rounded-[12px] border border-[#E8E8E8] dark:border-gray-800 shadow-[0_1px_2px_rgba(0,0,0,0.04)]">
            <div class="flex flex-wrap items-center gap-3">
                <div>
                    <label for="filter-gudang" class="block text-[11px] font-medium text-[#667085] dark:text-gray-400 mb-1">Lokasi Gudang</label>
                    <select id="filter-gudang" autocomplete="off" class="h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white w-full sm:w-auto min-w-44 max-w-full outline-none cursor-pointer rounded-[6px]">
                        @if($isGlobal)
                            <option value="">All Gudang</option>
                        @elseif(($gudangTypeOptions ?? collect())->count() > 1)
                            <option value="">All Gudang (Sesuai Akses)</option>
                        @endif
                        @if(($gudangTypeOptions ?? collect())->isNotEmpty())
                            <optgroup label="Sub Jenis Gudang">
                                @foreach($gudangTypeOptions as $typeOption)
                                    <option value="{{ $typeOption['value'] }}">{{ $typeOption['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        <optgroup label="Gudang Spesifik">
                            @foreach($gudang as $g)
                                <option value="{{ $g->id }}" @selected((string) ($defaultFilterGudangId ?? '') === (string) $g->id)>{{ $g->nama }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label for="filter-kategori" class="block text-[11px] font-medium text-[#667085] dark:text-gray-400 mb-1">Kategori Barang</label>
                    <select id="filter-kategori" class="h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white w-full sm:w-auto min-w-36 max-w-full outline-none cursor-pointer rounded-[6px]">
                        <option value="">— Semua Kategori —</option>
                        <option value="bahan">Bahan Baku & Kemas</option>
                        <option value="produk_jadi">Produk Jadi</option>
                    </select>
                </div>
                <div>
                    <label for="filter-dari" class="block text-[11px] font-medium text-[#667085] dark:text-gray-400 mb-1">Dari</label>
                    <input type="date" id="filter-dari" autocomplete="off" class="h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white dark:[color-scheme:dark] w-full sm:w-auto max-w-full outline-none cursor-pointer rounded-[6px]">
                </div>
                <div>
                    <label for="filter-sampai" class="block text-[11px] font-medium text-[#667085] dark:text-gray-400 mb-1">Sampai</label>
                    <input type="date" id="filter-sampai" autocomplete="off" class="h-9 border border-[#E8E8E8] dark:border-gray-700 bg-white dark:bg-gray-900 text-xs py-1.5 px-3 focus:border-[#111111] dark:focus:border-white text-[#101828] dark:text-white dark:[color-scheme:dark] w-full sm:w-auto max-w-full outline-none cursor-pointer rounded-[6px]">
                </div>
            </div>
            <div class="text-right">
                <span class="text-xs text-[#667085] dark:text-gray-400 font-medium">Buku Saldo & Evaluasi Stok</span>
            </div>
        </div>

        <x-card class="tbl-modern tbl-stok" title="Buku Saldo & Alert Ketersediaan Stok" subtitle="Status dihitung dari (Stok Aktual + Stok Berjalan) − Batas Min (Analisa)" :noPadding="true">
            <x-slot:icon>
                <svg class="size-5 text-[#111111] dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </x-slot:icon>
            <div tabindex="0" role="region" aria-label="Tabel Buku Saldo & Status Ketersediaan Stok" class="overflow-x-auto">
                <table id="tbl" class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                        <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                            <th scope="col" class="px-4 py-3 text-left">Produk</th>
                            <th scope="col" class="px-4 py-3 text-left">Gudang</th>
                            <th scope="col" class="px-4 py-3 text-right">Batas Min (Analisa)</th>
                            <th scope="col" class="px-4 py-3 text-right">Stok Aktual</th>
                            <th scope="col" class="px-4 py-3 text-right">Stok Berjalan</th>
                            <th scope="col" class="px-4 py-3 text-center kol-status">Status</th>
                            <th scope="col" class="px-4 py-3 text-right kol-gerak">Masuk</th>
                            <th scope="col" class="px-4 py-3 text-right kol-gerak">Masuk Free</th>
                            <th scope="col" class="px-4 py-3 text-right kol-gerak">Keluar</th>
                            @if($adaRak)
                                <th scope="col" class="px-4 py-3 text-right">Belum Ditempatkan</th>
                                <th scope="col" class="px-4 py-3 text-right">Jumlah Lokasi</th>
                            @endif
                            @if($canSeePrice)
                                <th scope="col" class="px-4 py-3 text-right">HPP</th>
                                <th scope="col" class="px-4 py-3 text-right">Nilai Stok</th>
                            @endif
                            <th scope="col" class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </x-card>

        {{-- Modal Mutasi Manual (AdminLTE Sharp Modal) --}}
        @can('stok.mutasi')
        <script>
            function stokMutasiForm(defaultGudangId, currentStockUrl, lokasiInfoUrl) {
                return {
                    produkId: '',
                    gudangId: defaultGudangId || '',
                    mutasiUom: '',
                    tipe: 'in',
                    qty: '',
                    systemQty: null,
                    hasFetched: false,
                    loading: false,
                    rak: { berlaku: false, lokasi: [], lot: [] },
                    lokasiId: '',
                    lotId: '',
                    hpp: '',
                    hppDiketik: false,
                    hppRataRata: null,
                    init() {
                        this.$watch('tipe', () => this.resetHpp());
                    },
                    tipeBerharga() {
                        return this.tipe === 'stok_awal' || this.tipe === 'in';
                    },
                    // Format Indonesia: "1.500" = 1500, "466,67" = 466.67. null = kosong, NaN = tidak terbaca.
                    hppNilai() {
                        const teks = String(this.hpp).replace(/\s/g, '').replace(/^Rp/i, '');
                        if (teks === '') return null;
                        if (!/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,4})?$/.test(teks)) return NaN;
                        return Number(teks.replace(/\./g, '').replace(',', '.'));
                    },
                    formatHpp(val) {
                        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(val);
                    },
                    formatRupiah(val) {
                        return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(val);
                    },
                    totalHpp() {
                        const total = (parseFloat(this.qty) || 0) * (this.hppNilai() || 0);
                        return total > 0 ? total : null;
                    },
                    rapikanHpp() {
                        const nilai = this.hppNilai();
                        if (nilai !== null && !Number.isNaN(nilai)) this.hpp = this.formatHpp(nilai);
                    },
                    resetHpp() {
                        this.hppDiketik = false;
                        this.hpp = '';
                        this.isiHppBawaan();
                    },
                    // Masuk diisi otomatis dengan HPP rata-rata (hanya dikirim server ke yang berizin lihat harga).
                    isiHppBawaan() {
                        if (this.hppDiketik) return;
                        this.hpp = this.tipe === 'in' && this.hppRataRata ? this.formatHpp(this.hppRataRata) : '';
                    },
                    konfirmasiHpp(event) {
                        const hpp = this.hppNilai();
                        if (!this.tipeBerharga() || !(hpp > 0)) return;
                        event.preventDefault();

                        const form = event.target;
                        const satuan = this.mutasiUom || 'Unit';
                        const baris = [
                            'Qty: ' + this.formatNumber(parseFloat(this.qty) || 0) + ' ' + satuan,
                            'HPP per ' + satuan + ': Rp ' + this.formatHpp(hpp),
                            'Total HPP: ' + this.formatRupiah(this.totalHpp() || 0),
                            'Harga tidak bisa diubah setelah disimpan.'
                        ];
                        if (this.tipe === 'stok_awal' && this.systemQty > 0) {
                            baris.push('Barang ini sudah punya stok ' + this.formatNumber(this.systemQty) + ' ' + satuan + '. Stok Awal akan menambah di atasnya.');
                        }

                        Swal.fire({
                            icon: 'question',
                            title: 'Simpan mutasi berharga?',
                            text: baris.join('\n'),
                            showCancelButton: true,
                            confirmButtonText: 'Simpan',
                            cancelButtonText: 'Periksa lagi',
                            didOpen: () => { Swal.getHtmlContainer().style.whiteSpace = 'pre-line'; }
                        }).then((hasil) => {
                            if (hasil.isConfirmed) form.submit();
                        });
                    },
                    fetchRak() {
                        this.rak = { berlaku: false, lokasi: [], lot: [] };
                        this.lokasiId = '';
                        this.lotId = '';
                        if (!this.produkId || !this.gudangId) return;
                        var self = this;
                        fetch(lokasiInfoUrl + '?produk_id=' + encodeURIComponent(this.produkId) + '&gudang_id=' + encodeURIComponent(this.gudangId))
                            .then(function(res) { return res.ok ? res.json() : null; })
                            .then(function(data) { if (data) self.rak = data; });
                    },
                    lotPilihan() {
                        return this.rak.lot.filter(l => !this.lokasiId || String(l.lokasi_id) === String(this.lokasiId));
                    },
                    onProductSelected(detail) {
                        if (detail) {
                            this.produkId = detail.id;
                            this.mutasiUom = detail.satuan || 'Unit';
                            this.hppRataRata = null;
                            this.resetHpp();
                            this.fetchStock();
                        } else {
                            this.produkId = '';
                            this.mutasiUom = '';
                            this.systemQty = null;
                            this.hasFetched = false;
                            this.hppRataRata = null;
                            this.resetHpp();
                            this.fetchRak();
                        }
                    },
                    fetchStock() {
                        this.fetchRak();
                        if (!this.produkId || !this.gudangId) {
                            this.systemQty = null;
                            this.hasFetched = false;
                            return;
                        }
                        this.loading = true;
                        var url = currentStockUrl + '?produk_id=' + encodeURIComponent(this.produkId) + '&gudang_id=' + encodeURIComponent(this.gudangId);
                        var self = this;
                        fetch(url)
                            .then(function(res) { return res.json(); })
                            .then(function(data) {
                                self.loading = false;
                                // Abaikan respons untuk barang atau gudang yang sudah diganti.
                                if (String(data.produk_id) !== String(self.produkId) || String(data.gudang_id) !== String(self.gudangId)) return;
                                self.systemQty = Number(data.qty);
                                self.hasFetched = true;
                                self.hppRataRata = data.hpp_rata_rata ?? null;
                                self.isiHppBawaan();
                            })
                            .catch(function() {
                                self.loading = false;
                            });
                    },
                    formatNumber(val) {
                        if (val === null || val === undefined || isNaN(val)) return '—';
                        return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(val);
                    },
                    newEstimatedStock() {
                        if (this.systemQty === null) return null;
                        const q = parseFloat(this.qty) || 0;
                        return this.tipe !== 'out' ? (this.systemQty + q) : (this.systemQty - q);
                    }
                };
            }
        </script>
        <x-modal name="openMutasi" title="Mutasi Stok Manual" maxWidth="xl">
            @php
                $mutasiInitialGudangId = (string) old('gudang_id', $defaultMutasiGudangId ?? $gudang->first()?->id ?? '');
            @endphp
            <form method="POST" action="{{ route('stok.mutasi') }}" id="form-mutasi-manual" class="grid grid-cols-1 sm:grid-cols-2 gap-x-3.5 gap-y-4 items-start"
                x-data="stokMutasiForm('{{ $mutasiInitialGudangId }}', '{{ route('stok.current-stock') }}', '{{ route('stok.lokasi-info') }}')"
                @product-selected="onProductSelected($event.detail)"
                @submit="konfirmasiHpp($event)"
            >
                @csrf
                <x-form-field name="produk_id" label="Produk / Bahan Baku" :required="true" class="relative z-20">
                    <x-product-search-select
                        name="produk_id"
                        variant="seamless"
                        placeholder="Cari & Pilih Produk / Bahan"
                        :required="true"
                    />
                </x-form-field>

                <x-form-field name="gudang_id" label="Gudang" :required="true">
                    <x-select name="gudang_id" x-model="gudangId" @change="fetchStock()" autocomplete="off" variant="seamless" required>
                        @foreach($gudang as $g)
                            <option value="{{ $g->id }}" @selected($mutasiInitialGudangId === (string) $g->id)>{{ $g->nama }}</option>
                        @endforeach
                    </x-select>
                </x-form-field>

                {{-- Box Informasi Stok Tercatat di Sistem --}}
                <div x-show="produkId && gudangId" x-cloak class="sm:col-span-2 p-3 bg-card dark:bg-card border border-border dark:border-border rounded-xl space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-medium text-foreground dark:text-foreground flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-foreground dark:text-foreground shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                            Stok Saat Ini di Sistem:
                        </span>
                        <div class="flex items-center gap-1">
                            <span x-show="loading" class="text-[10px] text-foreground dark:text-foreground flex items-center gap-1">
                                <svg class="animate-spin h-3 w-3 text-foreground dark:text-foreground" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                Memeriksa...
                            </span>
                            <span x-show="!loading && hasFetched" class="tabular-nums font-medium text-xs text-foreground dark:text-foreground">
                                <span x-text="formatNumber(systemQty)"></span>
                                <span class="text-[10px] text-foreground dark:text-foreground uppercase" x-text="mutasiUom || 'Unit'"></span>
                            </span>
                        </div>
                    </div>
                    <div x-show="hasFetched && qty && parseFloat(qty) > 0" class="pt-1.5 border-t border-border dark:border-border flex items-center justify-between text-[11px]">
                        <span class="text-[#667085] dark:text-gray-400">Estimasi Stok Baru:</span>
                        <span class="tabular-nums font-medium text-xs" :class="newEstimatedStock() < 0 ? 'text-rose-700 dark:text-rose-400' : 'text-foreground dark:text-foreground'">
                            <span x-text="formatNumber(newEstimatedStock())"></span>
                            <span class="text-[10px] uppercase" x-text="mutasiUom || 'Unit'"></span>
                        </span>
                    </div>
                    <div x-show="hasFetched && tipe === 'out' && qty && parseFloat(qty) > systemQty" class="text-[10px] text-rose-600 dark:text-rose-400 font-medium flex items-center gap-1">
                        <svg class="w-3 h-3 text-rose-500 dark:text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        Peringatan: Qty keluar melebihi stok sistem (<span x-text="formatNumber(systemQty)"></span> <span x-text="mutasiUom"></span>).
                    </div>
                </div>

                <x-form-field name="tipe" label="Tipe Mutasi">
                    <x-select name="tipe" x-model="tipe" variant="seamless">
                        <option value="stok_awal">Stok Awal</option>
                        <option value="in" selected>Masuk (IN)</option>
                        <option value="in_free">Masuk (IN) – Free</option>
                        <option value="out">Keluar (OUT)</option>
                    </x-select>
                </x-form-field>
                <x-form-field name="qty" label="Qty" :required="true">
                    <div class="relative flex w-full items-center">
                        <input type="number" step="1" min="1" name="qty" x-model="qty" class="w-full h-9 border-0 bg-transparent text-xs py-1.5 pr-14 tabular-nums text-[#101828] dark:text-white outline-none focus:ring-0 rounded-[6px]" placeholder="0.00" required>
                        <span class="absolute right-0 px-1.5 py-0.5 text-[10px] tabular-nums font-medium text-[#101828] dark:text-white bg-gray-100 dark:bg-gray-800 border border-[#E8E8E8] dark:border-gray-700 rounded-md uppercase tracking-wider pointer-events-none" x-text="mutasiUom || 'Unit'"></span>
                    </div>
                </x-form-field>

                {{-- Harga modal: wajib untuk Stok Awal, boleh kosong untuk Masuk --}}
                <div x-show="tipeBerharga()" x-cloak class="space-y-1.5">
                    <x-form-field name="hpp_satuan" label='HPP per <span x-text="mutasiUom || `satuan`"></span><span x-show="tipe === `stok_awal`" class="text-red-500 ml-0.5">*</span>'>
                        <span class="mr-1.5 text-xs text-[#667085] dark:text-gray-400">Rp</span>
                        <input type="text" inputmode="decimal" id="hpp_satuan" autocomplete="off" placeholder="0"
                            x-model="hpp" @input="hppDiketik = true" @blur="rapikanHpp()"
                            :required="tipe === 'stok_awal'" :disabled="!tipeBerharga()"
                            x-effect="$el.setCustomValidity(Number.isNaN(hppNilai()) ? 'Isi angka saja, contoh 1.500 atau 466,67.' : '')"
                            class="w-full h-7 border-0 bg-transparent p-0 text-xs tabular-nums text-[#101828] dark:text-white outline-none focus:ring-0">
                    </x-form-field>
                    <input type="hidden" name="hpp_satuan" :value="hppNilai() ?? ''" :disabled="!tipeBerharga()">
                    <p x-show="Number.isNaN(hppNilai())" class="text-[11px] text-rose-700 dark:text-rose-400">Isi angka saja, contoh 1.500 atau 466,67.</p>
                    <p x-show="totalHpp()" class="flex items-center justify-between text-[11px] text-[#667085] dark:text-gray-400">
                        <span>Total HPP</span>
                        <span class="text-xs font-medium tabular-nums text-[#101828] dark:text-white" x-text="formatRupiah(totalHpp() || 0)"></span>
                    </p>
                </div>

                <x-form-field name="catatan" label="Catatan / Alasan Mutasi" x-bind:class="!tipeBerharga() && 'sm:col-span-2'">
                    <x-input type="text" name="catatan" variant="seamless" placeholder="Penyesuaian stok / rusak / sampel" x-bind:required="tipe === 'out' && !!lotId" />
                </x-form-field>

                {{-- Barang yang dicatat per rak: pilih lokasinya --}}
                <template x-if="rak.berlaku">
                    <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 items-start p-3 border border-border rounded-xl">
                        <label class="block text-xs font-medium text-foreground">
                            <span x-text="tipe !== 'out' ? 'Lokasi Tujuan' : 'Lokasi Asal'"></span>
                            <select name="lokasi_id" x-model="lokasiId" @change="lotId = ''" :required="tipe === 'out' && !lotId" class="mt-1 w-full rounded-lg border border-border bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                                <option value="" x-text="tipe !== 'out' ? 'Area Penerimaan (RCV)' : '— Pilih lokasi —'"></option>
                                <template x-for="l in rak.lokasi.filter(l => tipe === 'out' || l.tipe !== 'penerimaan')" :key="l.id">
                                    <option :value="l.id" x-text="l.kode"></option>
                                </template>
                            </select>
                        </label>
                        <label class="block text-xs font-medium text-foreground" x-show="tipe !== 'out'">
                            Tanggal FIFO
                            <input type="date" name="tanggal_fifo" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" :disabled="tipe === 'out'" class="mt-1 w-full rounded-lg border border-border bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                        </label>
                        <label class="block text-xs font-medium text-foreground" x-show="tipe === 'out'">
                            Lot (opsional, bawaan: yang tertua di lokasi)
                            <select name="lot_id" x-model="lotId" :disabled="tipe !== 'out'" class="mt-1 w-full rounded-lg border border-border bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                                <option value="">Otomatis (FIFO)</option>
                                <template x-for="l in lotPilihan()" :key="l.id">
                                    <option :value="l.id" x-text="l.kode + ' · ' + l.tanggal_fifo + ' · ' + l.qty + ' · tersedia ' + l.tersedia"></option>
                                </template>
                            </select>
                            <span class="text-[11px] text-text-muted" x-show="lotId">Memilih lot tertentu wajib mengisi alasan.</span>
                        </label>
                    </div>
                </template>
            </form>

            <x-slot:footer>
                <x-button @click="openMutasi = false" variant="secondary" size="sm">
                    Batal
                </x-button>
                <x-button type="submit" form="form-mutasi-manual" variant="primary" size="sm">
                    Simpan Mutasi
                </x-button>
            </x-slot:footer>
        </x-modal>
        @endcan

        @if($adaRak)
            @can('lokasi.mutasi')
                @include('stok.partials.pindah-rak')
            @endcan
        @endif
    </div>

    @push('scripts')
    <script>
    $(function(){
        const STATE_KEY = 'hs_stok_dt_state';
        const RESTORE_FLAG_KEY = 'hs_stok_restore';

        let shouldRestore = false;
        try {
            const navEntry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
            const fromLedgerRef = typeof document.referrer === 'string' && /\/stok\/[^/]+\/ledger(?:\?|$)/.test(document.referrer);
            shouldRestore = sessionStorage.getItem(RESTORE_FLAG_KEY) === '1'
                || (navEntry && navEntry.type === 'back_forward')
                || fromLedgerRef;
            sessionStorage.removeItem(RESTORE_FLAG_KEY);
        } catch (e) {}

        let restoredState = null;
        if (shouldRestore) {
            try {
                const raw = sessionStorage.getItem(STATE_KEY);
                if (raw) {
                    restoredState = JSON.parse(raw);
                }
            } catch (e) {
                restoredState = null;
            }
        }

        const applySavedSelectValue = function(selector, value) {
            if (value === undefined || value === null) return;
            const $el = $(selector);
            const strVal = String(value);
            const hasOption = $el.find('option').filter(function() {
                return $(this).val() === strVal;
            }).length > 0;
            if (hasOption) {
                $el.val(strVal);
                if ($el[0]) {
                    $el[0].dispatchEvent(new Event('change'));
                }
            }
        };

        if (restoredState) {
            applySavedSelectValue('#filter-gudang', restoredState.hsGudangId);
            applySavedSelectValue('#filter-kategori', restoredState.hsKategori);
            $('#filter-dari').val(restoredState.hsDari || '');
            $('#filter-sampai').val(restoredState.hsSampai || '');
        }

        const canSeePrice = {{ $canSeePrice ? 'true' : 'false' }};
        const cols = [
            // SKU jadi baris kedua di bawah nama; kedua nilai sudah di-escape server.
            { data: 'nama', className: 'kol-produk', orderable: false, searchable: true,
              render: (nama, type, row) => `<span class="tbl-primary">${nama ?? ''}</span><span class="tbl-sub">${row.sku ?? ''}</span>` },
            { data: 'gudang_nama', className: 'kol-gudang', orderable: false, searchable: true },
            { data: 'batas_minimum', className: 'text-right tabular-nums', orderable: false, searchable: false },
            { data: 'stok_aktual', className: 'text-right tabular-nums font-medium text-[#101828] dark:text-white', orderable: false, searchable: false },
            { data: 'stok_berjalan', className: 'text-right tabular-nums', orderable: false, searchable: false },
            { data: 'status_stok', className: 'text-center kol-status', orderable: false, searchable: false },
            { data: 'masuk', className: 'text-right tabular-nums kol-gerak', orderable: false, searchable: false, visible: false },
            { data: 'masuk_free', className: 'text-right tabular-nums kol-gerak', orderable: false, searchable: false, visible: false },
            { data: 'keluar', className: 'text-right tabular-nums kol-gerak', orderable: false, searchable: false, visible: false }
        ];

        @if($adaRak)
            cols.push({ data: 'belum_ditempatkan', className: 'text-right tabular-nums', orderable: false, searchable: false });
            cols.push({ data: 'jumlah_lokasi', className: 'text-right tabular-nums', orderable: false, searchable: false });
        @endif

        if (canSeePrice) {
            cols.push({ data: 'hpp', className: 'text-right tabular-nums text-[#667085] dark:text-gray-300', orderable: false, searchable: false });
            cols.push({ data: 'nilai_stok', className: 'text-right tabular-nums font-medium text-[#101828] dark:text-white', orderable: false, searchable: false });
        }

        cols.push({ data: 'action', className: 'text-center', orderable: false, searchable: false });

        const tbl = $('#tbl').DataTable({
            processing: true,
            serverSide: true,
            order: [],
            stateSave: true,
            stateDuration: -1,
            stateSaveParams: function(settings, data) {
                data.hsGudangId = $('#filter-gudang').val() ?? '';
                data.hsKategori = $('#filter-kategori').val() ?? '';
                data.hsDari = $('#filter-dari').val() ?? '';
                data.hsSampai = $('#filter-sampai').val() ?? '';
            },
            stateSaveCallback: function(settings, data) {
                try {
                    sessionStorage.setItem(STATE_KEY, JSON.stringify(data));
                } catch (e) {}
            },
            stateLoadCallback: function() {
                return restoredState;
            },
            ajax: {
                url: '{{ route("stok.data") }}',
                data: function(d) {
                    d.gudang_id = $('#filter-gudang').val();
                    d.kategori = $('#filter-kategori').val();
                    d.dari = $('#filter-dari').val();
                    d.sampai = $('#filter-sampai').val();
                }
            },
            columns: cols
        });

        tbl.on('xhr.dt', function(e, settings, json) {
            if (!json) return;
            const info = tbl.page.info();
            if (json.recordsFiltered > 0 && info.start >= json.recordsFiltered) {
                setTimeout(function() {
                    tbl.page('last').draw('page');
                }, 0);
            }
        });

        // Kolom Masuk / Masuk Free / Keluar hanya tampil saat filter tanggal terisi.
        const aturKolomGerak = function() {
            tbl.columns('.kol-gerak').visible(Boolean($('#filter-dari').val() || $('#filter-sampai').val()));
        };
        aturKolomGerak();

        $('#filter-gudang, #filter-kategori, #filter-dari, #filter-sampai').on('change', function(){
            aturKolomGerak();
            tbl.ajax.reload();
        });

        // Filter dan halaman tabel dipulihkan sepulang dari kartu stok atau setelah pindah rak.
        const ingatPosisi = function() {
            try {
                tbl.state.save();
                sessionStorage.setItem(RESTORE_FLAG_KEY, '1');
            } catch (e) {}
        };
        $(document).on('click', '#tbl a[href*="/ledger"]', ingatPosisi);
        $('#form-pindah-rak').on('submit', ingatPosisi);
    });
    </script>
    @endpush
</x-app-layout>
