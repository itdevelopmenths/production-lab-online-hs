<x-auth-card title="Lupa password"
             subtitle="Kami kirim link untuk membuat password baru ke email Anda"
             :kembali-url="$kembaliUrl"
>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-3">
        @csrf

        <div class="bg-white dark:bg-gray-900 border border-[#E8E8E8] dark:border-border rounded-[8px] px-3.5 py-2.5 focus-within:border-[#111111] dark:focus-within:border-white transition-colors">
            <label for="email" class="block text-[11px] font-medium text-text-muted uppercase tracking-wider mb-1">
                Email
            </label>
            <input id="email"
                   type="email"
                   name="email"
                   value="{{ is_string(old('email')) ? old('email') : ($emailAwal ?? '') }}"
                   required
                   @unless($emailAwal ?? false) autofocus @endunless
                   autocomplete="email"
                   placeholder="nama@heavenscent.id"
                   class="w-full bg-transparent border-0 p-0 text-[14px] font-medium text-text-active placeholder:text-text-placeholder focus:outline-none focus:ring-0" />
        </div>

        <x-button type="submit" variant="primary" size="lg" class="w-full">
            <span>Kirim link reset</span>
        </x-button>
    </form>
</x-auth-card>
