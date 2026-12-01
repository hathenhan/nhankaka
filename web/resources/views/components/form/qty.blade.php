{{--
    Quantity stepper (− 1 +) backed by the `qty` Alpine component.

    @props
      name   string   field name (default "quantity")
      value  int      initial quantity
      min    int      default 1
      max    int      default 20 (the cart accepts 1–20)
      label  string   accessible name of the group
    Emits `qty-change` ({ value }) on the root element; other attributes go to the root.
--}}
@props(['name' => 'quantity', 'value' => 1, 'min' => 1, 'max' => 20, 'label' => 'Số lượng'])

<div
    x-data="qty({ value: {{ (int) $value }}, min: {{ (int) $min }}, max: {{ (int) $max }} })"
    role="group"
    aria-label="{{ $label }}"
    {{ $attributes->class('inline-flex h-12 items-stretch overflow-hidden rounded-sm border border-line-2 bg-white') }}
>
    <button type="button" x-on:click="dec()" x-bind:disabled="value <= min" class="grid w-11 place-items-center text-ink transition-colors hover:bg-lav disabled:cursor-not-allowed disabled:text-muted/50 disabled:hover:bg-transparent" aria-label="Giảm số lượng">
        <x-ui.icon name="o-minus" class="size-4" />
    </button>
    <input
        type="number"
        name="{{ $name }}"
        value="{{ (int) $value }}"
        min="{{ (int) $min }}"
        max="{{ (int) $max }}"
        step="1"
        inputmode="numeric"
        x-bind:value="value"
        x-on:change="set($event.target.value); $event.target.value = value"
        aria-label="{{ $label }}"
        class="w-12 border-x border-line bg-transparent text-center text-[15px] font-semibold text-ink [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
    >
    <button type="button" x-on:click="inc()" x-bind:disabled="value >= max" class="grid w-11 place-items-center text-ink transition-colors hover:bg-lav disabled:cursor-not-allowed disabled:text-muted/50 disabled:hover:bg-transparent" aria-label="Tăng số lượng">
        <x-ui.icon name="o-plus" class="size-4" />
    </button>
</div>
