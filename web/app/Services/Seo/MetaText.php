<?php

namespace App\Services\Seo;

/**
 * Fallback title and description of a page, produced by {@see MetaDefaults}.
 * The title has no site suffix: `SeoData::title()` appends " | {site}" and
 * {@see MetaDefaults::titleBudget()} reserves room for it.
 */
final readonly class MetaText
{
    public function __construct(
        public string $title,
        public string $description,
    ) {}
}
