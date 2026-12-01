<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\BankTransfer\BankTransferReconciler;
use App\Services\Payment\Gateways\BankTransferGateway;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\Support\RawInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * POST /webhooks/bank-transfer: bank-statement webhook in SePay's format.
 *
 * Authentication: header `Authorization: Apikey <payment.bank_transfer.webhook_secret>`
 * (constant-time comparison; without a configured secret every call is refused).
 * An authenticated call is answered with {"success": true} whether the transfer
 * was credited, already known, outgoing, sent to another account than the
 * configured receiving one (credited nowhere) or could not be matched, so the provider
 * stops retrying; only an error on our side asks for a retry (HTTP 500).
 */
class BankTransferWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentConfig $config, BankTransferReconciler $reconciler): JsonResponse
    {
        if (! $this->authenticated($request, $config->string(BankTransferGateway::CODE, 'webhook_secret'))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        try {
            $reconciler->handle(RawInput::body($request));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Internal error'], 500);
        }

        return response()->json(['success' => true]);
    }

    private function authenticated(Request $request, string $secret): bool
    {
        $header = (string) $request->headers->get('Authorization', '');

        if ($secret === '' || preg_match('/^Apikey\s+(\S.*)$/i', trim($header), $matches) !== 1) {
            return false;
        }

        return hash_equals($secret, trim($matches[1]));
    }
}
