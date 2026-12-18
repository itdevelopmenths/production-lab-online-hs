<x-auth-card title="Buat password baru" subtitle="Minimal 8 karakter">
    <x-slot:head>
        {{-- nginx menambah header Referrer-Policy sendiri; meta ini yang tetap berlaku. --}}
        <meta name="referrer" content="no-referrer">
    </x-slot:head>

    <form method="POST" action="{{ route('password.update') }}" class="space-y-3">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        @foreach([
            ['email', 'Email', 'email', 'username', $email, true],
            ['password', 'Password baru', 'password', 'new-password', '', false],
            ['password_confirmation', 'Ulangi password baru', 'password', 'new-password', '', false],
        ] as [$nama, $label, $tipe, $auto, $nilai, $kunci])
            <div class="bg-white dark:bg-gray-900 border border-[#E8E8E8] dark:border-border rounded-[8px] px-3.5 py-2.5 focus-within:border-[#111111] dark:focus-within:border-white transition-colors">
                <label for="{{ $nama }}" class="block text-[11px] font-medium text-text-muted uppercase tracking-wider mb-1">
                    {{ $label }}
                </label>
                <input id="{{ $nama }}"
                       type="{{ $tipe }}"
                       name="{{ $nama }}"
                       value="{{ $nilai }}"
                       autocomplete="{{ $auto }}"
                       required
                       @readonly($kunci)
                       class="w-full bg-transparent border-0 p-0 text-[14px] font-medium text-text-active focus:outline-none focus:ring-0" />
            </div>
        @endforeach

        <x-button type="submit" variant="primary" size="lg" class="w-full">
            <span>Simpan password</span>
        </x-button>
    </form>
</x-auth-card>
