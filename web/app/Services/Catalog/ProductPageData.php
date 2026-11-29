<?php

namespace App\Services\Catalog;

use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Support\Seo\SeoData;
use Illuminate\Database\Eloquent\Collection;

/**
 * Everything the product page view needs, built by {@see ProductPage::build()}.
 * The view reads only this object (and the relations it already loaded).
 */
final class ProductPageData
{
    /**
     * @param  'sale'|'rental'  $mode  requested page
     * @param  bool  $rentalFirst  the buy box is the rental one (rental page, or a rental-only product)
     * @param  Collection<int, ProductVariant>  $variants  active variants (empty without variants)
     * @param  array<int, PriceQuote>  $variantQuotes  variant id => quote
     * @param  list<array{name: string, url: string|null}>  $breadcrumb
     * @param  list<array{path: string|null, alt: string}>  $images  gallery, primary first
     * @param  array<string, list<array{label: string, value: string}>>  $specGroups  group name ('' = none) => rows
     * @param  list<array{q: string, a: string}>  $faqs
     * @param  Collection<int, Review>  $reviews  first page of approved reviews
     * @param  array<int, int>  $ratingHistogram  stars (5..1) => count
     * @param  Collection<int, ProductQuestion>  $questions  approved top-level questions with `approvedReplies` set
     * @param  array{monthly: int, provider: string, tenor: int, zero_interest: bool}|null  $installment
     * @param  list<string>  $commitments  service lines (shipping, warranty, returns…)
     * @param  Collection<int, Product>  $related
     * @param  Collection<int, Product>  $compatible
     * @param  array<string, mixed>  $tracking  item of the GA4 `view_item` event
     */
    public function __construct(
        public readonly Product $product,
        public readonly string $mode,
        public readonly bool $rentalFirst,
        public readonly PriceQuote $quote,
        public readonly ?ProductVariant $variant,
        public readonly Collection $variants,
        public readonly array $variantQuotes,
        public readonly string $heading,
        public readonly array $breadcrumb,
        public readonly array $images,
        public readonly array $specGroups,
        public readonly int $specCount,
        public readonly array $faqs,
        public readonly Collection $reviews,
        public readonly int $reviewTotal,
        public readonly array $ratingHistogram,
        public readonly Collection $questions,
        public readonly ?array $installment,
        public readonly array $commitments,
        public readonly int $storeCount,
        public readonly Collection $related,
        public readonly Collection $compatible,
        public readonly string $compatibleTitle,
        public readonly array $tracking,
        public readonly SeoData $seo,
        public readonly ?string $videoEmbedUrl = null,
    ) {}

    /**
     * The product can be put in the cart right now (sale box).
     */
    public function canBuy(): bool
    {
        return ! $this->rentalFirst
            && $this->product->allows_sale
            && ! $this->quote->onRequest
            && $this->quote->price > 0
            && ! $this->isOutOfStock();
    }

    public function isOutOfStock(): bool
    {
        return $this->product->stock_status === StockStatus::OutOfStock;
    }

    public function hasReviews(): bool
    {
        return $this->reviewTotal > 0;
    }

    public function hasMoreReviews(): bool
    {
        return $this->reviews->count() < $this->reviewTotal;
    }

    public function canonical(): string
    {
        return $this->rentalFirst ? ($this->product->rental_url ?? $this->product->url) : $this->product->url;
    }
}
