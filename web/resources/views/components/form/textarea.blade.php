{{--
    Multi-line field with label, hint and validation error.

    @props
      name, label, value, required, hint, error, bag   as <x-form.input>
      rows  int   visible lines (default 4)
    Everything else goes to the <textarea> (placeholder, maxlength, x-model…); the wrapper takes `wrapper-class`.
--}}
@props(['name', 'label' => null, 'value' => null, 'required' => false, 'hint' => null, 'error' => null, 'bag' => 'default', 'rows' => 4])

@php
    $key = trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name) ?? $name, '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key));
    $message = $error ?? (isset($errors) ? $errors->getBag($bag)->first($key) : null);
    $current = old($key, $value);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($message ? $id.'-error' : ''));
@endphp

<div class="{{ $attributes->get('wrapper-class') }}">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-sm font-semibold text-ink">
            {{ $label }}@if ($required)<span class="ml-0.5 text-sale" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <textarea
        name="{{ $name }}"
        id="{{ $id }}"
        rows="{{ (int) $rows }}"
        @required($required)
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if ($message) aria-invalid="true" @endif
        {{ $attributes->except(['id', 'wrapper-class'])->class('block w-full rounded-sm border border-line-2 bg-white px-3.5 py-3 text-[15px] leading-relaxed text-ink transition-colors placeholder:text-muted hover:border-brand/60 focus-visible:border-brand disabled:cursor-not-allowed disabled:bg-ground disabled:text-muted aria-invalid:border-sale aria-invalid:outline-sale') }}
    >{{ is_array($current) ? '' : $current }}</textarea>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-[13px] leading-snug text-muted">{{ $hint }}</p>
    @endif
    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 text-[13px] font-medium leading-snug text-sale">{{ $message }}</p>
    @endif
</div>
