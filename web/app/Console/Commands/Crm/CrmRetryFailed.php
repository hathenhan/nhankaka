<?php

namespace App\Console\Commands\Crm;

use App\Jobs\Crm\PushLeadToCrm;
use App\Jobs\Crm\PushOrderToCrm;
use App\Jobs\Crm\PushQuoteToCrm;
use App\Models\Lead;
use App\Models\Order;
use App\Models\QuoteRequest;
use Illuminate\Console\Command;

class CrmRetryFailed extends Command
{
    protected $signature = 'crm:retry-failed {--limit=50 : Số bản ghi tối đa cho mỗi loại}';

    protected $description = 'Đẩy lại sang CRM các đơn hàng, yêu cầu tư vấn và báo giá đã lỗi nhưng chưa đồng bộ';

    public function handle(): int
    {
        if (! config('crm.enabled')) {
            $this->warn('CRM đang tắt (CRM_ENABLED=false): không có gì được đẩy.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $total = 0;

        foreach ([[Order::class, PushOrderToCrm::class], [Lead::class, PushLeadToCrm::class], [QuoteRequest::class, PushQuoteToCrm::class]] as [$model, $job]) {
            $records = $model::query()
                ->notSyncedToCrm()
                ->whereNotNull('crm_sync_error')
                ->oldest('id')
                ->limit($limit)
                ->get();

            foreach ($records as $record) {
                $job::dispatch($record);
            }

            $total += $records->count();
        }

        $this->info("Đã xếp hàng đợi đẩy lại {$total} bản ghi.");

        return self::SUCCESS;
    }
}
