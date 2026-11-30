<?php

namespace Tests\Feature\Security;

use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Order;
use Tests\Feature\Sales\SalesTestCase;

/**
 * The customer is only ever charged a total they have seen: when a price changes
 * between the checkout page and the POST (a flash-sale quota that ran out, an edit
 * by staff), the order is not placed silently at the other price.
 */
class CheckoutIntegrityTest extends SalesTestCase
{
    /**
     * The checkout form exactly as the page posts it, hidden total included.
     *
     * @return array<string, mixed>
     */
    private function pageForm(): array
    {
        $html = (string) $this->get('/thanh-toan')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/name="expected_total" value="(\d+)"/', $html, $matches), 'the page carries the total it shows');

        return $this->checkoutForm(['expected_total' => $matches[1]]);
    }

    public function test_the_checkout_page_posts_the_total_it_shows(): void
    {
        $this->addSale($this->product(5_000_000), 2);

        $this->assertSame('10000000', $this->pageForm()['expected_total']);
    }

    public function test_an_order_is_not_placed_silently_at_the_regular_price_when_the_flash_quota_ran_out(): void
    {
        $product = $this->product(20_000_000);
        $item = FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_000_000,
            'quantity_limit' => 3,
        ]);
        $this->addSale($product);
        $form = $this->pageForm();

        $this->assertSame('15000000', $form['expected_total']);

        // Other customers take the last flash-sale pieces while this one fills the form.
        $item->update(['sold_count' => 3]);

        $this->post('/thanh-toan', $form)
            ->assertRedirect('/thanh-toan')
            ->assertSessionHasErrors(['checkout']);

        $this->assertSame(0, Order::query()->count(), 'nothing was ordered at a price the customer never saw');
        $this->assertStringContainsString('20.000.000đ', (string) session('errors')->first('checkout'));

        // The page now shows the regular price; agreeing to it places the order.
        $again = $this->pageForm();
        $this->assertSame('20000000', $again['expected_total']);

        $this->post('/thanh-toan', $again)->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame(20_000_000, $order->grand_total);
        $this->assertSame(3, $item->fresh()->sold_count);
    }

    public function test_a_price_edited_by_staff_between_page_and_post_is_shown_again_first(): void
    {
        $product = $this->product(5_000_000);
        $this->addSale($product);
        $form = $this->pageForm();

        $product->update(['price' => 5_500_000]);

        $this->post('/thanh-toan', $form)->assertRedirect('/thanh-toan')->assertSessionHasErrors(['checkout']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_posted_total_is_never_a_price(): void
    {
        $this->addSale($this->product(5_000_000));

        // An attacker who edits the hidden field gains nothing: a wrong total is refused…
        foreach (['1', '0', '4999999'] as $forged) {
            $this->post('/thanh-toan', $this->checkoutForm(['expected_total' => $forged]))
                ->assertRedirect('/thanh-toan')
                ->assertSessionHasErrors(['checkout']);
        }

        // …a malformed one too…
        foreach (['-1', 'abc', '1e3', ['5000000']] as $forged) {
            $this->post('/thanh-toan', $this->checkoutForm(['expected_total' => $forged]))->assertSessionHasErrors(['expected_total']);
        }

        $this->assertSame(0, Order::query()->count());

        // …and the right one orders at the database price.
        $this->post('/thanh-toan', $this->checkoutForm(['expected_total' => '5000000']))->assertRedirect();
        $this->assertSame(5_000_000, Order::query()->sole()->grand_total);
    }
}
