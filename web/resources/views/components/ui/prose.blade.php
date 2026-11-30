{{--
    Wrapper for CMS HTML (product description, post, page, category copy): typography for headings,
    lists, tables, images and links comes from `.prose-content` in resources/css/app.css.

    @props
      html  string|null   trusted HTML from the admin panel, printed as it is; or use the default slot
--}}
@props(['html' => null])

@php
    // CMS images sit below the fold and often come from another host: load them lazily, decode off
    // the main thread, serve files of the public disk resized, and swap a broken image for the
    // placeholder (shop.js, data-fallback).
    if (is_string($html) && stripos($html, '<img') !== false) {
        $placeholder = \App\Support\Media\ImageUrl::placeholder();
        $html = preg_replace_callback('/<img\b([^>]*?)(\s*\/?)>/i', static function (array $match) use ($placeholder): string {
            $attributes = $match[1];

            // A file of the public disk ("/storage/…") is served resized as WebP, like <x-img>.
            if (preg_match('/\ssrc\s*=\s*"\/storage\/([^"]+)"/i', $attributes, $src) === 1 && preg_match('/\ssrcset\s*=/i', $attributes) !== 1) {
                $path = rawurldecode(html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if (\App\Support\Media\ImageUrl::isResizable($path)) {
                    $attributes = str_replace($src[0], ' src="'.e(\App\Support\Media\ImageUrl::for($path, 800)).'"', $attributes)
                        .' srcset="'.e(\App\Support\Media\ImageUrl::srcset($path, [480, 640, 800, 1080, 1320])).'"'
                        .' sizes="(min-width: 840px) 800px, 100vw"';
                }
            }

            foreach (['loading' => 'lazy', 'decoding' => 'async', 'data-fallback' => $placeholder] as $name => $value) {
                if (preg_match('/\s'.preg_quote($name, '/').'\s*=/i', $attributes) !== 1) {
                    $attributes .= ' '.$name.'="'.e($value).'"';
                }
            }

            return '<img'.$attributes.$match[2].'>';
        }, $html) ?? $html;
    }
@endphp

<div {{ $attributes->class('prose-content') }}>
    @if ($html !== null)
        {!! $html !!}
    @else
        {{ $slot }}
    @endif
</div>
