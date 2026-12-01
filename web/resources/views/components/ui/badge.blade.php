{{--
    Small pill label.

    @props
      tone  sale (red, discounts) | brand (purple, perks) | cta (yellow) | ok (green) | lav (soft purple) | neutral | dark
      size  sm | md
--}}
@props(['tone' => 'brand', 'size' => 'md'])

@php
    // Classes in resources/css/app.css (components layer): one short class list per badge.
    $tone = in_array($tone, ['sale', 'brand', 'cta', 'ok', 'lav', 'neutral', 'dark'], true) ? $tone : 'brand';
    $size = $size === 'sm' ? 'sm' : 'md';
@endphp

<span {{ $attributes->class(['badge', 'badge-'.$tone, 'badge-'.$size]) }}>{{ $slot }}</span>
