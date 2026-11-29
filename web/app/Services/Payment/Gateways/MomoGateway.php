<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\GatewayException;
use App\Services\Payment\Signing\MomoSignature;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\NotificationStatus;
use App\Services\Payment\Support\RawInput;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\Request;

/**
 * MoMo wallet, API v2: POST /v2/gateway/api/create gives a payUrl to redirect
 * to. MoMo reports the result to the redirect URL (query string) and to the IPN
 * URL (POST JSON), both signed the same way; the IPN is acknowledged with an
 * empty HTTP 204.
 */
final class MomoGateway extends AbstractOnlineGateway
{
    public const CODE = 'momo';

    /**
     * Result codes that mean "not decided yet" (initiated, processing, authorised).
     */
    private const PENDING_CODES = [1000, 7000, 7002, 9000];

    /**
     * The customer refused or cancelled in the MoMo app.
     */
    private const CANCELLED_CODES = [1006];

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'Ví MoMo';
    }

    public function description(): string
    {
        return 'Mở ứng dụng MoMo hoặc quét mã QR để thanh toán bằng ví MoMo.';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && $this->config->has(self::CODE, 'partner_code', 'access_key', 'secret_key', 'endpoint');
    }

    /**
     * MoMo accepts 1.000đ to 50.000.000đ per transaction.
     */
    public function amountLimits(): array
    {
        return [1_000, 50_000_000];
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        $request = $this->createRequest($payment);

        $this->recordExchange($payment, $request);

        $response = $this->postJson($this->config->endpoint(self::CODE).'/v2/gateway/api/create', $request);

        $this->recordExchange($payment, $request, $response);

        if ((int) ($response['resultCode'] ?? -1) !== 0) {
            throw new GatewayException($this->refusedMessage(), ['reason' => 'refused', 'gateway_code' => $response['resultCode'] ?? null]);
        }

        return PaymentInitResult::redirect($this->redirectTarget($response['payUrl'] ?? null));
    }

    /**
     * Body of the create request, signed.
     *
     * @return array<string, mixed>
     */
    public function createRequest(Payment $payment): array
    {
        $request = [
            'partnerCode' => $this->config->string(self::CODE, 'partner_code'),
            'requestId' => $payment->txn_ref,
            'amount' => $payment->amount,
            'orderId' => $payment->txn_ref,
            'orderInfo' => $this->orderInfo($payment),
            'redirectUrl' => $this->returnUrl(),
            'ipnUrl' => $this->ipnUrl(),
            'requestType' => $this->config->string(self::CODE, 'request_type', 'captureWallet'),
            'extraData' => '',
            'lang' => 'vi',
        ];

        $request['signature'] = MomoSignature::signCreate(
            $request,
            $this->config->string(self::CODE, 'access_key'),
            $this->config->string(self::CODE, 'secret_key'),
        );

        return $request;
    }

    protected function parseReturn(Request $request): Notification
    {
        return $this->parse(RawInput::query($request));
    }

    protected function parseIpn(Request $request): Notification
    {
        return $this->parse(RawInput::body($request));
    }

    protected function ipnResponse(Settlement $settlement): IpnResult
    {
        return match ($settlement->outcome) {
            SettlementOutcome::InvalidSignature => new IpnResult(['message' => 'Invalid signature'], 400),
            SettlementOutcome::NotFound => new IpnResult(['message' => 'Order not found'], 404),
            SettlementOutcome::AmountMismatch => new IpnResult(['message' => 'Invalid amount'], 400),
            // Received and processed (or processed before): MoMo expects an empty 204.
            default => new IpnResult(null, 204),
        };
    }

    protected function ipnErrorResponse(): IpnResult
    {
        return new IpnResult(['message' => 'Internal error'], 500);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function parse(array $data): Notification
    {
        $txnRef = RawInput::string($data['orderId'] ?? null);

        $valid = MomoSignature::verifyResult(
            $data,
            $this->config->string(self::CODE, 'access_key'),
            $this->config->string(self::CODE, 'secret_key'),
        );

        // The partner code is signed; a notification of another merchant is not ours.
        if (! $valid || ! hash_equals($this->config->string(self::CODE, 'partner_code'), (string) (RawInput::string($data['partnerCode'] ?? null) ?? ''))) {
            return Notification::invalid($data, $txnRef);
        }

        $resultCode = RawInput::string($data['resultCode'] ?? null);
        $resultCode = $resultCode !== null && preg_match('/^-?\d+$/', $resultCode) === 1 ? (int) $resultCode : -1;

        $status = match (true) {
            $resultCode === 0 => NotificationStatus::Paid,
            in_array($resultCode, self::PENDING_CODES, true) => NotificationStatus::Pending,
            in_array($resultCode, self::CANCELLED_CODES, true) => NotificationStatus::Cancelled,
            default => NotificationStatus::Failed,
        };

        $amount = RawInput::amount($data['amount'] ?? null);

        return new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: $status,
            amount: $status === NotificationStatus::Paid ? ($amount ?? -1) : $amount,
            currency: null,
            gatewayTxnId: RawInput::string($data['transId'] ?? null),
            bankCode: RawInput::string($data['payType'] ?? null),
            message: match ($status) {
                NotificationStatus::Paid => 'Thanh toán thành công.',
                NotificationStatus::Pending => 'Giao dịch MoMo đang được xử lý. Đơn hàng sẽ được cập nhật ngay khi có kết quả.',
                NotificationStatus::Cancelled => 'Bạn đã huỷ giao dịch trên ứng dụng MoMo.',
                NotificationStatus::Failed => 'Thanh toán qua ví MoMo không thành công.',
            },
            raw: $data,
        );
    }
}
