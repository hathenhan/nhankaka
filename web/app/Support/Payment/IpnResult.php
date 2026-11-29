<?php

namespace App\Support\Payment;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use JsonSerializable;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The answer to a server-to-server payment notification, in the exact format the
 * gateway expects (e.g. VNPay `{"RspCode":"00","Message":"Confirm Success"}`,
 * MoMo an empty 204).
 */
final readonly class IpnResult
{
    /**
     * @param  mixed  $body  array / JsonSerializable → JSON; string → sent as is; null → empty body
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public mixed $body,
        public int $status = 200,
        public array $headers = [],
    ) {}

    public function toResponse(): SymfonyResponse
    {
        if (is_array($this->body) || $this->body instanceof JsonSerializable) {
            return new JsonResponse($this->body, $this->status, $this->headers);
        }

        if ($this->body instanceof SymfonyResponse) {
            return $this->body;
        }

        $body = $this->body === null || is_scalar($this->body) ? (string) $this->body : '';

        return new Response($body, $this->status, $this->headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
