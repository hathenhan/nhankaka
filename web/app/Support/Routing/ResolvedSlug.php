<?php

namespace App\Support\Routing;

use App\Models\Category;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;

/**
 * What a root-level slug ("/{slug}") stands for.
 *
 * - `category`: sale listing of a root category (`model` is the Category)
 * - `rental`:   rental landing of a root category, matched by its `rental_slug`
 * - `page`:     CMS page (`model` is the Page)
 */
final readonly class ResolvedSlug
{
    public const CATEGORY = 'category';

    public const RENTAL = 'rental';

    public const PAGE = 'page';

    public function __construct(
        public string $type,
        public Model $model,
    ) {}

    public function isCategory(): bool
    {
        return $this->type === self::CATEGORY;
    }

    public function isRental(): bool
    {
        return $this->type === self::RENTAL;
    }

    public function isPage(): bool
    {
        return $this->type === self::PAGE;
    }

    /**
     * The root category of a `category` or `rental` result, else null.
     */
    public function category(): ?Category
    {
        return $this->model instanceof Category ? $this->model : null;
    }

    public function page(): ?Page
    {
        return $this->model instanceof Page ? $this->model : null;
    }

    /**
     * Storefront mode of a category result: "sale" or "rental"; null for a page.
     */
    public function mode(): ?string
    {
        return match ($this->type) {
            self::CATEGORY => 'sale',
            self::RENTAL => 'rental',
            default => null,
        };
    }
}
