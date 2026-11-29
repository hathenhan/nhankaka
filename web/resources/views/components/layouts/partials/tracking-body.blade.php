{{--
    <noscript> fallbacks of GTM and the Meta Pixel plus the raw `tracking.body_html` snippet
    (printed as stored: only administrators can set it). First thing inside <body>.

    @props
      tracking  array   App\View\Storefront::tracking()
--}}
@props(['tracking'])

@if ($tracking['gtm'])
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $tracking['gtm'] }}" height="0" width="0" style="display:none;visibility:hidden" title="Google Tag Manager"></iframe></noscript>
@endif
@if ($tracking['meta'])
    <noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id={{ $tracking['meta'] }}&amp;ev=PageView&amp;noscript=1"></noscript>
@endif
@if ($tracking['body_html'])
    {!! $tracking['body_html'] !!}
@endif
