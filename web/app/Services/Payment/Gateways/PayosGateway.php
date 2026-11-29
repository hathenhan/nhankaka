<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\GatewayException;
use App\Services\Payment\Signing\PayosSignature;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\NotificationStatus;
use App\Services\Payment\Support\RawInput;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\Request;

/**
 * PayOS: a bank transfer by QR that confirms itself. POST /v2/payment-requests
 * gives a checkoutUrl to redirect to; PayOS then calls the webhook (POST JSON,
 * `data` signed with the checksum key), which is answered with {"success": true}.
 *
 * The return / cancel URL carries no signature. It is tied to the payment by
 * the payment-link id PayOS issued (only the payer's browser has it), may cancel
 * a pending payment, and shows "paid" only after asking PayOS for the state.
 */
final class PayosGateway extends AbstractOnlineGateway
{
    public const CODE = 'payos';

    /**
     * Longest description PayOS accepts.
     */
    private const DESCRIPTION_LENGTH = 25;

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'PayOS (chuyển khoản QR tự động xác nhận)';
    }

    public function description(): string
    {
        return 'Quét mã QR bằng ứng dụng ngân hàng, đơn hàng được xác nhận tự động sau vài giây.';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && $this->config->has(self::CODE, 'client_id', 'api_key', 'checksum_key', 'endpoint');
    }

    /**
     * PayOS order codes are integers.
     */
    public function usesNumericReference(): bool
    {
        return true;
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        $request = $this->createRequest($payment);

        $this->recordExchange($payment, $request);

        $response = $this->postJson($this->config->endpoint(self::CODE).'/v2/payment-requests', $request, $this->credentials());

        $this->recordExchange($payment, $request, $response);

        if ((string) ($response['code'] ?? '') !== '00' || ! is_array($response['data'] ?? null)) {
            throw new GatewayException($this->refusedMessage(), ['reason' => 'refused', 'gateway_code' => $response['code'] ?? null]);
        }

        return PaymentInitResult::redirect($this->redirectTarget($response['data']['checkoutUrl'] ?? null));
    }

    /**
     * Body of the create request, signed.
     *
     * @return array<string, mixed>
     *
     * @throws GatewayException when the payment reference is not numeric
     */
    public function createRequest(Payment $payment): array
    {
        if (preg_match('/^[1-9]\d{0,15}$/', (string) $payment->txn_ref) !== 1) {
            throw new GatewayException($this->refusedMessage(), ['reason' => 'non_numeric_reference']);
        }

        $request = [
            'orderCode' => (int) $payment->txn_ref,
            'amount' => $payment->amount,
            'description' => substr(self::compactCode($payment->order), 0, self::DESCRIPTION_LENGTH),
            'returnUrl' => $this->returnUrl(),
            'cancelUrl' => $this->returnUrl(),
            'expiredAt' => ($payment->expires_at ?? now()->addMinutes($this->config->pendingExpireMinutes()))->getTimestamp(),
        ];

        $request['signature'] = PayosSignature::signCreate($request, $this->config->string(self::CODE, 'checksum_key'));

        return $request;
    }

    protected function parseReturn(Request $request): Notification
    {
        $query = RawInput::query($request);
        $txnRef = RawInput::string($query['orderCode'] ?? null);
        $payment = $txnRef === null ? null : $this->manager->findPayment(self::CODE, $txnRef);

        $linkId = $payment === null ? null : data_get($payment->request_payload, 'response.data.paymentLinkId');
        $given = RawInput::string($query['id'] ?? null);

        if (! is_string($linkId) || $linkId === '' || $given === null || ! hash_equals($linkId, $given)) {
            return Notification::invalid($query, $txnRef);
        }

        if ($payment->isSucceeded()) {
            return new Notification(true, $txnRef, NotificationStatus::Paid, amount: $payment->amount, raw: $query);
        }

        $status = strtoupper((string) (RawInput::string($query['status'] ?? null) ?? ''));

        if ($status === 'CANCELLED' || ($query['cancel'] ?? null) === 'true') {
            return new Notification(
                signatureValid: true,
                txnRef: $txnRef,
                status: NotificationStatus::Cancelled,
                message: 'Bạn đã huỷ giao dịch chuyển khoản qua PayOS.',
                raw: $query,
            );
        }

        $pending = new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: NotificationStatus::Pending,
            message: 'Đang chờ PayOS xác nhận giao dịch. Đơn hàng sẽ được cập nhật ngay khi nhận được tiền.',
            raw: $query,
        );

        if ($status !== 'PAID') {
            return $pending;
        }

        try {
            $result = $this->paymentLink((string) $txnRef);
        } catch (GatewayException) {
            return $pending;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];

        if ((string) ($result['code'] ?? '') !== '00' || strtoupper((string) ($data['status'] ?? '')) !== 'PAID') {
            return $pending;
        }

        return new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: NotificationStatus::Paid,
            amount: RawInput::amount($data['amountPaid'] ?? null) ?? -1,
            currency: null,
            gatewayTxnId: RawInput::string(data_get($data, 'transactions.0.reference')) ?? $linkId,
            message: 'Thanh toán thành công.',
            raw: ['return' => $query, 'payment_link' => $result],
        );
    }

    protected function parseIpn(Request $request): Notification
    {
        $body = RawInput::body($request);
        $data = $body['data'] ?? null;

        if (! PayosSignature::verifyObject($data, $body['signature'] ?? null, $this->config->string(self::CODE, 'checksum_key'))) {
            return Notification::invalid($body);
        }

        $paid = (string) ($body['code'] ?? '') === '00'
            && ($body['success'] ?? true) !== false
            && (string) ($data['code'] ?? '00') === '00';

        return new Notification(
            signatureValid: true,
            txnRef: RawInput::string($data['orderCode'] ?? null),
            status: $paid ? NotificationStatus::Paid : NotificationStatus::Pending,
            amount: $paid ? (RawInput::amount($data['amount'] ?? null) ?? -1) : null,
            currency: RawInput::string($data['currency'] ?? null),
            gatewayTxnId: RawInput::string($data['reference'] ?? null) ?? RawInput::string($data['paymentLinkId'] ?? null),
            bankCode: RawInput::string($data['counterAccountBankId'] ?? null),
            message: 'Thanh toán thành công.',
            raw: $body,
        );
    }

    /**
     * PayOS only wants a 2xx. An unknown order code is acknowledged too: the test
     * call PayOS makes when the webhook URL is registered carries a sample order.
     */
    protected function ipnResponse(Settlement $settlement): IpnResult
    {
        if ($settlement->outcome === SettlementOutcome::InvalidSignature) {
            return new IpnResult(['success' => false, 'message' => 'Invalid signature'], 400);
        }

        return new IpnResult(['success' => true]);
    }

    protected function ipnErrorResponse(): IpnResult
    {
        return new IpnResult(['success' => false, 'message' => 'Internal error'], 500);
    }

    /**
     * State of a payment link as PayOS knows it.
     *
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    public function paymentLink(string $orderCode): array
    {
        return $this->getJson($this->config->endpoint(self::CODE).'/v2/payment-requests/'.rawurlencode($orderCode), $this->credentials());
    }

    /**
     * @return array<string, string>
     */
    private function credentials(): array
    {
        return [
            'x-client-id' => $this->config->string(self::CODE, 'client_id'),
            'x-api-key' => $this->config->string(self::CODE, 'api_key'),
        ];
    }
}
