@props(['title', 'subtitle' => null, 'hint' => null, 'open' => false])

{{-- Kartu lipat untuk isi sekunder: judul selalu terlihat, isinya dibuka bila perlu. --}}
<details {{ $attributes->merge(['class' => 'group card-elevated rounded-[14px] border border-[#e8e8e8] dark:border-border bg-white dark:bg-gray-900 text-[#101828] dark:text-white overflow-hidden']) }} @if($open) open @endif>
    <summary class="px-5 py-3.5 flex items-center justify-between gap-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden hover:bg-gray-50/70 dark:hover:bg-gray-800/40 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-current">
        <span class="text-[15px] font-semibold text-text-active tracking-[-0.01em]">{{ $title }}</span>
        <span class="flex items-center gap-3 shrink-0 text-xs text-text-muted tabular-nums">
            {{ $hint }}
            <svg class="size-4 transition-transform duration-200 group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
        </span>
    </summary>
    <div class="border-t border-[#e8e8e8] dark:border-border">
        @if($subtitle)
            <p class="px-5 py-3 text-xs text-text-muted leading-relaxed">{{ $subtitle }}</p>
        @endif
        {{ $slot }}
    </div>
</details>
