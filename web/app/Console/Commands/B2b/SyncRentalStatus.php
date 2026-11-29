<?php

namespace App\Console\Commands\B2b;

use App\Services\B2b\RentalContractService;
use Illuminate\Console\Command;

class SyncRentalStatus extends Command
{
    protected $signature = 'rentals:sync-status';

    protected $description = 'Kích hoạt hợp đồng thuê đến ngày bắt đầu và tính ngày thanh toán kỳ tiếp theo của hợp đồng thuê theo tháng';

    public function handle(RentalContractService $contracts): int
    {
        $result = $contracts->syncStatuses();

        $this->info(sprintf('Đã kích hoạt %d, huỷ %d, cập nhật kỳ thanh toán %d hợp đồng.', $result['activated'], $result['cancelled'], $result['billing']));

        return self::SUCCESS;
    }
}
