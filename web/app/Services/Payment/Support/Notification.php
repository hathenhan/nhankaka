<?php

namespace App\Services\Payment\Support;

/**
 * A gateway return / IPN after verification and translation by its driver:
 * the driver only reads and checks, PaymentManager::settle() applies it.
 */
final readonly class Notification
{
    /**
     * @param  bool  $signatureValid  the checksum / signature verified; when false nothing else may be trusted
     * @param  string|null  $txnRef  our payments.txn_ref
     * @param  int|null  $amount  amount the gateway reports, in VND
     * @param  string|null  $currency  currency the gateway reports, when it does
     * @param  string|null  $gatewayTxnId  the gateway's own transaction id
     * @param  string|null  $bankCode  bank / channel used by the customer
     * @param  string  $message  Vietnamese explanation for the customer
     * @param  array<string, mixed>  $raw  the parameters exactly as received
     */
    public function __construct(
        public bool $signatureValid,
        public ?string $txnRef,
        public NotificationStatus $status,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $gatewayTxnId = null,
        public ?string $bankCode = null,
        public string $message = '',
        public array $raw = [],
    ) {}

    /**
     * A notification whose signature did not verify.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function invalid(array $raw = [], ?string $txnRef = null): self
    {
        return new self(
            signatureValid: false,
            txnRef: $txnRef,
            status: NotificationStatus::Pending,
            message: 'Không xác thực được kết quả thanh toán.',
            raw: $raw,
        );
    }
}
