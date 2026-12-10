{{-- Modal Pindah Rak: RCV ke rak, atau rak kembali ke RCV. Satu lot per simpan, lewat route stok.lokasi.pindah. --}}
@php
    $bolehKeRcv = auth()->user()->can('lokasi.koreksi');
    $isian = 'h-9 border border-border bg-white dark:bg-gray-900 text-xs px-3 rounded-[6px] text-text-active';
    // Isian yang ditolak server dikembalikan ke modal.
    $lama = old('_modal') === 'pindah_rak' ? [
        'target' => [
            'produk_id' => (int) old('produk_id'),
            'gudang_id' => (int) old('gudang_id'),
            'label' => old('label'),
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
            target: { produk_id: '', gudang_id: '', label: '', satuan: '' },
            arah: 'ke_rak',
            lokasi: [],
            lot: [],
            lotId: '',
            tujuan: [],
            catatan: '',
            memuat: false,
            gagal: false,
            ditolak: false,
            permintaan: 0,
            init() {
                if (lama) this.buka(lama.target, lama);
            },
            async buka(target, isianLama = null) {
                const nomor = ++this.permintaan;
                Object.assign(this, {
                    target, lokasi: [], lot: [], lotId: '', tujuan: [], gagal: false, memuat: true,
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
                return this.lokasi.filter(l => l.tipe !== 'penerimaan');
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
            total() {
                return this.tujuan.reduce((jumlah, baris) => jumlah + (Number(baris.qty) || 0), 0);
            },
            bisaSimpan() {
                return !this.memuat && !!this.lotTerpilih() && this.total() > 0 && this.total() <= this.tersedia();
            },
        };
    }
</script>

<form method="POST" action="{{ route('stok.lokasi.pindah') }}" id="form-pindah-rak"
    x-data="pindahRakForm(@js(route('stok.lokasi-info')), @js($bolehKeRcv), @js($lama))"
    @pindah-rak.window="buka($event.detail)"
    @keydown.escape.window="pindahRakOpen = false">
    @csrf
    <input type="hidden" name="_modal" value="pindah_rak">
    <input type="hidden" name="produk_id" :value="target.produk_id">
    <input type="hidden" name="gudang_id" :value="target.gudang_id">
    <input type="hidden" name="label" :value="target.label">
    <input type="hidden" name="satuan" :value="target.satuan">
    <input type="hidden" name="arah" :value="arah">

    <x-modal name="pindahRakOpen" title="Pindah Rak" maxWidth="lg">
        @if ($lama)
            <div x-show="ditolak">@include('partials.modal-error')</div>
        @endif

        <p class="text-xs font-medium text-text-active" x-text="target.label"></p>

        @if ($bolehKeRcv)
            <fieldset class="grid grid-cols-2 gap-1 rounded-[8px] border border-border bg-white dark:bg-gray-900 p-1">
                <legend class="sr-only">Arah pindah</legend>
                @foreach (['ke_rak' => 'RCV ke Rak', 'ke_rcv' => 'Rak ke RCV'] as $nilai => $judul)
                    <label class="cursor-pointer">
                        <input type="radio" name="pilihan_arah" value="{{ $nilai }}" class="peer sr-only" :checked="arah === '{{ $nilai }}'" @change="pilihArah('{{ $nilai }}')">
                        <span class="block rounded-[6px] py-1.5 text-center text-xs font-medium text-text-muted peer-checked:bg-[#111111] peer-checked:text-white dark:peer-checked:bg-white dark:peer-checked:text-[#111111] peer-focus-visible:ring-2 peer-focus-visible:ring-offset-1 peer-focus-visible:ring-[#111111] dark:peer-focus-visible:ring-white">{{ $judul }}</span>
                    </label>
                @endforeach
            </fieldset>
        @endif

        <p class="text-xs text-text-muted" role="status" x-show="memuat">Memuat isi rak...</p>
        <p class="text-xs text-red-700 dark:text-red-400" role="alert" x-show="gagal">Isi rak gagal dimuat. Tutup lalu buka lagi.</p>
        <p class="text-xs text-text-muted" x-show="!memuat && !gagal && !lotAsal().length"
            x-text="(arah === 'ke_rak' ? 'Tidak ada stok barang ini di RCV' : 'Tidak ada stok barang ini di rak') + ' yang bisa dipindah (kosong atau dicadangkan Picking List).'"></p>

        <template x-if="lotAsal().length">
            <div class="flex flex-col gap-3">
                <label class="flex flex-col gap-1 text-xs font-medium text-text-active">
                    <span x-text="arah === 'ke_rak' ? 'Lot di RCV' : 'Lot di rak'"></span>
                    <select name="stok_lokasi_id" required class="{{ $isian }}" @change="pilihLot(Number($event.target.value))">
                        <template x-for="l in lotAsal()" :key="l.id">
                            <option :value="l.id" :selected="l.id === Number(lotId)" x-text="`${l.kode} · FIFO ${l.tanggal_fifo} · tersedia ${l.tersedia} ${target.satuan}`"></option>
                        </template>
                    </select>
                </label>

                <template x-for="(baris, i) in tujuan" :key="i">
                    <div class="flex items-center gap-2">
                        <template x-if="arah === 'ke_rak'">
                            <select :name="`tujuan[${i}][lokasi_id]`" x-model="baris.lokasi_id" required class="{{ $isian }} min-w-0 flex-1" aria-label="Rak tujuan">
                                <option value="">— Rak tujuan —</option>
                                <template x-for="l in rakTujuan()" :key="l.id">
                                    <option :value="l.id" :selected="l.id == baris.lokasi_id" x-text="l.tipe === 'karantina' ? `${l.kode} (karantina)` : l.kode"></option>
                                </template>
                            </select>
                        </template>
                        <template x-if="arah === 'ke_rcv'">
                            <div class="min-w-0 flex-1 text-xs text-text-muted">
                                Ke Area Penerimaan (RCV)
                                <input type="hidden" :name="`tujuan[${i}][lokasi_id]`" :value="rcvId()">
                            </div>
                        </template>
                        <input type="number" min="1" step="1" :max="tersedia()" :name="`tujuan[${i}][qty]`" x-model="baris.qty" required class="{{ $isian }} w-28 shrink-0 tabular-nums" aria-label="Qty">
                        <button type="button" class="text-xs underline underline-offset-4 cursor-pointer" x-show="tujuan.length > 1" @click="tujuan.splice(i, 1)">Hapus</button>
                    </div>
                </template>

                <div class="flex items-center justify-between gap-3 text-xs">
                    <button type="button" class="font-medium underline underline-offset-4 cursor-pointer" x-show="arah === 'ke_rak'" @click="tujuan.push({ lokasi_id: '', qty: '' })">+ Tambah rak tujuan</button>
                    <span class="ml-auto tabular-nums" :class="total() > tersedia() ? 'text-red-700 dark:text-red-400 font-medium' : 'text-text-muted'" x-text="`Dipindah ${total()} dari ${tersedia()} ${target.satuan}`"></span>
                </div>

                <input type="text" name="catatan" x-model="catatan" maxlength="255" placeholder="Catatan (opsional)" aria-label="Catatan" class="{{ $isian }}">
            </div>
        </template>

        <x-slot:footer>
            <x-button type="button" variant="secondary" size="sm" @click="pindahRakOpen = false">Batal</x-button>
            <x-button type="submit" variant="primary" size="sm" x-bind:disabled="!bisaSimpan()" class="disabled:opacity-50 disabled:cursor-not-allowed">Pindahkan</x-button>
        </x-slot:footer>
    </x-modal>
</form>
