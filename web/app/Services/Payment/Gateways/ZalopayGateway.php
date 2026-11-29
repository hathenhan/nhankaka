<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\GatewayException;
use App\Services\Payment\Signing\ZalopaySignature;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\NotificationStatus;
use App\Services\Payment\Support\RawInput;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\Request;

/**
 * ZaloPay gateway, API v2: POST /v2/create gives an order_url to redirect to.
 *
 * ZaloPay calls the callback URL (POST JSON {data, mac, type}, signed with key2)
 * only for a successful payment and expects {"return_code": 1|2|…}. The browser
 * redirect carries a checksum but is informational: the result shown to the
 * customer is confirmed with POST /v2/query.
 */
final class ZalopayGateway extends AbstractOnlineGateway
{
    public const CODE = 'zalopay';

    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * Redirect status when the customer cancels at ZaloPay.
     */
    private const REDIRECT_CANCELLED = '-49';

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return 'ZaloPay';
    }

    public function description(): string
    {
        return 'Thanh toán bằng ví ZaloPay, thẻ ATM, thẻ quốc tế hoặc quét mã QR đa năng.';
    }

    public function isEnabled(): bool
    {
        return parent::isEnabled() && $this->config->has(self::CODE, 'app_id', 'key1', 'key2', 'endpoint');
    }

    public function initiate(Payment $payment): PaymentInitResult
    {
        $request = $this->createRequest($payment);

        $this->recordExchange($payment, $request);

        $response = $this->postForm($this->config->endpoint(self::CODE).'/v2/create', $request);

        $this->recordExchange($payment, $request, $response);

        if ((int) ($response['return_code'] ?? 0) !== 1) {
            throw new GatewayException($this->refusedMessage(), [
                'reason' => 'refused',
                'gateway_code' => $response['return_code'] ?? null,
                'gateway_sub_code' => $response['sub_return_code'] ?? null,
            ]);
        }

        return PaymentInitResult::redirect($this->redirectTarget($response['order_url'] ?? null));
    }

    /**
     * Body of the create request, signed with key1.
     *
     * @return array<string, mixed>
     */
    public function createRequest(Payment $payment): array
    {
        $now = now(self::TIMEZONE);

        $request = [
            'app_id' => (int) $this->config->string(self::CODE, 'app_id'),
            'app_user' => 'toshiko',
            'app_trans_id' => self::appTransId($payment->txn_ref, $now->format('ymd')),
            'app_time' => $now->getTimestampMs(),
            'amount' => $payment->amount,
            'item' => '[]',
            'embed_data' => (string) json_encode(['redirecturl' => $this->returnUrl()], JSON_UNESCAPED_SLASHES),
            'description' => 'Toshiko - '.$this->orderInfo($payment),
            'bank_code' => '',
            'callback_url' => $this->ipnUrl(),
            'expire_duration_seconds' => max(300, $this->config->pendingExpireMinutes() * 60),
        ];

        $request['mac'] = ZalopaySignature::signCreate($request, $this->config->string(self::CODE, 'key1'));

        return $request;
    }

    /**
     * ZaloPay's order id: "yymmdd_<our reference>" (date in Vietnam time).
     */
    public static function appTransId(string $txnRef, string $yymmdd): string
    {
        return $yymmdd.'_'.$txnRef;
    }

    /**
     * Our reference inside an app_trans_id, null when it has another shape.
     */
    public static function txnRefFrom(?string $appTransId): ?string
    {
        if ($appTransId === null || preg_match('/^\d{6}_([A-Za-z0-9]{1,64})$/', $appTransId, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    protected function parseReturn(Request $request): Notification
    {
        $query = RawInput::query($request);
        $appTransId = RawInput::string($query['apptransid'] ?? null);
        $txnRef = self::txnRefFrom($appTransId);

        if (! ZalopaySignature::verifyRedirect($query, $this->config->string(self::CODE, 'key2')) || ! $this->isOurApp($query['appid'] ?? null)) {
            return Notification::invalid($query, $txnRef);
        }

        $payment = $txnRef === null ? null : $this->manager->findPayment(self::CODE, $txnRef);

        if ($payment === null) {
            return new Notification(true, $txnRef, NotificationStatus::Pending, raw: $query);
        }

        // The callback usually arrives before the customer is back.
        if ($payment->isSucceeded()) {
            return new Notification(true, $txnRef, NotificationStatus::Paid, amount: $payment->amount, raw: $query);
        }

        $pending = new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: NotificationStatus::Pending,
            message: 'Đang chờ ZaloPay xác nhận giao dịch. Đơn hàng sẽ được cập nhật ngay khi có kết quả.',
            raw: $query,
        );

        try {
            $result = $this->queryOrder((string) $appTransId);
        } catch (GatewayException) {
            return $pending;
        }

        $raw = ['redirect' => $query, 'query' => $result];

        return match ((int) ($result['return_code'] ?? 0)) {
            1 => new Notification(
                signatureValid: true,
                txnRef: $txnRef,
                status: NotificationStatus::Paid,
                amount: RawInput::amount($result['amount'] ?? null) ?? -1,
                gatewayTxnId: RawInput::string($result['zp_trans_id'] ?? null),
                bankCode: RawInput::string($query['bankcode'] ?? null),
                message: 'Thanh toán thành công.',
                raw: $raw,
            ),
            2 => new Notification(
                signatureValid: true,
                txnRef: $txnRef,
                status: ($query['status'] ?? null) === self::REDIRECT_CANCELLED ? NotificationStatus::Cancelled : NotificationStatus::Failed,
                message: ($query['status'] ?? null) === self::REDIRECT_CANCELLED
                    ? 'Bạn đã huỷ giao dịch trên ZaloPay.'
                    : 'Thanh toán qua ZaloPay không thành công.',
                raw: $raw,
            ),
            default => $pending,
        };
    }

    protected function parseIpn(Request $request): Notification
    {
        $body = RawInput::body($request);
        $data = $body['data'] ?? null;

        if (! ZalopaySignature::verifyCallback($data, $body['mac'] ?? null, $this->config->string(self::CODE, 'key2'))) {
            return Notification::invalid($body);
        }

        $decoded = json_decode((string) $data, true, 16, JSON_BIGINT_AS_STRING);
        $decoded = is_array($decoded) ? $decoded : [];

        $txnRef = self::txnRefFrom(RawInput::string($decoded['app_trans_id'] ?? null));

        if (! $this->isOurApp($decoded['app_id'] ?? null)) {
            return Notification::invalid($body, $txnRef);
        }

        // ZaloPay only calls back for payments that went through.
        return new Notification(
            signatureValid: true,
            txnRef: $txnRef,
            status: NotificationStatus::Paid,
            amount: RawInput::amount($decoded['amount'] ?? null) ?? -1,
            gatewayTxnId: RawInput::string($decoded['zp_trans_id'] ?? null),
            bankCode: RawInput::string($decoded['channel'] ?? null),
            message: 'Thanh toán thành công.',
            raw: $body,
        );
    }

    protected function ipnResponse(Settlement $settlement): IpnResult
    {
        [$code, $message] = match ($settlement->outcome) {
            SettlementOutcome::InvalidSignature => [-1, 'mac not equal'],
            SettlementOutcome::NotFound => [-1, 'order not found'],
            SettlementOutcome::AmountMismatch => [-1, 'invalid amount'],
            SettlementOutcome::AlreadySucceeded, SettlementOutcome::AlreadyFinal => [2, 'duplicate'],
            default => [1, 'success'],
        };

        return new IpnResult(['return_code' => $code, 'return_message' => $message]);
    }

    /**
     * return_code 0 makes ZaloPay call back again (up to 3 times).
     */
    protected function ipnErrorResponse(): IpnResult
    {
        return new IpnResult(['return_code' => 0, 'return_message' => 'internal error']);
    }

    /**
     * Ask ZaloPay for the state of an order.
     *
     * @return array<string, mixed> return_code 1 = paid, 2 = failed, 3 = not paid yet / processing
     *
     * @throws GatewayException
     */
    public function queryOrder(string $appTransId): array
    {
        $appId = $this->config->string(self::CODE, 'app_id');

        return $this->postForm($this->config->endpoint(self::CODE).'/v2/query', [
            'app_id' => (int) $appId,
            'app_trans_id' => $appTransId,
            'mac' => ZalopaySignature::signQuery($appId, $appTransId, $this->config->string(self::CODE, 'key1')),
        ]);
    }

    private function isOurApp(mixed $appId): bool
    {
        $ours = $this->config->string(self::CODE, 'app_id');

        return $ours !== '' && is_scalar($appId) && hash_equals($ours, (string) $appId);
    }
}
