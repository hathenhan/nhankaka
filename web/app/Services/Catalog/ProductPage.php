<?php

namespace App\Services\Catalog;

use App\Enums\NavGroup;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Store;
use App\Services\Seo\MetaDefaults;
use App\Support\Cache\PageCacheVersion;
use App\Support\Media\ImageUrl;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Seo\TitleText;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the data of the product page (sale and rental mode) in a bounded
 * number of queries: one eager load per relation the page shows, the rails
 * through {@see RelatedProducts}, nothing loaded lazily by the view.
 *
 * Nothing here depends on the visitor, so the rendered page can be cached.
 */
class ProductPage
{
    public const REVIEWS_PER_PAGE = 5;

    public const QUESTIONS_LIMIT = 20;

    public const SPECS_VISIBLE = 10;

    public function __construct(
        private readonly Pricing $pricing,
        private readonly RelatedProducts $relatedProducts,
    ) {}

    /**
     * @param  'sale'|'rental'  $mode
     */
    public function build(Product $product, string $mode): ProductPageData
    {
        $mode = $mode === 'rental' ? 'rental' : 'sale';

        $product->loadMissing('category.parent');
        $this->loadRelations($product);

        $rentalFirst = $product->is_rentable && ($mode === 'rental' || ! $product->allows_sale);

        // The rails also load the flash-sale item of this product (one query for all).
        $rails = $this->relatedProducts->for($product, $rentalFirst ? 'rental' : 'sale');

        /** @var Collection<int, ProductVariant> $variants */
        $variants = $product->activeVariants;
        $variant = $variants->firstWhere('is_default', true) ?? $variants->first();
        $variantQuotes = [];

        foreach ($variants as $item) {
            $variantQuotes[$item->getKey()] = $this->pricing->quote($product, $item);
        }

        $quote = $variant !== null ? $variantQuotes[$variant->getKey()] : $this->pricing->quote($product);

        [$reviews, $histogram, $reviewTotal] = $this->reviews($product);
        $product->setRelation('approvedReviews', $reviews);

        $root = $product->rootCategory();
        $heading = $rentalFirst
            ? TitleText::rental($product->name, 'Cho thuê', $root !== null ? [Str::before((string) $root->name, ' ')] : [])
            : $product->name;
        $breadcrumb = $this->breadcrumb($product, $root, $rentalFirst, $heading);
        $faqs = $this->faqs($product);

        $data = new ProductPageData(
            product: $product,
            mode: $mode,
            rentalFirst: $rentalFirst,
            quote: $quote,
            variant: $variant,
            variants: $variants,
            variantQuotes: $variantQuotes,
            heading: $heading,
            breadcrumb: $breadcrumb,
            images: $this->images($product),
            specGroups: $this->specGroups($product),
            specCount: $product->specs->count(),
            faqs: $faqs,
            reviews: $reviews,
            reviewTotal: $reviewTotal,
            ratingHistogram: $histogram,
            questions: $this->questions($product),
            installment: $rentalFirst ? null : $this->installment($product, $quote),
            commitments: $this->commitments($product, $rentalFirst),
            storeCount: $this->storeCount(),
            related: $rails['related'],
            compatible: $rails['compatible'],
            compatibleTitle: $this->compatibleTitle($rails['compatible']),
            tracking: $this->trackingItem($product, $root, $quote, $variant),
            seo: SeoData::make(),
            videoEmbedUrl: self::videoEmbedUrl($product->video_url),
        );

        $this->fillSeo($data, $root);

        return $data;
    }

    /**
     * One page of approved reviews for the "Xem thêm đánh giá" button.
     *
     * @return Collection<int, Review>
     */
    public function reviewsPage(Product $product, int $page): Collection
    {
        return $product->approvedReviews()
            ->forPage(max(1, $page), self::REVIEWS_PER_PAGE)
            ->get();
    }

    /**
     * YouTube links (watch, youtu.be, embed, shorts) become a privacy-enhanced
     * embed URL that autoplays once the visitor asked for it; other https URLs
     * are used as they are; anything else gives null (no video slide).
     */
    public static function videoEmbedUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || ! preg_match('~^https://~i', $url)) {
            return null;
        }

        if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:.*&)?v=|shorts/|v/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~', $url, $match)) {
            return 'https://www.youtube-nocookie.com/embed/'.$match[1].'?autoplay=1&rel=0&playsinline=1';
        }

        return $url;
    }

    // -----------------------------------------------------------------

    private function loadRelations(Product $product): void
    {
        $relations = ['images', 'activeVariants', 'specs', 'faqs'];

        if ($product->brand_id !== null) {
            $relations[] = 'brand';
        } else {
            $product->setRelation('brand', null);
        }

        if ($product->allows_rental) {
            $relations[] = 'activeRentalPlans';
        } else {
            $product->setRelation('activeRentalPlans', new Collection);
        }

        $product->loadMissing($relations);

        // The cheapest plan comes from the plans in hand (is_rentable, meta texts).
        $product->setRelation('minRentalPlan', $product->activeRentalPlans
            ->sortBy([['price_per_unit', 'asc'], ['id', 'asc']])
            ->first());
    }

    /**
     * @return array{0: Collection<int, Review>, 1: array<int, int>, 2: int}
     */
    private function reviews(Product $product): array
    {
        $histogram = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

        // The counter is kept by the Review model: no review, no query.
        if ($product->rating_count <= 0) {
            return [new Collection, $histogram, 0];
        }

        $reviews = $this->reviewsPage($product, 1);

        if ($reviews->count() < self::REVIEWS_PER_PAGE) {
            // The first page holds every approved review: count them here.
            foreach ($reviews as $review) {
                $histogram[max(1, min(5, (int) $review->rating))]++;
            }
        } else {
            $counts = $product->reviews()
                ->where('is_approved', true)
                ->toBase()
                ->selectRaw('rating, count(*) as aggregate')
                ->groupBy('rating')
                ->pluck('aggregate', 'rating');

            foreach ($counts as $rating => $count) {
                $histogram[max(1, min(5, (int) $rating))] += (int) $count;
            }
        }

        $total = array_sum($histogram);

        return [$reviews, $histogram, $total];
    }

    /**
     * Approved questions with their approved answers, in one query.
     *
     * @return Collection<int, ProductQuestion>
     */
    private function questions(Product $product): Collection
    {
        $rows = $product->questions()
            ->where('is_approved', true)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(300)
            ->get();

        $replies = $rows->whereNotNull('parent_id')->groupBy('parent_id');

        return $rows->whereNull('parent_id')
            ->sortByDesc(static fn (ProductQuestion $question): string => $question->created_at?->format('YmdHis').str_pad((string) $question->getKey(), 12, '0', STR_PAD_LEFT))
            ->take(self::QUESTIONS_LIMIT)
            ->each(static function (ProductQuestion $question) use ($replies): void {
                $question->setRelation('approvedReplies', new Collection(($replies[$question->getKey()] ?? collect())->values()->all()));
            })
            ->values();
    }

    /**
     * @return list<array{path: string|null, alt: string}>
     */
    private function images(Product $product): array
    {
        $images = [];

        foreach ($product->images as $index => $image) {
            $images[] = [
                'path' => $image->path,
                'alt' => filled($image->alt) ? (string) $image->alt : ($index === 0 ? $product->name : $product->name.' – ảnh '.($index + 1)),
            ];
        }

        if ($images === []) {
            $images[] = ['path' => null, 'alt' => $product->name];
        }

        return $images;
    }

    /**
     * @return array<string, list<array{label: string, value: string}>>
     */
    private function specGroups(Product $product): array
    {
        $groups = [];

        foreach ($product->specs as $spec) {
            if (blank($spec->label) || blank($spec->value)) {
                continue;
            }

            $groups[trim((string) $spec->group_name)][] = ['label' => (string) $spec->label, 'value' => (string) $spec->value];
        }

        return $groups;
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    private function faqs(Product $product): array
    {
        $faqs = [];

        foreach ($product->faqs as $faq) {
            if (filled($faq->question) && filled($faq->answer)) {
                $faqs[] = ['q' => (string) $faq->question, 'a' => (string) $faq->answer];
            }
        }

        return $faqs;
    }

    /**
     * Cheapest monthly amount among the instalment plans the price qualifies for.
     * 0 %-interest plans are preferred, so "Trả góp 0%" never advertises a plan with interest.
     *
     * @return array{monthly: int, provider: string, tenor: int, zero_interest: bool}|null
     */
    private function installment(Product $product, PriceQuote $quote): ?array
    {
        if (! $product->installment_available || ! $product->allows_sale || $quote->onRequest || $quote->price <= 0) {
            return null;
        }

        // The active plans change rarely: cached for a few minutes with the page-cache version.
        $plans = $this->installmentPlans()->filter(static fn (InstallmentPlan $plan): bool => $plan->isEligibleFor($quote->price));

        if ($plans->isEmpty()) {
            return null;
        }

        $zero = $plans->filter(static fn (InstallmentPlan $plan): bool => $plan->isZeroInterest());
        $candidates = $zero->isNotEmpty() ? $zero : $plans;
        $best = null;

        foreach ($candidates as $plan) {
            $monthly = $plan->monthlyPayment($quote->price, $plan->minDownPayment($quote->price));

            if ($best === null || $monthly < $best['monthly']) {
                $best = [
                    'monthly' => $monthly,
                    'provider' => (string) $plan->provider,
                    'tenor' => (int) $plan->tenor_months,
                    'zero_interest' => $plan->isZeroInterest(),
                ];
            }
        }

        return $best;
    }

    /**
     * @return Collection<int, InstallmentPlan>
     */
    private function installmentPlans(): Collection
    {
        // Plain rows: the cache store does not unserialize objects (cache.serializable_classes).
        $load = static fn (): array => InstallmentPlan::query()->active()->ordered()->toBase()->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        try {
            $rows = Cache::remember('catalog:installment-plans:'.PageCacheVersion::current(), now()->addMinutes(10), $load);
        } catch (Throwable) {
            $rows = $load();
        }

        return InstallmentPlan::hydrate(is_array($rows) ? $rows : $load());
    }

    /**
     * @return list<string>
     */
    private function commitments(Product $product, bool $rentalFirst): array
    {
        $category = $product->category;
        $industrial = $product->rootCategory()?->nav_group === NavGroup::Industrial;
        $lines = [];

        if ($rentalFirst) {
            $lines[] = 'Giao, lắp đặt và hướng dẫn vận hành tận nơi';
            $lines[] = 'Bảo trì, sửa chữa miễn phí trong suốt thời gian thuê';
            $lines[] = 'Đặt cọc được hoàn lại khi trả thiết bị nguyên vẹn';
        } else {
            $lines[] = $category?->free_shipping
                ? 'Giao hàng và lắp đặt tận nhà miễn phí trên cả nước'
                : 'Giao hàng toàn quốc, phí vận chuyển báo khi xác nhận đơn';

            if (filled($product->warranty_text)) {
                $lines[] = (string) $product->warranty_text;
            }

            $days = (int) Settings::get('policy.return_days', 15);

            if ($days > 0) {
                $lines[] = $industrial
                    ? "Đổi mới trong {$days} ngày nếu lỗi do nhà sản xuất"
                    : "Đổi sản phẩm mới nếu lỗi nhà sản xuất trong {$days} ngày đầu";
            }
        }

        $lines[] = $industrial ? 'Khảo sát, tư vấn cấu hình miễn phí' : 'Hàng chính hãng, xuất hóa đơn VAT';

        return array_values(array_unique($lines));
    }

    /**
     * Number of active showrooms and dealers, cached with the page-cache version.
     */
    private function storeCount(): int
    {
        try {
            return (int) Cache::remember(
                'catalog:store-count:'.PageCacheVersion::current(),
                now()->addDay(),
                static fn (): int => Store::query()->active()->count(),
            );
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  list<array{name: string, url: string|null}>  $breadcrumb
     */
    private function breadcrumb(Product $product, ?Category $root, bool $rentalFirst, string $heading): array
    {
        $items = [['name' => 'Trang chủ', 'url' => '/']];

        if ($root !== null && $rentalFirst && $root->rental_url !== null) {
            $items[] = ['name' => (string) ($root->rental_name ?: 'Thuê '.mb_strtolower((string) $root->name)), 'url' => $root->rental_url];
        } elseif ($root !== null) {
            $items[] = ['name' => (string) $root->name, 'url' => $root->url];

            $category = $product->category;

            if ($category !== null && ! $category->isRoot()) {
                $items[] = ['name' => (string) $category->name, 'url' => $category->url];
            }
        }

        $items[] = ['name' => $heading, 'url' => null];

        return $items;
    }

    /**
     * @param  Collection<int, Product>  $compatible
     */
    private function compatibleTitle(Collection $compatible): string
    {
        $roots = $compatible->map(static fn (Product $product): ?string => $product->rootCategory()?->name)->filter()->unique();

        return $roots->count() === 1 ? $roots->first().' tương thích' : 'Sản phẩm tương thích';
    }

    /**
     * GA4 item of the `view_item` / `add_to_cart` events.
     *
     * @return array<string, mixed>
     */
    private function trackingItem(Product $product, ?Category $root, PriceQuote $quote, ?ProductVariant $variant): array
    {
        $category = $product->category;

        return array_filter([
            'item_id' => (string) ($product->sku ?: $product->getKey()),
            'item_name' => $product->name,
            'item_brand' => $product->brand?->name,
            'item_category' => $root?->name,
            'item_category2' => $category !== null && ! $category->isRoot() ? $category->name : null,
            'item_variant' => $variant?->name,
            'price' => $quote->onRequest ? null : $quote->price,
        ], static fn ($value): bool => $value !== null && $value !== '');
    }

    private function fillSeo(ProductPageData $data, ?Category $root): void
    {
        $product = $data->product;
        $seo = $data->seo;

        if ($data->rentalFirst) {
            $meta = MetaDefaults::forRentalProduct($product);
            $seo->title(filled($product->rental_meta_title) ? $product->rental_meta_title : $meta->title)
                ->description(filled($product->rental_meta_description) ? $product->rental_meta_description : $meta->description);
        } else {
            $meta = MetaDefaults::forProduct($product, $data->quote);
            $seo->title(filled($product->meta_title) ? $product->meta_title : $meta->title)
                ->description(filled($product->meta_description) ? $product->meta_description : $meta->description);
        }

        $image = $data->images[0]['path'] ?? null;

        $seo->canonical($data->canonical())
            ->type('product')
            ->image($image !== null ? ImageUrl::for($image, 1200) : null)
            ->schema(
                $data->rentalFirst ? Schema::rentalService($product) : Schema::product($product, $data->quote),
                Schema::breadcrumb($data->breadcrumb),
                Schema::faq($data->faqs),
            );
    }
}
