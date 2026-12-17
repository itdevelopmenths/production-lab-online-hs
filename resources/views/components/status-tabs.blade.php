@props([
    'items' => [],
    'active' => null,
    'alpineModel' => null,
    'onClick' => null,
])

@php
    $activeTabClasses = 'border-[#101828] dark:border-white text-[#101828] dark:text-white font-semibold';
    $inactiveTabClasses = 'border-[#e8e8e8] dark:border-gray-800 sm:border-transparent dark:sm:border-transparent text-[#6a7282] dark:text-gray-400 font-medium hover:text-[#101828] dark:hover:text-white hover:border-[#d0d5dd] dark:hover:border-gray-600';
    $baseTabClasses = '-mb-px min-h-11 px-1 py-2 gap-2 border-b-2 text-sm leading-5 inline-flex items-center justify-center text-center sm:whitespace-nowrap transition-colors cursor-pointer select-none focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#101828] dark:focus-visible:outline-white';
    // Tab berupa link = navigasi halaman, bukan widget tablist.
    $navigasi = collect($items)->every(fn ($item) => ! empty($item['href']));
@endphp

{{-- Di HP grid 2 kolom supaya tidak ada tab yang tersembunyi di luar layar. --}}
<div {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-x-3 sm:flex sm:flex-wrap sm:gap-x-6 w-full border-b border-border']) }}
     role="{{ $navigasi ? 'navigation' : 'tablist' }}">
    @foreach ($items as $item)
        @php
            $key = $item['key'] ?? (string) $loop->index;
            $label = $item['label'] ?? $key;
            $href = $item['href'] ?? null;
            $count = $item['count'] ?? null;
            $dot = $item['dot'] ?? null;
            $itemOnClick = $item['onclick'] ?? null;
            $isActive = (bool) ($item['active'] ?? ($active !== null && (string) $active === (string) $key));
            $staticStateClass = $alpineModel ? '' : ($isActive ? $activeTabClasses : $inactiveTabClasses);
        @endphp

        @if ($href)
            <a href="{{ $href }}"
               @if ($navigasi)
                   @if ($isActive) aria-current="page" @endif
               @else
                   role="tab" aria-selected="{{ $isActive ? 'true' : 'false' }}"
               @endif
               class="{{ $baseTabClasses }} {{ $isActive ? $activeTabClasses : $inactiveTabClasses }}">
                @if ($dot)
                    <span class="size-[6px] rounded-full shrink-0 {{ $dot }}"></span>
                @endif
                <span>{{ $label }}</span>
                @if ($count !== null)
                    <span class="bg-[#f3f4f6] dark:bg-gray-700 text-[#364153] dark:text-gray-200 px-[7px] py-px rounded-full text-[12px] font-medium tabular-nums">
                        {{ $count }}
                    </span>
                @endif
            </a>
        @else
            <button type="button"
                    role="tab"
                    @if ($alpineModel)
                        @click="{{ $alpineModel }} = @js($key); {{ $itemOnClick ?? $onClick }}"
                        :class="{{ $alpineModel }} === @js($key) ? @js($activeTabClasses) : @js($inactiveTabClasses)"
                        :aria-selected="{{ $alpineModel }} === @js($key) ? 'true' : 'false'"
                    @else
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        @if ($itemOnClick)
                            onclick="{{ $itemOnClick }}"
                        @elseif ($onClick)
                            onclick="{{ $onClick }}"
                        @endif
                    @endif
                    class="{{ $baseTabClasses }} {{ $staticStateClass }}">
                @if ($dot)
                    <span class="size-[6px] rounded-full shrink-0 {{ $dot }}"></span>
                @endif
                <span>{{ $label }}</span>
                @if ($count !== null)
                    <span class="bg-[#f3f4f6] dark:bg-gray-700 text-[#364153] dark:text-gray-200 px-[7px] py-px rounded-full text-[12px] font-medium tabular-nums">
                        {{ $count }}
                    </span>
                @endif
            </button>
        @endif
    @endforeach
</div>
