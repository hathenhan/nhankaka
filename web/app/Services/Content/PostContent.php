<?php

namespace App\Services\Content;

use Illuminate\Support\Str;

/**
 * Prepares stored (already sanitised) post HTML for display: injects ids on h2 / h3 headings,
 * builds the table of contents from them, lazy-loads images and estimates the reading time.
 * Pure string work (no DOM extension needed, nothing is re-serialised), result is cached with the page.
 */
final class PostContent
{
    /**
     * @return array{html: string, toc: list<array{id: string, text: string, level: int}>}
     */
    public function prepare(?string $html): array
    {
        $html = (string) $html;
        $toc = [];
        $used = [];

        $html = preg_replace_callback(
            '~<h([23])(\s[^>]*)?>(.*?)</h\1>~isu',
            function (array $m) use (&$toc, &$used): string {
                $level = (int) $m[1];
                $attrs = $m[2] ?? '';
                $text = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

                if ($text === '') {
                    return $m[0];
                }

                if (preg_match('/\sid\s*=\s*(["\'])(.*?)\1/is', $attrs, $existing) === 1 && $existing[2] !== '') {
                    $id = $existing[2];
                } else {
                    $base = Str::slug($text) ?: 'muc';
                    $id = $base;

                    for ($i = 2; isset($used[$id]); $i++) {
                        $id = $base.'-'.$i;
                    }

                    $attrs .= ' id="'.e($id).'"';
                }

                $used[$id] = true;
                $toc[] = ['id' => $id, 'text' => $text, 'level' => $level];

                return '<h'.$level.$attrs.'>'.$m[3].'</h'.$level.'>';
            },
            $html,
        ) ?? $html;

        return ['html' => $this->lazyImages($html), 'toc' => $toc];
    }

    /**
     * Minutes to read, at least one (about 220 Vietnamese words per minute).
     */
    public function readingMinutes(?string $html): int
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $words = preg_match_all('/\S+/u', $text);

        return max(1, (int) ceil(($words ?: 0) / 220));
    }

    private function lazyImages(string $html): string
    {
        return preg_replace_callback('~<img\b([^>]*?)(/?)>~i', function (array $m): string {
            $attrs = $m[1];

            if (! preg_match('/\sloading\s*=/i', $attrs)) {
                $attrs .= ' loading="lazy"';
            }

            if (! preg_match('/\sdecoding\s*=/i', $attrs)) {
                $attrs .= ' decoding="async"';
            }

            if (! preg_match('/\salt\s*=/i', $attrs)) {
                $attrs .= ' alt=""';
            }

            return '<img'.$attrs.$m[2].'>';
        }, $html) ?? $html;
    }
}
