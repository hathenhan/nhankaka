<?php

namespace Tests\Feature\Sales;

use App\Models\Coupon;
use App\Models\Order;

/**
 * A coupon can be entered on the checkout page itself ("Mua ngay" skips the cart): the coupon buttons
 * post the checkout form to the cart coupon endpoints with `return_to=checkout`, and the visitor comes
 * back to /thanh-toan with everything already typed.
 */
class CheckoutCouponTest extends SalesTestCase
{
    public function test_the_checkout_page_offers_a_coupon_field(): void
    {
        $this->addSale($this->product(30_000_000));

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('name="code"', false)
            ->assertSee('name="return_to" value="checkout"', false)
            ->assertSee('Áp dụng');
    }

    public function test_a_coupon_applied_from_checkout_returns_there_with_the_typed_input(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);

        $form = $this->checkoutForm(['code' => 'giam10', 'return_to' => 'checkout']);

        $this->from('/thanh-toan')->post('/gio-hang/ma-giam-gia', $form)
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasNoErrors()
            ->assertSessionHasInput('customer_name', 'Nguyễn Văn An')
            ->assertSessionHasInput('address_line', 'Số 12 Trần Thái Tông');

        $this->assertSame('GIAM10', session('cart.coupon'));

        $page = $this->get('/thanh-toan')->assertOk();
        $page->assertSee('GIAM10')
            ->assertSee('Đã áp dụng mã giảm giá GIAM10.')
            ->assertSee('value="Nguyễn Văn An"', false)
            ->assertSee('29.000.000đ')
            ->assertDontSee('Chưa đặt được hàng');

        // The order is then placed with the discount.
        $this->post('/thanh-toan', $this->checkoutForm())->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame('GIAM10', $order->coupon_code);
        $this->assertSame(1_000_000, $order->discount_total);
        $this->assertSame(29_000_000, $order->grand_total);
    }

    public function test_an_unusable_coupon_on_checkout_shows_the_reason_next_to_the_field(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->expired()->create(['code' => 'HETHAN']);

        $this->from('/thanh-toan')->post('/gio-hang/ma-giam-gia', $this->checkoutForm(['code' => 'HETHAN', 'return_to' => 'checkout']))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors('code')
            ->assertSessionHasInput('customer_name', 'Nguyễn Văn An')
            ->assertSessionHasInput('code', 'HETHAN');

        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee('value="HETHAN"', false)
            ->assertDontSee('Chưa đặt được hàng');

        // An empty code is a validation error and comes back to checkout too.
        $this->from('/thanh-toan')->post('/gio-hang/ma-giam-gia', ['code' => '', 'return_to' => 'checkout'])
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors(['code' => 'Vui lòng nhập mã giảm giá.']);
    }

    public function test_a_coupon_is_removed_from_checkout(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);
        $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertOk();

        $this->get('/thanh-toan')->assertOk()->assertSee('Gỡ mã')->assertSee('GIAM10');

        $this->from('/thanh-toan')->post('/gio-hang/ma-giam-gia', $this->checkoutForm(['_method' => 'DELETE', 'return_to' => 'checkout']))
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasInput('customer_name', 'Nguyễn Văn An');

        $this->assertNull(session('cart.coupon'));
        $this->get('/thanh-toan')->assertOk()->assertSee('30.000.000đ')->assertDontSee('Gỡ mã');
    }

    public function test_the_cart_page_flow_is_unchanged(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);

        $this->post('/gio-hang/ma-giam-gia', ['code' => 'GIAM10'])->assertRedirect('/gio-hang');
        $this->post('/gio-hang/ma-giam-gia', ['code' => 'GIAM10', 'return_to' => 'https://evil.example'])->assertRedirect('/gio-hang');
        $this->delete('/gio-hang/ma-giam-gia')->assertRedirect('/gio-hang');
    }

    public function test_the_checkout_token_and_secrets_are_not_flashed_back(): void
    {
        $this->addSale($this->product(30_000_000));
        Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);

        $this->from('/thanh-toan')->post('/gio-hang/ma-giam-gia', $this->checkoutForm(['code' => 'GIAM10', 'return_to' => 'checkout']));

        $old = session()->getOldInput();
        $this->assertArrayNotHasKey('checkout_token', $old);
        $this->assertArrayNotHasKey('_token', $old);
        $this->assertArrayNotHasKey('_method', $old);
        $this->assertArrayNotHasKey('code', $old, 'an applied code is not typed again');
    }
}
