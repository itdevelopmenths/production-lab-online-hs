@props([
    'pill' => false,
    'size' => 'default', // default, sm, xs
])

{{-- Label netral untuk hal yang bukan status (peran, kategori, keterangan). Status memakai <x-status>. --}}
@php
    $shapeClass = $pill ? 'rounded-full' : 'rounded-md';
    $sizeClasses = match ($size) {
        'xs', 'sm' => 'text-[11px] px-2 py-0.5',
        default => 'text-xs px-2.5 py-0.5',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 font-medium whitespace-nowrap bg-white text-gray-700 border border-gray-200 dark:bg-transparent dark:text-gray-200 dark:border-gray-700 ' . $shapeClass . ' ' . $sizeClasses]) }}>
    {{ $slot }}
</span>
