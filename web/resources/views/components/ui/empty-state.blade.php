{{--
    Placeholder for an empty list (no products, empty cart, no orders).

    @props
      title  string
      icon   string   blade-icons name (default heroicon-o-inbox)
    Slots: default (description), action (buttons).
--}}
@props(['title', 'icon' => 'heroicon-o-inbox'])

<div {{ $attributes->class('flex flex-col items-center rounded-lg border border-dashed border-line-2 bg-ground px-6 py-12 text-center') }}>
    <span class="grid size-16 place-items-center rounded-full bg-lav text-brand">
        {{ \App\View\Storefront::icon($icon, 'size-8', 'heroicon-o-inbox') }}
    </span>
    <p class="mt-4 font-display text-xl font-bold text-ink">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <div class="mt-2 max-w-md text-[15px] text-muted">{{ $slot }}</div>
    @endif
    @isset($action)
        <div class="mt-6 flex flex-wrap justify-center gap-3">{{ $action }}</div>
    @endisset
</div>
