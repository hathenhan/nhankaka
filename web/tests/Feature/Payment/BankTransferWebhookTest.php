<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentOption;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTxnStatus;
use App\Events\OrderPaid;
use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Payment\BankTransfer\OrderCodeMatcher;
use App\Support\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class BankTransferWebhookTest extends PaymentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([OrderPaid::class, OrderStatusChanged::class]);
    }

    /**
     * One transaction in SePay's webhook format.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transaction(array $overrides = []): array
    {
        return $overrides + [
            'id' => 92704,
            'gateway' => 'Vietcombank',
            'transactionDate' => '2026-11-29 14:02:37',
            'accountNumber' => '1062266999',
            'code' => null,
            'content' => 'DH2611294F7K2',
            'transferType' => 'in',
            'transferAmount' => 27990000,
            'accumulated' => 190770000,
            'subAccount' => null,
            'referenceCode' => 'MBVCB.3278907687',
            'description' => '',
        ];
    }

    private function deliver(array $transaction, ?string $authorization = null): TestResponse
    {
        return $this->postRaw('/webhooks/bank-transfer', (string) json_encode($transaction), 'application/json', [
            'Authorization' => $authorization ?? 'Apikey '.self::BANK_WEBHOOK_SECRET,
        ]);
    }

    // -----------------------------------------------------------------
    // Authentication
    // -----------------------------------------------------------------

    public function test_a_call_without_the_right_api_key_is_refused_with_401(): void
    {
        $order = $this->order();

        foreach ([
            'Apikey wrong-secret',
            'Bearer '.self::BANK_WEBHOOK_SECRET,
            self::BANK_WEBHOOK_SECRET,
            'Apikey ',
            'Apikey '.self::BANK_WEBHOOK_SECRET.'x',
            '',
        ] as $header) {
            $this->deliver($this->transaction(), $header)
                ->assertUnauthorized()
                ->assertExactJson(['success' => false, 'message' => 'Unauthorized']);
        }

        $this->postRaw('/webhooks/bank-transfer', (string) json_encode($this->transaction()))->assertUnauthorized();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_without_a_configured_secret_every_call_is_refused(): void
    {
        config(['payment.bank_transfer.webhook_secret' => null]);

        $this->order();

        $this->deliver($this->transaction(), 'Apikey ')->assertUnauthorized();
        $this->deliver($this->transaction(), 'Apikey null')->assertUnauthorized();
        $this->deliver($this->transaction(), 'Apikey')->assertUnauthorized();

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_secret_can_come_from_the_admin_settings(): void
    {
        config(['payment.bank_transfer.webhook_secret' => null]);
        Settings::set('payment.bank_transfer.webhook_secret', 'secret-from-admin', encrypted: true);

        $order = $this->order();

        $this->deliver($this->transaction(), 'Apikey '.self::BANK_WEBHOOK_SECRET)->assertUnauthorized();
        $this->deliver($this->transaction(), 'apikey secret-from-admin')->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_the_webhook_needs_no_csrf_token_and_sets_no_cookie(): void
    {
        $this->order();

        $response = $this->deliver($this->transaction());

        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies());
    }

    // -----------------------------------------------------------------
    // Crediting
    // -----------------------------------------------------------------

    public function test_an_exact_transfer_settles_the_pending_bank_transfer_payment(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);
        $this->payments()->start($order, 'bank_transfer');
        $pending = Payment::query()->sole();

        $this->deliver($this->transaction())->assertOk()->assertExactJson(['success' => true]);

        $payment = Payment::query()->sole();
        $this->assertSame($pending->txn_ref, $payment->txn_ref, 'the pending payment is reused');
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame('92704', $payment->gateway_txn_id);
        $this->assertSame(27_990_000, $payment->amount);
        $this->assertSame('MBVCB.3278907687', $payment->ipn_payload['referenceCode']);
        $this->assertSame(['expected' => 27_990_000, 'received' => 27_990_000, 'difference' => 0, 'match' => 'exact'], $payment->response_payload['reconciliation']);

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_a_transfer_for_an_order_without_a_pending_payment_creates_the_payment(): void
    {
        // The customer chose COD at checkout, then transferred anyway.
        $order = $this->order(['payment_method' => 'cod']);

        $this->deliver($this->transaction())->assertExactJson(['success' => true]);

        $payment = Payment::query()->sole();
        $this->assertSame('bank_transfer', $payment->gateway);
        $this->assertSame(PaymentPurpose::Full, $payment->purpose);
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_the_same_bank_transaction_is_credited_once(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction())->assertExactJson(['success' => true]);
        $this->deliver($this->transaction())->assertOk()->assertExactJson(['success' => true]);
        $this->deliver($this->transaction(['content' => 'lan 2 DH2611294F7K2']))->assertExactJson(['success' => true]);

        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(27_990_000, $order->fresh()->paid_total);
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    public function test_two_different_transactions_for_one_order_are_both_credited(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction(['id' => 1, 'transferAmount' => 10_000_000]))->assertOk();
        $this->deliver($this->transaction(['id' => 2, 'transferAmount' => 17_990_000]))->assertOk();

        $this->assertSame(2, Payment::query()->succeeded()->count());

        $order->refresh();
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
    }

    public function test_a_partial_transfer_becomes_a_deposit(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer']);
        $this->payments()->start($order, 'bank_transfer');

        $this->deliver($this->transaction(['transferAmount' => 5_000_000]))->assertExactJson(['success' => true]);

        $payment = Payment::query()->sole();
        $this->assertTrue($payment->isSucceeded());
        $this->assertSame(5_000_000, $payment->amount, 'what is booked is what was received');
        $this->assertSame(PaymentPurpose::Deposit, $payment->purpose);
        $this->assertSame('partial', $payment->response_payload['reconciliation']['match']);
        $this->assertSame(-22_990_000, $payment->response_payload['reconciliation']['difference']);

        $order->refresh();
        $this->assertSame(5_000_000, $order->paid_total);
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status, 'the due amount is not covered yet');

        $notes = $order->statusHistories()->get()->pluck('note')->implode(' | ');
        $this->assertStringContainsString('Đã nhận 5.000.000đ', $notes);
        $this->assertStringContainsString('còn thiếu 22.990.000đ', $notes);

        // The instructions now ask for the rest.
        $this->payments()->start($order, 'bank_transfer');
        $this->assertSame(22_990_000, Payment::query()->pending()->sole()->amount);
    }

    public function test_the_deposit_of_a_deposit_order_confirms_it(): void
    {
        $order = $this->order(['payment_option' => PaymentOption::Deposit, 'amount_due_now' => 5_598_000]);

        $this->deliver($this->transaction(['transferAmount' => 5_598_000]))->assertOk();

        $order->refresh();
        $this->assertSame(PaymentStatus::DepositPaid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame(PaymentPurpose::Deposit, Payment::query()->sole()->purpose);
    }

    public function test_an_over_payment_is_credited_as_received_and_flagged(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction(['transferAmount' => 28_490_000]))->assertExactJson(['success' => true]);

        $payment = Payment::query()->sole();
        $this->assertSame(28_490_000, $payment->amount);
        $this->assertSame('overpaid', $payment->response_payload['reconciliation']['match']);
        $this->assertSame(500_000, $payment->response_payload['reconciliation']['difference']);

        $order->refresh();
        $this->assertSame(28_490_000, $order->paid_total);
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);

        $notes = $order->statusHistories()->get()->pluck('note')->implode(' | ');
        $this->assertStringContainsString('thừa 500.000đ', $notes);
        $this->assertStringContainsString('hoàn lại', $notes);
    }

    public function test_a_transfer_for_an_already_paid_order_is_booked_and_flagged(): void
    {
        $order = Order::factory()->paid()->confirmed()->create(['code' => 'DH261129-4F7K2', 'subtotal' => 27_990_000]);

        $this->deliver($this->transaction(['transferAmount' => 1_000_000]))->assertOk();

        $this->assertSame(28_990_000, $order->fresh()->paid_total);
        $this->assertSame('overpaid', Payment::query()->sole()->response_payload['reconciliation']['match']);
    }

    // -----------------------------------------------------------------
    // Receiving account
    // -----------------------------------------------------------------

    public function test_a_transfer_into_the_configured_account_is_credited(): void
    {
        Settings::set('bank.account_number', '1062266999');
        $order = $this->order();

        $this->deliver($this->transaction(['accountNumber' => '1062266999']))->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_a_transfer_into_another_account_credits_nothing(): void
    {
        Log::spy();
        $order = $this->order(['payment_method' => 'bank_transfer']);
        $this->payments()->start($order, 'bank_transfer');

        foreach (['0071000123456', '106226699', '10622669990', '01062266999', '', null] as $index => $account) {
            $this->deliver($this->transaction(['id' => 500 + $index, 'accountNumber' => $account]))
                ->assertOk()
                ->assertExactJson(['success' => true]);
        }

        $payment = Payment::query()->sole();
        $this->assertTrue($payment->isPending(), 'the pending payment is left alone');
        $this->assertSame(0, $order->fresh()->paid_total);
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);
        Event::assertNotDispatched(OrderPaid::class);

        Log::shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context): bool => $message === 'payment.bank_transfer_other_account'
            && $context['bank_txn_id'] === '500'
            && $context['account_last4'] === '3456'
            && ! str_contains((string) json_encode($context), self::BANK_WEBHOOK_SECRET)
            && ! str_contains((string) json_encode($context), '0071000123456'));
    }

    public function test_a_transfer_to_another_account_is_not_booked_later_as_a_duplicate(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction(['accountNumber' => '9999999999']))->assertOk();
        $this->deliver($this->transaction())->assertOk();

        $this->assertSame(27_990_000, $order->fresh()->paid_total, 'the same id into the right account is credited once');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function accountFormats(): array
    {
        return [
            'spaces in the setting' => ['1062 2669 99', '1062266999'],
            'dashes in the payload' => ['1062266999', '1062-266-999'],
            'spaces in the payload' => ['1062266999', ' 1062 266 999 '],
            'dots and dashes both sides' => ['106.226.6999', '10-6226-6999'],
            'leading zero on both sides' => ['0071000123456', '007 1000 123456'],
        ];
    }

    #[DataProvider('accountFormats')]
    public function test_account_numbers_are_compared_digit_by_digit(string $configured, string $received): void
    {
        Settings::set('bank.account_number', $configured);
        $order = $this->order();

        $this->deliver($this->transaction(['accountNumber' => $received]))->assertOk();

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_an_account_number_sent_as_a_json_number_is_accepted(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction(['accountNumber' => 1062266999]))->assertOk();

        $this->assertSame(27_990_000, $order->fresh()->paid_total);
    }

    public function test_leading_zeros_are_significant(): void
    {
        Settings::set('bank.account_number', '0071000123456');
        $order = $this->order();

        $this->deliver($this->transaction(['id' => 1, 'accountNumber' => '71000123456']))->assertOk();
        $this->deliver($this->transaction(['id' => 2, 'accountNumber' => '00071000123456']))->assertOk();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_without_a_configured_receiving_account_nothing_is_credited(): void
    {
        config(['site.defaults.bank.account_number' => null]);
        Log::spy();
        $order = $this->order();

        $this->deliver($this->transaction())->assertOk()->assertExactJson(['success' => true]);

        Settings::set('bank.account_number', ' - ');
        $this->deliver($this->transaction(['id' => 2]))->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
        Log::shouldHaveReceived('warning')->withArgs(static fn (string $message): bool => $message === 'payment.bank_transfer_no_receiving_account')->twice();
    }

    // -----------------------------------------------------------------
    // Matching the order code
    // -----------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function matchingContents(): array
    {
        return [
            'compact code' => ['DH2611294F7K2'],
            'code as stored' => ['DH261129-4F7K2'],
            'lower case' => ['dh2611294f7k2'],
            'mixed case with dash' => ['Dh261129-4f7k2'],
            'bank inserted spaces' => ['DH 261129 4F7K2'],
            'bank inserted dashes' => ['DH-261129-4F7K2'],
            'dots between groups' => ['DH.261129.4F7K2'],
            'bank prefix and suffix' => ['MBVCB.3278907687.DH2611294F7K2.CT tu 0123456789 NGUYEN VAN A toi 1062266999 CONG TY TNHH'],
            'glued to other text' => ['CKDH2611294F7K2CT'],
            'customer sentence' => ['Nguyen Van A thanh toan don hang DH261129-4F7K2 ghe massage'],
            'with newline' => ["Thanh toan\nDH2611294F7K2"],
        ];
    }

    #[DataProvider('matchingContents')]
    public function test_the_order_code_is_found_in_the_transfer_content(string $content): void
    {
        $order = $this->order();
        Order::factory()->create(['code' => 'DH261129-ZZZZZ']);

        $this->deliver($this->transaction(['content' => $content]))->assertExactJson(['success' => true]);

        $this->assertSame(27_990_000, $order->fresh()->paid_total, $content);
        $this->assertTrue(Payment::query()->sole()->order->is($order));
    }

    public function test_the_code_field_and_the_description_are_searched_too(): void
    {
        $order = $this->order();

        $this->deliver($this->transaction(['id' => 1, 'code' => 'DH2611294F7K2', 'content' => 'chuyen tien', 'transferAmount' => 1_000_000]))->assertOk();
        $this->deliver($this->transaction(['id' => 2, 'content' => 'chuyen tien', 'description' => 'BankAPINotify DH2611294F7K2', 'transferAmount' => 2_000_000]))->assertOk();

        $this->assertSame(3_000_000, $order->fresh()->paid_total);
    }

    public function test_a_transfer_that_names_no_known_order_is_acknowledged_and_ignored(): void
    {
        $order = $this->order();

        foreach (['chuyen tien mua ghe', 'DH261129-AAAAA', 'DH26112', '', 'H2611294F7K2'] as $index => $content) {
            $this->deliver($this->transaction(['id' => 100 + $index, 'content' => $content]))
                ->assertOk()
                ->assertExactJson(['success' => true]);
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_outgoing_transfers_and_unusable_data_are_acknowledged_and_ignored(): void
    {
        $order = $this->order();

        foreach ([
            ['transferType' => 'out'],
            ['transferAmount' => 0],
            ['transferAmount' => -5000],
            ['transferAmount' => 'abc'],
            ['transferAmount' => 1000.5],
            ['id' => null, 'referenceCode' => null],
            ['transferType' => null],
        ] as $overrides) {
            $this->deliver($this->transaction($overrides))->assertOk()->assertExactJson(['success' => true]);
        }

        $this->postRaw('/webhooks/bank-transfer', 'not json', 'application/json', ['Authorization' => 'Apikey '.self::BANK_WEBHOOK_SECRET])
            ->assertOk()
            ->assertExactJson(['success' => true]);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_the_reference_code_identifies_a_transaction_without_an_id(): void
    {
        $order = $this->order();
        $transaction = $this->transaction(['id' => null, 'transferAmount' => 1_000_000]);

        $this->deliver($transaction)->assertOk();
        $this->deliver($transaction)->assertOk();

        $this->assertSame(1_000_000, $order->fresh()->paid_total);
        $this->assertSame('MBVCB.3278907687', Payment::query()->sole()->gateway_txn_id);
    }

    public function test_an_error_on_our_side_asks_the_provider_to_retry(): void
    {
        $order = $this->order();

        // The history row cannot be written, after the payment and the order were already updated.
        // (Not a dropped table: DDL commits implicitly on MySQL, which would end the test transaction
        // and hide whether the booking itself is atomic.)
        OrderStatusHistory::creating(static function (): never {
            throw new RuntimeException('history cannot be written');
        });

        $this->deliver($this->transaction())
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => 'Internal error']);

        $this->assertSame(0, Payment::query()->count(), 'nothing half-booked');
        $this->assertSame(0, $order->fresh()->paid_total);
    }

    public function test_money_for_a_cancelled_order_is_booked_but_does_not_reopen_it(): void
    {
        $order = Order::factory()->cancelled()->create(['code' => 'DH261129-4F7K2', 'subtotal' => 27_990_000]);

        $this->deliver($this->transaction())->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(27_990_000, $order->paid_total);
        $this->assertSame(PaymentTxnStatus::Succeeded, Payment::query()->sole()->status);
    }

    // -----------------------------------------------------------------
    // Matcher unit behaviour
    // -----------------------------------------------------------------

    public function test_candidates_are_listed_in_reading_order_without_duplicates(): void
    {
        // Codes in the standard shape first (in reading order), then whole words that look like a code.
        $this->assertSame(
            ['DH261129-4F7K2', 'DH261130-ABCDE', 'DH2611294F7K2'],
            OrderCodeMatcher::candidates('dh2611294f7k2 va DH261130-ABCDE, dh 261129 4f7k2'),
        );
        $this->assertSame([], OrderCodeMatcher::candidates('khong co ma don'));
        $this->assertSame([], OrderCodeMatcher::candidates(''));
    }

    public function test_the_first_code_in_the_content_wins_when_two_orders_are_named(): void
    {
        $first = $this->order();
        $second = Order::factory()->create(['code' => 'DH261130-ABCDE']);

        $found = (new OrderCodeMatcher)->find('tra DH261130-ABCDE va DH2611294F7K2');

        $this->assertTrue($found->is($second));
        $this->assertTrue((new OrderCodeMatcher)->find(null, 'DH2611294F7K2')->is($first));
        $this->assertNull((new OrderCodeMatcher)->find(null, null));
    }
}
