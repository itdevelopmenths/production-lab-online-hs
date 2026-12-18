<x-app-layout title="Ganti Password">
    <div class="w-full max-w-2xl space-y-4">
        <x-page-header
            title="Ganti Password"
            subtitle="Ubah password akun Anda. Perangkat lain yang sedang login akan keluar."
            :breadcrumbs="['Akun' => null, 'Ganti Password' => null]"
        />

        <form method="POST" action="{{ route('akun.password.update') }}">
            @csrf
            @method('PUT')
            <x-card title="Password" subtitle="Masukkan password lama, lalu password baru minimal 8 karakter" :noPadding="true">
                <div class="bg-gray-50 dark:bg-gray-950 p-3 sm:p-4 space-y-4">
                    <x-form-field name="current_password" label="Password lama" :required="true">
                        <x-input type="password" name="current_password" variant="seamless" autocomplete="current-password" placeholder="••••••••" :required="true" />
                    </x-form-field>

                    <x-form-field name="password" label="Password baru" :required="true" help="Minimal 8 karakter. Password yang pernah bocor di internet ditolak.">
                        <x-input type="password" name="password" variant="seamless" autocomplete="new-password" placeholder="••••••••" :required="true" />
                    </x-form-field>

                    <x-form-field name="password_confirmation" label="Ulangi password baru" :required="true">
                        <x-input type="password" name="password_confirmation" variant="seamless" autocomplete="new-password" placeholder="••••••••" :required="true" />
                    </x-form-field>
                </div>

                <x-slot:footer>
                    <div class="flex items-center justify-end">
                        <x-button type="submit" variant="primary" size="sm">Simpan password</x-button>
                    </div>
                </x-slot:footer>
            </x-card>
        </form>
    </div>
</x-app-layout>
