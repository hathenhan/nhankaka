{{--
    Responsive image.

    @props
      src            string|null  stored image path in any of the three forms of App\Support\Media\ImageUrl
                                  (absolute URL, "/static/file", or a path on the public disk); null → placeholder
      alt            string       alternative text ('' for a decorative image)
      width, height  int          REQUIRED intrinsic box (reserves the space: no layout shift)
      sizes          string|null  `sizes` attribute; default "(max-width: {width}px) 100vw, {width}px"
      loading        lazy|eager   default lazy
      fetchpriority  high|low|null  "high" for the LCP image (implies eager loading)
      widths         list<int>|null  srcset widths; default: the steps up to about twice the display width

    Paths on the public disk get `src` + `srcset` through /img/{width}/…; absolute and static paths are
    printed unchanged without srcset. Any other attribute (class, id, data-*) lands on the <img>.
--}}
@props([
    'src' => null,
    'alt' => '',
    'width',
    'height',
    'sizes' => null,
    'loading' => 'lazy',
    'fetchpriority' => null,
    'widths' => null,
])

@php
    use App\Support\Media\ImageUrl;

    $width = max(1, (int) $width);
    $height = max(1, (int) $height);
    $src = is_string($src) ? $src : null;
    $resizable = ImageUrl::isResizable($src);

    $srcset = '';

    if ($resizable) {
        $steps = is_array($widths) && $widths !== []
            ? $widths
            : array_values(array_filter(ImageUrl::SRCSET_WIDTHS, static fn (int $step): bool => $step <= $width * 2));

        $steps[] = ImageUrl::snap($width);
        $steps[] = ImageUrl::snap($width * 2);

        $srcset = ImageUrl::srcset($src, array_values(array_unique($steps)));
    }

    $eager = $loading === 'eager' || $fetchpriority === 'high';

    // The LCP image on another host (an image not yet copied from the old site): open that
    // connection while the CSS is still loading.
    $preconnect = null;

    if ($fetchpriority === 'high' && $src !== null && preg_match('#^(https?:)?//([^/]+)#i', $src, $origin) === 1 && strcasecmp($origin[2], request()->getHttpHost()) !== 0) {
        $preconnect = ($origin[1] ?: 'https:').'//'.$origin[2];
    }
@endphp
@if ($preconnect)
    @pushOnce('head', 'preconnect:'.$preconnect)
        <link rel="preconnect" href="{{ $preconnect }}">
    @endPushOnce
@endif

{{-- One line: this tag is printed for every card and thumbnail. --}}
<img src="{{ ImageUrl::for($src, $width) }}" @if ($srcset !== '') srcset="{{ $srcset }}" sizes="{{ $sizes ?? "(max-width: {$width}px) 100vw, {$width}px" }}" @endif alt="{{ $alt }}" width="{{ $width }}" height="{{ $height }}" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" @if ($fetchpriority) fetchpriority="{{ $fetchpriority }}" @endif data-fallback="{{ ImageUrl::placeholder() }}" {{ $attributes }}>
