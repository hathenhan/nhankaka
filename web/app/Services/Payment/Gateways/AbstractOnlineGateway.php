<?php

namespace App\Services\Payment\Gateways;

use App\Models\Payment;
use App\Services\Payment\GatewayException;
use App\Services\Payment\Support\Notification;
use App\Services\Payment\Support\Settlement;
use App\Services\Payment\Support\SettlementOutcome;
use App\Support\Payment\GatewayResult;
use App\Support\Payment\IpnResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Base of the drivers that collect money through a gateway.
 *
 * A driver only verifies and translates: parseReturn() / parseIpn() turn what
 * the gateway sent into a Notification, PaymentManager::settle() applies it
 * (idempotently, under row locks), and ipnResponse() words the outcome the way
 * the gateway expects. Calls to a gateway go through Laravel's Http client with
 * timeouts; every transport or protocol problem becomes a GatewayException with
 * a message that can be shown to the customer.
 */
abstract class AbstractOnlineGateway extends AbstractGateway
{
    public function isOnline(): bool
    {
        return true;
    }

    /**
     * Read and verify the browser return. Must not change anything.
     */
    abstract protected function parseReturn(Request $request): Notification;

    /**
     * Read and verify the server notification. Must not change anything.
     */
    abstract protected function parseIpn(Request $request): Notification;

    /**
     * The gateway-specific answer to a notification.
     */
    abstract protected function ipnResponse(Settlement $settlement): IpnResult;

    /**
     * The answer that makes the gateway try again after an error on our side.
     */
    abstract protected function ipnErrorResponse(): IpnResult;

    public function handleReturn(Request $request): GatewayResult
    {
        $notification = $this->parseReturn($request);
        $settlement = $this->manager->settle($this, $notification, 'return');

        return new GatewayResult(
            success: $settlement->outcome->isPaid(),
            payment: $settlement->payment,
            message: $settlement->message,
            gatewayTxnId: $notification->gatewayTxnId,
            signatureValid: $notification->signatureValid,
            raw: $notification->raw,
        );
    }

    public function handleIpn(Request $request): IpnResult
    {
        try {
            return $this->ipnResponse($this->manager->settle($this, $this->parseIpn($request), 'ipn'));
        } catch (Throwable $e) {
            report($e);

            return $this->ipnErrorResponse();
        }
    }

    /**
     * Absolute URL the gateway sends the customer's browser back to.
     */
    protected function returnUrl(): string
    {
        return route('payment.return', ['gateway' => $this->code()]);
    }

    /**
     * Absolute URL of the server-to-server notification.
     */
    protected function ipnUrl(): string
    {
        return route('payment.ipn', ['gateway' => $this->code()]);
    }

    protected function http(): PendingRequest
    {
        return Http::connectTimeout($this->config->connectTimeout())
            ->timeout($this->config->timeout())
            ->acceptJson();
    }

    /**
     * POST JSON to the gateway and return the decoded JSON object.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    protected function postJson(string $url, array $body, array $headers = []): array
    {
        return $this->decode(fn (): Response => $this->http()->withHeaders($headers)->asJson()->post($url, $body));
    }

    /**
     * POST a form-encoded body to the gateway and return the decoded JSON object.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    protected function postForm(string $url, array $body): array
    {
        return $this->decode(fn (): Response => $this->http()->asForm()->post($url, $body));
    }

    /**
     * GET from the gateway and return the decoded JSON object.
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    protected function getJson(string $url, array $headers = []): array
    {
        return $this->decode(fn (): Response => $this->http()->withHeaders($headers)->get($url));
    }

    /**
     * The message shown when the gateway cannot be reached or answers nonsense.
     */
    protected function unavailableMessage(): string
    {
        return sprintf(
            'Chưa kết nối được tới %s. Vui lòng thử lại sau ít phút hoặc chọn phương thức thanh toán khác.',
            $this->shortName(),
        );
    }

    /**
     * The message shown when the gateway refuses to create the payment.
     */
    protected function refusedMessage(): string
    {
        return sprintf(
            '%s chưa tạo được giao dịch cho đơn hàng này. Vui lòng thử lại hoặc chọn phương thức thanh toán khác.',
            $this->shortName(),
        );
    }

    /**
     * Name of the gateway inside a sentence ("VNPay", "Ví MoMo").
     */
    protected function shortName(): string
    {
        return trim((string) preg_replace('/\s*\(.*\)\s*$/u', '', $this->label()));
    }

    /**
     * A gateway URL is only followed when it is an absolute http(s) URL.
     *
     * @throws GatewayException
     */
    protected function redirectTarget(mixed $url): string
    {
        if (! is_string($url) || preg_match('#^https?://[^\s/]+#i', $url) !== 1) {
            throw new GatewayException($this->refusedMessage(), ['reason' => 'missing_redirect_url']);
        }

        return $url;
    }

    /**
     * Note the exchange with the gateway on the payment (saved by the manager).
     * Credentials are never part of `$request`: they travel in headers or are
     * only used to compute the signature.
     *
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>|null  $response
     */
    protected function recordExchange(Payment $payment, array $request, ?array $response = null): void
    {
        $payment->request_payload = ['request' => $request, 'response' => $response];
    }

    /**
     * Outcomes after which the payment row reflects what the gateway reported.
     */
    protected function isAccepted(SettlementOutcome $outcome): bool
    {
        return in_array($outcome, [
            SettlementOutcome::Succeeded,
            SettlementOutcome::Failed,
            SettlementOutcome::Cancelled,
            SettlementOutcome::Pending,
        ], true);
    }

    /**
     * @param  callable(): Response  $send
     * @return array<string, mixed>
     *
     * @throws GatewayException
     */
    private function decode(callable $send): array
    {
        try {
            $response = $send();
        } catch (ConnectionException $e) {
            throw new GatewayException($this->unavailableMessage(), ['reason' => 'connection'], $e);
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GatewayException($this->unavailableMessage(), ['reason' => 'invalid_body', 'http_status' => $response->status()]);
        }

        if ($response->serverError()) {
            throw new GatewayException($this->unavailableMessage(), ['reason' => 'server_error', 'http_status' => $response->status()]);
        }

        return $data;
    }
}
