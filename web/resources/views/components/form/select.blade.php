{{--
    Select box with label, hint and validation error.

    @props
      name, label, value, required, hint, error, bag   as <x-form.input>
      options      array         value => label, or group label => [value => label] for <optgroup>
                                 (App\Support\Provinces::options() / groupedOptions() fit as they are)
      placeholder  string|null   first, empty option ("Chọn tỉnh / thành phố")
    Everything else goes to the <select> (autocomplete, x-model…); the wrapper takes `wrapper-class`.
    Options can also be given in the default slot.
--}}
@props(['name', 'label' => null, 'value' => null, 'options' => [], 'placeholder' => null, 'required' => false, 'hint' => null, 'error' => null, 'bag' => 'default'])

@php
    $key = trim(preg_replace('/\[([^\]]*)\]/', '.$1', $name) ?? $name, '.');
    $id = $attributes->get('id') ?? 'f-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $key));
    $message = $error ?? (isset($errors) ? $errors->getBag($bag)->first($key) : null);
    $current = old($key, $value);
    $current = $current instanceof \BackedEnum ? $current->value : $current;
    $selected = static fn (mixed $option): bool => ! is_array($current) && $current !== null && (string) $current === (string) $option;
    $describedBy = trim(($hint ? $id.'-hint ' : '').($message ? $id.'-error' : ''));
@endphp

<div class="{{ $attributes->get('wrapper-class') }}">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-sm font-semibold text-ink">
            {{ $label }}@if ($required)<span class="ml-0.5 text-sale" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div class="relative">
        <select
            name="{{ $name }}"
            id="{{ $id }}"
            @required($required)
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if ($message) aria-invalid="true" @endif
            {{ $attributes->except(['id', 'wrapper-class'])->class('block min-h-12 w-full appearance-none rounded-sm border border-line-2 bg-white py-2 pl-3.5 pr-10 text-[15px] text-ink transition-colors hover:border-brand/60 focus-visible:border-brand disabled:cursor-not-allowed disabled:bg-ground disabled:text-muted aria-invalid:border-sale aria-invalid:outline-sale') }}
        >
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $optionValue => $optionLabel)
                @if (is_array($optionLabel))
                    <optgroup label="{{ $optionValue }}">
                        @foreach ($optionLabel as $groupValue => $groupLabel)
                            <option value="{{ $groupValue }}" @selected($selected($groupValue))>{{ $groupLabel }}</option>
                        @endforeach
                    </optgroup>
                @else
                    <option value="{{ $optionValue }}" @selected($selected($optionValue))>{{ $optionLabel }}</option>
                @endif
            @endforeach
            {{ $slot }}
        </select>
        <x-ui.icon name="o-chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
    </div>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-[13px] leading-snug text-muted">{{ $hint }}</p>
    @endif
    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 text-[13px] font-medium leading-snug text-sale">{{ $message }}</p>
    @endif
</div>
