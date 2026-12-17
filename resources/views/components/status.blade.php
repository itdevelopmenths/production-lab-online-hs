@props(['domain' => null, 'value' => null, 'tone' => 'idle', 'prefix' => ''])

@php
    $label = $slot;

    if ($domain !== null) {
        $meta = \App\Support\Status\StatusMap::get($domain, $value);
        $label = $prefix . $meta['label'];
        $tone = $meta['tone'];
    }
@endphp

{!! \App\Support\Status\StatusBadge::make($label, $tone, $attributes) !!}
