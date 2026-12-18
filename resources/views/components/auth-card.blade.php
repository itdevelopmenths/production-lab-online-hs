@props(['title', 'subtitle', 'kembaliUrl' => null, 'kembaliLabel' => null])
@php
    // Tamu kembali ke login; user yang sedang login (mis. dari modal Ganti Password) kembali ke aplikasi.
    $kembaliUrl ??= auth()->check() ? route('dashboard') : route('login');
    $kembaliLabel ??= auth()->check() ? 'Kembali' : 'Kembali ke halaman masuk';
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('hs.theme');
                var isDark = t === 'dark' || (!t && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', isDark);
                document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
            } catch (e) {}
        })();
    </script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — Supply Chain Heaven Scent</title>
    {{ $head ?? '' }}
    <link rel="icon" type="image/png" href="{{ asset('Logo HS - black.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen font-sans antialiased text-text-base bg-gray-50 dark:bg-gray-950 flex items-center justify-center p-4 sm:p-6 selection:bg-black selection:text-white dark:selection:bg-white dark:selection:text-black"
      x-data="{
          isDark: document.documentElement.classList.contains('dark'),
          init() {
              var self = this;
              window.addEventListener('hs-theme-changed', function(e) {
                  self.isDark = (e.detail && e.detail.theme === 'dark') || document.documentElement.classList.contains('dark');
              });
          }
      }">

    {{-- Top-Right Theme Toggle --}}
    <button type="button"
            @click="window.hsTheme && window.hsTheme.toggle(); isDark = window.hsTheme ? window.hsTheme.isDark() : document.documentElement.classList.contains('dark')"
            :aria-label="isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'"
            class="fixed top-4 right-4 z-50 size-9 border border-[#E8E8E8] dark:border-border bg-white dark:bg-gray-900 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors inline-flex items-center justify-center shadow-theme-xs rounded-[6px]">
        <svg x-show="isDark" x-cloak class="size-4 text-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
        </svg>
        <svg x-show="!isDark" class="size-4 text-gray-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
        </svg>
    </button>

    <div class="w-full max-w-md bg-white dark:bg-gray-900 text-[#101828] dark:text-white rounded-[12px] border border-[#E8E8E8] dark:border-border shadow-theme-md overflow-hidden">
        {{-- Brand Header --}}
        <div class="px-6 py-5 bg-white dark:bg-gray-900 border-b border-[#E8E8E8] dark:border-border flex items-center gap-4">
            <div class="relative size-[56px] rounded-[12px] bg-gradient-to-b from-[#292929] from-[17%] to-[#0a0a0a] border border-[#212121] shadow-[0_2px_6px_rgba(0,0,0,0.12),inset_0_1px_1px_0_rgba(255,255,255,0.15),inset_0_-1px_2px_0_rgba(255,255,255,0.35)] flex items-center justify-center shrink-0">
                <div class="w-[42px] h-[24px] shrink-0 pointer-events-none">
                    <img src="{{ asset('Logo HS - black.png') }}" alt="Supply Chain Heaven Scent" class="w-full h-full object-contain brightness-0 invert pointer-events-none select-none" />
                </div>
            </div>
            <div class="min-w-0">
                <h1 class="text-base font-semibold text-[#101828] dark:text-white tracking-tight leading-tight">{{ $title }}</h1>
                <p class="text-text-muted text-xs mt-1 leading-snug">{{ $subtitle }}</p>
            </div>
        </div>

        <div class="bg-[#F5F5F5] dark:bg-gray-950 p-6 space-y-4">
            @if(session('status'))
                <div role="status" class="p-3.5 border border-green-200 dark:border-green-500/20 bg-green-50/90 dark:bg-green-500/10 text-xs text-green-900 dark:text-green-300 rounded-[8px]">
                    {{ session('status') }}
                </div>
            @endif

            @if($errors->any())
                <div role="alert" class="p-3.5 border border-red-200 dark:border-red-500/20 bg-red-50/90 dark:bg-red-500/10 text-xs text-red-900 dark:text-red-300 rounded-[8px] space-y-0.5">
                    @foreach($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            {{ $slot }}

            <p class="text-center text-xs">
                <a href="{{ $kembaliUrl }}" class="font-medium text-text-active underline underline-offset-2">{{ $kembaliLabel }}</a>
            </p>
        </div>

        {{-- Footer Form --}}
        <div class="px-6 py-3 bg-white dark:bg-gray-900 border-t border-[#E8E8E8] dark:border-border text-center text-[11px] text-text-muted">
            <span>Supply Chain Heaven Scent &copy; {{ date('Y') }}</span>
        </div>
    </div>

</body>
</html>
