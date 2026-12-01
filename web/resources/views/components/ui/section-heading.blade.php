{{--
    Heading of a page section, with an optional "see all" link on the right.

    @props
      title      string        (or use the default slot for markup)
      subtitle   string|null   one line under the title
      eyebrow    string|null   small label above the title
      level      1–4           heading level (default 2); a page has exactly one h1
      href       string|null   target of the link on the right
      linkLabel  string        default "Xem tất cả"
      align      left | center
--}}
@props(['title' => null, 'subtitle' => null, 'eyebrow' => null, 'level' => 2, 'href' => null, 'linkLabel' => 'Xem tất cả', 'align' => 'left'])

@php
    $tag = 'h'.max(1, min(4, (int) $level));
    $sizes = [
        'h1' => 'text-[1.75rem] sm:text-4xl lg:text-[2.75rem]',
        'h2' => 'text-2xl sm:text-[2rem]',
        'h3' => 'text-xl sm:text-2xl',
        'h4' => 'text-lg',
    ];
    $centered = $align === 'center';
@endphp

<div {{ $attributes->class(['flex gap-x-6 gap-y-2', $centered ? 'flex-col items-center text-center' : 'flex-wrap items-end justify-between']) }}>
    <div class="min-w-0 {{ $centered ? 'max-w-2xl' : '' }}">
        @if ($eyebrow)
            <p class="mb-1.5 text-xs font-bold uppercase tracking-[0.14em] text-brand">{{ $eyebrow }}</p>
        @endif
        <{{ $tag }} class="{{ $sizes[$tag] }}">{{ $title ?? $slot }}</{{ $tag }}>
        @if ($subtitle)
            <p class="mt-2 text-[15px] text-muted sm:text-base">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($href)
        <a href="{{ $href }}" class="group/link inline-flex min-h-11 shrink-0 items-center gap-1 text-[15px] font-semibold text-brand hover:text-ink">
            {{ $linkLabel }}
            <x-ui.icon name="o-arrow-right" class="size-4 transition-transform group-hover/link:translate-x-0.5" />
        </a>
    @endif
</div>
