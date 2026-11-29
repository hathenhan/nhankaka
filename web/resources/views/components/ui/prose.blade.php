{{--
    Wrapper for CMS HTML (product description, post, page, category copy): typography for headings,
    lists, tables, images and links comes from `.prose-content` in resources/css/app.css.

    @props
      html  string|null   trusted HTML from the admin panel, printed as it is; or use the default slot
--}}
@props(['html' => null])

<div {{ $attributes->class('prose-content') }}>
    @if ($html !== null)
        {!! $html !!}
    @else
        {{ $slot }}
    @endif
</div>
