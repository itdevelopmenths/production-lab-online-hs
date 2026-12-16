{{-- Modal Pindah Rak: RCV ke rak, atau rak kembali ke RCV. Satu lot per simpan, lewat route stok.lokasi.pindah. --}}
@php
    $bolehKeRcv = auth()->user()->can('lokasi.koreksi');
    // Disamakan dengan isian x-form-field di modal Mutasi Manual.
    $isian = 'h-10 rounded-lg border border-border bg-white dark:bg-gray-900 text-[13px] px-3 text-text-active outline-none focus:border-gray-900 dark:focus:border-white';
    $judulIsian = 'text-[13px] font-medium text-text-active';
    $kotakTetap = 'rounded-lg border border-border bg-card px-3 py-2.5 text-[13px] text-text-active';
    // Isian yang ditolak server dikembalikan ke modal.
    $lama = old('_modal') === 'pindah_rak' ? [
        'target' => [
            'produk_id' => (int) old('produk_id'),
            'gudang_id' => (int) old('gudang_id'),
            'label' => old('label'),
            'rincian' => old('rincian'),
            'satuan' => old('satuan'),
        ],
        'arah' => old('arah'),
        'lotId' => (int) old('stok_lokasi_id'),
        'tujuan' => array_values((array) old('tujuan', [])),
        'catatan' => old('catatan'),
    ] : null;
@endphp

<script>
    function pindahRakForm(infoUrl, bolehKeRcv, lama) {
        return {
            pindahRakOpen: false,
            target: { produk_id: '', gudang_id: '', label: '', rincian: '', satuan: '' },
            arah: 'ke_rak',
            lokasi: [],
            lot: [],
            lotId: '',
            tujuan: [],
            catatan: '',
            memuat: false,
            gagal: false,
            ditolak: false,
            mengirim: false,
            permintaan: 0,
            init() {
                if (lama) this.buka(lama.target, lama);
            },
            async buka(target, isianLama = null) {
                const nomor = ++this.permintaan;
                Object.assign(this, {
                    target, lokasi: [], lot: [], lotId: '', tujuan: [], gagal: false, memuat: true, mengirim: false,
                    arah: 'ke_rak', catatan: isianLama?.catatan ?? '', ditolak: !!isianLama, pindahRakOpen: true,
                });

                try {
                    const res = await fetch(`${infoUrl}?produk_id=${target.produk_id}&gudang_id=${target.gudang_id}`, { headers: { Accept: 'application/json' } });
                    if (!res.ok) throw new Error(res.status);
                    const data = await res.json();
                    // Jawaban untuk baris yang sudah ditinggalkan diabaikan.
                    if (nomor !== this.permintaan) return;

                    this.lokasi = data.lokasi;
                    this.lot = data.lot;
                    if (isianLama) {
                        this.pilihArah(isianLama.arah === 'ke_rcv' && bolehKeRcv ? 'ke_rcv' : 'ke_rak');
                        if (this.lotAsal().some(l => l.id === isianLama.lotId)) {
                            this.pilihLot(isianLama.lotId);
                            if (isianLama.tujuan.length) this.tujuan = isianLama.tujuan;
                        }
                    } else {
                        this.pilihArah(bolehKeRcv && !this.lotDi('ke_rak').length ? 'ke_rcv' : 'ke_rak');
                        this.$nextTick(() => this.$root.querySelector('select[aria-label="Rak tujuan"]')?.focus());
                    }
                } catch (e) {
                    if (nomor === this.permintaan) this.gagal = true;
                } finally {
                    if (nomor === this.permintaan) this.memuat = false;
                }
            },
            rcvId() {
                return this.lokasi.find(l => l.tipe === 'penerimaan')?.id;
            },
            rakTujuan() {
                // Rak kosong dulu; sort stabil, jadi urutan kode tetap di tiap kelompok.
                return this.lokasi.filter(l => l.tipe !== 'penerimaan').sort((a, b) => a.terisi - b.terisi);
            },
            // Lot yang masih bebas (tidak dicadangkan Picking List) di sisi asal arah tersebut.
            lotDi(arah) {
                return this.lot.filter(l => l.tersedia >= 1 && (l.lokasi_id === this.rcvId()) === (arah === 'ke_rak'));
            },
            lotAsal() {
                return this.lotDi(this.arah);
            },
            lotTerpilih() {
                return this.lot.find(l => l.id === Number(this.lotId));
            },
            tersedia() {
                return Math.floor(this.lotTerpilih()?.tersedia ?? 0);
            },
            pilihArah(arah) {
                this.arah = arah;
                // Lot sudah urut FIFO; yang tertua jadi bawaan.
                this.pilihLot(this.lotAsal()[0]?.id ?? '');
            },
            pilihLot(id) {
                this.lotId = id;
                this.tujuan = [{ lokasi_id: this.arah === 'ke_rcv' ? this.rcvId() : '', qty: this.tersedia() || '' }];
            },
            angka(n) {
                return new Intl.NumberFormat('id-ID').format(n);
            },
            labelLot(l) {
                if (!l) return '';
                const [tahun, bulan, hari] = l.tanggal_fifo.split('-');
                const tanggal = new Date(tahun, bulan - 1, hari).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
                return `${l.kode} · FIFO ${tanggal} · ${this.angka(l.tersedia)} ${this.target.satuan}`;
            },
            tambahRak() {
                this.tujuan.push({ lokasi_id: '', qty: Math.max(this.tersedia() - this.total(), 0) || '' });
            },
            total() {
                return this.tujuan.reduce((jumlah, baris) => jumlah + (Number(baris.qty) || 0), 0);
            },
            jumlahDi(arah) {
                return this.lotDi(arah).reduce((jumlah, l) => jumlah + Math.floor(l.tersedia), 0);
            },
            dipakaiBarisLain(lokasiId, i) {
                return this.tujuan.some((baris, j) => j !== i && baris.lokasi_id == lokasiId);
            },
            // Alasan tombol simpan belum bisa ditekan; kosong berarti siap.
            kendala() {
                if (this.tujuan.some(baris => !baris.lokasi_id)) return 'Pilih rak tujuan dulu.';
                if (this.tujuan.some(baris => !Number.isInteger(Number(baris.qty)) || Number(baris.qty) < 1)) return 'Jumlah harus bulat, minimal 1.';
                if (this.total() > this.tersedia()) return 'Jumlah melebihi stok asal.';
                return '';
            },
            bisaSimpan() {
                return !this.memuat && !this.mengirim && !!this.lotTerpilih() && !this.kendala();
            },
        };
    }
</script>

<form method="POST" action="{{ route('stok.lokasi.pindah') }}" id="form-pindah-rak"
    x-data="pindahRakForm(@js(route('stok.lokasi-info')), @js($bolehKeRcv), @js($lama))"
    @pindah-rak.window="buka($event.detail)"
    @submit="mengirim = true"
    @keydown.escape.window="pindahRakOpen = false">
    @csrf
    <input type="hidden" name="_modal" value="pindah_rak">
    <input type="hidden" name="produk_id" :value="target.produk_id">
    <input type="hidden" name="gudang_id" :value="target.gudang_id">
    <input type="hidden" name="label" :value="target.label">
    <input type="hidden" name="rincian" :value="target.rincian">
    <input type="hidden" name="satuan" :value="target.satuan">
    <input type="hidden" name="arah" :value="arah">

    <x-modal name="pindahRakOpen" title="Pindah Rak" maxWidth="md">
        @if ($lama)
            <div x-show="ditolak">@include('partials.modal-error')</div>
        @endif

        <div>
            <p class="text-sm font-semibold text-text-active" x-text="target.label"></p>
            <p class="text-xs text-text-muted" x-text="target.rincian"></p>
        </div>

        @if ($bolehKeRcv)
            <fieldset class="grid grid-cols-2 gap-2">
                <legend class="sr-only">Arah pindah</legend>
                @foreach (['ke_rak' => ['Simpan ke rak', 'di RCV'], 'ke_rcv' => ['Kembalikan ke RCV', 'di rak']] as $nilai => [$judul, $asal])
                    <label class="cursor-pointer">
                        <input type="radio" name="pilihan_arah" value="{{ $nilai }}" class="peer sr-only" :checked="arah === '{{ $nilai }}'" @change="pilihArah('{{ $nilai }}')">
                        <span class="flex h-full items-start gap-2 rounded-lg border border-border bg-white dark:bg-gray-900 px-2.5 py-3 transition-colors hover:border-gray-300 dark:hover:border-gray-600 peer-checked:border-gray-400 dark:peer-checked:border-gray-500 peer-checked:[&>i]:border-[5px] peer-checked:[&>i]:border-gray-600 dark:peer-checked:[&>i]:border-gray-300 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-gray-500">
                            <i class="mt-0.5 size-4 shrink-0 rounded-full border border-gray-300 dark:border-gray-600" aria-hidden="true"></i>
                            <span class="min-w-0">
                                <span class="block text-[13px] font-medium leading-snug text-text-active">{{ $judul }}</span>
                                <span class="block text-xs tabular-nums text-text-muted" x-text="memuat || gagal ? '—' : `${angka(jumlahDi('{{ $nilai }}'))} ${target.satuan} {{ $asal }}`"></span>
                            </span>
                        </span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <p class="flex items-center gap-2 py-3 text-xs text-text-muted" role="status" x-show="memuat">
            <svg class="size-3.5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
            Memuat isi rak...
        </p>
        <div class="flex items-center justify-between gap-3 text-xs" role="alert" x-show="gagal">
            <span class="text-red-700 dark:text-red-400">Isi rak gagal dimuat.</span>
            <button type="button" class="font-medium text-text-active underline underline-offset-4 cursor-pointer" @click="buka(target)">Coba lagi</button>
        </div>
        <div class="{{ $kotakTetap }} py-4 text-center text-text-muted" x-show="!memuat && !gagal && !lotAsal().length">
            <p x-text="(arah === 'ke_rak' ? 'Tidak ada stok barang ini di RCV' : 'Tidak ada stok barang ini di rak') + ' yang bisa dipindah (kosong atau dicadangkan Picking List).'"></p>
            @unless ($bolehKeRcv)
                <p class="mt-1" x-show="jumlahDi('ke_rcv') > 0">Mengembalikan stok rak ke RCV butuh izin koreksi lokasi.</p>
            @endunless
        </div>
        <div class="{{ $kotakTetap }} py-4 text-center text-text-muted" x-show="!memuat && arah === 'ke_rak' && lotAsal().length && !rakTujuan().length">
            <p>Belum ada rak aktif di gudang ini.</p>
            @can('lokasi.master.view')
                <a href="{{ route('lokasi-rak.index') }}" class="mt-1 inline-block font-medium text-text-active underline underline-offset-4">Tambah di Master Lokasi</a>
            @endcan
        </div>

        <template x-if="lotAsal().length && (arah === 'ke_rcv' || rakTujuan().length)">
            <div class="flex flex-col gap-3.5">
                {{-- Asal: dropdown hanya bila ada lebih dari satu lot. --}}
                <div class="flex flex-col gap-1.5">
                    <label for="pindah-rak-lot" class="{{ $judulIsian }}">Ambil dari</label>
                    <template x-if="lotAsal().length > 1">
                        <select id="pindah-rak-lot" name="stok_lokasi_id" required class="{{ $isian }}" @change="pilihLot(Number($event.target.value))">
                            <template x-for="l in lotAsal()" :key="l.id">
                                <option :value="l.id" :selected="l.id === Number(lotId)" x-text="labelLot(l)"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="lotAsal().length === 1">
                        <div>
                            <input type="hidden" name="stok_lokasi_id" :value="lotId">
                            <p id="pindah-rak-lot" class="{{ $kotakTetap }} tabular-nums" x-text="labelLot(lotTerpilih())"></p>
                        </div>
                    </template>
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex gap-2 {{ $judulIsian }}" aria-hidden="true">
                        <span class="flex-1">Taruh di</span>
                        <span class="w-24">Jumlah</span>
                        <span class="w-9" x-show="tujuan.length > 1"></span>
                    </div>

                    <template x-for="(baris, i) in tujuan" :key="i">
                        <div class="flex items-center gap-2">
                            <template x-if="arah === 'ke_rak'">
                                <select :name="`tujuan[${i}][lokasi_id]`" x-model="baris.lokasi_id" required class="{{ $isian }} min-w-0 flex-1" aria-label="Rak tujuan">
                                    <option value="">Pilih rak</option>
                                    <template x-for="l in rakTujuan()" :key="l.id">
                                        <option :value="l.id" :selected="l.id == baris.lokasi_id" :disabled="dipakaiBarisLain(l.id, i)" x-text="`${l.kode} · ${l.terisi ? 'Terisi' : 'Kosong'}`"></option>
                                    </template>
                                </select>
                            </template>
                            <template x-if="arah === 'ke_rcv'">
                                <div class="{{ $kotakTetap }} min-w-0 flex-1">
                                    Area Penerimaan (RCV)
                                    <input type="hidden" :name="`tujuan[${i}][lokasi_id]`" :value="rcvId()">
                                </div>
                            </template>
                            <input type="number" min="1" step="1" inputmode="numeric" :max="tersedia()" :name="`tujuan[${i}][qty]`" x-model="baris.qty" @focus="$el.select()" @wheel="$el.blur()" required class="{{ $isian }} w-24 shrink-0 text-right tabular-nums" aria-label="Jumlah">
                            <button type="button" class="size-9 shrink-0 inline-flex items-center justify-center rounded-lg text-text-muted hover:text-text-active hover:bg-gray-200/70 dark:hover:bg-gray-800 cursor-pointer" x-show="tujuan.length > 1" @click="tujuan.splice(i, 1)" aria-label="Hapus rak tujuan" title="Hapus">
                                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </template>

                    <div class="flex items-center justify-between gap-3 text-xs">
                        <button type="button" class="-ml-2 rounded-lg px-2 py-1.5 font-medium text-text-active hover:bg-gray-200/70 dark:hover:bg-gray-800 cursor-pointer" x-show="arah === 'ke_rak' && tujuan.length < rakTujuan().length" @click="tambahRak()">+ Bagi ke rak lain</button>
                        <span class="ml-auto py-1.5 tabular-nums" aria-live="polite" :class="total() > tersedia() ? 'text-red-700 dark:text-red-400 font-medium' : 'text-text-muted'"
                            x-text="total() > tersedia() ? `Kelebihan ${angka(total() - tersedia())} ${target.satuan}` : `Sisa di asal: ${angka(tersedia() - total())} ${target.satuan}`"></span>
                    </div>
                </div>

                <x-form-field label="Catatan (opsional)">
                    <x-input type="text" name="catatan" variant="seamless" x-model="catatan" maxlength="255" aria-label="Catatan" />
                </x-form-field>
            </div>
        </template>

        <x-slot:footer>
            <p class="mr-auto text-xs text-text-muted" aria-live="polite" x-text="!memuat && lotTerpilih() && (arah === 'ke_rcv' || rakTujuan().length) ? kendala() : ''"></p>
            <x-button type="button" variant="secondary" size="sm" @click="pindahRakOpen = false">Batal</x-button>
            <x-button type="submit" variant="primary" size="sm" x-bind:disabled="!bisaSimpan()">
                <span x-text="mengirim ? 'Memindahkan...' : (bisaSimpan() ? `Pindahkan ${angka(total())} ${target.satuan}` : 'Pindahkan')"></span>
            </x-button>
        </x-slot:footer>
    </x-modal>
</form>
