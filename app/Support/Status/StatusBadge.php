<?php

namespace App\Support\Status;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\ComponentAttributeBag;

/** Satu-satunya perender badge status, dipakai <x-status> dan kolom DataTables. */
class StatusBadge
{
    public static function make(string|Htmlable $label, StatusTone|string $tone, ?ComponentAttributeBag $attributes = null): string
    {
        $tone = $tone instanceof StatusTone ? $tone : (StatusTone::tryFrom($tone) ?? StatusTone::Idle);
        $attributes = ($attributes ?? new ComponentAttributeBag)->class(['st', 'st--'.$tone->value]);

        return '<span '.$attributes->toHtml().'>'.e($label).'</span>';
    }

    public static function html(string $domain, ?string $value, string $prefix = ''): string
    {
        $meta = StatusMap::get($domain, $value);

        return self::make($prefix.$meta['label'], $meta['tone']);
    }
}
