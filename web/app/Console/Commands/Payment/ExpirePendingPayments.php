<?php

namespace App\Console\Commands\Payment;

use App\Services\Payment\PaymentManager;
use Illuminate\Console\Command;

/**
 * Closes online payments the customer never finished. Scheduled every ten
 * minutes (routes/console.php). A late success notification of the gateway is
 * still credited: "expired" only says that we stopped waiting.
 */
class ExpirePendingPayments extends Command
{
    protected $signature = 'payments:expire-pending';

    protected $description = 'Đánh dấu hết hạn các giao dịch thanh toán trực tuyến đang chờ quá thời gian cho phép';

    public function handle(PaymentManager $payments): int
    {
        $expired = $payments->expirePending();

        $this->info("Đã đánh dấu hết hạn {$expired} giao dịch thanh toán.");

        return self::SUCCESS;
    }
}
