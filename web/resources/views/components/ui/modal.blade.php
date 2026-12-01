{{--
    Dialog of the modal stack: a bottom sheet on phones, a centred card from `sm` up.

    @props
      name   string        unique name; open with $store.modal.open('name') or <button data-modal-open="name">
      title  string|null   heading of the dialog
      size   sm | md | lg  maximum width (default md)
    Slots: default (body), footer (optional action row).

    Focus moves into the dialog, Tab stays inside, Esc and the backdrop close it, and focus returns to
    the opener. Page-specific modals belong in @push('modals').
--}}
@props(['name', 'title' => null, 'size' => 'md'])

@php
    $widths = ['sm' => 'sm:max-w-sm', 'md' => 'sm:max-w-lg', 'lg' => 'sm:max-w-3xl'];
    $titleId = 'modal-'.$name.'-title';
@endphp

<div
    x-data="modal(@js($name))"
    x-show="open"
    x-cloak
    x-on:keydown="onKeydown($event)"
    class="fixed inset-0 z-[60] flex items-end justify-center sm:items-center sm:p-6"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-labelledby="{{ $titleId }}" @else aria-label="Hộp thoại" @endif
    {{ $attributes->only(['id', 'data-modal']) }}
>
    <div class="absolute inset-0 bg-brand-dark/60" x-show="open" x-transition.opacity x-on:click="close()" aria-hidden="true"></div>

    <div
        x-ref="panel"
        x-show="open"
        x-transition:enter="transition duration-200 ease-out"
        x-transition:enter-start="translate-y-6 opacity-0 sm:translate-y-2 sm:scale-95"
        x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100"
        tabindex="-1"
        {{ $attributes->except(['id', 'data-modal'])->class(['relative flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-lg bg-white shadow-pop outline-none sm:rounded-lg', $widths[$size] ?? $widths['md']]) }}
    >
        <div class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            @if ($title)
                <h2 id="{{ $titleId }}" class="text-xl">{{ $title }}</h2>
            @else
                <span></span>
            @endif
            <button type="button" x-on:click="close()" class="-m-2 grid size-11 shrink-0 place-items-center rounded-full text-muted hover:bg-lav hover:text-ink" aria-label="Đóng">
                <x-ui.icon name="o-x-mark" class="size-6" />
            </button>
        </div>

        <div class="overflow-y-auto overscroll-contain px-5 py-5">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex flex-wrap justify-end gap-3 border-t border-line bg-ground px-5 py-4 pb-safe">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
