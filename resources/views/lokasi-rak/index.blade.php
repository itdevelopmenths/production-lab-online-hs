@php
    // Modal yang ditolak dibuka lagi dengan isiannya.
    $modalLama = old('_modal');
    $formLama = $modalLama === 'lokasi' ? [
        'id' => old('_lokasi_id') ?: null,
        'url' => old('_lokasi_id') ? route('lokasi-rak.update', (int) old('_lokasi_id')) : null,
        'rak' => old('rak') ?? '',
        'level' => old('level') ?? '',
        'bin' => old('bin') ?? '',
        'is_active' => (bool) old('is_active', true),
        'keterangan' => old('keterangan') ?? '',
    ] : null;
@endphp
<x-app-layout title="Lokasi Rak">
    <div x-data="{
            formOpen: @js($modalLama === 'lokasi'),
            importOpen: @js($modalLama === 'import-lokasi'),
            ditolak: true,
            kosong: { id: null, url: null, rak: '', level: '', bin: '', is_active: true, keterangan: '' },
            form: {},
        }"
        x-init="form = @js($formLama) || { ...kosong }"
        @ubah-lokasi.window="form = { ...$event.detail }; ditolak = false; formOpen = true">
    <x-page-header
        title="Master Lokasi Rak"
        subtitle="Daftar bin penyimpanan per gudang"
        :breadcrumbs="['Lokasi Rak' => null, 'Master Lokasi' => null]"
    >
        <x-slot:actions>
            @if ($dipilih)
            @can('lokasi.kelola')
            <a href="{{ route('gudang.lokasi.show', $dipilih->id) }}" class="text-sm font-medium underline underline-offset-4">Saldo Awal &amp; Aktivasi</a>
            @endcan
            @can('lokasi.master.create')
            <x-button type="button" @click="importOpen = true" variant="secondary" size="sm">Import CSV</x-button>
            <x-button type="button" @click="form = { ...kosong }; ditolak = false; formOpen = true" variant="primary" size="sm">Tambah Lokasi</x-button>
            @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-card class="tbl-modern" title="Daftar Lokasi" :subtitle="$dipilih ? $dipilih->nama . ($dipilih->pakai_lokasi_rak ? ' (lokasi rak aktif)' : ' (lokasi rak belum aktif)') : 'Tidak ada gudang yang dapat Anda akses'" :noPadding="true">
        <form method="GET" class="px-4 py-3 border-b border-border">
            <label class="text-xs text-text-muted" for="pilih-gudang">Gudang</label>
            <select id="pilih-gudang" name="gudang_id" onchange="this.form.submit()" class="ml-2 rounded-lg border border-border bg-white dark:bg-gray-900 px-3 py-1.5 text-sm">
                @foreach ($gudangs as $g)
                    <option value="{{ $g->id }}" @selected($dipilih?->id === $g->id)>{{ $g->nama }}</option>
                @endforeach
            </select>
        </form>
        <div tabindex="0" role="region" aria-label="Daftar Lokasi Rak" class="overflow-x-auto">
            <table id="tbl-lokasi" class="w-full text-sm">
                <thead class="sticky top-0 z-10 bg-[#f8fafb] dark:bg-gray-800/95">
                    <tr class="border-b border-[#E8E8E8] dark:border-gray-800 text-[#667085] dark:text-gray-400 text-[13px] font-medium">
                        <th class="px-4 py-3 text-left">Kode Lokasi</th>
                        <th class="px-4 py-3 text-left">Rak</th>
                        <th class="px-4 py-3 text-left">Level</th>
                        <th class="px-4 py-3 text-left">Bin</th>
                        <th class="px-4 py-3 text-left">Tipe</th>
                        <th class="px-4 py-3 text-left">Isi</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-center w-28">Aksi</th>
                    </tr>
                </thead>
            </table>
        </div>
    </x-card>

    @if ($dipilih)
    <form method="POST" :action="form.url || '{{ route('lokasi-rak.store') }}'">
        @csrf
        <input type="hidden" name="_method" value="PUT" :disabled="! form.url">
        <input type="hidden" name="_modal" value="lokasi">
        <input type="hidden" name="_lokasi_id" :value="form.id">
        <input type="hidden" name="gudang_id" value="{{ $dipilih->id }}">
        <x-modal name="formOpen" title="Lokasi Rak" :subtitle="$dipilih->nama" maxWidth="lg">
            @if ($modalLama === 'lokasi')
                <div x-show="ditolak">@include('partials.modal-error')</div>
            @endif
            @include('lokasi-rak._form')
            <x-slot:footer>
                <x-button type="button" variant="secondary" size="sm" @click="formOpen = false">Batal</x-button>
                <x-button type="submit" variant="primary" size="sm">Simpan Lokasi</x-button>
            </x-slot:footer>
        </x-modal>
    </form>

    <form method="POST" action="{{ route('lokasi-rak.import') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="gudang_id" value="{{ $dipilih->id }}">
        <input type="hidden" name="_modal" value="import-lokasi">
        <x-modal name="importOpen" title="Import CSV" :subtitle="$dipilih->nama" maxWidth="lg">
            @if ($modalLama === 'import-lokasi')
                @include('partials.modal-error')
            @endif
            <p class="text-xs text-text-muted">Kolom wajib: Kode Lokasi, Rak, Level, Bin. Kolom lain diabaikan. Kode yang sudah ada dilewati.</p>
            <input type="file" name="file" accept=".csv,text/csv" required class="text-sm">
            <x-slot:footer>
                <x-button type="button" variant="secondary" size="sm" @click="importOpen = false">Batal</x-button>
                <x-button type="submit" variant="primary" size="sm">Import</x-button>
            </x-slot:footer>
        </x-modal>
    </form>
    @endif
    </div>

    @if ($dipilih)
    @push('scripts')
    <script>
    function hapus(url){
        Swal.fire({
            title: 'Hapus lokasi ini?',
            text: 'Lokasi yang sudah punya riwayat tidak dapat dihapus, hanya dinonaktifkan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#18181b',
            cancelButtonColor: '#71717a',
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal'
        }).then(r => {
            if (! r.isConfirmed) return;
            fetch(url, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } })
                .then(async res => {
                    const d = await res.json();
                    Swal.fire({ icon: res.ok ? 'success' : 'error', title: res.ok ? 'Terhapus' : 'Gagal Menghapus', text: d.message, confirmButtonColor: '#18181b' });
                    if (res.ok) $('#tbl-lokasi').DataTable().ajax.reload();
                })
                .catch(() => Swal.fire({ icon: 'error', title: 'Kesalahan Sistem', text: 'Tidak dapat terhubung ke server.' }));
        });
    }

    $(function(){
        $('#tbl-lokasi').DataTable({
            processing: true,
            serverSide: true,
            pageLength: 25,
            ajax: '{!! route("lokasi-rak.data", ["gudang_id" => $dipilih->id]) !!}',
            order: [[0, 'asc']],
            columns: [
                { data: 'kode', render: d => '<span class="font-mono text-xs font-medium">' + d + '</span>' },
                { data: 'rak', defaultContent: '-' },
                { data: 'level', defaultContent: '-' },
                { data: 'bin', defaultContent: '-' },
                { data: 'tipe_label', name: 'tipe' },
                { data: 'isi', orderable: false, searchable: false },
                { data: 'aktif', orderable: false, searchable: false },
                { data: 'action', orderable: false, searchable: false, className: 'text-center' }
            ]
        });
    });
    </script>
    @endpush
    @endif
</x-app-layout>
