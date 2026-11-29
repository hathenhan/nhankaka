<?php

namespace App\Services\Payment\BankTransfer;

/**
 * Everything a customer needs to pay an order by bank transfer.
 */
final readonly class TransferInstructions
{
    /**
     * @param  int  $amount  VND to transfer; 0 when nothing is outstanding
     * @param  string  $content  transfer content the reconciliation looks for
     * @param  string|null  $qrPayload  VietQR text; null when the bank account is not fully configured
     * @param  string|null  $qrSvg  the same as inline <svg> markup
     */
    public function __construct(
        public string $bankName,
        public string $bin,
        public string $accountNumber,
        public string $accountName,
        public int $amount,
        public string $content,
        public ?string $qrPayload,
        public ?string $qrSvg,
    ) {}

    public function hasQr(): bool
    {
        return $this->qrSvg !== null && $this->qrSvg !== '';
    }
}
