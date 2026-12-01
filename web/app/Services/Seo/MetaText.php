<?php

namespace App\Services\Seo;

/**
 * Fallback title and description of a page, produced by {@see MetaDefaults}.
 * The title has no site suffix: `SeoData::title()` appends " | {site}" when it fits
 * ({@see MetaDefaults::titleBudget()}). A title longer than the limit is a full product or
 * post name: `SeoData` shortens the `<title>` and keeps it whole for og:title.
 */
final readonly class MetaText
{
    public function __construct(
        public string $title,
        public string $description,
    ) {}
}
