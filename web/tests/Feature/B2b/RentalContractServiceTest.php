<?php

namespace Tests\Feature\B2b;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RentalContract;
use App\Services\B2b\RentalContractService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RentalContractServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Queue::fake();
        $this->travelTo(now()->setDate(2026, 3, 10)->startOfDay()->addHours(9));
    }

    private function service(): RentalContractService
    {
        return app(RentalContractService::class);
    }

    private function order(OrderStatus $status = OrderStatus::Confirmed, int $items = 1): Order
    {
        $order = Order::factory()->status($status)->withRentalItems($items)->create();
        $order->update(['deposit_total' => (int) $order->items()->sum('rental_deposit')]);

        return $order->fresh();
    }

    public function test_creates_one_contract_per_rental_item_with_line_data(): void
    {
        $order = $this->order(items: 2);
        $order->items->first()->update(['quantity' => 2, 'rental_deposit' => 10_000_000, 'unit_price' => 4_000_000]);
        OrderItem::factory()->for($order)->create(); // a sale line gets no contract

        $contracts = $this->service()->createForOrder($order);

        $this->assertCount(2, $contracts);
        $contract = RentalContract::query()->where('order_item_id', $order->items->first()->id)->firstOrFail();
        $item = $order->items->first()->fresh();
        $this->assertMatchesRegularExpression('/^HD-\d{6}-[A-Z0-9]{5}$/', $contract->code);
        $this->assertSame($order->id, $contract->order_id);
        $this->assertSame($item->product_id, $contract->product_id);
        $this->assertSame(2, $contract->quantity);
        $this->assertSame(RentalUnit::Month, $contract->unit);
        $this->assertSame(4_000_000, $contract->price_per_unit);
        $this->assertSame(10_000_000, $contract->deposit_amount);
        $this->assertSame($item->rental_start_date->toDateString(), $contract->start_date->toDateString());
        $this->assertSame($item->rental_end_date->toDateString(), $contract->end_date->toDateString());
        $this->assertSame(RentalContractStatus::Pending, $contract->status);
        $this->assertSame(DepositStatus::Pending, $contract->deposit_status);
        $this->assertSame($contract->start_date->addMonthNoOverflow()->toDateString(), $contract->next_billing_date->toDateString());
    }

    public function test_is_idempotent(): void
    {
        $order = $this->order(items: 2);

        $this->service()->createForOrder($order);
        $this->service()->createForOrder($order);
        $codes = RentalContract::query()->pluck('code')->all();
        $this->service()->createForOrder($order->fresh());

        $this->assertSame(2, RentalContract::query()->count());
        $this->assertSame($codes, RentalContract::query()->pluck('code')->all());
    }

    public function test_pending_and_cancelled_orders_get_no_contract(): void
    {
        $this->assertCount(0, $this->service()->createForOrder($this->order(OrderStatus::Pending)));
        $this->assertCount(0, $this->service()->createForOrder($this->order(OrderStatus::Cancelled)));
        $this->assertSame(0, RentalContract::query()->count());
    }

    public function test_confirming_an_order_creates_contracts_through_the_listener_once(): void
    {
        $order = $this->order(OrderStatus::Pending);

        $order->transitionTo(OrderStatus::Confirmed);
        $this->assertSame(1, RentalContract::query()->where('order_id', $order->id)->count());

        $order->fresh()->transitionTo(OrderStatus::Processing);
        $this->assertSame(1, RentalContract::query()->where('order_id', $order->id)->count());
    }

    public function test_deposit_is_held_only_when_paid_total_covers_it(): void
    {
        $order = $this->order();
        $order->update(['paid_total' => 1_000_000]);
        $this->service()->createForOrder($order);
        $this->assertSame(DepositStatus::Pending, RentalContract::query()->firstOrFail()->deposit_status);

        $order->update(['paid_total' => $order->deposit_total]);
        $this->service()->createForOrder($order->fresh());
        $this->assertSame(DepositStatus::Held, RentalContract::query()->firstOrFail()->deposit_status);
        $this->assertSame(1, RentalContract::query()->count());
    }

    public function test_payment_after_confirmation_holds_the_deposit_through_the_listener(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $order->transitionTo(OrderStatus::Confirmed);
        $this->assertSame(DepositStatus::Pending, RentalContract::query()->firstOrFail()->deposit_status);

        $order->update(['paid_total' => $order->grand_total + $order->deposit_total, 'payment_status' => 'paid']);
        OrderPaid::dispatch($order->fresh(), Payment::factory()->succeeded()->create(['order_id' => $order->id]));

        $this->assertSame(DepositStatus::Held, RentalContract::query()->firstOrFail()->deposit_status);
        $this->assertSame(1, RentalContract::query()->count());
    }

    public function test_payment_before_confirmation_is_picked_up_when_confirmed(): void
    {
        $order = $this->order(OrderStatus::Pending);
        $order->update(['paid_total' => $order->deposit_total]);
        OrderPaid::dispatch($order->fresh(), Payment::factory()->succeeded()->create(['order_id' => $order->id]));
        $this->assertSame(0, RentalContract::query()->count());

        $order->fresh()->transitionTo(OrderStatus::Confirmed);

        $this->assertSame(DepositStatus::Held, RentalContract::query()->firstOrFail()->deposit_status);
    }

    public function test_dates_for_day_unit_without_stored_end_date(): void
    {
        $order = $this->order();
        $order->items->first()->update(['rental_unit' => RentalUnit::Day, 'rental_duration' => 10, 'rental_start_date' => '2026-03-15', 'rental_end_date' => null]);

        $contract = $this->service()->createForOrder($order)->first();

        $this->assertSame('2026-03-15', $contract->start_date->toDateString());
        $this->assertSame('2026-03-25', $contract->end_date->toDateString());
        $this->assertNull($contract->next_billing_date);
    }

    public function test_dates_for_month_unit_do_not_overflow_and_bill_monthly(): void
    {
        $order = $this->order();
        $order->items->first()->update(['rental_unit' => RentalUnit::Month, 'rental_duration' => 3, 'rental_start_date' => '2026-01-31', 'rental_end_date' => null, 'rental_deposit' => 12_000_000]);

        $contract = $this->service()->createForOrder($order)->first();

        $this->assertSame('2026-04-30', $contract->end_date->toDateString());
        $this->assertSame('2026-02-28', $contract->next_billing_date->toDateString());
        $this->assertSame(12_000_000, $contract->deposit_amount);
    }

    public function test_week_unit_end_date_and_no_billing_date(): void
    {
        $order = $this->order();
        $order->items->first()->update(['rental_unit' => RentalUnit::Week, 'rental_duration' => 2, 'rental_start_date' => '2026-03-16', 'rental_end_date' => null]);

        $contract = $this->service()->createForOrder($order)->first();

        $this->assertSame('2026-03-30', $contract->end_date->toDateString());
        $this->assertNull($contract->next_billing_date);
    }

    public function test_sync_activates_on_start_date_and_computes_billing(): void
    {
        $due = RentalContract::factory()->create(['start_date' => '2026-03-10', 'end_date' => '2026-09-10']);
        $future = RentalContract::factory()->create(['start_date' => '2026-03-11', 'end_date' => '2026-09-11']);
        $running = RentalContract::factory()->active()->create(['start_date' => '2026-01-20', 'end_date' => '2026-07-20', 'next_billing_date' => '2026-02-20']);
        $day = RentalContract::factory()->create(['unit' => RentalUnit::Day, 'start_date' => '2026-03-01', 'end_date' => '2026-03-20']);

        $result = $this->service()->syncStatuses();

        $this->assertSame(RentalContractStatus::Active, $due->fresh()->status);
        $this->assertSame('2026-04-10', $due->fresh()->next_billing_date->toDateString());
        $this->assertSame(RentalContractStatus::Pending, $future->fresh()->status);
        $this->assertSame('2026-04-11', $future->fresh()->next_billing_date->toDateString());
        $this->assertSame('2026-03-20', $running->fresh()->next_billing_date->toDateString());
        $this->assertSame(RentalContractStatus::Active, $day->fresh()->status);
        $this->assertNull($day->fresh()->next_billing_date);
        $this->assertSame(2, $result['activated']);

        // A second run changes nothing.
        $this->assertSame(['activated' => 0, 'cancelled' => 0, 'billing' => 0], $this->service()->syncStatuses());
    }

    public function test_sync_cancels_pending_contracts_of_cancelled_orders_and_stops_billing_at_end(): void
    {
        $cancelled = RentalContract::factory()->create(['order_id' => Order::factory()->cancelled()]);
        $ending = RentalContract::factory()->active()->create(['start_date' => '2026-01-15', 'end_date' => '2026-04-15', 'next_billing_date' => '2026-02-15']);

        $this->service()->syncStatuses();

        $this->assertSame(RentalContractStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertNull($cancelled->fresh()->next_billing_date);
        $this->assertSame('2026-03-15', $ending->fresh()->next_billing_date->toDateString());

        $this->travelTo(now()->setDate(2026, 4, 1)->startOfDay());
        $this->service()->syncStatuses();
        $this->assertNull($ending->fresh()->next_billing_date);
    }

    public function test_extend_moves_end_date_and_marks_extended(): void
    {
        $contract = RentalContract::factory()->active()->create(['start_date' => '2026-02-10', 'end_date' => '2026-05-10']);

        $result = $this->service()->extend($contract, now()->setDate(2026, 8, 10));

        $this->assertSame(RentalContractStatus::Extended, $result->status);
        $this->assertSame('2026-08-10', $contract->end_date->toDateString());
        $this->assertSame('2026-08-10', $contract->fresh()->end_date->toDateString());
        $this->assertSame('2026-03-10', $contract->fresh()->next_billing_date->toDateString());

        // An extended contract can be extended again.
        $this->service()->extend($contract, now()->setDate(2026, 9, 10));
        $this->assertSame('2026-09-10', $contract->fresh()->end_date->toDateString());
    }

    public function test_extend_guards(): void
    {
        $pending = RentalContract::factory()->create();
        $returned = RentalContract::factory()->returned()->create();
        $active = RentalContract::factory()->active()->create(['end_date' => '2026-05-10']);

        $this->assertDomainError(fn () => $this->service()->extend($pending, now()->addYear()), 'Chỉ gia hạn được hợp đồng đang thuê.');
        $this->assertDomainError(fn () => $this->service()->extend($returned, now()->addYear()), 'Chỉ gia hạn được hợp đồng đang thuê.');
        $this->assertDomainError(fn () => $this->service()->extend($active, now()->setDate(2026, 5, 10)), 'Ngày kết thúc mới phải sau ngày kết thúc hiện tại');
        $this->assertSame('2026-05-10', $active->fresh()->end_date->toDateString());
    }

    public function test_return_then_refund_the_deposit(): void
    {
        $contract = RentalContract::factory()->active()->create();

        $this->service()->markReturned($contract);

        $this->assertSame(RentalContractStatus::Returned, $contract->status);
        $this->assertNotNull($contract->returned_at);
        $this->assertNull($contract->next_billing_date);

        $this->service()->refundDeposit($contract);
        $this->assertSame(DepositStatus::Refunded, $contract->fresh()->deposit_status);
    }

    public function test_forfeit_keeps_the_reason_in_the_note(): void
    {
        $contract = RentalContract::factory()->active()->create(['note' => 'Giao tại kho Bắc Ninh']);
        $this->service()->markReturned($contract);

        $this->service()->forfeitDeposit($contract, 'Hỏng bộ sạc');

        $this->assertSame(DepositStatus::Forfeited, $contract->fresh()->deposit_status);
        $this->assertSame("Giao tại kho Bắc Ninh\nKhấu trừ cọc: Hỏng bộ sạc", $contract->fresh()->note);
    }

    public function test_return_and_deposit_guards(): void
    {
        $pending = RentalContract::factory()->create();
        $active = RentalContract::factory()->active()->create();
        $returnedPendingDeposit = RentalContract::factory()->returned()->create(['deposit_status' => DepositStatus::Pending]);
        $refunded = RentalContract::factory()->returned()->create();

        $this->assertDomainError(fn () => $this->service()->markReturned($pending), 'Chỉ ghi nhận trả thiết bị cho hợp đồng đang thuê.');
        $this->assertDomainError(fn () => $this->service()->markReturned($refunded), 'Chỉ ghi nhận trả thiết bị cho hợp đồng đang thuê.');
        $this->assertDomainError(fn () => $this->service()->refundDeposit($active), 'Chỉ hoàn cọc sau khi khách đã trả thiết bị');
        $this->assertDomainError(fn () => $this->service()->forfeitDeposit($active), 'Chỉ khấu trừ cọc sau khi khách đã trả thiết bị');
        $this->assertDomainError(fn () => $this->service()->refundDeposit($returnedPendingDeposit), 'Chưa thu tiền cọc nên không thể hoàn cọc.');
        $this->assertDomainError(fn () => $this->service()->refundDeposit($refunded), 'Tiền cọc đã được xử lý (đã hoàn cọc).');
        $this->assertDomainError(fn () => $this->service()->forfeitDeposit($refunded), 'Tiền cọc đã được xử lý');
        $this->assertSame(RentalContractStatus::Active, $active->fresh()->status);
    }

    public function test_products_are_not_required_to_exist_for_contracts(): void
    {
        $order = $this->order();
        $order->items->first()->update(['product_id' => null]);

        $contract = $this->service()->createForOrder($order)->first();

        $this->assertNull($contract->product_id);
        $this->assertNotNull(Product::query()->count());
    }

    private function assertDomainError(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail('DomainException expected: '.$message);
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }
}
