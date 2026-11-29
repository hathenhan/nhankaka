<?php

namespace App\Support\Seo;

use App\Enums\RentalUnit;
use App\Enums\StockStatus;
use App\Models\Post;
use App\Models\Product;
use App\Models\RentalPlan;
use App\Models\Review;
use App\Models\Store;
use App\Services\Catalog\PriceQuote;
use App\Support\Media\ImageUrl;
use App\Support\Provinces;
use App\Support\Settings;
use App\Support\Vn;

/**
 * schema.org JSON-LD builders. Every method returns one node as a plain array
 * (or `[]` when there is nothing truthful to say); nodes carry no "@context",
 * the layout wraps them in a single `@graph` ({@see SeoData::toJsonLd()}).
 *
 * All URLs are absolute (built on `config('app.url')`). The output depends only
 * on the arguments, the settings and the configuration: no clock, no randomness.
 *
 * The builders never lazy-load in a loop. They use relations that are already
 * loaded and otherwise load what they need once for the given model, so eager-load
 * for product pages: `images`, `brand`, `category.parent`, `approvedReviews`
 * (ratings and reviews are only emitted when that relation is loaded),
 * `activeRentalPlans`.
 */
final class Schema
{
    private const LEASE_OUT = 'http://purl.org/goodrelations/v1#LeaseOut';

    private const MAX_IMAGES = 8;

    private const MAX_REVIEWS = 5;

    // -----------------------------------------------------------------
    // Site-wide nodes
    // -----------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        $contactPoints = [];

        foreach (['site.hotline_sales' => 'sales', 'site.hotline_warranty' => 'customer support'] as $key => $type) {
            $phone = self::phone(Settings::get($key));

            if ($phone !== null) {
                $contactPoints[] = [
                    '@type' => 'ContactPoint',
                    'telephone' => $phone,
                    'contactType' => $type,
                    'areaServed' => 'VN',
                    'availableLanguage' => 'vi',
                ];
            }
        }

        $logo = self::text(Settings::get('site.logo_path'));
        $address = self::text(Settings::get('site.address'));
        $foundingYear = Settings::get('site.founding_year');

        return self::compact([
            '@type' => 'Organization',
            '@id' => self::organizationId(),
            'name' => self::siteName(),
            'legalName' => self::text(Settings::get('site.legal_name')),
            'url' => self::url('/'),
            'logo' => $logo === null ? null : self::url(ImageUrl::original($logo)),
            'slogan' => self::text(Settings::get('site.tagline')),
            'foundingDate' => $foundingYear === null ? null : (string) $foundingYear,
            'taxID' => self::text(Settings::get('site.tax_code')),
            'email' => self::text(Settings::get('site.email')),
            'address' => $address === null ? null : [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
                'addressCountry' => 'VN',
            ],
            'contactPoint' => $contactPoints,
            'sameAs' => array_values(array_filter(array_map(
                static fn (string $key): ?string => self::text(Settings::get($key)),
                ['site.facebook_url', 'site.youtube_url', 'site.tiktok_url', 'site.zalo_url'],
            ))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => self::websiteId(),
            'url' => self::url('/'),
            'name' => self::siteName(),
            'inLanguage' => 'vi-VN',
            'publisher' => ['@id' => self::organizationId()],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => self::url('/search').'?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @param  array<int, array<int|string, mixed>>  $items  [name, url] pairs or ['name' => …, 'url' => …]; the url may be null for the current page
     * @return array<string, mixed>
     */
    public static function breadcrumb(array $items): array
    {
        $elements = [];

        foreach ($items as $item) {
            $name = self::text($item['name'] ?? $item['label'] ?? $item[0] ?? null);
            $url = self::text($item['url'] ?? $item['href'] ?? $item[1] ?? null);

            if ($name === null) {
                continue;
            }

            $elements[] = self::compact([
                '@type' => 'ListItem',
                'position' => count($elements) + 1,
                'name' => $name,
                'item' => $url === null ? null : self::url($url),
            ]);
        }

        if ($elements === []) {
            return [];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $elements];
    }

    /**
     * @return array<string, mixed>
     */
    public static function collectionPage(string $name, string $url, ?string $description = null): array
    {
        $url = self::url($url);

        return self::compact([
            '@type' => 'CollectionPage',
            '@id' => $url.'#webpage',
            'url' => $url,
            'name' => $name,
            'description' => SeoData::excerpt($description, 300),
            'inLanguage' => 'vi-VN',
            'isPartOf' => ['@id' => self::websiteId()],
        ]);
    }

    // -----------------------------------------------------------------
    // Catalog
    // -----------------------------------------------------------------

    /**
     * Product for sale. A price-on-request product, a product that is not sold
     * (rental only) or a zero price gets NO offer. Rating and reviews are emitted
     * only from real data: `rating_count > 0` and a loaded, non-empty `approvedReviews`.
     *
     * @return array<string, mixed>
     */
    public static function product(Product $product, PriceQuote $quote): array
    {
        $url = self::url($product->url);

        $node = self::productBase($product, $url, $url.'#product');
        $node['description'] = SeoData::excerpt(
            $product->short_description ?: ($product->meta_description ?: $product->description),
            500,
        );

        if (! $quote->onRequest && $product->allows_sale && $quote->price > 0) {
            $node['offers'] = self::compact([
                '@type' => 'Offer',
                'url' => $url,
                'priceCurrency' => 'VND',
                'price' => (string) $quote->price,
                'priceValidUntil' => $quote->isFlashSale ? $quote->flashEndsAt?->toDateString() : null,
                'availability' => self::availability($product->stock_status),
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => self::organizationId()],
                'shippingDetails' => self::shippingDetails($product),
                'hasMerchantReturnPolicy' => self::returnPolicy(),
            ]);
        }

        if ($product->rating_count > 0 && $product->relationLoaded('approvedReviews') && $product->approvedReviews->isNotEmpty()) {
            $node['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $product->rating_avg, 1),
                'reviewCount' => (int) $product->rating_count,
                'bestRating' => 5,
                'worstRating' => 1,
            ];

            $node['review'] = $product->approvedReviews
                ->take(self::MAX_REVIEWS)
                ->map(static fn (Review $review): array => self::compact([
                    '@type' => 'Review',
                    'author' => ['@type' => 'Person', 'name' => $review->author_name],
                    'reviewRating' => [
                        '@type' => 'Rating',
                        'ratingValue' => (int) $review->rating,
                        'bestRating' => 5,
                        'worstRating' => 1,
                    ],
                    'reviewBody' => SeoData::excerpt($review->content, 1000),
                    'datePublished' => $review->created_at?->toDateString(),
                ]))
                ->values()
                ->all();
        }

        return self::compact($node);
    }

    /**
     * Product for rent: one Offer per active rental plan with a unit price
     * (per day / week / month). Returns [] when the product has no active plan.
     *
     * @return array<string, mixed>
     */
    public static function rentalService(Product $product): array
    {
        $plans = self::activeRentalPlans($product);

        if ($plans === []) {
            return [];
        }

        $url = self::url($product->rental_url ?? $product->url);
        $availability = self::availability($product->stock_status);

        $node = self::productBase($product, $url, $url.'#rental');
        $node['description'] = SeoData::excerpt(
            $product->rental_summary ?: ($product->rental_meta_description ?: $product->short_description),
            500,
        );

        $node['offers'] = array_map(static function (RentalPlan $plan) use ($url, $availability): array {
            $unitCode = self::unitCode($plan->unit);

            return self::compact([
                '@type' => 'Offer',
                'name' => $plan->name,
                'url' => $url,
                'businessFunction' => self::LEASE_OUT,
                'priceCurrency' => 'VND',
                'price' => (string) $plan->price_per_unit,
                'priceSpecification' => [
                    '@type' => 'UnitPriceSpecification',
                    'price' => (string) $plan->price_per_unit,
                    'priceCurrency' => 'VND',
                    'unitCode' => $unitCode,
                    'unitText' => $plan->unit->unitLabel(),
                    'referenceQuantity' => [
                        '@type' => 'QuantitativeValue',
                        'value' => 1,
                        'unitCode' => $unitCode,
                    ],
                ],
                'eligibleDuration' => self::compact([
                    '@type' => 'QuantitativeValue',
                    'minValue' => max(1, (int) $plan->min_duration),
                    'maxValue' => $plan->max_duration,
                    'unitCode' => $unitCode,
                ]),
                'availability' => $availability,
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => self::organizationId()],
            ]);
        }, $plans);

        return self::compact($node);
    }

    /**
     * Ordered list of products (category listing, search results, home rails).
     *
     * @param  iterable<Product>  $products  load them with Product::withCardData()
     * @return array<string, mixed>
     */
    public static function itemList(iterable $products, string $name): array
    {
        $elements = [];

        foreach ($products as $product) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => count($elements) + 1,
                'url' => self::url($product->url),
                'name' => $product->name,
            ];
        }

        if ($elements === []) {
            return [];
        }

        return [
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($elements),
            'itemListElement' => $elements,
        ];
    }

    // -----------------------------------------------------------------
    // Content
    // -----------------------------------------------------------------

    /**
     * @param  iterable<mixed>  $items  [q, a] pairs, ['q' => …, 'a' => …], ['question' => …, 'answer' => …] or objects with those properties (ProductFaq)
     * @return array<string, mixed>
     */
    public static function faq(iterable $items): array
    {
        $questions = [];

        foreach ($items as $item) {
            if (is_object($item)) {
                $question = $item->question ?? $item->q ?? null;
                $answer = $item->answer ?? $item->a ?? null;
            } elseif (is_array($item)) {
                $question = $item['q'] ?? $item['question'] ?? $item[0] ?? null;
                $answer = $item['a'] ?? $item['answer'] ?? $item[1] ?? null;
            } else {
                continue;
            }

            $question = SeoData::excerpt(is_string($question) ? $question : null, 500);
            $answer = SeoData::excerpt(is_string($answer) ? $answer : null, 5000);

            if ($question === null || $answer === null) {
                continue;
            }

            $questions[] = [
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer],
            ];
        }

        if ($questions === []) {
            return [];
        }

        return ['@type' => 'FAQPage', 'mainEntity' => $questions];
    }

    /**
     * @return array<string, mixed>
     */
    public static function article(Post $post): array
    {
        $url = self::url($post->url);
        $author = self::text($post->author_name);

        return self::compact([
            '@type' => 'Article',
            '@id' => $url.'#article',
            'headline' => SeoData::excerpt($post->title, 110),
            'description' => SeoData::excerpt($post->excerpt ?: ($post->meta_description ?: $post->content), 300),
            'image' => self::image($post->image_path) ?? self::image(self::text(Settings::get('site.og_image_path'))),
            'datePublished' => ($post->published_at ?? $post->created_at)?->toIso8601String(),
            'dateModified' => ($post->updated_at ?? $post->published_at)?->toIso8601String(),
            'author' => $author === null
                ? ['@type' => 'Organization', 'name' => self::siteName(), 'url' => self::url('/')]
                : ['@type' => 'Person', 'name' => $author],
            'publisher' => self::publisher(),
            'mainEntityOfPage' => $url,
            'inLanguage' => 'vi-VN',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function localBusiness(Store $store): array
    {
        $url = self::url($store->url);
        $hours = self::openingHours($store->opening_hours ?? Settings::get('site.opening_hours'));

        return self::compact([
            '@type' => 'Store',
            '@id' => $url.'#store',
            'name' => $store->name,
            'url' => $url,
            'image' => self::image($store->image_path) ?? self::image(self::text(Settings::get('site.og_image_path'))),
            'description' => SeoData::excerpt($store->description, 300),
            'telephone' => self::phone($store->phone) ?? self::phone(Settings::get('site.hotline_sales')),
            'address' => self::compact([
                '@type' => 'PostalAddress',
                'streetAddress' => $store->address,
                'addressLocality' => Provinces::name($store->province_code),
                'addressRegion' => Provinces::name($store->province_code),
                'addressCountry' => 'VN',
            ]),
            'geo' => $store->hasCoordinates() ? [
                '@type' => 'GeoCoordinates',
                'latitude' => $store->latitude,
                'longitude' => $store->longitude,
            ] : null,
            'hasMap' => self::text($store->map_url),
            'openingHoursSpecification' => $hours,
            'parentOrganization' => ['@id' => self::organizationId()],
        ]);
    }

    // -----------------------------------------------------------------
    // Shared helpers
    // -----------------------------------------------------------------

    /**
     * Absolute URL for a path ("/ghe-massage") on `config('app.url')`; absolute
     * URLs are returned unchanged.
     */
    public static function url(string $pathOrUrl): string
    {
        $pathOrUrl = trim($pathOrUrl);

        if (preg_match('#^https?://#i', $pathOrUrl) === 1) {
            return $pathOrUrl;
        }

        if (str_starts_with($pathOrUrl, '//')) {
            return 'https:'.$pathOrUrl;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($pathOrUrl, '/');
    }

    public static function organizationId(): string
    {
        return self::url('/').'#organization';
    }

    public static function websiteId(): string
    {
        return self::url('/').'#website';
    }

    /**
     * Fields shared by the sale and the rental node of a product.
     *
     * @return array<string, mixed>
     */
    private static function productBase(Product $product, string $url, string $id): array
    {
        $product->loadMissing(['brand', 'category.parent']);

        $category = $product->category;
        $categoryPath = $category === null ? null : implode(' > ', array_unique(array_filter([
            $category->root()->name,
            $category->name,
        ])));

        return [
            '@type' => 'Product',
            '@id' => $id,
            'name' => $product->name,
            'url' => $url,
            'image' => self::productImages($product),
            'description' => null,
            'sku' => self::text($product->sku),
            'mpn' => self::text($product->model) ?? self::text($product->sku),
            'model' => self::text($product->model),
            'brand' => $product->brand === null ? null : ['@type' => 'Brand', 'name' => $product->brand->name],
            'category' => $categoryPath,
        ];
    }

    /**
     * Publisher of an article: the organization with its logo (Google asks for name + logo).
     *
     * @return array<string, mixed>
     */
    private static function publisher(): array
    {
        $logo = self::text(Settings::get('site.logo_path'));

        return self::compact([
            '@type' => 'Organization',
            '@id' => self::organizationId(),
            'name' => self::siteName(),
            'url' => self::url('/'),
            'logo' => $logo === null ? null : [
                '@type' => 'ImageObject',
                'url' => self::url(ImageUrl::original($logo)),
            ],
        ]);
    }

    /**
     * Free (or flat-fee) delivery of a sale offer. Empty when the cost depends on the order
     * (a threshold rule, or a category that does not ship free without a flat fee).
     *
     * @return array<string, mixed>
     */
    private static function shippingDetails(Product $product): array
    {
        $free = Settings::bool('policy.free_shipping', true) && (bool) $product->category?->free_shipping;
        $fee = $free ? 0 : max(0, (int) Settings::get('shipping.flat_fee', 0));

        if (! $free && ($fee <= 0 || (int) Settings::get('shipping.free_threshold', 0) > 0)) {
            return [];
        }

        return [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => $fee, 'currency' => 'VND'],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'VN'],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => self::dayRange('handling_days', 0, 2),
                'transitTime' => self::dayRange('transit_days', 1, 5),
            ],
        ];
    }

    /**
     * Return policy of a sale offer from `policy.return_days` and the `schema.*` settings
     * ("Lỗi 1 đổi 1 trong vòng 15 ngày": a 15-day exchange window, free return).
     *
     * @return array<string, mixed>
     */
    private static function returnPolicy(): array
    {
        $days = max(0, (int) Settings::get('policy.return_days', 15));
        $policy = ['@type' => 'MerchantReturnPolicy', 'applicableCountry' => 'VN'];

        if ($days === 0) {
            return $policy + ['returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'];
        }

        return $policy + [
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => $days,
            'returnMethod' => 'https://schema.org/'.self::choice('schema.return_method', [
                'by_mail' => 'ReturnByMail', 'in_store' => 'ReturnInStore', 'at_kiosk' => 'ReturnAtKiosk',
            ]),
            'returnFees' => 'https://schema.org/'.self::choice('schema.return_fees', [
                'free' => 'FreeReturn', 'customer_pays' => 'ReturnShippingFees', 'original_shipping' => 'OriginalShippingFees',
            ]),
            'refundType' => 'https://schema.org/'.self::choice('schema.refund_type', [
                'exchange' => 'ExchangeRefund', 'full' => 'FullRefund', 'store_credit' => 'StoreCreditRefund',
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function dayRange(string $key, int $defaultMin, int $defaultMax): array
    {
        $min = max(0, (int) Settings::get("schema.{$key}_min", $defaultMin));
        $max = max($min, (int) Settings::get("schema.{$key}_max", $defaultMax));

        return ['@type' => 'QuantitativeValue', 'minValue' => $min, 'maxValue' => $max, 'unitCode' => 'DAY'];
    }

    /**
     * The schema.org term for a setting, falling back to the first one when the stored value is unknown.
     *
     * @param  array<string, string>  $terms
     */
    private static function choice(string $key, array $terms): string
    {
        $value = Settings::get($key);

        return is_string($value) && isset($terms[$value]) ? $terms[$value] : reset($terms);
    }

    /**
     * @return list<string>
     */
    private static function productImages(Product $product): array
    {
        $paths = $product->relationLoaded('images')
            ? $product->images->pluck('path')->all()
            : [$product->primaryImagePath()];

        $urls = [];

        foreach ($paths as $path) {
            $url = self::image($path);

            if ($url !== null) {
                $urls[$url] = true;
            }
        }

        return array_slice(array_keys($urls), 0, self::MAX_IMAGES);
    }

    /**
     * @return list<RentalPlan>
     */
    private static function activeRentalPlans(Product $product): array
    {
        if (! $product->allows_rental) {
            return [];
        }

        if (! $product->relationLoaded('activeRentalPlans') && $product->relationLoaded('rentalPlans')) {
            return $product->rentalPlans->where('is_active', true)->values()->all();
        }

        $product->loadMissing('activeRentalPlans');

        return $product->activeRentalPlans->values()->all();
    }

    /**
     * Absolute URL of a stored image at a large size; null without an image (never the placeholder).
     */
    private static function image(?string $path): ?string
    {
        $path = self::text($path);

        return $path === null ? null : self::url(ImageUrl::for($path, 1320));
    }

    private static function availability(?StockStatus $status): string
    {
        return 'https://schema.org/'.match ($status) {
            StockStatus::OutOfStock => 'OutOfStock',
            StockStatus::Preorder => 'PreOrder',
            StockStatus::Contact => 'LimitedAvailability',
            default => 'InStock',
        };
    }

    /**
     * UN/CEFACT common codes.
     */
    private static function unitCode(RentalUnit $unit): string
    {
        return match ($unit) {
            RentalUnit::Day => 'DAY',
            RentalUnit::Week => 'WEE',
            RentalUnit::Month => 'MON',
        };
    }

    /**
     * "0981 580 000" => "+84981580000"; null when it is not a Vietnamese number.
     */
    private static function phone(mixed $phone): ?string
    {
        if (! is_string($phone) || ! Vn::isValidPhone($phone)) {
            return null;
        }

        return '+84'.substr((string) Vn::normalizePhone($phone), 1);
    }

    /**
     * "08:00 – 22:00" => every day 08:00–22:00; free text that is not a time range gives null.
     *
     * @return array<string, mixed>|null
     */
    private static function openingHours(mixed $text): ?array
    {
        if (! is_string($text) || preg_match('/^\D*(\d{1,2})[:h](\d{2})?\s*[–—-]\s*(\d{1,2})[:h](\d{2})?\D*$/u', $text, $m) !== 1) {
            return null;
        }

        $opens = sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        $closes = sprintf('%02d:%02d', (int) $m[3], (int) ($m[4] ?? 0));

        if ((int) $m[1] > 23 || (int) $m[3] > 24 || (int) ($m[2] ?? 0) > 59 || (int) ($m[4] ?? 0) > 59) {
            return null;
        }

        return [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'opens' => $opens,
            'closes' => $closes,
        ];
    }

    private static function siteName(): string
    {
        return (string) Settings::get('site.name', config('app.name'));
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Drop null, '' and [] members (0 and false are kept).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function compact(array $node): array
    {
        return array_filter($node, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
