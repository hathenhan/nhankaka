<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\CrmException;
use App\Services\Crm\ToshikoCrmClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ToshikoCrmClientTest extends TestCase
{
    private const BASE = 'https://crm.test';

    private const LOGIN_OK = ['status_code' => 200, 'access_token' => 'tok-1', 'token_type' => 'Bearer'];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private function client(?string $email = 'a@b.c', ?string $password = 'pw'): ToshikoCrmClient
    {
        return new ToshikoCrmClient(self::BASE.'/', $email, $password, 5, 600);
    }

    public function test_login_stores_token(): void
    {
        Http::fake([self::BASE.'/api/login' => Http::response(self::LOGIN_OK)]);

        $this->assertSame('tok-1', $this->client()->login());

        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
            && $r->url() === self::BASE.'/api/login'
            && $r->data() === ['email' => 'a@b.c', 'password' => 'pw']
            && ! $r->hasHeader('Authorization'));
    }

    public function test_token_is_cached_between_clients(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/detail/1' => Http::response(['id' => 1]),
        ]);

        $this->client()->getOrder(1);
        $this->client()->getOrder(1);

        Http::assertSentCount(3);
    }

    public function test_login_failure_in_body_raises(): void
    {
        Http::fake([self::BASE.'/api/login' => Http::response(['status_code' => 500, 'message' => 'Unauthorized'])]);

        try {
            $this->client()->login();
            $this->fail('CrmException expected');
        } catch (CrmException $e) {
            $this->assertSame(500, $e->status);
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
            $this->assertStringNotContainsString('pw', $e->getMessage());
        }
    }

    public function test_login_without_token_in_body_raises(): void
    {
        Http::fake([self::BASE.'/api/login' => Http::response(['status_code' => 200])]);

        $this->expectException(CrmException::class);
        $this->client()->login();
    }

    public function test_get_order_logs_in_first_and_sends_bearer(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/detail/535155' => Http::response(['id' => 535155]),
        ]);

        $this->assertSame(['id' => 535155], $this->client()->getOrder(535155));

        Http::assertSentInOrder([
            fn (Request $r): bool => str_ends_with($r->url(), '/api/login'),
            fn (Request $r): bool => $r->method() === 'GET'
                && $r->header('Authorization') === ['Bearer tok-1']
                && $r->header('Accept') === ['application/json'],
        ]);
    }

    public function test_assign_sale(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/assign/535155/sale' => Http::response(['ok' => true]),
        ]);

        $this->client()->assignSale(535155, 33);

        Http::assertSent(fn (Request $r): bool => $r->method() === 'PUT' && $r->data() === ['id' => 33]);
    }

    public function test_create_order_body(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/create' => Http::response(['id' => 1]),
        ]);

        $this->assertSame(['id' => 1], $this->client()->createOrder('0983609090', 'Lê Đặng Nguyên', 'Hà Nội', 'FB'));

        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
            && str_ends_with($r->url(), '/api/ords/create')
            && $r->data() === ['PhoneNumber' => '0983609090', 'CustomerName' => 'Lê Đặng Nguyên', 'Address' => 'Hà Nội', 'Source' => 'FB']);
    }

    public function test_expired_token_relogs_in_once(): void
    {
        Cache::put('crm:token:'.sha1(self::BASE.'|a@b.c'), 'old', 600);

        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/detail/1' => Http::sequence()
                ->push(['success' => false, 'error' => 'Access denied.'], 401)
                ->push(['id' => 1]),
        ]);

        $this->assertSame(['id' => 1], $this->client()->getOrder(1));

        Http::assertSentInOrder([
            fn (Request $r): bool => $r->header('Authorization') === ['Bearer old'],
            fn (Request $r): bool => str_ends_with($r->url(), '/api/login'),
            fn (Request $r): bool => $r->header('Authorization') === ['Bearer tok-1'],
        ]);
    }

    public function test_second_401_is_an_error_without_loop(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/ords/detail/1' => Http::response(['error' => 'Access denied.'], 401),
        ]);

        try {
            $this->client()->getOrder(1);
            $this->fail('CrmException expected');
        } catch (CrmException $e) {
            $this->assertSame(401, $e->status);
        }

        Http::assertSentCount(4);
    }

    public function test_404_raises_with_server_message(): void
    {
        Cache::put('crm:token:'.sha1(self::BASE.'|a@b.c'), 't', 600);
        Http::fake([self::BASE.'/api/ords/detail/9' => Http::response(['message' => 'not found'], 404)]);

        try {
            $this->client()->getOrder(9);
            $this->fail('CrmException expected');
        } catch (CrmException $e) {
            $this->assertSame(404, $e->status);
            $this->assertStringContainsString('not found', $e->getMessage());
        }
    }

    public function test_non_json_body_is_an_error(): void
    {
        Cache::put('crm:token:'.sha1(self::BASE.'|a@b.c'), 't', 600);
        Http::fake([self::BASE.'/api/ords/detail/9' => Http::response('<html>Bad gateway</html>', 200)]);

        $this->expectException(CrmException::class);
        $this->expectExceptionMessage('không phải JSON');
        $this->client()->getOrder(9);
    }

    public function test_missing_credentials_make_no_http_call(): void
    {
        Http::fake();

        try {
            $this->client(null, null)->getOrder(1);
            $this->fail('CrmException expected');
        } catch (CrmException) {
            Http::assertNothingSent();
        }
    }

    public function test_logout_clears_the_cached_token(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(self::LOGIN_OK),
            self::BASE.'/api/users/logout' => Http::response(['status_code' => 200]),
        ]);

        $client = $this->client();
        $client->login();
        $client->logout();

        $this->assertNull(Cache::get('crm:token:'.sha1(self::BASE.'|a@b.c')));
        $this->assertNull($client->logout());
    }

    public function test_connection_failure_becomes_crm_exception(): void
    {
        Cache::put('crm:token:'.sha1(self::BASE.'|a@b.c'), 't', 600);
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->expectException(CrmException::class);
        $this->expectExceptionMessage('Không kết nối được');
        $this->client()->getOrder(1);
    }
}
