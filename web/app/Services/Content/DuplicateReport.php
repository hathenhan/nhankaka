<?php

namespace App\Services\Content;

/**
 * Result of DuplicateChecker::check() for one item.
 */
final readonly class DuplicateReport
{
    public function __construct(
        public int $shingles,
        public int $copied,
        public int $longestRun,
        public string $runText,
    ) {}

    /**
     * Share of the item's 5-word shingles found in the old corpus, in percent (0–100).
     */
    public function containment(): float
    {
        return $this->shingles === 0 ? 0.0 : $this->copied / $this->shingles * 100;
    }

    public function passes(float $maxContainment = 10.0, int $maxRun = 12): bool
    {
        return round($this->containment(), 6) <= $maxContainment && $this->longestRun <= $maxRun;
    }

    /**
     * @return array{shingles: int, copied: int, containment: float, longest_run: int, run_text: string}
     */
    public function toArray(): array
    {
        return [
            'shingles' => $this->shingles,
            'copied' => $this->copied,
            'containment' => round($this->containment(), 1),
            'longest_run' => $this->longestRun,
            'run_text' => $this->runText,
        ];
    }
}
