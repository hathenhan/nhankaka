{{--
    Radio button with its label on the right. Group several with the same `name` inside a
    <fieldset> with a <legend>.

    @props
      name     string
      value    string        submitted value
      label    string|null   label text (or use the default slot)
      checked  bool          initial state; after a failed submit the old input decides
      hint     string|null   help text under the label
      card     bool          bordered, fully clickable card (payment methods, rental plans)
    Everything else goes to the <input> (x-model, required…); the wrapper takes `wrapper-class`.
    The error of the group is shown once, by the page: <x-ui.alert type="error"> or @error.
--}}
@props(['name', 'value', 'label' => null, 'checked' => false, 'hint' => null, 'card' => false])

@php
    $key = trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name) ?? $name, '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key).'-'.$value);

    if (app()->bound('session') && session()->hasOldInput($key)) {
        $checked = (string) old($key) === (string) $value;
    }
@endphp

<label
    for="{{ $id }}"
    class="{{ $attributes->get('wrapper-class') }} flex min-h-11 items-start gap-3 text-[15px] leading-snug text-ink-2 {{ $card ? 'rounded-md border border-line-2 bg-white p-4 transition-colors hover:border-brand/60 has-checked:border-brand has-checked:bg-lav has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand' : 'py-2.5' }}"
>
    <input
        type="radio"
        name="{{ $name }}"
        id="{{ $id }}"
        value="{{ $value }}"
        @checked($checked)
        @if ($hint) aria-describedby="{{ $id }}-hint" @endif
        {{ $attributes->except(['id', 'wrapper-class'])->class('mt-px size-5 shrink-0 accent-brand') }}
    >
    <span class="min-w-0 flex-1">
        <span class="{{ $card ? 'font-semibold text-ink' : '' }}">{{ $label ?? $slot }}</span>
        @if ($hint)
            <span id="{{ $id }}-hint" class="mt-0.5 block text-[13px] text-muted">{{ $hint }}</span>
        @endif
        @if ($label !== null && $slot->isNotEmpty())
            <span class="mt-2 block">{{ $slot }}</span>
        @endif
    </span>
</label>
