<?php

namespace Tests\Feature\Security;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Sales\SalesTestCase;

/**
 * Markup typed by a visitor (or sitting in a product name) must reach no page as markup:
 * not in HTML, not inside the JSON-LD script, not in an Alpine attribute.
 */
class InjectionTest extends SalesTestCase
{
    private const PAYLOAD = '</script><script>alert(1337)</script><img src=x onerror=alert(1337)>"\'><svg/onload=alert(1337)>';

    private function assertInert(TestResponse $response, string $where): void
    {
        $html = (string) $response->getContent();

        foreach (['<script>alert(1337)', '<img src=x onerror', '<svg/onload', 'onerror=alert(1337)>'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "Raw markup [{$needle}] on {$where}");
        }

        // Every JSON-LD block still parses: the payload did not close the script early.
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $blocks);

        foreach ($blocks[1] as $block) {
            $this->assertIsArray(json_decode($block, true), "Broken JSON-LD on {$where}");
        }
    }

    public function test_a_hostile_product_name_is_inert_everywhere_it_is_shown(): void
    {
        $product = $this->product(5_000_000, [
            'name' => 'Ghế '.self::PAYLOAD,
            'short_description' => self::PAYLOAD,
            'model' => self::PAYLOAD,
            'highlights' => [self::PAYLOAD],
            'promotions' => [self::PAYLOAD],
            'warranty_text' => self::PAYLOAD,
        ]);
        PageCacheVersion::bump();

        $this->assertInert($this->get($product->url)->assertOk(), 'product page');
        $this->assertInert($this->get($this->category->url)->assertOk(), 'category listing');
        $this->assertInert($this->get('/search?q=ghe')->assertOk(), 'search results');
        $this->assertInert($this->get('/')->assertOk(), 'home');

        $this->getJson('/search/goi-y?q=ghe')->assertOk()->assertHeader('Content-Type', 'application/json');

        $this->addSale($product);
        $this->assertInert($this->get('/gio-hang')->assertOk(), 'cart');
        $this->assertInert($this->get('/thanh-toan')->assertOk(), 'checkout');

        $this->post('/so-sanh/them', ['product_id' => $product->getKey()]);
        $this->assertInert($this->get('/so-sanh')->assertOk(), 'compare');

        foreach (['/feed/google-merchant.xml', '/feed/facebook-catalog.xml', '/sitemap.xml'] as $feed) {
            $xml = (string) $this->get($feed)->assertOk()->getContent();
            $this->assertNotFalse(@simplexml_load_string($xml), $feed.' is not well-formed XML');
        }
    }

    public function test_a_hostile_search_query_is_echoed_as_text(): void
    {
        $this->assertInert($this->get('/search?q='.urlencode(self::PAYLOAD))->assertOk(), 'search echo');
        $this->assertInert($this->get('/search?q='.urlencode('"><script>alert(1337)</script>').'&sort='.urlencode("price'--"))->assertOk(), 'search echo with sort');

        // The suggestion endpoint echoes the query as JSON data: never sniffable as HTML.
        $this->getJson('/search/goi-y?q='.urlencode(self::PAYLOAD))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_quotes_and_sql_fragments_in_listing_filters_never_break_a_page(): void
    {
        $this->product(5_000_000);
        PageCacheVersion::bump();

        $attacks = [
            "sort=price_asc'%20OR%201=1--", 'sort[]=x', "brand[]=1'%20UNION%20SELECT%201--", 'brand=1%27', 'price=0-1%27%3B',
            'min_price=-1&max_price=abc', 'page=-1', 'page=99999999999999999999', "con-lan[]='%22%3E", 'q[]=1',
        ];

        foreach ($attacks as $query) {
            $status = $this->get($this->category->url.'?'.$query)->getStatusCode();
            $this->assertContains($status, [200, 301, 302, 404, 422], "Category listing with [{$query}] answered {$status}");

            $status = $this->get('/search?q=ghe&'.$query)->getStatusCode();
            $this->assertContains($status, [200, 301, 302, 404, 422], "Search with [{$query}] answered {$status}");
        }
    }

    public function test_approved_reviews_and_questions_show_their_text_not_their_markup(): void
    {
        $product = $this->product(5_000_000);

        $this->postJson('/san-pham/'.$product->slug.'/danh-gia', [
            'rating' => 5, 'author_name' => 'An '.self::PAYLOAD, 'phone' => '0912345678', 'content' => 'Sản phẩm rất tốt '.self::PAYLOAD,
        ])->assertOk();
        $this->postJson('/san-pham/'.$product->slug.'/hoi-dap', [
            'author_name' => 'Bình '.self::PAYLOAD, 'phone' => '0912345678', 'content' => 'Cho hỏi bảo hành? '.self::PAYLOAD,
        ])->assertOk();

        // Whatever was stored, also rows written by an import or by staff, is escaped on output.
        Review::query()->update(['is_approved' => true]);
        ProductQuestion::query()->update(['is_approved' => true]);
        Review::factory()->create(['product_id' => $product->getKey(), 'is_approved' => true, 'author_name' => self::PAYLOAD, 'content' => self::PAYLOAD, 'admin_reply' => self::PAYLOAD]);
        ProductQuestion::factory()->create(['product_id' => $product->getKey(), 'is_approved' => true, 'author_name' => self::PAYLOAD, 'content' => self::PAYLOAD]);
        $product->refreshRating();
        PageCacheVersion::bump();

        $this->assertInert($this->get($product->url)->assertOk(), 'product page with reviews');
    }

    public function test_hostile_checkout_fields_are_inert_on_the_order_page_and_in_the_admin_panel(): void
    {
        $order = Order::factory()->create([
            'customer_name' => self::PAYLOAD, 'note' => self::PAYLOAD, 'address_line' => self::PAYLOAD, 'ward' => self::PAYLOAD,
            'company_name' => self::PAYLOAD, 'company_address' => self::PAYLOAD, 'wants_vat_invoice' => true,
            'utm_source' => self::PAYLOAD, 'referrer' => 'javascript:alert(1337)//'.self::PAYLOAD, 'landing_page' => self::PAYLOAD, 'user_agent' => self::PAYLOAD,
        ]);
        $order->items()->create([
            'product_name' => self::PAYLOAD, 'variant_name' => self::PAYLOAD, 'sku' => self::PAYLOAD, 'line_type' => 'sale',
            'unit_price' => 1_000_000, 'quantity' => 1, 'line_total' => 1_000_000,
        ]);
        $order->statusHistories()->create(['from_status' => 'pending', 'to_status' => 'pending', 'note' => self::PAYLOAD]);

        $this->assertInert($this->get($order->signedUrl())->assertOk(), 'order page');

        $this->actingAsAdmin();
        $this->assertInert($this->get('/backend/orders/'.$order->getKey())->assertOk(), 'admin order view');
        $this->assertInert($this->get('/backend/orders/'.$order->getKey().'/print')->assertOk(), 'admin order print');
        $this->assertInert($this->get('/backend/orders')->assertOk(), 'admin order list');
    }

    public function test_review_uploads_must_really_be_raster_images_and_get_a_server_side_name(): void
    {
        Storage::fake('public');
        // More submissions than `throttle:forms` allows in a minute.
        $this->withoutMiddleware(ThrottleRequests::class);
        $product = $this->product(5_000_000);
        $form = ['rating' => 5, 'author_name' => 'Nguyễn An', 'phone' => '0912345678', 'content' => 'Sản phẩm dùng rất tốt, giao hàng nhanh.'];
        $url = '/san-pham/'.$product->slug.'/danh-gia';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1337)"><script>alert(1337)</script></svg>';
        $php = '<?php echo shell_exec($_GET["c"]); ?>';
        $html = '<html><script>alert(1337)</script></html>';

        $refused = [
            'an SVG' => UploadedFile::fake()->createWithContent('a.svg', $svg),
            'an SVG called .png' => UploadedFile::fake()->createWithContent('a.png', $svg),
            'PHP called .jpg' => UploadedFile::fake()->createWithContent('shell.jpg', $php),
            'PHP with a GIF header called .jpg' => UploadedFile::fake()->createWithContent('shell.jpg', 'GIF89a'.$php),
            'HTML called .webp' => UploadedFile::fake()->createWithContent('a.webp', $html),
            'a file over 3 MB' => UploadedFile::fake()->image('big.jpg', 100, 100)->size(3073),
            'a 9000 px wide image' => UploadedFile::fake()->image('wide.png', 9000, 10),
        ];

        foreach ($refused as $label => $file) {
            $this->post($url, $form + ['images' => [$file]], ['Accept' => 'application/json'])->assertStatus(422);
            $this->assertSame([], Storage::disk('public')->allFiles(), "{$label} was stored");
        }

        $this->post($url, $form + ['images' => array_fill(0, 4, UploadedFile::fake()->image('a.jpg', 50, 50))], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // A real image under a .php name is refused outright.
        $this->post($url, $form + ['images' => [UploadedFile::fake()->image('index.php', 60, 60)]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([], Storage::disk('public')->allFiles());

        // A real image whose client name tries to pick the directory: the name is ours.
        $this->post($url, $form + ['images' => [UploadedFile::fake()->image('../../../public/evil.png', 60, 60)]], ['Accept' => 'application/json'])->assertOk();

        $stored = Storage::disk('public')->allFiles();
        $this->assertCount(1, $stored);
        $this->assertMatchesRegularExpression('#^reviews/'.$product->getKey().'/[A-Za-z0-9]{40}\.(jpg|jpeg|png)$#', $stored[0]);
        $this->assertFalse((bool) Review::query()->latest('id')->value('is_approved'));
    }
}
