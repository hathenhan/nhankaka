<?php

namespace App\Services\Payment\BankTransfer;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentTxnStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\Gateways\BankTransferGateway;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\PaymentManager;
use App\Services\Payment\Support\RawInput;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Books an incoming bank transfer (one transaction of the SePay-compatible
 * webhook) on the order named in its content.
 *
 * - Only a transfer into the configured receiving account (settings
 *   "bank.account_number") is credited: the payload's `accountNumber` must be
 *   the same digit string (spaces, dashes and dots ignored; leading zeros
 *   count). With no receiving account configured nothing is credited.
 * - Idempotent on the bank's transaction id: a transaction is credited once.
 * - The amount credited is the amount received, whatever was expected: a
 *   smaller transfer leaves the order "đã đặt cọc", a larger one is credited in
 *   full and flagged for a refund of the difference.
 * - Reuses the order's pending bank-transfer payment, or creates the payment
 *   row when the customer transferred without opening the instruction page.
 */
final class BankTransferReconciler
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly OrderCodeMatcher $matcher,
        private readonly PaymentConfig $config,
    ) {}

    /**
     * @param  array<string, mixed>  $transaction  {id, gateway, transactionDate, accountNumber, code, content,
     *                                             transferType, transferAmount, referenceCode, description…}
     */
    public function handle(array $transaction): ReconciliationResult
    {
        $bankTxnId = RawInput::string($transaction['id'] ?? null) ?? RawInput::string($transaction['referenceCode'] ?? null);
        $amount = RawInput::amount($transaction['transferAmount'] ?? null);
        $type = strtolower((string) (RawInput::string($transaction['transferType'] ?? null) ?? ''));

        if ($type !== 'in' || $amount === null || $amount <= 0 || $bankTxnId === null) {
            return new ReconciliationResult(ReconciliationResult::IGNORED);
        }

        $bankTxnId = Str::limit($bankTxnId, 100, '');

        if (! $this->isReceivingAccount($transaction['accountNumber'] ?? null, $bankTxnId, $amount)) {
            return new ReconciliationResult(ReconciliationResult::OTHER_ACCOUNT);
        }

        if ($this->alreadyBooked($bankTxnId)) {
            return new ReconciliationResult(ReconciliationResult::DUPLICATE);
        }

        $order = $this->matcher->find(
            RawInput::string($transaction['code'] ?? null),
            RawInput::string($transaction['content'] ?? null),
            RawInput::string($transaction['description'] ?? null),
        );

        if ($order === null) {
            // Nothing to attach the payload to: staff match it by hand from the bank statement.
            Log::warning('payment.bank_transfer_unmatched', ['bank_txn_id' => $bankTxnId, 'amount' => $amount]);

            return new ReconciliationResult(ReconciliationResult::UNMATCHED);
        }

        return DB::transaction(function () use ($order, $transaction, $bankTxnId, $amount): ReconciliationResult {
            // Deliveries of one order queue up here; the duplicate check is repeated under the lock.
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($this->alreadyBooked($bankTxnId)) {
                return new ReconciliationResult(ReconciliationResult::DUPLICATE);
            }

            $payment = Payment::query()
                ->where('order_id', $order->getKey())
                ->where('gateway', BankTransferGateway::CODE)
                ->pending()
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            $purpose = $this->payments->purposeFor($order);
            $expected = $payment?->amount ?? $this->payments->amountFor($order, $purpose);

            $match = match (true) {
                $amount === $expected => 'exact',
                $amount < $expected => 'partial',
                default => 'overpaid',
            };

            $payment ??= new Payment([
                'order_id' => $order->getKey(),
                'gateway' => BankTransferGateway::CODE,
                'purpose' => $purpose,
                'status' => PaymentTxnStatus::Pending,
                'txn_ref' => Payment::generateTxnRef($order),
            ]);

            if ($match === 'partial' && $payment->purpose === PaymentPurpose::Full) {
                $payment->purpose = PaymentPurpose::Deposit;
            }

            // What is booked is what the bank received.
            $payment->amount = $amount;
            $payment->response_payload = ['reconciliation' => [
                'expected' => $expected,
                'received' => $amount,
                'difference' => $amount - $expected,
                'match' => $match,
            ]];
            $payment->save();

            $this->payments->markSucceeded($payment, $transaction, $bankTxnId, $amount);

            if ($match !== 'exact') {
                $order->refresh();
                $order->statusHistories()->create([
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'note' => $match === 'partial'
                        ? sprintf('Chuyển khoản %s, còn thiếu %s so với số tiền cần thanh toán (%s).', Money::format($amount), Money::format($expected - $amount), Money::format($expected))
                        : sprintf('Chuyển khoản %s, thừa %s so với số tiền cần thanh toán (%s). Cần kiểm tra và hoàn lại phần thừa.', Money::format($amount), Money::format($amount - $expected), Money::format($expected)),
                ]);

                if ($match === 'overpaid') {
                    Log::warning('payment.bank_transfer_overpaid', ['order' => $order->code, 'bank_txn_id' => $bankTxnId]);
                }
            }

            return new ReconciliationResult(ReconciliationResult::CREDITED, $payment, $match);
        });
    }

    /**
     * The transfer went into the account customers are told to pay into. Logs why not, without
     * the full account numbers (last four digits only).
     */
    private function isReceivingAccount(mixed $accountNumber, string $bankTxnId, int $amount): bool
    {
        $expected = self::digits($this->config->bankAccount()['account_number']);
        $received = self::digits(is_scalar($accountNumber) ? (string) $accountNumber : '');

        if ($expected === '') {
            Log::warning('payment.bank_transfer_no_receiving_account', ['bank_txn_id' => $bankTxnId, 'amount' => $amount]);

            return false;
        }

        if ($received === '' || ! hash_equals($expected, $received)) {
            Log::warning('payment.bank_transfer_other_account', [
                'bank_txn_id' => $bankTxnId,
                'amount' => $amount,
                'account_last4' => $received === '' ? null : substr($received, -4),
            ]);

            return false;
        }

        return true;
    }

    /**
     * Digits of an account number, in order; leading zeros are kept ("0123" ≠ "123").
     */
    private static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private function alreadyBooked(string $bankTxnId): bool
    {
        return Payment::query()
            ->where('gateway', BankTransferGateway::CODE)
            ->where('gateway_txn_id', $bankTxnId)
            ->exists();
    }
}
