{{--
    Responsive grid of product cards: 2 columns on phones, 3 on tablets, `cols` on desktop.

    @props
      products  iterable<App\Models\Product>|null   rendered as <x-product.card>; or put the cards in the default slot
      mode      sale | rental                        passed to every card
      cols      3 | 4 | 5                            desktop columns (default 4; 3 next to a filter sidebar)
      eager     int                                  number of leading cards whose image loads eagerly (above the fold);
                                                     the first of them gets fetchpriority="high"
      heading   h2 | h3 | h4 | p                     tag of the product names
--}}
@props(['products' => null, 'mode' => 'sale', 'cols' => 4, 'eager' => 0, 'heading' => 'h3'])

@php
    $columns = [3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-4 xl:grid-cols-5'][(int) $cols] ?? 'lg:grid-cols-4';
@endphp

<div {{ $attributes->class(['grid grid-cols-2 gap-3 md:grid-cols-3 lg:gap-5', $columns]) }}>
    @if ($products !== null)
        @foreach ($products as $product)
            <x-product.card
                :product="$product"
                :mode="$mode"
                :heading="$heading"
                :loading="$loop->index < $eager ? 'eager' : 'lazy'"
                :fetchpriority="$eager > 0 && $loop->first ? 'high' : null"
            />
        @endforeach
    @endif
    {{ $slot }}
</div>
