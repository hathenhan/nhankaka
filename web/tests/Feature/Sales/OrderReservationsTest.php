<?php

namespace Tests\Feature\Sales;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Enums\StockStatus;
use App\Mail\OrderPaidMail;
use App\Models\Coupon;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Payment\PaymentManager;
use App\Services\Sales\OrderReservations;
use DomainException;

/**
 * What OrderService::place() takes (tracked stock, flash-sale quota, sold_count, coupon
 * use) comes back exactly once when the order is cancelled, whoever cancels it; stale
 * unpaid online orders are cancelled by `orders:cancel-stale`.
 */
class OrderReservationsTest extends SalesTestCase
{
    private function place(string $method = 'cod', ?string $coupon = null): Order
    {
        if ($coupon !== null) {
            $this->post('/gio-hang/ma-giam-gia', ['code' => $coupon])->assertRedirect('/gio-hang');
        }

        $this->post('/thanh-toan', $this->checkoutForm(['payment_method' => $method]))->assertSessionHasNoErrors();

        return Order::query()->with('items')->latest('id')->firstOrFail();
    }

    public function test_cancelling_gives_back_product_stock_sold_count_and_the_coupon_use(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5, 'sold_count' => 10]);
        $coupon = Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10', 'usage_limit' => 1]);
        $this->addSale($product, 2);

        $order = $this->place(coupon: 'GIAM10');

        $this->assertSame(OrderItem::STOCK_PRODUCT, $order->items->sole()->stock_source);
        $this->assertSame(3, $product->fresh()->stock_qty);
        $this->assertSame(12, $product->fresh()->sold_count);
        $this->assertSame(1, $coupon->fresh()->used_count);

        $order->transitionTo(OrderStatus::Cancelled, 'Khách đổi ý.');

        $this->assertSame(5, $product->fresh()->stock_qty);
        $this->assertSame(10, $product->fresh()->sold_count);
        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertNotNull($order->fresh()->reservations_released_at);

        // The single-use coupon can be used again.
        $this->addSale($product, 1);
        $this->assertSame('GIAM10', $this->place(coupon: 'GIAM10')->coupon_code);
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_variant_stock_goes_back_to_the_variant(): void
    {
        $product = $this->product(20_000_000, ['stock_qty' => 50]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->getKey(), 'price' => 22_000_000, 'stock_qty' => 4]);
        $this->addSale($product, 3, ['variant_id' => $variant->getKey()]);

        $order = $this->place();

        $this->assertSame(OrderItem::STOCK_VARIANT, $order->items->sole()->stock_source);
        $this->assertSame(1, $variant->fresh()->stock_qty);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertSame(4, $variant->fresh()->stock_qty);
        $this->assertSame(50, $product->fresh()->stock_qty);
    }

    public function test_untracked_stock_stays_untracked(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => null]);
        $this->addSale($product, 2);

        $order = $this->place();
        $this->assertNull($order->items->sole()->stock_source);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertNull($product->fresh()->stock_qty);
    }

    public function test_cancelling_gives_the_flash_sale_quota_back(): void
    {
        $product = $this->product(20_000_000);
        $item = FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'sale_price' => 15_990_000,
            'quantity_limit' => 2,
            'sold_count' => 0,
        ]);
        $this->addSale($product, 2);

        $order = $this->place();

        $this->assertSame($item->getKey(), $order->items->sole()->flash_sale_item_id);
        $this->assertSame(2, $item->fresh()->sold_count);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertSame(0, $item->fresh()->sold_count);

        // Another visitor gets the flash price again.
        $this->addSale($product, 2);
        $this->assertSame(15_990_000, $this->place()->items->sole()->unit_price);
        $this->assertSame(2, $item->fresh()->sold_count);
    }

    public function test_a_line_bought_at_the_normal_price_does_not_touch_the_flash_quota(): void
    {
        $product = $this->product(20_000_000);
        $order = Order::factory()->create();
        $order->items()->create([
            'product_id' => $product->getKey(), 'product_name' => $product->name, 'line_type' => 'sale',
            'unit_price' => 20_000_000, 'quantity' => 1, 'line_total' => 20_000_000,
        ]);
        $item = FlashSaleItem::factory()->create([
            'flash_sale_id' => FlashSale::factory()->create()->getKey(),
            'product_id' => $product->getKey(),
            'quantity_limit' => 5,
            'sold_count' => 3,
        ]);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertSame(3, $item->fresh()->sold_count);
    }

    public function test_a_second_cancel_or_release_gives_nothing_back_again(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5]);
        $coupon = Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);
        $this->addSale($product, 2);
        $order = $this->place(coupon: 'GIAM10');

        // Two admins with the same stale page.
        $stale = Order::query()->findOrFail($order->getKey());
        $order->transitionTo(OrderStatus::Cancelled);

        try {
            $stale->transitionTo(OrderStatus::Cancelled);
            $this->fail('A cancelled order cannot be cancelled again.');
        } catch (DomainException) {
            // expected
        }

        $this->assertFalse(app(OrderReservations::class)->release($order->fresh()));
        $this->assertSame(5, $product->fresh()->stock_qty);
        $this->assertSame(0, $product->fresh()->sold_count);
        $this->assertSame(0, $coupon->fresh()->used_count);
    }

    public function test_a_refund_after_a_cancellation_does_not_release_again(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5]);
        $this->addSale($product, 2);
        $order = $this->place();
        $order->forceFill(['paid_total' => $order->grand_total, 'payment_status' => PaymentStatus::Paid])->save();

        $order->transitionTo(OrderStatus::Cancelled);
        $order->transitionTo(OrderStatus::Refunded);

        $this->assertSame(5, $product->fresh()->stock_qty);
        $this->assertSame(0, $product->fresh()->sold_count);
    }

    public function test_refunding_a_completed_order_does_not_restock(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5]);
        $this->addSale($product, 2);
        $order = $this->place();

        foreach ([OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::Shipping, OrderStatus::Completed, OrderStatus::Refunded] as $to) {
            $order->transitionTo($to);
        }

        $this->assertSame(3, $product->fresh()->stock_qty);
        $this->assertSame(2, $product->fresh()->sold_count);
        $this->assertNull($order->fresh()->reservations_released_at);
    }

    public function test_counters_never_go_below_zero(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5]);
        $coupon = Coupon::factory()->percent(10, 1_000_000)->create(['code' => 'GIAM10']);
        $this->addSale($product, 2);
        $order = $this->place(coupon: 'GIAM10');

        // Staff reset the counters by hand in the meantime.
        Product::query()->whereKey($product->getKey())->update(['sold_count' => 1]);
        $coupon->update(['used_count' => 0]);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertSame(0, $product->fresh()->sold_count);
        $this->assertSame(0, $coupon->fresh()->used_count);
    }

    public function test_a_sold_out_product_can_be_bought_again_after_the_cancellation(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 1, 'stock_status' => StockStatus::InStock]);
        $this->addSale($product, 1);
        $order = $this->place();

        // Placement only takes the quantity; stock_status is staff-managed and stays as it was.
        $this->assertSame(0, $product->fresh()->stock_qty);
        $this->assertSame(StockStatus::InStock, $product->fresh()->stock_status);
        $this->postJson('/gio-hang/them', ['product_id' => $product->getKey(), 'quantity' => 1])->assertStatus(422);

        $order->transitionTo(OrderStatus::Cancelled);

        $this->assertSame(1, $product->fresh()->stock_qty);
        $this->assertSame(StockStatus::InStock, $product->fresh()->stock_status);
        $this->addSale($product, 1);
    }

    public function test_a_failed_cancellation_releases_nothing(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 5]);
        $this->addSale($product, 2);
        $order = $this->place();
        $order->transitionTo(OrderStatus::Confirmed);
        $order->transitionTo(OrderStatus::Processing);
        $order->transitionTo(OrderStatus::Shipping);

        try {
            $order->transitionTo(OrderStatus::Cancelled);
            $this->fail('A shipped order cannot be cancelled.');
        } catch (DomainException) {
            // expected
        }

        $this->assertSame(3, $product->fresh()->stock_qty);
    }

    // -----------------------------------------------------------------
    // orders:cancel-stale
    // -----------------------------------------------------------------

    public function test_the_stale_command_cancels_only_old_unpaid_online_orders(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 10]);
        $this->addSale($product, 2);
        $stale = $this->place('vnpay');
        $this->assertSame(8, $product->fresh()->stock_qty);
        $this->assertSame(1, $stale->payments()->count());

        $old = ['placed_at' => now()->subMinutes(121)];
        $cod = Order::factory()->create($old + ['payment_method' => 'cod']);
        $transfer = Order::factory()->create($old + ['payment_method' => 'bank_transfer']);
        $installment = Order::factory()->create($old + ['payment_method' => 'installment']);
        $paid = Order::factory()->create($old + ['payment_method' => 'momo', 'paid_total' => 1_000_000, 'payment_status' => PaymentStatus::DepositPaid]);
        $confirmed = Order::factory()->confirmed()->create($old + ['payment_method' => 'payos']);
        $paying = Order::factory()->create($old + ['payment_method' => 'zalopay']);
        Payment::factory()->for($paying)->gateway('zalopay')->create(['expires_at' => now()->addMinutes(150)]);

        $this->travel(121)->minutes();
        $fresh = Order::factory()->create(['payment_method' => 'momo', 'placed_at' => now()->subMinutes(30)]);
        $this->artisan('orders:cancel-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $stale->fresh()->status);
        $this->assertSame('Tự động huỷ do chưa thanh toán sau 120 phút.', $stale->fresh()->cancel_reason);
        $this->assertSame('Tự động huỷ do chưa thanh toán sau 120 phút.', $stale->statusHistories()->get()->last()->note);
        $this->assertSame(10, $product->fresh()->stock_qty);
        $this->assertSame(0, $product->fresh()->sold_count);

        foreach ([$cod, $transfer, $installment, $paid, $paying, $fresh] as $order) {
            $this->assertSame(OrderStatus::Pending, $order->fresh()->status, $order->payment_method);
        }

        $this->assertSame(OrderStatus::Confirmed, $confirmed->fresh()->status);

        // A second run finds nothing new.
        $this->artisan('orders:cancel-stale')->expectsOutputToContain('Đã tự động huỷ 0 đơn hàng')->assertSuccessful();
        $this->assertSame(10, $product->fresh()->stock_qty);
    }

    public function test_the_stale_delay_is_configurable(): void
    {
        config(['payment.stale_order_cancel_minutes' => 30]);
        $order = Order::factory()->create(['payment_method' => 'vnpay', 'placed_at' => now()->subMinutes(45)]);

        $this->artisan('orders:cancel-stale')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame('Tự động huỷ do chưa thanh toán sau 30 phút.', $order->fresh()->cancel_reason);
    }

    public function test_a_late_payment_for_an_auto_cancelled_order_is_booked_and_flagged_for_staff(): void
    {
        $product = $this->product(5_000_000, ['stock_qty' => 10]);
        $this->addSale($product, 1);
        $order = $this->place('vnpay');
        $payment = $order->payments()->sole();

        $this->travel(121)->minutes();
        $this->artisan('payments:expire-pending')->assertSuccessful();
        $this->artisan('orders:cancel-stale')->assertSuccessful();
        $this->assertSame(PaymentTxnStatus::Expired, $payment->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock_qty);

        app(PaymentManager::class)->markSucceeded($payment->fresh(), ['vnp_ResponseCode' => '00'], 'LATE1', $payment->amount);

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame($payment->amount, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(PaymentTxnStatus::Succeeded, $payment->fresh()->status);

        $note = $order->statusHistories()->get()->last()->note;
        $this->assertStringContainsString('cần liên hệ hoàn tiền', $note);
        $this->assertStringContainsString('trả lại kho', $note);

        // Stock is not taken again; staff decide (refund, or reopen by hand).
        $this->assertSame(10, $product->fresh()->stock_qty);

        // Staff can refund it from the cancelled state.
        $this->assertTrue($order->canTransitionTo(OrderStatus::Refunded));

        // The customer is not told the order is being prepared.
        $html = (new OrderPaidMail($order, $payment->fresh()))->render();
        $this->assertStringContainsString('đã được huỷ trước khi khoản thanh toán về tới Toshiko', $html);
        $this->assertStringNotContainsString('đang được chuẩn bị', $html);
    }
}
