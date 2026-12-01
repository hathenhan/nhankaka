{{--
    Everything of <head> that depends on the page: title, description, robots, canonical, pagination
    links, Open Graph / Twitter tags, icons and one JSON-LD document.

    @props
      seo     App\Support\Seo\SeoData|null   page metadata; null falls back to the site defaults
      static  bool          true = no database: site defaults from config only, noindex, no JSON-LD (500 / 503)
      title   string|null   title of a static page

    The JSON-LD @graph always holds Organization + WebSite, followed by the page's own nodes.
--}}
@props(['seo' => null, 'static' => false, 'title' => null])

@php
    use App\Support\Seo\Schema;
    use App\Support\Seo\SeoData;
    use App\Support\Settings;
    use App\View\Storefront;

    $jsonLd = null;
    $verification = null;

    if ($static) {
        $siteName = (string) (config('site.defaults.site.name') ?: config('app.name', 'Toshiko'));
        $pageTitle = filled($title) ? $title.' | '.$siteName : $siteName;
    } else {
        $seo = $seo instanceof SeoData ? $seo : SeoData::make();
        $siteName = $seo->getSiteName();
        $pageTitle = $seo->getTitle();
        // Only <title> is shortened to 60 characters; shared links show the whole name.
        $socialTitle = $seo->getSocialTitle();
        $description = $seo->getDescription();
        $canonical = $seo->getCanonical();
        $image = $seo->getImage();

        $graph = array_values(array_filter([Schema::organization(), Schema::website(), ...$seo->getSchema()]));
        $encoded = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $jsonLd = is_string($encoded) ? $encoded : null;

        $verification = Settings::get('seo.google_site_verification');
        $verification = is_string($verification) && trim($verification) !== '' ? trim($verification) : null;
    }

    $nonce = Storefront::nonce();
@endphp

<title>{{ $pageTitle }}</title>
@if ($static)
    <meta name="robots" content="noindex, follow">
@else
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    <meta name="robots" content="{{ $seo->getRobots() }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if ($seo->getPrev())
        <link rel="prev" href="{{ $seo->getPrev() }}">
    @endif
    @if ($seo->getNext())
        <link rel="next" href="{{ $seo->getNext() }}">
    @endif
    <meta property="og:type" content="{{ $seo->getType() }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:title" content="{{ $socialTitle }}">
    @if ($description)
        <meta property="og:description" content="{{ $description }}">
    @endif
    <meta property="og:url" content="{{ $canonical }}">
    @if ($image)
        <meta property="og:image" content="{{ $image }}">
    @endif
    <meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $socialTitle }}">
    @if ($description)
        <meta name="twitter:description" content="{{ $description }}">
    @endif
    @if ($image)
        <meta name="twitter:image" content="{{ $image }}">
    @endif
    @if ($verification)
        <meta name="google-site-verification" content="{{ $verification }}">
    @endif
@endif
<meta name="theme-color" content="#4C2A92">
<meta name="format-detection" content="telephone=no">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="alternate icon" href="/favicon.ico" sizes="any">
@if ($jsonLd)
    <script type="application/ld+json"@if ($nonce) nonce="{{ $nonce }}"@endif>{!! $jsonLd !!}</script>
@endif
