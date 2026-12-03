@props([
    'title',
    'subtitle' => null,
    'count' => null,
    'icon' => null,
    'variant' => 'default',
])

{{-- Kartu riwayat audit: tertutup secara default, dibuka lewat tombol dropdown di header kartu. --}}
@php
    $panelId = 'audit-panel-' . \Illuminate\Support\Str::random(8);
@endphp

<div x-data="{ open: false }" :class="open || '[&>div>div:first-child]:border-b-0'">
    <x-card class="tbl-modern" :title="$title" :subtitle="$subtitle" :count="$count" :variant="$variant" :noPadding="true">
        @if ($icon)
            <x-slot:icon>{{ $icon }}</x-slot:icon>
        @endif

        <x-slot:tools>
            <x-button type="button" variant="outline" size="xs" x-on:click="open = !open" x-bind:aria-expanded="open.toString()" aria-expanded="false" aria-controls="{{ $panelId }}">
                <span x-text="open ? 'Tutup Riwayat' : 'Lihat Riwayat'">Lihat Riwayat</span>
                <svg class="size-3.5 shrink-0 transition-transform duration-150 motion-reduce:transition-none" :class="open && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </x-button>
        </x-slot:tools>

        <div id="{{ $panelId }}" x-show="open" x-cloak x-transition.opacity>
            {{ $slot }}
        </div>
    </x-card>
</div>
