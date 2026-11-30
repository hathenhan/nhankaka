<?php

namespace Tests\Feature\Security;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Sales\SalesTestCase;

/**
 * Cross-module hardening found by the security review: rate-limit buckets, stale
 * customer sessions outside /tai-khoan, headers of the admin panel and stateless
 * machine-read files.
 */
class HardeningTest extends SalesTestCase
{
    // -----------------------------------------------------------------
    // Rate limits
    // -----------------------------------------------------------------

    public function test_every_numeric_throttle_has_its_own_bucket(): void
    {
        $shared = [];

        /** @var RoutingRoute $route */
        foreach (Route::getRoutes() as $route) {
            // Livewire's own upload endpoint (admin only) is the single vendor route with a bare throttle.
            if (str_starts_with($route->uri(), 'livewire')) {
                continue;
            }

            foreach ($route->gatherMiddleware() as $middleware) {
                // "throttle:60,1" (no third argument) is keyed by IP alone and shared by every such route.
                if (is_string($middleware) && preg_match('/^throttle:\d+,\d+$/', $middleware) === 1) {
                    $shared[] = $route->uri().' ['.$middleware.']';
                }
            }
        }

        $this->assertSame([], $shared, 'Give these throttles a prefix (third argument), or they share one counter per IP.');
    }

    public function test_search_suggestions_do_not_use_up_the_payment_limit(): void
    {
        $order = Order::factory()->create(['subtotal' => 5_000_000, 'payment_method' => 'cod']);

        // More than the 20 attempts per minute `payment.start` allows.
        for ($i = 0; $i < 25; $i++) {
            $this->getJson('/search/goi-y?q=ghe')->assertOk();
        }

        $this->post($order->url.'/thanh-toan', ['gateway' => 'cod', 't' => $order->access_token])
            ->assertRedirect($order->signedUrl());
    }

    // -----------------------------------------------------------------
    // Stale customer sessions
    // -----------------------------------------------------------------

    public function test_a_session_whose_password_changed_elsewhere_is_a_guest_at_checkout_and_on_order_pages(): void
    {
        $customer = Customer::factory()->create();
        CustomerAddress::factory()->for($customer)->create(['address_line' => 'Số 99 Đường Riêng Tư', 'is_default' => true]);
        $order = Order::factory()->create(['customer_id' => $customer->getKey(), 'customer_name' => 'Chủ Đơn Hàng']);

        $this->addSale($this->product());

        // This browser logged in before the password was changed somewhere else.
        $stale = ['account.password_fingerprint' => hash_hmac('sha256', 'old-hash', (string) config('app.key'))];

        $this->actingAsCustomer($customer);
        $this->withSession($stale)->get('/thanh-toan')->assertOk()->assertDontSee('Số 99 Đường Riêng Tư');
        $this->assertGuest('customer');

        $this->actingAsCustomer($customer);
        $this->withSession($stale)->get($order->url)->assertOk()->assertDontSee('Chủ Đơn Hàng');
        $this->assertGuest('customer');
    }

    public function test_a_deactivated_customer_is_logged_out_on_storefront_pages_too(): void
    {
        $customer = Customer::factory()->create();
        CustomerAddress::factory()->for($customer)->create(['address_line' => 'Số 99 Đường Riêng Tư', 'is_default' => true]);

        $this->addSale($this->product());
        $this->actingAsCustomer($customer);
        $this->get('/thanh-toan')->assertOk()->assertSee('Số 99 Đường Riêng Tư');

        $customer->forceFill(['is_active' => false])->save();
        $this->actingAsCustomer($customer->fresh());

        $this->get('/thanh-toan')->assertOk()->assertDontSee('Số 99 Đường Riêng Tư');
        $this->assertGuest('customer');
    }

    public function test_the_order_page_takes_the_access_token_out_of_the_address_bar(): void
    {
        $order = Order::factory()->create(['customer_name' => 'Chủ Đơn Hàng']);

        $html = (string) $this->get($order->signedUrl())->assertOk()->assertSee('Chủ Đơn Hàng')->getContent();

        // Before the analytics scripts (loaded after `load`) can read location.href.
        $this->assertStringContainsString("url.searchParams.delete('t')", $html);
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, "url.searchParams.delete('t')"));

        // The session opens the order afterwards, without the token.
        $this->get($order->url)->assertOk()->assertSee('Chủ Đơn Hàng');
    }

    // -----------------------------------------------------------------
    // Headers
    // -----------------------------------------------------------------

    public function test_the_admin_panel_sends_the_security_headers(): void
    {
        $this->get('/backend/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy')
            // Storefront CSS and fonts are not preloaded on admin pages.
            ->assertHeaderMissing('Link');

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]), 'web');

        $this->get('/backend')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_publicly_cacheable_machine_files_never_set_a_cookie(): void
    {
        foreach (['/sitemap.xml', '/robots.txt', '/llms.txt', '/feed/rss.xml', '/feed/google-merchant.xml', '/feed/facebook-catalog.xml'] as $path) {
            $response = $this->get($path)->assertOk();

            $this->assertSame([], $response->headers->getCookies(), $path.' sets a cookie');
            $this->assertStringNotContainsString('private', (string) $response->headers->get('Cache-Control'), $path);
        }
    }
}
