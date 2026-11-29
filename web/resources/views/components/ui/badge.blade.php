{{--
    Small pill label.

    @props
      tone  sale (red, discounts) | brand (purple, perks) | cta (yellow) | ok (green) | lav (soft purple) | neutral | dark
      size  sm | md
--}}
@props(['tone' => 'brand', 'size' => 'md'])

@php
    $tones = [
        'sale' => 'bg-sale text-white',
        'brand' => 'bg-brand text-white',
        'cta' => 'bg-cta text-ink',
        'ok' => 'bg-ok-soft text-ok',
        'lav' => 'bg-lav text-ink',
        'neutral' => 'bg-ground text-ink-2 ring-1 ring-inset ring-line',
        'dark' => 'bg-brand-dark text-white',
    ];
    $sizes = [
        'sm' => 'px-2 py-0.5 text-[11px]',
        'md' => 'px-2.5 py-1 text-xs',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1 whitespace-nowrap rounded-full font-bold leading-tight', $tones[$tone] ?? $tones['brand'], $sizes[$size] ?? $sizes['md']]) }}>{{ $slot }}</span>
