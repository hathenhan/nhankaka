<?php

namespace App\Services\Seo;

use App\Enums\StockStatus;
use App\Models\Product;
use App\Services\Catalog\PriceQuote;
use App\Services\Catalog\Pricing;
use App\Support\Cache\PageCacheVersion;
use App\Support\Media\ImageUrl;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use XMLWriter;

/**
 * Product catalogue feeds: RSS 2.0 with the `g:` namespace, read by Google
 * Merchant Center (`google`) and by the Meta catalogue (`facebook`). Both carry
 * the same products and differ only in the spelling of `availability`.
 *
 * Listed: active, published, sold online (`allows_sale`), with a price (not "price on
 * request"), not sample data (`is_demo`), under an active root category and with a
 * raster image. Rental-only products have no sale offer and are left out. The list
 * price is `price` and the selling price `sale_price` when the product is discounted
 * (own list price or a running flash sale). Cached per {@see PageCacheVersion} for an hour.
 */
class ProductFeed
{
    public const GOOGLE = 'google';

    public const FACEBOOK = 'facebook';

    public const TTL = 3600;

    public const CHUNK = 200;

    public const MAX_TITLE = 150;

    public const MAX_DESCRIPTION = 5000;

    public const MAX_ADDITIONAL_IMAGES = 10;

    private const NS_G = 'http://base.google.com/ns/1.0';

    /**
     * Extensions Merchant Center and Meta accept (SVG placeholders and logos do not belong in a feed).
     *
     * @var list<string>
     */
    private const RASTER = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];

    public function __construct(private readonly Pricing $pricing) {}

    public function render(string $flavour): string
    {
        if (! in_array($flavour, [self::GOOGLE, self::FACEBOOK], true)) {
            throw new InvalidArgumentException("Unknown feed flavour [{$flavour}].");
        }

        return Cache::remember('seo:feed:'.$flavour.':'.PageCacheVersion::current(), self::TTL, fn (): string => $this->build($flavour));
    }

    private function build(string $flavour): string
    {
        $site = (string) Settings::get('site.name', config('app.name'));

        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', self::NS_G);
        $xml->startElement('channel');
        $xml->writeElement('title', XmlText::clean($site));
        $xml->writeElement('link', Schema::url('/'));
        $xml->writeElement('description', XmlText::clean($site.' – danh mục sản phẩm'));

        $this->query()->chunkById(self::CHUNK, function (Collection $products) use ($xml, $flavour): void {
            foreach ($products as $product) {
                $this->writeItem($xml, $product, $this->pricing->quote($product), $flavour);
            }
        });

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * @return Builder<Product>
     */
    public function query()
    {
        return Product::query()
            ->active()
            ->forSale()
            ->where('products.price_on_request', false)
            ->where('products.is_demo', false)
            ->where('products.price', '>', 0)
            ->whereHas('category', static function ($category): void {
                $category->where(static function ($category): void {
                    $category->where(static fn ($root) => $root->whereNull('parent_id')->where('is_active', true))
                        ->orWhereHas('parent', static fn ($parent) => $parent->where('is_active', true));
                });
            })
            ->with(['images', 'brand', 'category.parent', 'activeFlashSaleItem.flashSale']);
    }

    private function writeItem(XMLWriter $xml, Product $product, PriceQuote $quote, string $flavour): void
    {
        if ($quote->onRequest || $quote->price <= 0) {
            return;
        }

        $images = $this->images($product);

        if ($images === []) {
            return;
        }

        $category = $product->category;
        $mpn = $this->text($product->model) ?? $this->text($product->sku);

        $xml->startElement('item');
        $this->field($xml, 'g:id', $this->text($product->sku) ?? 'P'.$product->id);
        $this->field($xml, 'title', SeoData::excerpt($product->name, self::MAX_TITLE) ?? $product->name);
        $this->field($xml, 'description', SeoData::excerpt($product->description ?: $product->short_description, self::MAX_DESCRIPTION) ?? $product->name);
        $this->field($xml, 'link', Schema::url($product->url));
        $this->field($xml, 'g:image_link', $images[0]);

        foreach (array_slice($images, 1, self::MAX_ADDITIONAL_IMAGES) as $image) {
            $this->field($xml, 'g:additional_image_link', $image);
        }

        $this->field($xml, 'g:availability', $this->availability($product->stock_status, $flavour));
        $this->field($xml, 'g:price', $this->money($quote->hasDiscount() ? (int) $quote->listPrice : $quote->price));

        if ($quote->hasDiscount()) {
            $this->field($xml, 'g:sale_price', $this->money($quote->price));
        }

        $this->field($xml, 'g:brand', $product->brand?->name ?? (string) Settings::get('site.name', config('app.name')));
        $this->field($xml, 'g:condition', 'new');

        if ($category !== null) {
            $this->field($xml, 'g:product_type', implode(' > ', array_unique(array_filter([$category->root()->name, $category->name]))));
        }

        if ($mpn !== null) {
            $this->field($xml, 'g:mpn', $mpn);
        } else {
            $this->field($xml, 'g:identifier_exists', 'no');
        }

        if ($category?->free_shipping) {
            $this->field($xml, 'g:shipping_label', 'free-shipping');
            $xml->startElement('g:shipping');
            $this->field($xml, 'g:country', 'VN');
            $this->field($xml, 'g:service', 'Standard');
            $this->field($xml, 'g:price', $this->money(0));
            $xml->endElement();
        }

        if ($product->weight_kg !== null && $product->weight_kg > 0) {
            $this->field($xml, 'g:shipping_weight', rtrim(rtrim(number_format($product->weight_kg, 2, '.', ''), '0'), '.').' kg');
        }

        $xml->endElement();
    }

    /**
     * Absolute URLs of the raster images, primary first.
     *
     * @return list<string>
     */
    private function images(Product $product): array
    {
        $urls = [];

        foreach ($product->images as $image) {
            $path = trim((string) $image->path);
            $extension = strtolower(pathinfo((string) parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION));

            if ($path !== '' && in_array($extension, self::RASTER, true)) {
                $urls[Schema::url(ImageUrl::for($path, 1320))] = true;
            }
        }

        return array_keys($urls);
    }

    private function availability(?StockStatus $status, string $flavour): string
    {
        $facebook = $flavour === self::FACEBOOK;

        return match ($status) {
            StockStatus::OutOfStock => $facebook ? 'out of stock' : 'out_of_stock',
            StockStatus::Preorder => 'preorder',
            StockStatus::Contact => $facebook ? 'available for order' : 'backorder',
            default => $facebook ? 'in stock' : 'in_stock',
        };
    }

    private function money(int $amount): string
    {
        return $amount.' VND';
    }

    private function field(XMLWriter $xml, string $name, string $value): void
    {
        $xml->writeElement($name, XmlText::clean($value));
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
