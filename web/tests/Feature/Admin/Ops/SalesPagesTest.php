<?php

namespace Tests\Feature\Admin\Ops;

use App\Enums\DepositStatus;
use App\Enums\LeadStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Enums\RentalContractStatus;
use App\Filament\Resources\Sales\Customers\Pages\ListCustomers;
use App\Filament\Resources\Sales\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Sales\Leads\Pages\ManageLeads;
use App\Filament\Resources\Sales\Orders\OrderOperations;
use App\Filament\Resources\Sales\Orders\Pages\ListOrders;
use App\Filament\Resources\Sales\Orders\Pages\ViewOrder;
use App\Filament\Resources\Sales\Payments\Pages\ListPayments;
use App\Filament\Resources\Sales\QuoteRequests\Pages\ManageQuoteRequests;
use App\Filament\Resources\Sales\RentalContracts\Pages\ManageRentalContracts;
use App\Filament\Resources\Sales\RentalContracts\RentalContractOperations;
use App\Jobs\Crm\PushOrderToCrm;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\QuoteRequest;
use App\Models\RentalContract;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SalesPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_sales_page_renders_for_admin(): void
    {
        $this->actingAsAdmin();

        $order = Order::factory()->withItems()->create();
        Order::factory()->withRentalItems()->create();
        Payment::factory()->succeeded()->create(['order_id' => $order->id]);
        $contract = RentalContract::factory()->active()->create();
        $quote = QuoteRequest::factory()->create();
        $lead = Lead::factory()->create();
        $customer = Customer::factory()->create();

        foreach (['orders', 'payments', 'rental-contracts', 'quote-requests', 'leads', 'customers'] as $path) {
            $this->get('/backend/'.$path)->assertOk();
        }

        $this->get('/backend/orders/'.$order->id)->assertOk()->assertSee($order->code)->assertSee($order->customer_name);
        $this->get('/backend/orders/'.$order->id.'/print')->assertOk()->assertSee($order->code)->assertDontSee('fi-sidebar');
        $this->get('/backend/payments/'.$order->payments()->first()->id)->assertOk();
        $this->get('/backend/customers/'.$customer->id)->assertOk()->assertSee($customer->name);

        Livewire::test(ManageRentalContracts::class)->assertCanSeeTableRecords([$contract]);
        Livewire::test(ManageQuoteRequests::class)->assertCanSeeTableRecords([$quote]);
        Livewire::test(ManageLeads::class)->assertCanSeeTableRecords([$lead]);
        Livewire::test(ListPayments::class)->assertOk();
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$customer]);
    }

    public function test_order_list_tabs_search_and_filters(): void
    {
        $this->actingAsAdmin();

        $pending = Order::factory()->withItems()->create(['customer_phone' => '0912345678', 'customer_name' => 'Nguyễn Văn An']);
        $done = Order::factory()->withItems(1)->completed()->create();
        $rental = Order::factory()->withRentalItems()->create(['utm_source' => 'facebook']);

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$pending, $done, $rental])
            ->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$pending, $rental])
            ->assertCanNotSeeTableRecords([$done])
            ->set('activeTab', 'all')
            ->searchTable('0912345678')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$done, $rental])
            ->searchTable()
            ->filterTable('has_rental', true)
            ->assertCanSeeTableRecords([$rental])
            ->assertCanNotSeeTableRecords([$pending, $done])
            ->resetTableFilters()
            ->filterTable('utm_source', ['utm_source' => 'face'])
            ->assertCanSeeTableRecords([$rental])
            ->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_status_action_moves_the_order_and_writes_history(): void
    {
        $admin = $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertActionVisible('moveToConfirmed')
            ->assertActionHidden('moveToShipping')
            ->assertActionHidden('moveToCompleted')
            ->callAction('moveToConfirmed', ['note' => 'Đã gọi khách'])
            ->assertNotified();

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertNotNull($order->confirmed_at);
        $history = $order->statusHistories()->latest('id')->first();
        $this->assertSame('Đã gọi khách', $history->note);
        $this->assertSame($admin->id, $history->user_id);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->assertActionHidden('moveToConfirmed')
            ->assertActionVisible('moveToProcessing');
    }

    public function test_an_invalid_transition_is_refused(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        $this->expectException(\DomainException::class);

        try {
            OrderOperations::transition($order, OrderStatus::Completed, null, null);
        } finally {
            $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
        }
    }

    public function test_a_stale_page_cannot_force_an_invalid_move(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        $component = Livewire::test(ViewOrder::class, ['record' => $order->getKey()]);

        // Another staff member cancels the order while this page is open.
        $order->transitionTo(OrderStatus::Cancelled, 'Khách đổi ý');

        $component->callAction('moveToConfirmed', ['note' => null]);

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_cancel_requires_a_reason_and_stores_it(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('cancelOrder', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('cancelOrder', ['reason' => 'Khách đổi ý'])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('Khách đổi ý', $order->cancel_reason);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->assertActionHidden('cancelOrder');
    }

    public function test_manual_payment_updates_paid_total_and_status(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems(1)->create(['payment_option' => 'full']);
        $total = $order->amountOutstanding();
        $this->assertGreaterThan(1000, $total);

        $page = Livewire::test(ViewOrder::class, ['record' => $order->getKey()]);

        $page->callAction('recordPayment', ['amount' => 1000, 'method' => 'cash', 'note' => 'Thu cọc tại quầy']);

        $order->refresh();
        $this->assertSame(1000, $order->paid_total);
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $payment = $order->payments()->first();
        $this->assertSame('cash', $payment->gateway);
        $this->assertSame('succeeded', $payment->status->value);
        $notes = $order->statusHistories()->pluck('note')->filter()->implode(' | ');
        $this->assertStringContainsString('qua Tiền mặt', $notes, 'the timeline names the method in Vietnamese');
        $this->assertStringNotContainsString('qua cash', $notes);

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('recordPayment', ['amount' => $total - 1000, 'method' => 'bank_transfer', 'note' => null]);

        $order->refresh();
        $this->assertSame($total, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status, 'a covered due amount confirms the pending order');
        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->assertActionHidden('recordPayment');
    }

    public function test_manual_payment_rejects_amounts_beyond_what_is_due(): void
    {
        $order = Order::factory()->withItems(1)->create();

        $this->expectException(\DomainException::class);
        OrderOperations::recordPayment($order, $order->grand_total + $order->deposit_total + 1, 'cash', null, null);
    }

    public function test_partial_manual_payments_keep_totals_consistent(): void
    {
        $order = Order::factory()->withItems(1)->create();
        $due = $order->amountOutstanding();

        OrderOperations::recordPayment($order, 1000, 'cash', null, null);
        $this->assertSame(PaymentStatus::DepositPaid, $order->fresh()->payment_status);

        OrderOperations::recordPayment($order->fresh(), $due - 1000, 'card', 'POS', null);
        $order->refresh();
        $this->assertSame($due, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(2, $order->payments()->count());
    }

    public function test_details_are_editable_only_while_pending_or_confirmed(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('editDetails', [
                'customer_name' => 'Trần Thị Bình', 'customer_phone' => '0987654321', 'customer_email' => '',
                'province_code' => 'ha-noi', 'ward' => 'Phường A', 'address_line' => '12 Phố B',
                'wants_vat_invoice' => false, 'company_name' => null, 'company_tax_code' => null, 'company_address' => null,
            ])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame('Trần Thị Bình', $order->customer_name);
        $this->assertSame('Hà Nội', $order->province_name);

        $order->transitionTo(OrderStatus::Cancelled, 'x');
        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->assertActionHidden('editDetails');
    }

    public function test_internal_note_is_added_to_the_timeline(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])
            ->callAction('addNote', ['note' => 'Khách hẹn giao sau 18h'])
            ->assertHasNoActionErrors();

        $row = $order->statusHistories()->latest('id')->first();
        $this->assertSame('Khách hẹn giao sau 18h', $row->note);
        $this->assertSame($row->from_status, $row->to_status);
    }

    public function test_resend_crm_warns_when_crm_is_disabled_and_dispatches_when_enabled(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withItems()->create();
        Queue::fake();

        config(['crm.enabled' => false]);
        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->callAction('resendCrm')->assertNotified('CRM đang tắt');
        Queue::assertNothingPushed();

        config(['crm.enabled' => true]);
        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->callAction('resendCrm');
        Queue::assertPushed(PushOrderToCrm::class);
    }

    public function test_rental_contract_lifecycle(): void
    {
        $this->actingAsAdmin();
        $contract = RentalContract::factory()->create(['deposit_amount' => 5_000_000]);

        $page = static fn () => Livewire::test(ManageRentalContracts::class);

        $page()->callAction(TestAction::make('activate')->table($contract), ['deposit_received' => true]);
        $contract->refresh();
        $this->assertSame(RentalContractStatus::Active, $contract->status);
        $this->assertSame(DepositStatus::Held, $contract->deposit_status);

        $oldEnd = $contract->end_date->copy();
        $page()->callAction(TestAction::make('extend')->table($contract), ['end_date' => $oldEnd->copy()->addMonth()->toDateString(), 'note' => 'Khách thuê thêm']);
        $contract->refresh();
        $this->assertSame(RentalContractStatus::Extended, $contract->status);
        $this->assertTrue($contract->end_date->gt($oldEnd));

        $page()->callAction(TestAction::make('extend')->table($contract), ['end_date' => $oldEnd->toDateString(), 'note' => null]);
        $this->assertTrue($contract->fresh()->end_date->gt($oldEnd), 'an earlier end date is refused');

        $page()->callAction(TestAction::make('returned')->table($contract), ['note' => 'Máy nguyên vẹn']);
        $contract->refresh();
        $this->assertSame(RentalContractStatus::Returned, $contract->status);
        $this->assertNotNull($contract->returned_at);

        $page()->callAction(TestAction::make('refundDeposit')->table($contract), ['note' => 'Chuyển khoản']);
        $this->assertSame(DepositStatus::Refunded, $contract->fresh()->deposit_status);
    }

    public function test_deposit_can_be_forfeited_only_with_a_reason(): void
    {
        $this->actingAsAdmin();
        $contract = RentalContract::factory()->active()->create();
        RentalContractOperations::markReturned($contract);

        Livewire::test(ManageRentalContracts::class)
            ->callAction(TestAction::make('forfeitDeposit')->table($contract), ['note' => ''])
            ->assertHasActionErrors(['note' => 'required']);
        $this->assertSame(DepositStatus::Held, $contract->fresh()->deposit_status);

        Livewire::test(ManageRentalContracts::class)
            ->callAction(TestAction::make('forfeitDeposit')->table($contract), ['note' => 'Hỏng bảng điều khiển']);
        $this->assertSame(DepositStatus::Forfeited, $contract->fresh()->deposit_status);
    }

    public function test_rental_list_due_soon_filter_and_overdue_badge(): void
    {
        $this->actingAsAdmin();
        $soon = RentalContract::factory()->active()->create(['end_date' => today()->addDays(3)]);
        $late = RentalContract::factory()->active()->create(['end_date' => today()->subDays(2)]);
        $far = RentalContract::factory()->active()->create(['end_date' => today()->addDays(60)]);

        Livewire::test(ManageRentalContracts::class)
            ->filterTable('due_soon', true)
            ->assertCanSeeTableRecords([$soon])
            ->assertCanNotSeeTableRecords([$late, $far])
            ->resetTableFilters()
            ->filterTable('overdue', true)
            ->assertCanSeeTableRecords([$late])
            ->assertCanNotSeeTableRecords([$soon, $far])
            ->resetTableFilters()
            ->assertSee('Quá hạn');
    }

    public function test_quote_pipeline_assign_and_amount(): void
    {
        $admin = $this->actingAsAdmin();
        $quote = QuoteRequest::factory()->create();
        $other = QuoteRequest::factory()->quoted()->create();

        Livewire::test(ManageQuoteRequests::class)
            ->set('activeTab', QuoteStatus::New->value)
            ->assertCanSeeTableRecords([$quote])
            ->assertCanNotSeeTableRecords([$other])
            ->callAction(TestAction::make('assignToMe')->table($quote))
            ->callAction(TestAction::make('markContacted')->table($quote));

        $quote->refresh();
        $this->assertSame($admin->id, $quote->assigned_user_id);
        $this->assertSame(QuoteStatus::Contacted, $quote->status);

        Livewire::test(ManageQuoteRequests::class)
            ->callAction(TestAction::make('edit')->table($quote), ['status' => 'quoted', 'quoted_amount' => null, 'assigned_user_id' => $admin->id, 'internal_note' => ''])
            ->assertHasActionErrors(['quoted_amount']);

        Livewire::test(ManageQuoteRequests::class)
            ->callAction(TestAction::make('edit')->table($quote), ['status' => 'quoted', 'quoted_amount' => '450000000', 'assigned_user_id' => $admin->id, 'internal_note' => 'Đã gửi báo giá'])
            ->assertHasNoActionErrors();

        $quote->refresh();
        $this->assertSame(450_000_000, $quote->quoted_amount);
        $this->assertSame(QuoteStatus::Quoted, $quote->status);
    }

    public function test_lead_quick_status_actions_and_filters(): void
    {
        $this->actingAsAdmin();
        $lead = Lead::factory()->create();
        $closed = Lead::factory()->create(['status' => LeadStatus::Invalid]);

        Livewire::test(ManageLeads::class)
            ->callAction(TestAction::make('markContacted')->table($lead))
            ->filterTable('status', LeadStatus::Invalid->value)
            ->assertCanSeeTableRecords([$closed])
            ->assertCanNotSeeTableRecords([$lead]);

        $this->assertSame(LeadStatus::Contacted, $lead->fresh()->status);
    }

    public function test_customer_can_be_deactivated_and_password_is_not_shown(): void
    {
        $this->actingAsAdmin();
        $customer = Customer::factory()->create(['password' => 'bi-mat-12345']);
        Order::factory()->forCustomer($customer)->create();

        $this->get('/backend/customers/'.$customer->id)->assertOk()->assertDontSee('bi-mat-12345')->assertDontSee($customer->getRawOriginal('password'));

        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])
            ->callAction('toggleActive')
            ->assertHasNoActionErrors();

        $this->assertFalse($customer->fresh()->is_active);
    }

    public function test_role_matrix_for_sales_content_and_manager(): void
    {
        $order = Order::factory()->withItems()->create();

        $this->actingAs(User::factory()->content()->create());
        $this->get('/backend/orders')->assertForbidden();
        $this->get('/backend/orders/'.$order->id)->assertForbidden();
        $this->get('/backend/leads')->assertForbidden();
        $this->get('/backend/customers')->assertForbidden();

        $this->actingAs(User::factory()->sales()->create());
        $this->get('/backend/orders')->assertOk();
        $this->get('/backend/orders/'.$order->id)->assertOk();
        $this->get('/backend/payments')->assertOk();
        $this->get('/backend/quote-requests')->assertOk();

        $this->actingAs(User::factory()->manager()->create());
        $this->get('/backend/rental-contracts')->assertOk();
    }

    public function test_orders_cannot_be_deleted_from_the_ui(): void
    {
        $order = Order::factory()->create();

        foreach ([User::factory()->admin()->create(), User::factory()->manager()->create()] as $user) {
            $this->assertFalse($user->can('delete', $order));
            $this->assertFalse($user->can('create', Order::class));
        }
    }

    public function test_order_items_are_listed_with_rental_details(): void
    {
        $this->actingAsAdmin();
        $order = Order::factory()->withRentalItems()->create();
        $item = OrderItem::query()->where('order_id', $order->id)->first();

        $this->get('/backend/orders/'.$order->id)->assertOk()->assertSee($item->product_name);
        $this->get('/backend/orders/'.$order->id.'/print')->assertOk()->assertSee('Thuê');
    }
}
