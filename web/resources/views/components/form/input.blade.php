{{--
    Text field with label, hint and validation error.

    @props
      name      string        field name ("phone", "address[line]")
      label     string|null   visible label (pass aria-label when there is none)
      type      string        text | tel | email | number | password | date | search …
      value     mixed         initial value; old input wins after a failed submit (never for passwords)
      required  bool          adds the * mark and the required attribute
      hint      string|null   help text under the field
      error     string|null   overrides the message of the error bag
      bag       string        error bag name (default "default")
    Everything else goes to the <input>: inputmode, autocomplete, placeholder, pattern, min, max, x-model…
    The wrapper takes `wrapper-class`.
--}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'error' => null, 'bag' => 'default'])

@php
    $key = trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name) ?? $name, '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key));
    $message = $error ?? (isset($errors) ? $errors->getBag($bag)->first($key) : null);
    $current = $type === 'password' ? null : old($key, $value);
    $describedBy = trim(($hint ? $id.'-hint ' : '').($message ? $id.'-error' : ''));
@endphp

<div class="{{ $attributes->get('wrapper-class') }}">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-sm font-semibold text-ink">
            {{ $label }}@if ($required)<span class="ml-0.5 text-sale" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <input
        type="{{ $type }}"
        name="{{ $name }}"
        id="{{ $id }}"
        @if ($current !== null && ! is_array($current)) value="{{ $current }}" @endif
        @required($required)
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if ($message) aria-invalid="true" @endif
        {{ $attributes->except(['id', 'wrapper-class'])->class('block min-h-12 w-full rounded-sm border border-line-2 bg-white px-3.5 text-[15px] text-ink transition-colors placeholder:text-muted hover:border-brand/60 focus-visible:border-brand disabled:cursor-not-allowed disabled:bg-ground disabled:text-muted aria-invalid:border-sale aria-invalid:outline-sale') }}
    >
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-[13px] leading-snug text-muted">{{ $hint }}</p>
    @endif
    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 text-[13px] font-medium leading-snug text-sale">{{ $message }}</p>
    @endif
</div>
