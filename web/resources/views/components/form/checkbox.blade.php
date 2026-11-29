{{--
    Checkbox with its label on the right.

    @props
      name     string        "agree", or "filters[]" for a group of boxes
      label    string|null   label text (or use the default slot for markup such as links)
      value    string        submitted value (default "1")
      checked  bool          initial state; after a failed submit the old input decides
      hint     string|null   help text under the label
      error    string|null   overrides the message of the error bag
      bag      string        error bag name
    Everything else goes to the <input> (x-model, data-*…); the wrapper takes `wrapper-class`.
--}}
@props(['name', 'label' => null, 'value' => '1', 'checked' => false, 'hint' => null, 'error' => null, 'bag' => 'default'])

@php
    $key = trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name) ?? $name, '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key).'-'.$value);
    $message = $error ?? (isset($errors) ? $errors->getBag($bag)->first($key) : null);

    // An unchecked box is absent from the old input, so the old input as a whole decides once it exists.
    if (app()->bound('session') && session()->hasOldInput()) {
        $old = old($key);
        $checked = is_array($old) ? in_array((string) $value, array_map('strval', $old), true) : ($old !== null && (string) $old === (string) $value);
    }

    $describedBy = trim(($hint ? $id.'-hint ' : '').($message ? $id.'-error' : ''));
@endphp

<div class="{{ $attributes->get('wrapper-class') }}">
    <label for="{{ $id }}" class="flex min-h-11 items-start gap-3 py-2.5 text-[15px] leading-snug text-ink-2">
        <input
            type="checkbox"
            name="{{ $name }}"
            id="{{ $id }}"
            value="{{ $value }}"
            @checked($checked)
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if ($message) aria-invalid="true" @endif
            {{ $attributes->except(['id', 'wrapper-class'])->class('mt-px size-5 shrink-0 rounded-xs border-line-2 accent-brand') }}
        >
        <span>
            {{ $label ?? $slot }}
            @if ($hint)
                <span id="{{ $id }}-hint" class="mt-0.5 block text-[13px] text-muted">{{ $hint }}</span>
            @endif
        </span>
    </label>
    @if ($message)
        <p id="{{ $id }}-error" class="text-[13px] font-medium leading-snug text-sale">{{ $message }}</p>
    @endif
</div>
