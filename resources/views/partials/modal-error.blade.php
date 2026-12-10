{{-- Pesan penolakan di dalam modal yang dibuka ulang; notifikasi halaman tertutup latar modal. --}}
@php $pesanModal = array_merge($errors->all(), array_filter([session('error')])); @endphp
@if ($pesanModal)
    <div role="alert" data-modal-error class="rounded-[8px] border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-300">
        @foreach ($pesanModal as $pesan)
            <p>{{ $pesan }}</p>
        @endforeach
    </div>
@endif
