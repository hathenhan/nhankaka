<?php

namespace Tests\Feature\Admin\Ops;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Resources\Sales\Orders\Pages\ListOrders;
use App\Filament\Widgets\OpsStats;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Cần hoàn tiền": cancelled orders that still hold the customer's money.
 */
class NeedsRefundTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{needs: list<Order>, others: list<Order>}
     */
    private function orders(): array
    {
        $needs = [
            Order::factory()->cancelled()->create(['paid_total' => 5_000_000, 'payment_status' => PaymentStatus::DepositPaid]),
            Order::factory()->cancelled()->paid()->create(),
        ];

        $others = [
            // Cancelled before any money came in.
            Order::factory()->cancelled()->create(['paid_total' => 0]),
            // Refund done: the order moved to "Đã hoàn tiền".
            Order::factory()->status(OrderStatus::Refunded)->create(['paid_total' => 3_000_000, 'payment_status' => PaymentStatus::Refunded]),
            // Refund booked on the payment status while the order stayed cancelled.
            Order::factory()->cancelled()->create(['paid_total' => 2_000_000, 'payment_status' => PaymentStatus::Refunded]),
            // Paid and still open: nothing to refund.
            Order::factory()->paid()->confirmed()->create(),
            Order::factory()->create(['paid_total' => 1_000_000, 'payment_status' => PaymentStatus::DepositPaid]),
        ];

        return ['needs' => $needs, 'others' => $others];
    }

    public function test_the_query_lists_cancelled_paid_unrefunded_orders_only(): void
    {
        ['needs' => $needs] = $this->orders();

        $this->assertEqualsCanonicalizing(
            collect($needs)->pluck('id')->all(),
            OrderOperations::whereNeedsRefund(Order::query())->pluck('id')->all(),
        );
    }

    public function test_the_order_list_has_a_needs_refund_tab_with_a_count(): void
    {
        $this->actingAsAdmin();
        ['needs' => $needs, 'others' => $others] = $this->orders();

        $page = Livewire::test(ListOrders::class);

        $tab = $page->instance()->getTabs()[OrderOperations::NEEDS_REFUND_TAB];
        $this->assertSame('Cần hoàn tiền', $tab->getLabel());
        $this->assertSame('2', (string) $tab->getBadge());
        $this->assertSame('danger', $tab->getBadgeColor());

        $page->assertSee('Cần hoàn tiền')
            ->set('activeTab', OrderOperations::NEEDS_REFUND_TAB)
            ->assertCanSeeTableRecords($needs)
            ->assertCanNotSeeTableRecords($others);

        // The cancelled tab still lists every cancelled order.
        $page->set('activeTab', OrderStatus::Cancelled->value)
            ->assertCanSeeTableRecords([...$needs, $others[0], $others[2]]);

        $this->get(OrderResource::getUrl('index', ['activeTab' => OrderOperations::NEEDS_REFUND_TAB]))
            ->assertOk()
            ->assertSee('Cần hoàn tiền');
    }

    public function test_the_tab_badge_is_grey_when_nothing_needs_a_refund(): void
    {
        $this->actingAsAdmin();
        Order::factory()->cancelled()->create(['paid_total' => 0]);

        $tab = Livewire::test(ListOrders::class)->instance()->getTabs()[OrderOperations::NEEDS_REFUND_TAB];

        $this->assertSame('0', (string) $tab->getBadge());
        $this->assertSame('gray', $tab->getBadgeColor());
    }

    public function test_refunding_takes_the_order_off_the_list(): void
    {
        $order = Order::factory()->cancelled()->paid()->create();
        $this->assertSame(1, OrderOperations::whereNeedsRefund(Order::query())->count());

        $order->transitionTo(OrderStatus::Refunded, 'Đã chuyển khoản hoàn tiền', null);

        $this->assertSame(0, OrderOperations::whereNeedsRefund(Order::query())->count());
    }

    public function test_the_dashboard_shows_the_count_and_links_to_the_tab(): void
    {
        $this->actingAsAdmin();
        $this->orders();

        $url = OrderResource::getUrl('index', ['activeTab' => OrderOperations::NEEDS_REFUND_TAB]);

        Livewire::test(OpsStats::class)
            ->assertSee('Đơn huỷ cần hoàn tiền')
            ->assertSee('Đã huỷ nhưng đã thu tiền của khách')
            ->assertSeeHtml(e($url));
    }

    public function test_roles_without_orders_do_not_see_the_card(): void
    {
        $this->actingAsAdmin(User::factory()->content()->create());
        $this->orders();

        Livewire::test(OpsStats::class)->assertDontSee('Đơn huỷ cần hoàn tiền');
    }
}
