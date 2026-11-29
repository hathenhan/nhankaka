<?php

namespace Tests\Feature\Seo;

use App\Models\Brand;
use App\Models\Category;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Support\Facades\DB;

class FeedTest extends SeoTestCase
{
    private const G = ['g' => 'http://base.google.com/ns/1.0'];

    private function product(array $attributes = [], array $images = ['products/a.jpg', 'products/b.png']): Product
    {
        $category = Category::query()->where('slug', 'ghe-massage')->first()
            ?? Category::factory()->create(['name' => 'Ghế massage', 'slug' => 'ghe-massage', 'rental_slug' => null, 'free_shipping' => true]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'price' => 27_990_000,
            ...$attributes,
        ]);

        foreach ($images as $i => $path) {
            ProductImage::factory()->for($product)->create(['path' => $path, 'sort_order' => $i, 'is_primary' => $i === 0]);
        }

        return $product;
    }

    /**
     * @return array<string, array<string, list<string>>> sku => [tag => values]
     */
    private function items(string $url): array
    {
        $response = $this->get($url)->assertOk();
        $this->assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));

        $document = $this->xml($response->getContent());
        $items = [];

        foreach ($this->xpath($document, self::G)->query('//item') as $node) {
            $fields = [];

            foreach ($node->childNodes as $child) {
                if ($child->nodeType === XML_ELEMENT_NODE) {
                    $fields[$child->nodeName][] = $child->textContent;
                }
            }

            $items[$fields['g:id'][0]] = $fields;
        }

        return $items;
    }

    public function test_google_merchant_item(): void
    {
        $brand = Brand::factory()->create(['name' => 'Toshiko']);
        $this->product([
            'name' => 'Ghế massage Toshiko T90', 'slug' => 't90', 'sku' => 'GM-T90', 'model' => 'T90', 'brand_id' => $brand->id,
            'description' => '<p>Ghế massage <strong>4D</strong></p><script>alert(1)</script>', 'list_price' => 35_000_000, 'weight_kg' => 82.5,
        ]);

        $item = $this->items('/feed/google-merchant.xml')['GM-T90'];

        $this->assertSame(['Ghế massage Toshiko T90'], $item['title']);
        $this->assertSame(['https://shop.test/ghe-massage/t90'], $item['link']);
        $this->assertStringStartsWith('Ghế massage 4D', $item['description'][0]);
        $this->assertStringNotContainsString('<', $item['description'][0]);
        $this->assertSame(['https://shop.test/img/1320/products/a.jpg'], $item['g:image_link']);
        $this->assertSame(['https://shop.test/img/1320/products/b.png'], $item['g:additional_image_link']);
        $this->assertSame(['in_stock'], $item['g:availability']);
        $this->assertSame(['35000000 VND'], $item['g:price']);
        $this->assertSame(['27990000 VND'], $item['g:sale_price']);
        $this->assertSame(['Toshiko'], $item['g:brand']);
        $this->assertSame(['new'], $item['g:condition']);
        $this->assertSame(['Ghế massage'], $item['g:product_type']);
        $this->assertSame(['T90'], $item['g:mpn']);
        $this->assertArrayNotHasKey('g:identifier_exists', $item);
        $this->assertSame(['free-shipping'], $item['g:shipping_label']);
        $this->assertSame(['82.5 kg'], $item['g:shipping_weight']);
    }

    public function test_price_without_discount_and_identifier_exists(): void
    {
        $this->product(['sku' => null, 'model' => null, 'slug' => 'khong-ma'], ['p/x.jpg']);

        $item = array_values($this->items('/feed/google-merchant.xml'))[0];

        $this->assertMatchesRegularExpression('/^P\d+$/', $item['g:id'][0]);
        $this->assertSame(['27990000 VND'], $item['g:price']);
        $this->assertArrayNotHasKey('g:sale_price', $item);
        $this->assertSame(['no'], $item['g:identifier_exists']);
        $this->assertSame(['Toshiko'], $item['g:brand']);
        $this->assertArrayNotHasKey('g:additional_image_link', $item);
    }

    public function test_flash_sale_price_becomes_the_sale_price(): void
    {
        $product = $this->product(['sku' => 'FLASH', 'price' => 20_000_000]);
        $sale = FlashSale::factory()->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'is_active' => true]);
        FlashSaleItem::factory()->create(['flash_sale_id' => $sale->id, 'product_id' => $product->id, 'sale_price' => 15_000_000, 'quantity_limit' => null]);

        $item = $this->items('/feed/google-merchant.xml')['FLASH'];

        $this->assertSame(['20000000 VND'], $item['g:price']);
        $this->assertSame(['15000000 VND'], $item['g:sale_price']);
    }

    public function test_availability_values(): void
    {
        $this->product(['sku' => 'A']);
        $this->product(['sku' => 'B', 'stock_status' => 'out_of_stock']);
        $this->product(['sku' => 'C', 'stock_status' => 'preorder']);

        $google = $this->items('/feed/google-merchant.xml');
        $this->assertSame(['in_stock'], $google['A']['g:availability']);
        $this->assertSame(['out_of_stock'], $google['B']['g:availability']);
        $this->assertSame(['preorder'], $google['C']['g:availability']);

        $facebook = $this->items('/feed/facebook-catalog.xml');
        $this->assertSame(['in stock'], $facebook['A']['g:availability']);
        $this->assertSame(['out of stock'], $facebook['B']['g:availability']);
        $this->assertSame(['preorder'], $facebook['C']['g:availability']);
        $this->assertSame($google['A']['g:price'], $facebook['A']['g:price']);
    }

    public function test_excluded_products(): void
    {
        $this->product(['sku' => 'OK']);
        $this->product(['sku' => 'INACTIVE', 'is_active' => false]);
        $this->product(['sku' => 'SCHEDULED', 'published_at' => now()->addWeek()]);
        $this->product(['sku' => 'ONREQUEST', 'price' => 0, 'price_on_request' => true]);
        $this->product(['sku' => 'RENTALONLY', 'allows_sale' => false, 'allows_rental' => true]);
        $this->product(['sku' => 'DEMO', 'is_demo' => true]);
        $this->product(['sku' => 'ZERO', 'price' => 0]);
        $this->product(['sku' => 'NOIMAGE'], []);
        $this->product(['sku' => 'SVGONLY'], ['images/placeholder.svg', 'products/logo.SVG']);
        $hidden = Category::factory()->inactive()->create(['rental_slug' => null]);
        Product::factory()->create(['category_id' => $hidden->id, 'sku' => 'HIDDENCAT']);

        $this->assertSame(['OK'], array_keys($this->items('/feed/google-merchant.xml')));
        $this->assertSame(['OK'], array_keys($this->items('/feed/facebook-catalog.xml')));
    }

    public function test_svg_images_are_skipped_but_raster_ones_kept(): void
    {
        $this->product(['sku' => 'MIX'], ['images/placeholder.svg', 'products/real.webp']);

        $item = $this->items('/feed/google-merchant.xml')['MIX'];

        $this->assertSame(['https://shop.test/img/1320/products/real.webp'], $item['g:image_link']);
        $this->assertArrayNotHasKey('g:additional_image_link', $item);
    }

    public function test_long_text_and_xml_special_characters(): void
    {
        $this->product([
            'sku' => 'LONG',
            'name' => 'Ghế <massage> & "máy" '.str_repeat('rất dài ', 28),
            'description' => str_repeat('Mô tả sản phẩm rất chi tiết. ', 400),
        ]);

        $item = $this->items('/feed/google-merchant.xml')['LONG'];

        $this->assertLessThanOrEqual(150, mb_strlen($item['title'][0]));
        $this->assertLessThanOrEqual(5000, mb_strlen($item['description'][0]));
        $this->assertStringContainsString('&', $item['title'][0]);
    }

    public function test_free_shipping_label_only_for_free_shipping_categories(): void
    {
        $paid = Category::factory()->create(['slug' => 'pin', 'rental_slug' => null, 'free_shipping' => false]);
        Product::factory()->create(['category_id' => $paid->id, 'sku' => 'PAID']);
        ProductImage::factory()->for(Product::query()->where('sku', 'PAID')->first())->create(['path' => 'p/a.jpg']);

        $item = $this->items('/feed/google-merchant.xml')['PAID'];

        $this->assertArrayNotHasKey('g:shipping_label', $item);
        $this->assertArrayNotHasKey('g:shipping', $item);
    }

    public function test_product_feeds_are_cached_and_use_few_queries(): void
    {
        foreach (range(1, 8) as $i) {
            $this->product(['sku' => "S{$i}"]);
        }

        DB::enableQueryLog();
        $this->get('/feed/google-merchant.xml')->assertOk();
        $first = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->get('/feed/google-merchant.xml')->assertOk();
        $second = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, $first);
        $this->assertSame(0, $second);
    }

    public function test_empty_catalogue_is_a_valid_feed(): void
    {
        $this->assertSame([], $this->items('/feed/google-merchant.xml'));
        $this->assertSame([], $this->items('/feed/facebook-catalog.xml'));
    }

    public function test_rss_feed(): void
    {
        $category = PostCategory::factory()->create(['name' => 'Kinh nghiệm']);

        foreach (range(1, 32) as $i) {
            Post::factory()->create([
                'title' => "Bài số {$i} & <b>quan trọng</b>", 'slug' => "bai-{$i}", 'is_published' => true,
                'published_at' => now()->subHours(40 - $i), 'post_category_id' => $category->id,
                'content' => '<p>Xem <a href="/ghe-massage" onclick="x()">ghế massage</a> ]]> <img src="/storage/a.jpg" alt="a"></p><script>alert(1)</script>',
            ]);
        }
        Post::factory()->create(['slug' => 'nhap', 'is_published' => false]);
        Post::factory()->scheduled()->create(['slug' => 'hen-gio']);

        $response = $this->get('/feed/rss.xml')->assertOk();
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('application/xml; charset=UTF-8', $response->headers->get('Content-Type'));

        $document = $this->xml($response->getContent());
        $ns = ['content' => 'http://purl.org/rss/1.0/modules/content/', 'dc' => 'http://purl.org/dc/elements/1.1/'];

        $links = $this->values($document, '//item/link');
        $this->assertCount(30, $links);
        $this->assertSame('https://shop.test/tin-tuc/bai-32', $links[0]);
        $this->assertNotContains('https://shop.test/tin-tuc/nhap', $links);
        $this->assertNotContains('https://shop.test/tin-tuc/hen-gio', $links);
        $this->assertNotContains('https://shop.test/tin-tuc/bai-1', $links);

        $this->assertSame('Bài số 32 & <b>quan trọng</b>', $this->values($document, '//item[1]/title')[0]);
        $this->assertSame('Kinh nghiệm', $this->values($document, '//item[1]/category')[0]);
        $this->assertSame('Toshiko Việt Nam', $this->values($document, '//item[1]/dc:creator', $ns)[0]);
        $this->assertMatchesRegularExpression('/^\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} [+-]\d{4}$/', $this->values($document, '//item[1]/pubDate')[0]);

        $body = $this->values($document, '//item[1]/content:encoded', $ns)[0];
        $this->assertStringContainsString('href="https://shop.test/ghe-massage"', $body);
        $this->assertStringContainsString('src="https://shop.test/storage/a.jpg"', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringContainsString(']]&gt;', $body);
    }

    public function test_rss_feed_without_posts_is_valid(): void
    {
        $document = $this->xml($this->get('/feed/rss.xml')->assertOk()->getContent());

        $this->assertSame([], $this->values($document, '//item'));
        $this->assertSame('2.0', $document->documentElement->getAttribute('version'));
    }
}
