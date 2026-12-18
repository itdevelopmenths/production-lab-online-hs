{{-- Modal Ganti Password: dibuka dari menu user lewat event `buka-ganti-password`, dan terbuka lagi bila hasil kirimnya gagal validasi. --}}
<div x-data="{ gantiPasswordOpen: {{ old('_form') === 'ganti-password' ? 'true' : 'false' }} }"
     x-on:buka-ganti-password.window="gantiPasswordOpen = true"
     x-on:keydown.escape.window="gantiPasswordOpen = false"
     x-effect="if (gantiPasswordOpen) $nextTick(() => document.getElementById('current_password')?.focus())">
    <x-modal name="gantiPasswordOpen"
             title="Ganti Password"
             subtitle="Perangkat lain yang sedang login akan keluar."
             maxWidth="md">
        <form id="form-ganti-password" method="POST" action="{{ route('akun.password.update') }}" class="flex flex-col gap-3.5">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form" value="ganti-password">

            <div class="flex flex-col gap-1.5">
                <x-form-field name="current_password" label="Password lama" :required="true">
                    <x-input type="password" name="current_password" variant="seamless" autocomplete="current-password" placeholder="••••••••" :required="true" />
                </x-form-field>
                <a href="{{ route('password.request') }}" class="self-end text-xs text-text-muted hover:text-text-active underline underline-offset-2 transition-colors">Lupa password lama?</a>
            </div>

            <x-form-field name="password" label="Password baru" :required="true" help="Minimal 8 karakter. Password yang pernah bocor di internet ditolak.">
                <x-input type="password" name="password" variant="seamless" autocomplete="new-password" placeholder="••••••••" :required="true" />
            </x-form-field>

            <x-form-field name="password_confirmation" label="Ulangi password baru" :required="true">
                <x-input type="password" name="password_confirmation" variant="seamless" autocomplete="new-password" placeholder="••••••••" :required="true" />
            </x-form-field>
        </form>

        <x-slot:footer>
            <x-button type="button" variant="secondary" size="sm" @click="gantiPasswordOpen = false">Tutup</x-button>
            <x-button type="submit" form="form-ganti-password" variant="primary" size="sm">Simpan password</x-button>
        </x-slot:footer>
    </x-modal>
</div>
