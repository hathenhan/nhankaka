{{--
    Button or link that looks like one.

    @props
      variant   primary | cta | outline | ghost | danger   (cta = yellow with dark ink: the main purchase action)
      size      sm (44px) | md (48px) | lg (52px) | xl (56px)
      href      string|null   renders <a href> when given, else <button>
      type      button | submit | reset   (button only; default button)
      loading   bool          shows the spinner and blocks the control
      disabled  bool
      block     bool          full width
      icon      string|null   blade-icons name shown before the label, e.g. "heroicon-o-phone"

    Alpine can drive the loading state: <x-ui.button type="submit" x-bind:aria-busy="loading" x-bind:disabled="loading">.
    Other attributes (id, data-*, x-on:*, target…) are passed to the element.
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'loading' => false,
    'disabled' => false,
    'block' => false,
    'icon' => null,
])

@php
    $variants = [
        'primary' => 'bg-brand text-white hover:bg-brand-hover active:bg-brand-dark',
        'cta' => 'bg-cta text-ink hover:bg-cta-hover active:bg-cta-hover shadow-[inset_0_-2px_0_rgb(0_0_0/0.08)]',
        'outline' => 'border border-line-2 bg-white text-ink hover:border-brand hover:bg-lav',
        'ghost' => 'text-brand hover:bg-lav',
        'danger' => 'bg-sale text-white hover:brightness-90 active:brightness-75',
    ];
    $sizes = [
        'sm' => 'min-h-11 gap-1.5 rounded-sm px-3.5 text-sm',
        'md' => 'min-h-12 gap-2 rounded-sm px-5 text-[15px]',
        'lg' => 'min-h-13 gap-2 rounded-md px-6 text-base',
        'xl' => 'min-h-14 gap-2.5 rounded-md px-7 text-[17px]',
    ];
    $iconSizes = ['sm' => 'size-4.5', 'md' => 'size-5', 'lg' => 'size-5', 'xl' => 'size-6'];

    $size = array_key_exists($size, $sizes) ? $size : 'md';
    $blocked = $loading || $disabled;

    $classes = implode(' ', [
        'group/btn relative inline-flex select-none items-center justify-center text-center font-semibold leading-tight',
        'transition-[background-color,border-color,color,filter] duration-150',
        'disabled:cursor-not-allowed disabled:opacity-60 aria-disabled:pointer-events-none aria-disabled:opacity-60 aria-busy:pointer-events-none',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size],
        $block ? 'w-full' : '',
    ]);
@endphp

@if ($href !== null)
    <a
        href="{{ $blocked ? '#' : $href }}"
        @if ($blocked) aria-disabled="true" tabindex="-1" @endif
        @if ($loading) aria-busy="true" @endif
        {{ $attributes->class($classes) }}
    >
@else
    <button
        type="{{ $type }}"
        @disabled($blocked)
        @if ($loading) aria-busy="true" @endif
        {{ $attributes->class($classes) }}
    >
@endif
    <svg class="absolute hidden {{ $iconSizes[$size] }} animate-spin group-aria-busy/btn:block" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity="0.25"/>
        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
    </svg>
    <span class="contents group-aria-busy/btn:invisible">
        @if ($icon)
            {{ \App\View\Storefront::icon($icon, $iconSizes[$size].' shrink-0', 'heroicon-o-chevron-right') }}
        @endif
        {{ $slot }}
    </span>
@if ($href !== null)
    </a>
@else
    </button>
@endif
