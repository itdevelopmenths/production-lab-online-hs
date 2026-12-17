@php
    $aktif = array_filter($filter);
    $pilih = 'h-9 border border-border bg-white dark:bg-gray-900 text-xs px-3 rounded-[6px]';
@endphp
<x-app-layout title="Stok per Rak">
    <div x-data="{
            pindahOpen: @js((bool) $lotLama),
            ditolak: @js((bool) $lotLama),
            lot: @js($lotLama),
            tujuan: @js($lotLama ? array_values((array) old('tujuan', [])) : []),
            lokasi: @js($lokasiTujuan),
            bolehKeRcv: @js(auth()->user()->can('lokasi.koreksi')),
            pilihan() {
                if (! this.lot) return [];
                return this.lokasi.filter(l => l.gudang_id === this.lot.gudang_id && l.id !== this.lot.lokasi_id && (this.bolehKeRcv || l.tipe !== 'penerimaan'));
            },
        }"
        @pindah-lot.window="lot = $event.detail; tujuan = [{ lokasi_id: '', qty: $event.detail.tersedia || '' }]; ditolak = false; $refs.catatan.value = ''; pindahOpen = true">

    <x-page-header
        title="Stok per Rak"
        subtitle="Isi lokasi, urutan FIFO, penempatan, dan riwayat mutasi lokasi"
        :breadcrumbs="['Lokasi Rak' => null, 'Stok per Rak' => null]"
    >
        <x-slot:actions>
            <a id="export-rak" href="{{ route('stok.lokasi.export', ['tab' => $tab] + $aktif) }}" class="text-sm font-medium underline underline-offset-4">Export CSV</a>
        </x-slot:actions>
    </x-page-header>

    @if ($gudangs->isEmpty())
        <x-card title="Belum ada gudang berlokasi rak" subtitle="Data tampil setelah lokasi rak sebuah gudang diaktifkan di Master Lokasi."></x-card>
    @endif

    @if ($ringkasanRak)
        <div class="mb-4">@include('stok.lokasi._ringkasan')</div>
    @endif

    <div class="mb-3">
        <x-status-tabs :items="collect($daftarTab)->map(fn ($label, $kunci) => ['key' => $kunci, 'label' => $label, 'href' => route('stok.lokasi.index', ['tab' => $kunci] + $aktif)])->values()->all()" :active="$tab" aria-label="Tampilan stok rak" />
    </div>

    <form method="GET" action="{{ route('stok.lokasi.index') }}" class="mb-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="w-full sm:w-48 [&>select]:w-full">
        <select name="gudang_id" onchange="this.form.submit()" class="{{ $pilih }}" aria-label="Gudang">
            <option value="">Semua Gudang</option>
            @foreach ($gudangs as $g)
                <option value="{{ $g->id }}" @selected($filter['gudang_id'] === $g->id)>{{ $g->nama }}</option>
            @endforeach
        </select>
        </div>
        <div class="w-full sm:w-48 [&>select]:w-full">
        <select name="rak" onchange="this.form.submit()" class="{{ $pilih }}" aria-label="Rak">
            <option value="">Semua Rak</option>
            @foreach ($rak as $r)
                <option value="{{ $r }}" @selected($filter['rak'] === $r)>{{ $r }}</option>
            @endforeach
        </select>
        </div>
        <div class="w-full sm:w-48 [&>select]:w-full">
        <select name="lokasi_id" onchange="this.form.submit()" class="{{ $pilih }}" aria-label="Lokasi">
            <option value="">Semua Lokasi</option>
            @foreach ($lokasiPilihan as $l)
                <option value="{{ $l->id }}" @selected($filter['lokasi_id'] === $l->id)>{{ $l->kode }}{{ $namaGudang ? ' — '.$namaGudang[$l->gudang_id] : '' }}</option>
            @endforeach
        </select>
        </div>
        <div class="w-full sm:w-48 [&>select]:w-full">
        <select name="kategori_id" onchange="this.form.submit()" class="{{ $pilih }}" aria-label="Kategori">
            <option value="">Semua Kategori</option>
            @foreach ($kategori as $id => $nama)
                <option value="{{ $id }}" @selected($filter['kategori_id'] === $id)>{{ $nama }}</option>
            @endforeach
        </select>
        </div>
        @if ($tab === 'lokasi')
            <div class="w-full sm:w-48 [&>select]:w-full">
            <select name="status_bin" onchange="this.form.submit()" class="{{ $pilih }}" aria-label="Status Bin">
                <option value="">Semua Bin</option>
                <option value="terisi" @selected($filter['status_bin'] === 'terisi')>Terisi</option>
                <option value="kosong" @selected($filter['status_bin'] === 'kosong')>Kosong</option>
            </select>
            </div>
        @endif
        @if ($produk)
            <input type="hidden" name="produk_id" value="{{ $produk->id }}">
            <span class="text-xs">Barang: <strong>{{ $produk->sku }}</strong></span>
        @endif
        @if ($aktif)
            <a href="{{ route('stok.lokasi.index', ['tab' => $tab]) }}" class="text-xs underline">Reset</a>
        @endif
    </form>

    <x-card class="tbl-modern" :noPadding="true">
        <div tabindex="0" role="region" aria-label="{{ $daftarTab[$tab] }}" class="overflow-x-auto">
            <table id="tbl-rak" class="w-full text-[13px]">
                <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                    <tr class="border-b border-border text-text-muted text-xs font-medium">
                        @foreach ($kolom as $judul)
                            <th class="px-4 py-2.5 text-left">{{ $judul }}</th>
                        @endforeach
                        @if ($adaAksi)
                            <th class="px-4 py-2.5 text-center">Aksi</th>
                        @endif
                    </tr>
                </thead>
            </table>
        </div>
    </x-card>

    @can('lokasi.mutasi')
    <form method="POST" action="{{ route('stok.lokasi.pindah') }}">
        @csrf
        <input type="hidden" name="_modal" value="pindah">
        <input type="hidden" name="stok_lokasi_id" :value="lot?.id">
        <x-modal name="pindahOpen" title="Pindah / Tempatkan Barang" maxWidth="lg">
            @if ($lotLama)
                <div x-show="ditolak">@include('partials.modal-error')</div>
            @endif
            <p class="text-xs font-medium" x-text="lot?.label"></p>
            <template x-if="lot?.lots?.length > 1">
                <select class="{{ $pilih }}" aria-label="Ambil dari lot"
                    @change="const pilih = lot.lots.find(l => l.id == $event.target.value); lot = { ...pilih, lots: lot.lots }; tujuan = [{ lokasi_id: '', qty: pilih.tersedia || '' }]">
                    <template x-for="l in lot.lots" :key="l.id">
                        <option :value="l.id" :selected="l.id === lot.id" x-text="`${l.pilihan} · bebas ${l.tersedia}`"></option>
                    </template>
                </select>
            </template>
            <p class="text-xs text-text-muted">Isi lot: <span x-text="lot?.qty"></span>. Boleh dipecah ke beberapa lokasi.</p>
            <p class="text-xs font-medium text-amber-700 dark:text-amber-400" x-show="lot?.dicadangkan > 0">
                Dicadangkan <span x-text="lot?.dicadangkan"></span> (<span x-text="lot?.penahan"></span>). Bisa dipindah: <span x-text="lot?.tersedia"></span>.
            </p>
            <template x-for="(baris, i) in tujuan" :key="i">
                <div class="flex items-center gap-2">
                    <select :name="`tujuan[${i}][lokasi_id]`" x-model="baris.lokasi_id" required class="{{ $pilih }} flex-1" aria-label="Lokasi Tujuan">
                        <option value="">— Lokasi tujuan —</option>
                        <template x-for="l in pilihan()" :key="l.id">
                            {{-- Opsi dirender setelah x-model; :selected menjaga pilihan saat modal dibuka ulang. --}}
                            <option :value="l.id" :selected="l.id == baris.lokasi_id" x-text="l.tipe === 'penerimaan' ? l.kode : `${l.kode} · ${l.terisi ? 'Terisi' : 'Kosong'}`"></option>
                        </template>
                    </select>
                    <input type="number" min="1" step="1" :name="`tujuan[${i}][qty]`" x-model="baris.qty" required class="{{ $pilih }} w-32" aria-label="Qty">
                    <button type="button" class="text-xs underline" x-show="tujuan.length > 1" @click="tujuan.splice(i, 1)">Hapus</button>
                </div>
            </template>
            <button type="button" class="text-xs font-medium underline self-start" @click="tujuan.push({ lokasi_id: '', qty: '' })">+ Tambah tujuan</button>
            <input type="text" name="catatan" x-ref="catatan" maxlength="255" placeholder="Catatan (opsional)" value="{{ $lotLama ? old('catatan') : '' }}" class="{{ $pilih }}">
            <x-slot:footer>
                <x-button type="button" variant="secondary" size="sm" @click="pindahOpen = false">Batal</x-button>
                <x-button type="submit" variant="primary" size="sm">Simpan</x-button>
            </x-slot:footer>
        </x-modal>
    </form>
    @endcan
    </div>

    @push('scripts')
    <script>
    $(function(){
        const kolom = @js(array_keys($kolom)).map(k => ({ data: k, orderable: false, className: ['qty', 'dicadangkan', 'tersedia', 'umur'].includes(k) ? 'text-right tabular-nums' : '' }));
        @if ($adaAksi)
            kolom.push({ data: 'action', orderable: false, searchable: false, className: 'text-center' });
        @endif
        const tabel = $('#tbl-rak').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            ordering: false,
            ajax: @js(route('stok.lokasi.data', ['tab' => $tab] + $aktif)),
            columns: kolom
        });
        // Export mengikuti kata yang sedang dicari di tabel.
        tabel.on('search.dt', function () {
            const link = document.getElementById('export-rak');
            const url = new URL(link.href);
            const cari = tabel.search();
            cari ? url.searchParams.set('cari', cari) : url.searchParams.delete('cari');
            link.href = url.toString();
        });
    });
    </script>
    @endpush
</x-app-layout>
