{{--
    Star rating. Renders nothing without a rating, so a product without reviews shows no stars.

    @props
      value  float      average, 0–5
      count  int|null   number of reviews, shown in brackets
      stars  bool       false (default) = one star + the number, compact for cards; true = five stars
      size   sm | md | lg
--}}
@props(['value' => 0, 'count' => null, 'stars' => false, 'size' => 'md'])

@php
    $value = max(0.0, min(5.0, (float) $value));
    $count = $count === null ? null : (int) $count;
    $text = ['sm' => 'text-xs', 'md' => 'text-sm', 'lg' => 'text-base'][$size] ?? 'text-sm';
    $icon = ['sm' => 'size-3.5', 'md' => 'size-4', 'lg' => 'size-5'][$size] ?? 'size-4';
    $label = number_format($value, 1, ',', '.');
@endphp

@if ($value > 0 && $count !== 0)
    <span {{ $attributes->class(['inline-flex items-center gap-1 leading-none text-ink-2', $text]) }}>
        @if ($stars)
            <span class="relative inline-flex" aria-hidden="true">
                <span class="flex text-line-2">
                    @for ($i = 0; $i < 5; $i++)
                        <x-ui.icon name="m-star" :class="$icon" />
                    @endfor
                </span>
                <span class="absolute inset-y-0 left-0 flex overflow-hidden text-star" style="width: {{ round($value / 5 * 100, 1) }}%">
                    @for ($i = 0; $i < 5; $i++)
                        <x-ui.icon name="m-star" :class="$icon.' shrink-0'" />
                    @endfor
                </span>
            </span>
        @else
            <x-ui.icon name="m-star" :class="$icon.' text-star'" />
        @endif
        <strong class="font-semibold text-ink">{{ $label }}</strong>
        <span class="sr-only">trên 5 sao</span>
        @if ($count !== null)
            <span class="text-muted">({{ number_format($count, 0, ',', '.') }}<span class="sr-only"> đánh giá</span>)</span>
        @endif
    </span>
@endif
