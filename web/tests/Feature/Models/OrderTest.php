<?php

namespace Tests\Feature\Models;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Enums\RentalUnit;
use App\Events\OrderStatusChanged;
use App\Models\Coupon;
use App\Models\CrmSyncLog;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalContract;
use App\Models\RentalPlan;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class OrderTest extends ModelTestCase
{
    // -----------------------------------------------------------------
    // Code & access token
    // -----------------------------------------------------------------

    public function test_generate_code_has_the_documented_shape(): void
    {
        $this->travelTo('2025-11-29 10:00:00');

        $code = Order::generateCode();

        $this->assertMatchesRegularExpression('/^DH251129-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{5}$/', $code);
        $this->assertSame(14, strlen($code));
    }

    public function test_generated_codes_avoid_ambiguous_characters(): void
    {
        $suffixes = '';

        for ($i = 0; $i < 200; $i++) {
            $suffixes .= substr(Order::generateCode(), -5);
        }

        $this->assertSame(1000, strlen($suffixes));
        $this->assertDoesNotMatchRegularExpression('/[ILO01a-z]/', $suffixes);
        // 31 symbols over 1000 draws: all of them show up unless the generator is badly skewed.
        $this->assertGreaterThanOrEqual(28, count(array_unique(str_split($suffixes))));
    }

    public function test_generate_code_never_returns_a_code_that_is_already_taken(): void
    {
        $this->travelTo('2025-11-29 10:00:00');

        // Every code handed out is free at that moment, so saving it can never hit the unique index.
        for ($i = 0; $i < 50; $i++) {
            $code = Order::generateCode();
            $this->assertDatabaseMissing('orders', ['code' => $code]);
            Order::factory()->create(['code' => $code]);
        }

        $this->assertSame(50, Order::query()->distinct()->count('code'));
    }

    public function test_code_token_and_placed_at_are_filled_on_creating(): void
    {
        $this->travelTo('2026-03-05 09:30:00');

        $order = Order::create([
            'payment_method' => 'cod',
            'customer_name' => 'Nguyễn Văn An',
            'customer_phone' => '0981 580 000',
        ]);

        $this->assertMatchesRegularExpression('/^DH260305-[A-Z2-9]{5}$/', $order->code);
        $this->assertSame(40, strlen($order->access_token));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $order->access_token);
        $this->assertTrue($order->placed_at->equalTo('2026-03-05 09:30:00'));
        $this->assertSame('0981580000', $order->customer_phone);

        // Defaults are on the instance and in the database.
        $this->assertSame(OrderStatus::Pending, $order->status);
        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Pending, $fresh->status);
        $this->assertSame(PaymentStatus::Unpaid, $fresh->payment_status);
        $this->assertSame(PaymentOption::Full, $fresh->payment_option);
        $this->assertSame('web', $fresh->source);
        $this->assertSame(0, $fresh->paid_total);
        $this->assertFalse($fresh->wants_vat_invoice);
        $this->assertSame($order->access_token, $fresh->access_token);
    }

    public function test_explicit_code_is_kept_and_tokens_differ_between_orders(): void
    {
        $first = Order::factory()->create(['code' => 'DH250101-ABCDE']);
        $second = Order::factory()->create();

        $this->assertSame('DH250101-ABCDE', $first->code);
        $this->assertNotSame($first->access_token, $second->access_token);
        $this->assertNotSame($first->code, $second->code);
    }

    public function test_access_token_is_not_mass_assignable_and_is_hidden(): void
    {
        $order = Order::factory()->create();

        $this->assertArrayNotHasKey('access_token', $order->toArray());
        $this->assertNotContains('access_token', $order->getFillable());

        $this->expectException(MassAssignmentException::class);

        $order->update(['access_token' => 'guessable']);
    }

    public function test_url_and_signed_url(): void
    {
        $order = Order::factory()->create(['code' => 'DH251129-4F7K2']);

        $this->assertSame('/don-hang/DH251129-4F7K2', $order->url);
        $this->assertSame('/don-hang/DH251129-4F7K2?t='.$order->access_token, $order->signedUrl());

        $this->assertTrue($order->hasValidAccessToken($order->access_token));
        $this->assertFalse($order->hasValidAccessToken(strtolower($order->access_token).'x'));
        $this->assertFalse($order->hasValidAccessToken(''));
        $this->assertFalse($order->hasValidAccessToken(null));
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function test_relationships(): void
    {
        $customer = Customer::factory()->create();
        $coupon = Coupon::factory()->create(['code' => 'TOSHIKO10']);
        $order = Order::factory()->forCustomer($customer)->create(['coupon_code' => 'TOSHIKO10']);

        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->for($product)->create(['name' => 'Màu be']);
        $plan = RentalPlan::factory()->for($product)->create();

        $sale = OrderItem::factory()->for($order)->for($product)->create(['variant_id' => $variant->id, 'variant_name' => 'Màu be']);
        $rental = OrderItem::factory()->for($order)->for($product)->rental()->create(['rental_plan_id' => $plan->id]);
        $payment = Payment::factory()->for($order)->create();
        $history = OrderStatusHistory::factory()->for($order)->create();
        $contract = RentalContract::factory()->for($order)->create(['order_item_id' => $rental->id, 'customer_id' => $customer->id]);
        $log = CrmSyncLog::factory()->forSyncable($order)->create();

        $order->refresh();

        $this->assertSame([$sale->id, $rental->id], $order->items->pluck('id')->all());
        $this->assertTrue($order->payments->first()->is($payment));
        $this->assertTrue($order->statusHistories->first()->is($history));
        $this->assertTrue($order->customer->is($customer));
        $this->assertTrue($order->rentalContracts->first()->is($contract));
        $this->assertTrue($order->coupon->is($coupon));
        $this->assertTrue($order->crmSyncLogs->first()->is($log));
        $this->assertTrue($log->syncable->is($order));

        $this->assertTrue($customer->orders->first()->is($order));
        $this->assertTrue($customer->rentalContracts->first()->is($contract));

        $this->assertTrue($sale->order->is($order));
        $this->assertTrue($sale->product->is($product));
        $this->assertTrue($sale->variant->is($variant));
        $this->assertTrue($rental->rentalPlan->is($plan));
        $this->assertTrue($rental->rentalContract->is($contract));
        $this->assertTrue($payment->order->is($order));
        $this->assertTrue($history->order->is($order));
        $this->assertTrue($contract->order->is($order));
        $this->assertTrue($contract->orderItem->is($rental));
        $this->assertTrue($contract->customer->is($customer));
        $this->assertTrue($contract->product->is($product));

        $this->assertSame($product->name.' – Màu be', $sale->display_name);
        $this->assertSame($product->name, $rental->display_name);
        $this->assertTrue($sale->isSale());
        $this->assertTrue($rental->isRental());
        $this->assertSame(RentalUnit::Month, $rental->rental_unit);
        $this->assertSame(LineType::Rental, $rental->line_type);
        $this->assertTrue($rental->rental_end_date->isAfter($rental->rental_start_date));
    }

    public function test_deleting_an_order_removes_its_lines_payments_and_history_but_keeps_the_customer(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->forCustomer($customer)->withItems(2)->create();
        Payment::factory()->for($order)->create();
        $order->transitionTo(OrderStatus::Confirmed);

        $order->delete();

        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('payments', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('order_status_histories', ['order_id' => $order->id]);
        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
    }

    public function test_deleting_a_customer_keeps_the_order(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->forCustomer($customer)->create();

        $customer->delete();

        $this->assertNull($order->fresh()->customer_id);
        $this->assertSame($customer->name, $order->fresh()->customer_name);
    }

    // -----------------------------------------------------------------
    // Money helpers
    // -----------------------------------------------------------------

    public function test_amount_outstanding_and_is_paid_for_a_plain_sale(): void
    {
        $order = Order::factory()->create(['subtotal' => 27_990_000, 'shipping_fee' => 0]);

        $this->assertSame(27_990_000, $order->payableTotal());
        $this->assertSame(27_990_000, $order->amountOutstanding());
        $this->assertSame(27_990_000, $order->amountDueNowOutstanding());
        $this->assertFalse($order->isPaid());
        $this->assertSame(PaymentStatus::Unpaid, $order->paymentStatusFromTotals());

        $order->paid_total = 27_990_000;
        $this->assertSame(0, $order->amountOutstanding());
        $this->assertSame(PaymentStatus::Paid, $order->paymentStatusFromTotals());

        // Overpayment never yields a negative balance.
        $order->paid_total = 30_000_000;
        $this->assertSame(0, $order->amountOutstanding());
        $this->assertSame(0, $order->amountDueNowOutstanding());

        $order->payment_status = PaymentStatus::Paid;
        $this->assertTrue($order->isPaid());
    }

    public function test_amount_outstanding_with_a_deposit(): void
    {
        $order = Order::factory()->create([
            'subtotal' => 20_000_000,
            'payment_option' => PaymentOption::Deposit,
            'amount_due_now' => 6_000_000,
        ]);

        $this->assertSame(20_000_000, $order->payableTotal());
        $this->assertSame(20_000_000, $order->amountOutstanding());
        $this->assertSame(6_000_000, $order->amountDueNowOutstanding());

        $order->paid_total = 6_000_000;
        $this->assertSame(14_000_000, $order->amountOutstanding());
        $this->assertSame(0, $order->amountDueNowOutstanding());
        $this->assertSame(PaymentStatus::DepositPaid, $order->paymentStatusFromTotals());

        $order->paid_total = 20_000_000;
        $this->assertSame(PaymentStatus::Paid, $order->paymentStatusFromTotals());
    }

    public function test_month_rental_paid_in_full_only_needs_the_first_period_and_the_deposit(): void
    {
        // 12 months × 6.000.000 with a 10.000.000 deposit: 6 + 10 due now, 72 in total.
        $order = Order::factory()->create([
            'subtotal' => 0,
            'rental_total' => 72_000_000,
            'deposit_total' => 10_000_000,
            'amount_due_now' => 16_000_000,
            'payment_option' => PaymentOption::Full,
        ]);

        $this->assertSame(72_000_000, $order->grand_total);
        $this->assertSame(16_000_000, $order->payableTotal());
        $this->assertSame(16_000_000, $order->amountOutstanding());

        $order->paid_total = 16_000_000;
        $this->assertSame(0, $order->amountOutstanding());
        $this->assertSame(PaymentStatus::Paid, $order->paymentStatusFromTotals());
    }

    // -----------------------------------------------------------------
    // Status transitions
    // -----------------------------------------------------------------

    public function test_transition_to_walks_the_happy_path_and_records_everything(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $admin = User::factory()->create();
        $order = Order::factory()->create();

        $this->travelTo('2026-02-01 08:00:00');
        $returned = $order->transitionTo(OrderStatus::Confirmed, 'Đã gọi xác nhận', $admin->id);

        $this->assertSame($order, $returned);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertTrue($order->confirmed_at->equalTo('2026-02-01 08:00:00'));

        $this->travelTo('2026-02-02 08:00:00');
        $order->transitionTo(OrderStatus::Processing);
        $order->transitionTo(OrderStatus::Shipping, 'Giao qua đội lắp đặt Hà Nội');

        $this->travelTo('2026-02-03 15:00:00');
        $order->transitionTo(OrderStatus::Completed);

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Completed, $fresh->status);
        $this->assertTrue($fresh->confirmed_at->equalTo('2026-02-01 08:00:00'));
        $this->assertTrue($fresh->completed_at->equalTo('2026-02-03 15:00:00'));
        $this->assertNull($fresh->cancelled_at);

        $histories = $fresh->load('statusHistories.user')->statusHistories;
        $this->assertSame(
            [['pending', 'confirmed'], ['confirmed', 'processing'], ['processing', 'shipping'], ['shipping', 'completed']],
            $histories->map(fn (OrderStatusHistory $h): array => [$h->from_status->value, $h->to_status->value])->all(),
        );
        $this->assertSame('Đã gọi xác nhận', $histories[0]->note);
        $this->assertTrue($histories[0]->user->is($admin));
        $this->assertNull($histories[1]->note);
        $this->assertNull($histories[1]->user_id);
        $this->assertSame('Giao qua đội lắp đặt Hà Nội', $histories[2]->note);
        $this->assertTrue($histories[3]->created_at->equalTo('2026-02-03 15:00:00'));
        $this->assertTrue($admin->orderStatusHistories->first()->is($histories[0]));

        Event::assertDispatchedTimes(OrderStatusChanged::class, 4);
        Event::assertDispatched(
            OrderStatusChanged::class,
            fn (OrderStatusChanged $event): bool => $event->order->is($order)
                && $event->from === OrderStatus::Shipping
                && $event->to === OrderStatus::Completed,
        );
    }

    /**
     * @return array<string, array{0: OrderStatus, 1: OrderStatus}>
     */
    public static function invalidTransitionProvider(): array
    {
        return [
            'pending cannot skip to processing' => [OrderStatus::Pending, OrderStatus::Processing],
            'pending cannot skip to completed' => [OrderStatus::Pending, OrderStatus::Completed],
            'pending cannot stay pending' => [OrderStatus::Pending, OrderStatus::Pending],
            'pending cannot be refunded' => [OrderStatus::Pending, OrderStatus::Refunded],
            'confirmed cannot go back to pending' => [OrderStatus::Confirmed, OrderStatus::Pending],
            'confirmed cannot skip to shipping' => [OrderStatus::Confirmed, OrderStatus::Shipping],
            'shipping cannot be cancelled' => [OrderStatus::Shipping, OrderStatus::Cancelled],
            'shipping cannot go back' => [OrderStatus::Shipping, OrderStatus::Processing],
            'completed cannot be cancelled' => [OrderStatus::Completed, OrderStatus::Cancelled],
            'completed cannot reopen' => [OrderStatus::Completed, OrderStatus::Shipping],
            'cancelled cannot be confirmed' => [OrderStatus::Cancelled, OrderStatus::Confirmed],
            'refunded is final' => [OrderStatus::Refunded, OrderStatus::Completed],
            'refunded cannot be refunded again' => [OrderStatus::Refunded, OrderStatus::Refunded],
        ];
    }

    #[DataProvider('invalidTransitionProvider')]
    public function test_invalid_transition_throws_and_changes_nothing(OrderStatus $from, OrderStatus $to): void
    {
        Event::fake([OrderStatusChanged::class]);
        $order = Order::factory()->paid()->create(['status' => $from]);

        try {
            $order->transitionTo($to, 'không hợp lệ');
            $this->fail("Transition {$from->value} → {$to->value} should have been rejected.");
        } catch (DomainException $e) {
            $this->assertStringContainsString($order->code, $e->getMessage());
            $this->assertStringContainsString($from->label(), $e->getMessage());
            $this->assertStringContainsString($to->label(), $e->getMessage());
        }

        $this->assertSame($from, $order->status);
        $this->assertSame($from, $order->fresh()->status);
        $this->assertSame(0, $order->statusHistories()->count());
        $this->assertFalse($order->canTransitionTo($to));
        Event::assertNotDispatched(OrderStatusChanged::class);
    }

    /**
     * @return array<string, array{0: OrderStatus}>
     */
    public static function cancellableStatusProvider(): array
    {
        return [
            'pending' => [OrderStatus::Pending],
            'confirmed' => [OrderStatus::Confirmed],
            'processing' => [OrderStatus::Processing],
        ];
    }

    #[DataProvider('cancellableStatusProvider')]
    public function test_cancellation_is_allowed_until_shipping_and_keeps_the_reason(OrderStatus $from): void
    {
        $this->travelTo('2026-04-10 11:00:00');
        $order = Order::factory()->create(['status' => $from]);

        $this->assertTrue($order->canBeCancelled());

        $order->transitionTo(OrderStatus::Cancelled, 'Khách đổi ý');

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Cancelled, $fresh->status);
        $this->assertTrue($fresh->cancelled_at->equalTo('2026-04-10 11:00:00'));
        $this->assertSame('Khách đổi ý', $fresh->cancel_reason);
        $this->assertFalse($fresh->canBeCancelled());
    }

    public function test_an_existing_cancel_reason_is_not_overwritten_by_the_note(): void
    {
        $order = Order::factory()->create(['cancel_reason' => 'Hết hàng']);

        $order->transitionTo(OrderStatus::Cancelled, 'Ghi chú nội bộ');

        $this->assertSame('Hết hàng', $order->fresh()->cancel_reason);
        $this->assertSame('Ghi chú nội bộ', $order->statusHistories()->first()->note);
    }

    public function test_refund_after_completion_marks_the_payment_refunded(): void
    {
        $order = Order::factory()->paid()->completed()->create();

        $order->transitionTo(OrderStatus::Refunded, 'Hoàn tiền do lỗi sản phẩm');

        $fresh = $order->fresh();
        $this->assertSame(OrderStatus::Refunded, $fresh->status);
        $this->assertSame(PaymentStatus::Refunded, $fresh->payment_status);
        $this->assertTrue($fresh->status->isFinal());
    }

    public function test_a_cancelled_order_can_only_be_refunded_when_money_was_received(): void
    {
        $paid = Order::factory()->paid()->cancelled()->create();
        $unpaid = Order::factory()->cancelled()->create();

        $this->assertTrue($paid->canTransitionTo(OrderStatus::Refunded));
        $this->assertFalse($unpaid->canTransitionTo(OrderStatus::Refunded));

        $paid->transitionTo(OrderStatus::Refunded);
        $this->assertSame(OrderStatus::Refunded, $paid->fresh()->status);

        $this->expectException(DomainException::class);
        $unpaid->transitionTo(OrderStatus::Refunded);
    }

    public function test_transition_is_validated_against_the_stored_status_not_a_stale_instance(): void
    {
        $order = Order::factory()->create();
        $stale = Order::query()->findOrFail($order->id);

        // Someone else cancels the order in the meantime.
        $order->transitionTo(OrderStatus::Cancelled, 'Khách huỷ qua điện thoại');

        try {
            $stale->transitionTo(OrderStatus::Confirmed);
            $this->fail('A cancelled order must not be confirmed from a stale instance.');
        } catch (DomainException) {
            // expected
        }

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $stale->status, 'The stale instance adopts the stored status.');
        $this->assertSame(1, $order->statusHistories()->count());
    }

    public function test_status_changed_event_waits_for_the_surrounding_transaction(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $order = Order::factory()->create();

        DB::transaction(function () use ($order): void {
            $order->transitionTo(OrderStatus::Confirmed);

            Event::assertNotDispatched(OrderStatusChanged::class);
        });

        Event::assertDispatchedTimes(OrderStatusChanged::class, 1);
    }

    public function test_status_changed_event_is_dropped_when_the_surrounding_transaction_rolls_back(): void
    {
        Event::fake([OrderStatusChanged::class]);
        $order = Order::factory()->create();

        try {
            DB::transaction(function () use ($order): void {
                $order->transitionTo(OrderStatus::Confirmed);

                throw new RuntimeException('payment capture failed');
            });
        } catch (RuntimeException) {
            // expected
        }

        Event::assertNotDispatched(OrderStatusChanged::class);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        $this->assertSame(0, $order->statusHistories()->count());
    }

    // -----------------------------------------------------------------
    // Scopes & attribution
    // -----------------------------------------------------------------

    public function test_scopes(): void
    {
        $pending = Order::factory()->create(['customer_phone' => '0981580000']);
        $confirmed = Order::factory()->confirmed()->paid()->create(['customer_phone' => '0912345678']);
        $cancelled = Order::factory()->cancelled()->create(['customer_phone' => '0981580000']);

        $this->assertSame([$pending->id], Order::query()->withStatus(OrderStatus::Pending)->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$pending->id, $cancelled->id],
            Order::query()->withStatus(OrderStatus::Pending, OrderStatus::Cancelled)->pluck('id')->all(),
        );
        $this->assertSame([$confirmed->id], Order::query()->paid()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$pending->id, $cancelled->id], Order::query()->forPhone('+84 981.580.000')->pluck('id')->all());
        $this->assertSame([], Order::query()->forPhone(null)->pluck('id')->all());
        $this->assertCount(3, Order::query()->notSyncedToCrm()->get());

        $confirmed->forceFill(['crm_synced_at' => now(), 'crm_order_id' => 'CRM-1'])->save();
        $this->assertTrue($confirmed->isSyncedToCrm());
        $this->assertCount(2, Order::query()->notSyncedToCrm()->get());
    }

    public function test_over_long_attribution_values_are_clamped_instead_of_breaking_the_order(): void
    {
        $order = Order::factory()->create([
            'utm_source' => str_repeat('g', 400),
            'utm_campaign' => str_repeat('ế', 300),
            'fbclid' => str_repeat('F', 1000),
            'gclid' => 'short',
            'ip' => str_repeat('1', 80),
            'source' => str_repeat('s', 90),
            'referrer' => 'https://example.com/'.str_repeat('r', 3000),
            'landing_page' => '/ghe-massage?'.str_repeat('q', 3000),
            'user_agent' => str_repeat('Mozilla ', 200),
        ])->fresh();

        $this->assertSame(255, mb_strlen($order->utm_source));
        $this->assertSame(str_repeat('ế', 255), $order->utm_campaign);
        $this->assertSame(255, strlen($order->fbclid));
        $this->assertSame('short', $order->gclid);
        $this->assertSame(45, strlen($order->ip));
        $this->assertSame(50, strlen($order->source));
        $this->assertSame(3020, strlen($order->referrer), 'TEXT columns keep the full value.');
        $this->assertSame(3013, strlen($order->landing_page));
        $this->assertSame(1600, strlen($order->user_agent));
    }

    public function test_casts(): void
    {
        $order = Order::factory()->create([
            'installment' => ['provider' => 'Thẻ tín dụng VPBank', 'tenor_months' => 6, 'monthly' => 4_665_000],
            'wants_vat_invoice' => 1,
        ])->fresh();

        $this->assertSame(['provider' => 'Thẻ tín dụng VPBank', 'tenor_months' => 6, 'monthly' => 4_665_000], $order->installment);
        $this->assertTrue($order->wants_vat_invoice);
        $this->assertIsInt($order->grand_total);

        $payment = Payment::factory()->for($order)->create([
            'purpose' => PaymentPurpose::Deposit,
            'request_payload' => ['vnp_Amount' => 100],
        ])->fresh();

        $this->assertSame(PaymentPurpose::Deposit, $payment->purpose);
        $this->assertSame(PaymentTxnStatus::Pending, $payment->status);
        $this->assertSame(['vnp_Amount' => 100], $payment->request_payload);
        $this->assertNull($payment->ipn_payload);
    }
}
