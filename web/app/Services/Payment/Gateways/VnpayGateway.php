<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\GatewayException;
use App\Services\Payment\Signing\VnpaySignature;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\NotificationStatus;
use App\Services\Payment\Support\RawInput;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\Request;

/**
 * VNPay redirect flow, API version 2.1.0.
 *
 * The customer is sent to the pay URL (signed query string). VNPay reports the
 * result twice with the same signed parameters: to the browser return URL and,
 * authoritative, to the IPN URL (GET), which must be answered with
 * {"RspCode": "..", "Message": ".."}.
 */
final class VnpayGateway extends AbstractOnlineGateway
{
    public const CODE = 'vnpay';

    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * Response codes VNPay documents, worded for the customer.
     */
    private const RESPONSE_MESSAGES = [
        '07' => 'Giao dịch bị nghi ngờ gian lận. Vui lòng liên hệ ngân hàng của bạn.',
        '09' => 'Thẻ hoặc tài khoản chưa đăng ký dịch vụ Internet Banking.',
        '10' => 'Xác thực thông tin thẻ hoặc tài khoản không đúng quá 3 lần.',
        '11' => 'Đã hết thời gian chờ thanh toán. Vui lòng thực hiện lại giao dịch.',
        '12' => 'Thẻ hoặc tài khoản đã bị khoá.',
        '13' => 'Mã xác thực OTP không đúng. Vui lòng thực hiện lại giao dịch.',
        '24' => 'Bạn đã huỷ giao dịch thanh toán.',
        '51' => 'Tài khoản không đủ số dư để thanh toán.',
        '65' => 'Tài khoản đã vượt hạn mức giao dịch trong ngày.',
        '75' => 'Ngân hàng thanh toán đang bảo trì. Vui lòng thử lại sau.',
        '79' => 'Nhập sai mật khẩu thanh toán quá số lần quy định.',
    ];

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'VNPay (ATM / QR / thẻ quốc tế)';
    }

    public function description(): string
    {
        return 'Thanh toán qua cổng VNPay bằng thẻ ATM nội địa, VNPay-QR, Visa, Mastercard hoặc JCB.';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && $this->config->has(self::CODE, 'tmn_code', 'hash_secret', 'url');
    }

    /**
     * VNPay takes 5.000đ up to just under one billion đồng per transaction.
     */
    public function amountLimits(): array
    {
        return [5_000, 999_999_999];
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        $secret = $this->config->string(self::CODE, 'hash_secret');
        $baseUrl = $this->config->string(self::CODE, 'url');

        if ($secret === '' || $baseUrl === '') {
            throw new GatewayException($this->unavailableMessage(), ['reason' => 'not_configured']);
        }

        $params = $this->payParams($payment);
        $query = VnpaySignature::hashData($params);
        $url = $baseUrl.(str_contains($baseUrl, '?') ? '&' : '?').$query.'&vnp_SecureHash='.VnpaySignature::sign($params, $secret);

        $this->recordExchange($payment, $params);

        return PaymentInitResult::redirect($url);
    }

    /**
     * The parameters of the pay URL, unsigned.
     *
     * @return array<string, string>
     */
    public function payParams(Payment $payment): array
    {
        $now = now(self::TIMEZONE);
        $expires = $payment->expires_at?->copy()->setTimezone(self::TIMEZONE)
            ?? $now->copy()->addMinutes($this->config->pendingExpireMinutes());

        $params = [
            'vnp_Version' => $this->config->string(self::CODE, 'version', '2.1.0'),
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $this->config->string(self::CODE, 'tmn_code'),
            'vnp_Amount' => (string) ($payment->amount * 100),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $payment->txn_ref,
            'vnp_OrderInfo' => $this->orderInfo($payment),
            'vnp_OrderType' => 'other',
            'vnp_Locale' => $this->config->string(self::CODE, 'locale', 'vn'),
            'vnp_ReturnUrl' => $this->returnUrl(),
            'vnp_IpAddr' => $this->clientIp(),
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_ExpireDate' => $expires->format('YmdHis'),
        ];

        if (filled($payment->bank_code)) {
            $params['vnp_BankCode'] = (string) $payment->bank_code;
        }

        return $params;
    }

    protected function parseReturn(Request $request): Notification
    {
        return $this->parse(RawInput::query($request));
    }

    protected function parseIpn(Request $request): Notification
    {
        // VNPay notifies by GET; a POST with the same fields is read too.
        return $this->parse(RawInput::query($request) ?: RawInput::body($request));
    }

    protected function ipnResponse(Settlement $settlement): IpnResult
    {
        [$code, $message] = match ($settlement->outcome) {
            SettlementOutcome::InvalidSignature => ['97', 'Invalid signature'],
            SettlementOutcome::NotFound => ['01', 'Order not found'],
            SettlementOutcome::AmountMismatch => ['04', 'Invalid amount'],
            SettlementOutcome::AlreadySucceeded, SettlementOutcome::AlreadyFinal => ['02', 'Order already confirmed'],
            default => ['00', 'Confirm Success'],
        };

        return new IpnResult(['RspCode' => $code, 'Message' => $message]);
    }

    protected function ipnErrorResponse(): IpnResult
    {
        return new IpnResult(['RspCode' => '99', 'Message' => 'Unknown error']);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function parse(array $params): Notification
    {
        $params = array_filter($params, static fn (mixed $key): bool => is_string($key) && str_starts_with($key, 'vnp_'), ARRAY_FILTER_USE_KEY);
        $txnRef = RawInput::string($params['vnp_TxnRef'] ?? null);

        if (! VnpaySignature::verify($params, $this->config->string(self::CODE, 'hash_secret'))) {
            return Notification::invalid($params, $txnRef);
        }

        $responseCode = RawInput::string($params['vnp_ResponseCode'] ?? null) ?? '';
        $transactionStatus = RawInput::string($params['vnp_TransactionStatus'] ?? null) ?? '';

        $status = match (true) {
            $responseCode === '00' && $transactionStatus === '00' => NotificationStatus::Paid,
            $responseCode === '24' => NotificationStatus::Cancelled,
            default => NotificationStatus::Failed,
        };

        // vnp_Amount is the amount in đồng × 100.
        $hundredths = RawInput::amount($params['vnp_Amount'] ?? null);
        $amount = $hundredths !== null && $hundredths % 100 === 0 ? intdiv($hundredths, 100) : null;

        return new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: $status,
            amount: $status === NotificationStatus::Paid ? ($amount ?? -1) : $amount,
            currency: null,
            gatewayTxnId: RawInput::string($params['vnp_TransactionNo'] ?? null),
            bankCode: RawInput::string($params['vnp_BankCode'] ?? null),
            message: $status === NotificationStatus::Paid
                ? 'Thanh toán thành công.'
                : (self::RESPONSE_MESSAGES[$responseCode] ?? 'Thanh toán qua VNPay không thành công.'),
            raw: $params,
        );
    }

    private function clientIp(): string
    {
        $ip = app()->bound('request') ? request()->ip() : null;

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '127.0.0.1';
    }
}
