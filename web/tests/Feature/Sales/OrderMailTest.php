<?php

namespace Tests\Feature\Sales;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderPaidMail;
use App\Mail\OrderPlacedMail;
use App\Mail\OrderStatusMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Payment\PaymentManager;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class OrderMailTest extends SalesTestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(array $attributes = []): Order
    {
        $order = Order::factory()->create($attributes + [
            'customer_name' => 'Nguyễn Văn An',
            'customer_phone' => '0912345678',
            'customer_email' => 'an@example.com',
            'payment_method' => 'bank_transfer',
            'subtotal' => 27_990_000,
            'rental_total' => 0,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'deposit_total' => 0,
            'grand_total' => 27_990_000,
            'amount_due_now' => 27_990_000,
            'paid_total' => 0,
        ]);

        OrderItem::factory()->for($order)->create([
            'product_name' => 'Ghế massage Toshiko T90',
            'variant_name' => null,
            'line_type' => LineType::Sale,
            'unit_price' => 27_990_000,
            'quantity' => 1,
            'line_total' => 27_990_000,
        ]);

        return $order;
    }

    public function test_placing_an_order_queues_the_customer_and_shop_mails(): void
    {
        Mail::fake();
        Settings::set('checkout.order_notify_email', 'donhang@toshiko.test, kho@toshiko.test');

        $this->addSale($this->product(10_000_000));
        $this->post('/thanh-toan', $this->checkoutForm())->assertSessionHasNoErrors();

        $order = Order::query()->sole();

        Mail::assertQueued(OrderPlacedMail::class, fn (OrderPlacedMail $mail): bool => $mail->hasTo('an@example.com') && $mail->order->is($order));
        Mail::assertQueued(NewOrderAdminMail::class, fn (NewOrderAdminMail $mail): bool => $mail->hasTo('donhang@toshiko.test') && $mail->hasTo('kho@toshiko.test'));
        Mail::assertQueuedCount(2);
    }

    public function test_no_customer_mail_without_an_address_and_no_shop_mail_without_the_setting(): void
    {
        Mail::fake();

        $this->addSale($this->product(10_000_000));
        $this->post('/thanh-toan', $this->checkoutForm(['customer_email' => '']))->assertSessionHasNoErrors();

        Mail::assertNothingQueued();
        $this->assertNull(Order::query()->sole()->customer_email);
    }

    public function test_a_mail_failure_never_breaks_checkout(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP is down'));

        $this->addSale($this->product(10_000_000));
        $response = $this->post('/thanh-toan', $this->checkoutForm());

        $order = Order::query()->sole();
        $response->assertRedirect($order->url);
        $this->assertSame([], $this->lineIds());
    }

    public function test_the_mails_are_queued_mailables(): void
    {
        $order = $this->order();

        foreach ([new OrderPlacedMail($order), new NewOrderAdminMail($order), new OrderStatusMail($order, OrderStatus::Shipping)] as $mail) {
            $this->assertInstanceOf(ShouldQueue::class, $mail);
        }
    }

    public function test_the_order_confirmation_has_items_totals_bank_instructions_and_the_signed_link(): void
    {
        $order = $this->order(['note' => 'Giao <b>sau 18h</b>']);
        $mail = new OrderPlacedMail($order);

        $mail->assertHasSubject("[Toshiko] Xác nhận đơn hàng {$order->code}");
        $mail->assertSeeInHtml('Cảm ơn bạn đã đặt hàng!');
        $mail->assertSeeInHtml('Ghế massage Toshiko T90');
        $mail->assertSeeInHtml('27.990.000đ');
        $mail->assertSeeInHtml('Thông tin chuyển khoản');
        $mail->assertSeeInHtml('Nội dung chuyển khoản');
        $mail->assertSeeInHtml('https://toshiko.test/don-hang/'.$order->code.'?t='.$order->access_token, false);
        $mail->assertSeeInHtml('#4C2A92', false);
        $mail->assertSeeInHtml('Giao &lt;b&gt;sau 18h&lt;/b&gt;', false);
        $mail->assertDontSeeInHtml('<b>sau 18h</b>', false);

        $mail->assertSeeInText('Xin chào Nguyễn Văn An');
        $mail->assertSeeInText('THÔNG TIN CHUYỂN KHOẢN');
        $mail->assertSeeInText('TỔNG CỘNG: 27.990.000đ');
        $mail->assertSeeInText('https://toshiko.test/don-hang/'.$order->code.'?t='.$order->access_token);
        $mail->assertDontSeeInText('<td');
    }

    public function test_the_order_confirmation_explains_cod_and_rental(): void
    {
        $order = $this->order(['payment_method' => 'cod', 'rental_total' => 16_000_000, 'deposit_total' => 5_000_000, 'grand_total' => 43_990_000, 'amount_due_now' => 40_990_000]);
        OrderItem::factory()->for($order)->create([
            'product_name' => 'Xe nâng điện Toshiko FB20',
            'line_type' => LineType::Rental,
            'unit_price' => 8_000_000,
            'quantity' => 1,
            'line_total' => 16_000_000,
            'rental_unit' => 'month',
            'rental_duration' => 2,
            'rental_start_date' => '2026-12-10',
            'rental_end_date' => '2027-02-10',
            'rental_deposit' => 5_000_000,
        ]);

        $mail = new OrderPlacedMail($order);

        $mail->assertSeeInHtml('Thanh toán khi nhận hàng');
        $mail->assertSeeInHtml('40.990.000đ');
        $mail->assertSeeInHtml('Thuê 2 tháng (10/12/2026 – 10/02/2027)');
        $mail->assertSeeInHtml('hợp đồng thuê');
        $mail->assertSeeInText('Tiền cọc: 5.000.000đ (hoàn lại)');
        $mail->assertSeeInText('Thanh toán đợt đầu: 40.990.000đ');
    }

    public function test_the_shop_notification_summarises_the_order(): void
    {
        $order = $this->order(['utm_source' => 'google', 'utm_medium' => 'cpc']);
        $mail = new NewOrderAdminMail($order);

        $mail->assertHasSubject("Đơn hàng mới {$order->code} – Nguyễn Văn An – 27.990.000đ");
        $mail->assertSeeInHtml('0912345678');
        $mail->assertSeeInHtml('google / cpc');
        $mail->assertSeeInHtml('https://toshiko.test/backend', false);
        $mail->assertSeeInText('ĐƠN HÀNG MỚI '.$order->code);
    }

    public function test_a_successful_payment_mails_the_customer(): void
    {
        Mail::fake();

        $order = $this->order(['grand_total' => 27_990_000, 'amount_due_now' => 27_990_000]);
        $payment = Payment::factory()->for($order)->create(['gateway' => 'bank_transfer', 'amount' => 27_990_000, 'status' => PaymentTxnStatus::Pending]);

        app(PaymentManager::class)->markSucceeded($payment, ['source' => 'test'], 'FT123');

        Mail::assertQueued(OrderPaidMail::class, fn (OrderPaidMail $mail): bool => $mail->hasTo('an@example.com') && $mail->payment->is($payment));
        // Confirmed by the payment itself: no second "confirmed" mail.
        Mail::assertNotQueued(OrderStatusMail::class);

        $mail = new OrderPaidMail($order->fresh(), $payment->fresh());
        $mail->assertHasSubject("[Toshiko] Đã nhận thanh toán đơn hàng {$order->code}");
        $mail->assertSeeInHtml('Toshiko đã nhận thanh toán');
        $mail->assertSeeInHtml('27.990.000đ');
        $mail->assertSeeInText('Đã thanh toán: 27.990.000đ');
    }

    public function test_meaningful_status_changes_mail_the_customer(): void
    {
        Mail::fake();

        $order = $this->order(['payment_method' => 'cod']);

        $order->transitionTo(OrderStatus::Confirmed);
        $order->transitionTo(OrderStatus::Processing);
        $order->transitionTo(OrderStatus::Shipping);
        $order->transitionTo(OrderStatus::Completed);

        Mail::assertQueued(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->status === OrderStatus::Confirmed);
        Mail::assertQueued(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->status === OrderStatus::Shipping);
        Mail::assertQueued(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->status === OrderStatus::Completed);
        Mail::assertNotQueued(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->status === OrderStatus::Processing);
        Mail::assertQueuedCount(3);
    }

    public function test_cancelling_mails_the_customer_and_nothing_is_sent_without_an_address(): void
    {
        Mail::fake();

        $this->order()->transitionTo(OrderStatus::Cancelled, 'Khách đổi ý');
        Mail::assertQueued(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->status === OrderStatus::Cancelled);

        $silent = $this->order(['customer_email' => null]);
        $silent->transitionTo(OrderStatus::Confirmed);
        OrderPlaced::dispatch($silent);
        OrderPaid::dispatch($silent, Payment::factory()->for($silent)->create());

        Mail::assertQueuedCount(1);
    }

    public function test_the_status_mail_renders_for_every_notified_status(): void
    {
        $order = $this->order();

        foreach (OrderStatusMail::NOTIFIED as $status) {
            $mail = new OrderStatusMail($order, $status);

            $mail->assertSeeInHtml($order->code);
            $mail->assertSeeInHtml($status->label());
            $mail->assertSeeInText('Trạng thái: '.$status->label());
        }

        (new OrderStatusMail($order, OrderStatus::Shipping))->assertHasSubject("[Toshiko] Đơn hàng {$order->code} đang được giao");
        (new OrderStatusMail($order, OrderStatus::Cancelled))->assertSeeInHtml('Đơn hàng đã huỷ');
    }
}
