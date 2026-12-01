{{--
    Inline message box.

    @props
      type         info | success | warning | error
      title        string|null
      dismissible  bool   adds a close button (Alpine)
    An error is announced at once (role="alert"); the others are polite status messages.
--}}
@props(['type' => 'info', 'title' => null, 'dismissible' => false])

@php
    $styles = [
        'info' => ['border-line-2 bg-lav text-ink', 'heroicon-o-information-circle', 'text-brand'],
        'success' => ['border-ok/25 bg-ok-soft text-ok', 'heroicon-o-check-circle', 'text-ok'],
        'warning' => ['border-cta bg-warn-soft text-ink', 'heroicon-o-exclamation-triangle', 'text-ink'],
        'error' => ['border-sale/25 bg-sale-soft text-sale', 'heroicon-o-x-circle', 'text-sale'],
    ];
    [$box, $icon, $iconColor] = $styles[$type] ?? $styles['info'];
@endphp

<div
    role="{{ $type === 'error' ? 'alert' : 'status' }}"
    @if ($dismissible) x-data="{ shown: true }" x-show="shown" @endif
    {{ $attributes->class(['flex items-start gap-3 rounded-md border px-4 py-3 text-[15px] leading-relaxed', $box]) }}
>
    {{ \App\View\Storefront::icon($icon, 'mt-0.5 size-5 shrink-0 '.$iconColor) }}
    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div class="{{ $type === 'success' || $type === 'error' ? '' : 'text-ink-2' }}">{{ $slot }}</div>
    </div>
    @if ($dismissible)
        <button type="button" x-on:click="shown = false" class="-m-2 grid size-10 shrink-0 place-items-center rounded-full hover:bg-black/5" aria-label="Đóng thông báo">
            <x-ui.icon name="o-x-mark" class="size-5" />
        </button>
    @endif
</div>
