<?php

namespace App\Services\Payment\Gateways;

use App\Contracts\Payment\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentConfig;
use App\Services\Payment\PaymentManager;
use App\Support\Money;
use App\Support\Payment\GatewayResult;
use App\Support\Payment\IpnResult;
use Illuminate\Http\Request;

/**
 * Base of every driver: access to the settings and the defaults of a method
 * that has no gateway behind it (cash on delivery, bank transfer, instalment).
 */
abstract class AbstractGateway implements PaymentGateway
{
    public function __construct(
        protected readonly PaymentManager $manager,
        protected readonly PaymentConfig $config,
    ) {}

    public function isEnabled(): bool
    {
        return $this->config->enabled($this->code());
    }

    public function isOnline(): bool
    {
        return false;
    }

    /**
     * Smallest and largest amount (VND) one transaction may carry; null = no upper limit.
     *
     * @return array{0: int, 1: int|null}
     */
    public function amountLimits(): array
    {
        return [1, null];
    }

    public function supportsAmount(int $amount): bool
    {
        [$min, $max] = $this->amountLimits();

        return $amount >= $min && ($max === null || $amount <= $max);
    }

    /**
     * Vietnamese explanation for an amount outside {@see self::amountLimits()}.
     */
    public function amountLimitMessage(): string
    {
        [$min, $max] = $this->amountLimits();

        return $max === null
            ? sprintf('%s chỉ nhận giao dịch từ %s. Vui lòng chọn phương thức thanh toán khác.', $this->label(), Money::format($min))
            : sprintf('%s chỉ nhận giao dịch từ %s đến %s. Vui lòng chọn phương thức thanh toán khác.', $this->label(), Money::format($min), Money::format($max));
    }

    /**
     * True when the gateway needs an all-digit payment reference.
     */
    public function usesNumericReference(): bool
    {
        return false;
    }

    /**
     * Offline methods have no browser return.
     */
    public function handleReturn(Request $request): GatewayResult
    {
        return new GatewayResult(
            success: false,
            payment: null,
            message: 'Phương thức thanh toán này không có bước xác nhận trực tuyến.',
            signatureValid: false,
        );
    }

    /**
     * Offline methods receive no server notification.
     */
    public function handleIpn(Request $request): IpnResult
    {
        return new IpnResult(['message' => 'Not supported'], 404);
    }

    /**
     * Order code reduced to letters and digits ("DH251129-4F7K2" => "DH2511294F7K2"):
     * what banks and gateways accept in a transfer content or an order description.
     */
    public static function compactCode(Order|string $order): string
    {
        $code = $order instanceof Order ? (string) $order->code : $order;

        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    /**
     * Unaccented description of the payment for the gateway's own screens.
     */
    protected function orderInfo(Payment $payment): string
    {
        return 'Thanh toan don hang '.self::compactCode($payment->order);
    }
}
