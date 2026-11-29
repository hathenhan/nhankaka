<?php

namespace App\Services\Crm;

use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client of the Toshiko CRM API (port of toshiko_crm/client.py).
 *
 *     POST /api/login                 -> access_token (cached)
 *     GET  /api/users/logout
 *     GET  /api/ords/detail/{id}
 *     PUT  /api/ords/assign/{id}/sale {id}
 *     POST /api/ords/create           {PhoneNumber, CustomerName, Address, Source}
 *
 * The first authorised call logs in lazily; a 401 triggers one re-login and one retry.
 * The CRM reports some failures as HTTP 200 with an integer `status_code >= 400` in
 * the body, which is treated as an error too. Neither password nor token is ever
 * logged or put into an exception.
 */
class ToshikoCrmClient
{
    private ?string $token = null;

    private ?int $lastStatus = null;

    public function __construct(
        private ?string $baseUrl = null,
        private ?string $email = null,
        private ?string $password = null,
        private ?int $timeout = null,
        private ?int $tokenTtl = null,
    ) {
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('crm.base_url')), '/');
        $this->email = $this->nonEmpty($email ?? Settings::get('crm.email') ?? config('crm.email'));
        $this->password = $this->nonEmpty($password ?? Settings::get('crm.password') ?? config('crm.password'));
        $this->timeout = $timeout ?? (int) config('crm.timeout', 30);
        $this->tokenTtl = $tokenTtl ?? (int) config('crm.token_ttl', 3600);
    }

    /**
     * Log in and return (and cache) the bearer token.
     */
    public function login(): string
    {
        if ($this->email === null || $this->password === null) {
            throw new CrmException('Thiếu thông tin đăng nhập CRM: cấu hình TOSHIKO_CRM_EMAIL và TOSHIKO_CRM_PASSWORD.');
        }

        $data = $this->send('POST', '/api/login', ['email' => $this->email, 'password' => $this->password], authorised: false);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;

        if (! is_string($token) || $token === '') {
            throw new CrmException('Đăng nhập CRM không trả về access_token.', payload: $this->redact($data));
        }

        $this->token = $token;
        Cache::put($this->cacheKey(), $token, $this->tokenTtl);

        return $token;
    }

    public function logout(): mixed
    {
        $token = $this->currentToken();

        if ($token === null) {
            return null;
        }

        try {
            return $this->send('GET', '/api/users/logout', retryAuth: false);
        } finally {
            $this->forgetToken();
        }
    }

    /**
     * HTTP status of the last response received (null before any response).
     */
    public function lastStatus(): ?int
    {
        return $this->lastStatus;
    }

    public function getOrder(int $id): mixed
    {
        return $this->send('GET', '/api/ords/detail/'.$id);
    }

    public function assignSale(int $orderId, int $saleId): mixed
    {
        return $this->send('PUT', '/api/ords/assign/'.$orderId.'/sale', ['id' => $saleId]);
    }

    public function createOrder(string $phone, string $name, string $address = '', string $source = ''): mixed
    {
        return $this->send('POST', '/api/ords/create', [
            'PhoneNumber' => $phone,
            'CustomerName' => $name,
            'Address' => $address,
            'Source' => $source,
        ]);
    }

    private function send(string $method, string $path, ?array $body = null, bool $authorised = true, bool $retryAuth = true): mixed
    {
        $token = null;

        if ($authorised) {
            $token = $this->currentToken() ?? $this->login();
        }

        try {
            $response = $this->pending($token)->send($method, $this->baseUrl.$path, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new CrmException("Không kết nối được tới CRM ({$method} {$path}).");
        }

        $status = $this->lastStatus = $response->status();

        if ($status === 401 && $authorised && $retryAuth && $this->email !== null && $this->password !== null) {
            $this->forgetToken();

            return $this->send($method, $path, $body, authorised: true, retryAuth: false);
        }

        $text = $response->body();
        $data = null;

        if (trim($text) !== '') {
            $data = json_decode($text, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new CrmException("{$method} {$path}: phản hồi không phải JSON (HTTP {$status}).", $status, mb_substr($text, 0, 500));
            }
        }

        $bodyStatus = is_array($data) && isset($data['status_code']) && is_int($data['status_code']) ? $data['status_code'] : null;

        if ($status >= 400 || ($bodyStatus !== null && $bodyStatus >= 400)) {
            $message = is_array($data) ? ($data['message'] ?? $data['error'] ?? null) : null;
            $message = is_string($message) && $message !== '' ? $message : 'lỗi';

            throw new CrmException(
                "{$method} {$path}: {$message} (HTTP {$status}".($bodyStatus ? ", status_code {$bodyStatus}" : '').')',
                $bodyStatus ?: $status,
                $this->redact($data),
            );
        }

        return $data;
    }

    private function pending(?string $token): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout($this->timeout);

        return $token === null ? $request : $request->withToken($token);
    }

    private function currentToken(): ?string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $cached = Cache::get($this->cacheKey());

        return $this->token = is_string($cached) && $cached !== '' ? $cached : null;
    }

    private function forgetToken(): void
    {
        $this->token = null;
        Cache::forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return 'crm:token:'.sha1($this->baseUrl.'|'.strtolower((string) $this->email));
    }

    /**
     * Keep tokens out of payloads that end up in exceptions and logs.
     */
    private function redact(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        foreach (['access_token', 'token', 'refresh_token', 'password'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '***';
            }
        }

        return $data;
    }

    private function nonEmpty(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
