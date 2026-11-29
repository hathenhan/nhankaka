<?php

namespace Tests\Unit\Kernel;

use App\Contracts\Payment\PaymentGateway;
use App\Models\Payment;
use App\Support\Payment\GatewayResult;
use App\Support\Payment\IpnResult;
use App\Support\Payment\PaymentInitResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

class PaymentDtoTest extends TestCase
{
    public function test_init_result_redirect(): void
    {
        $result = PaymentInitResult::redirect('https://sandbox.vnpayment.vn/pay?x=1');

        $this->assertTrue($result->isRedirect());
        $this->assertFalse($result->isView());
        $this->assertFalse($result->isNone());
        $this->assertSame('https://sandbox.vnpayment.vn/pay?x=1', $result->redirectUrl);
        $this->assertNull($result->view);
    }

    public function test_init_result_view(): void
    {
        $result = PaymentInitResult::view('payment.bank-transfer', ['qr' => '<svg/>']);

        $this->assertTrue($result->isView());
        $this->assertFalse($result->isRedirect());
        $this->assertSame('payment.bank-transfer', $result->view);
        $this->assertSame(['qr' => '<svg/>'], $result->viewData);
        $this->assertSame([], PaymentInitResult::view('payment.x')->viewData);
    }

    public function test_init_result_none(): void
    {
        $result = PaymentInitResult::none();

        $this->assertTrue($result->isNone());
        $this->assertFalse($result->isRedirect());
        $this->assertFalse($result->isView());
    }

    public function test_dtos_are_readonly(): void
    {
        foreach ([PaymentInitResult::class, GatewayResult::class, IpnResult::class] as $class) {
            $this->assertTrue((new ReflectionClass($class))->isReadOnly(), $class);
        }
    }

    public function test_gateway_result_defaults_and_trust(): void
    {
        $payment = new Payment;
        $result = new GatewayResult(true, $payment, 'Thanh toán thành công');

        $this->assertTrue($result->success);
        $this->assertSame($payment, $result->payment);
        $this->assertSame('Thanh toán thành công', $result->message);
        $this->assertNull($result->gatewayTxnId);
        $this->assertTrue($result->signatureValid);
        $this->assertSame([], $result->raw);
        $this->assertTrue($result->isTrustedSuccess());

        $this->assertFalse((new GatewayResult(true, $payment, 'x', signatureValid: false))->isTrustedSuccess());
        $this->assertFalse((new GatewayResult(true, null, 'x'))->isTrustedSuccess());
        $this->assertFalse((new GatewayResult(false, $payment, 'x', '123', true, ['a' => 1]))->isTrustedSuccess());
    }

    public function test_ipn_result_json_body(): void
    {
        $response = (new IpnResult(['RspCode' => '00', 'Message' => 'Confirm Success']))->toResponse();

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"RspCode":"00","Message":"Confirm Success"}', $response->getContent());
    }

    public function test_ipn_result_plain_body_status_and_headers(): void
    {
        $response = (new IpnResult('OK', 202, ['X-Gateway' => 'payos']))->toResponse();

        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
        $this->assertSame('payos', $response->headers->get('X-Gateway'));
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));

        $empty = (new IpnResult(null, 204))->toResponse();
        $this->assertSame(204, $empty->getStatusCode());
        $this->assertSame('', $empty->getContent());
    }

    public function test_gateway_contract_signatures(): void
    {
        $interface = new ReflectionClass(PaymentGateway::class);

        $expected = [
            'code' => ['string', []],
            'label' => ['string', []],
            'description' => ['string', []],
            'isEnabled' => ['bool', []],
            'isOnline' => ['bool', []],
            'initiate' => [PaymentInitResult::class, [Payment::class]],
            'handleReturn' => [GatewayResult::class, [Request::class]],
            'handleIpn' => [IpnResult::class, [Request::class]],
        ];

        $this->assertEqualsCanonicalizing(array_keys($expected), array_map(fn ($m) => $m->getName(), $interface->getMethods()));

        foreach ($expected as $name => [$return, $parameters]) {
            $method = $interface->getMethod($name);
            $returnType = $method->getReturnType();

            $this->assertInstanceOf(ReflectionNamedType::class, $returnType);
            $this->assertSame($return, $returnType->getName(), $name);
            $this->assertSame($parameters, array_map(fn ($p) => $p->getType()->getName(), $method->getParameters()), $name);
        }
    }
}
