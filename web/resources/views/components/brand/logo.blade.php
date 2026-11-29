{{--
    Toshiko logo: the uploaded one (setting site.logo_path) or the built-in SVG wordmark.

    @props
      site     array|null   result of App\View\Storefront::site(); only `name` and `logo_url` are read
      variant  color|white  white for dark surfaces (footer)
    The size comes from the class on the root element (default h-8); the width follows.
--}}
@props(['site' => null, 'variant' => 'color'])

@php
    $name = $site['name'] ?? config('app.name', 'Toshiko');
    $logoUrl = $site['logo_url'] ?? null;
@endphp

@if ($logoUrl && $variant === 'color')
    <img src="{{ $logoUrl }}" alt="{{ $name }}" width="200" height="32" decoding="async" {{ $attributes->class('h-8 w-auto') }}>
@else
    <svg viewBox="0 0 200 32" role="img" aria-label="{{ $name }}" xmlns="http://www.w3.org/2000/svg" {{ $attributes->class(['h-8 w-auto', 'text-brand' => $variant === 'color', 'text-white' => $variant !== 'color']) }}>
        <path fill="#F7941D" d="M15 21l5.5 5.5L15 32l-5.5-5.5z"/>
        <path fill="#FFC629" d="M15 0q2.2 10.8 13 13-10.8 2.2-13 13-2.2-10.8-13-13 10.8-2.2 13-13z"/>
        <g fill="none" stroke="currentColor" stroke-width="6.5">
            <path d="M38 8.25h20M48 8v19"/>
            <ellipse cx="74" cy="16" rx="8.75" ry="7.75"/>
            <path d="M109.5 8.25H98a3.875 3.875 0 000 7.75h4.5a3.875 3.875 0 010 7.75H90.5"/>
            <path d="M117.25 5v22M130.75 5v22M117 16h14"/>
            <path d="M142.25 5v22"/>
            <ellipse cx="187" cy="16" rx="8.75" ry="7.75"/>
        </g>
        <path fill="currentColor" d="M150 5h6.5v22H150zM164 5h9.2l-16.7 16.7v-9.2zM159.5 18.7l4.7-4.7 8.6 13H165z"/>
    </svg>
@endif
