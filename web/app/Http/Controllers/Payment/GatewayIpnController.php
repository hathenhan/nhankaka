<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET|POST /payment/{gateway}/ipn (`payment.ipn`): server-to-server notification
 * of a gateway. The driver verifies the signature, the payment is settled
 * idempotently and the gateway gets the answer in its own format.
 */
class GatewayIpnController extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentManager $payments): Response
    {
        $driver = $payments->find($gateway);

        abort_if($driver === null || ! $driver->isOnline(), 404);

        return $driver->handleIpn($request)->toResponse();
    }
}
