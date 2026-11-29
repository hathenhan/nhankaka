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
    $star = 'M10.868 2.884c-.321-.772-1.415-.772-1.736 0l-1.83 4.401-4.753.381c-.833.067-1.171 1.107-.536 1.651l3.62 3.102-1.106 4.637c-.194.813.691 1.456 1.405 1.02L10 15.591l4.069 2.485c.713.436 1.598-.207 1.404-1.02l-1.106-4.637 3.62-3.102c.635-.544.297-1.584-.536-1.65l-4.752-.382-1.831-4.401z';
@endphp

@if ($value > 0 && $count !== 0)
    <span {{ $attributes->class(['inline-flex items-center gap-1 leading-none text-ink-2', $text]) }}>
        @if ($stars)
            <span class="relative inline-flex" aria-hidden="true">
                <span class="flex text-line-2">
                    @for ($i = 0; $i < 5; $i++)
                        <svg class="{{ $icon }}" viewBox="0 0 20 20" fill="currentColor"><path d="{{ $star }}"/></svg>
                    @endfor
                </span>
                <span class="absolute inset-y-0 left-0 flex overflow-hidden text-star" style="width: {{ round($value / 5 * 100, 1) }}%">
                    @for ($i = 0; $i < 5; $i++)
                        <svg class="{{ $icon }} shrink-0" viewBox="0 0 20 20" fill="currentColor"><path d="{{ $star }}"/></svg>
                    @endfor
                </span>
            </span>
        @else
            <svg class="{{ $icon }} text-star" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="{{ $star }}"/></svg>
        @endif
        <strong class="font-semibold text-ink">{{ $label }}</strong>
        <span class="sr-only">trên 5 sao</span>
        @if ($count !== null)
            <span class="text-muted">({{ number_format($count, 0, ',', '.') }}<span class="sr-only"> đánh giá</span>)</span>
        @endif
    </span>
@endif
