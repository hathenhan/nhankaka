<?php

namespace App\Services\Seo\Audit;

/**
 * Findings of the audit for one URL.
 */
final class PageReport
{
    public int $status = 0;

    /** Why the page was not inspected (module not built yet); null when it was. */
    public ?string $skipped = null;

    public int $bytes = 0;

    public ?string $title = null;

    public ?string $description = null;

    public int $h1Count = 0;

    public ?string $canonical = null;

    public ?string $robots = null;

    public int $jsonLdBlocks = 0;

    /** @var list<string> */
    public array $schemaTypes = [];

    public int $imagesWithoutAlt = 0;

    public int $imagesWithoutSize = 0;

    /** @var list<string> */
    public array $brokenLinks = [];

    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> */
    public array $warnings = [];

    public function __construct(
        public readonly string $url,
        public readonly string $kind,
    ) {}

    public function error(string $message): void
    {
        $this->errors[] = $message;
    }

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    public function isSkipped(): bool
    {
        return $this->skipped !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'kind' => $this->kind,
            'status' => $this->status,
            'skipped' => $this->skipped,
            'bytes' => $this->bytes,
            'title' => $this->title,
            'title_length' => $this->title === null ? 0 : mb_strlen($this->title),
            'description' => $this->description,
            'description_length' => $this->description === null ? 0 : mb_strlen($this->description),
            'h1_count' => $this->h1Count,
            'canonical' => $this->canonical,
            'robots' => $this->robots,
            'json_ld_blocks' => $this->jsonLdBlocks,
            'schema_types' => $this->schemaTypes,
            'images_without_alt' => $this->imagesWithoutAlt,
            'images_without_size' => $this->imagesWithoutSize,
            'broken_links' => $this->brokenLinks,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
        ];
    }
}
