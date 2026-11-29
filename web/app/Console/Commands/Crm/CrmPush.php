<?php

namespace App\Console\Commands\Crm;

use App\Jobs\Crm\PushLeadToCrm;
use App\Jobs\Crm\PushOrderToCrm;
use App\Jobs\Crm\PushQuoteToCrm;
use App\Models\Lead;
use App\Models\Order;
use App\Models\QuoteRequest;
use Illuminate\Console\Command;
use Throwable;

class CrmPush extends Command
{
    protected $signature = 'crm:push {type : order, lead hoặc quote} {id : ID của bản ghi}';

    protected $description = 'Đẩy ngay một đơn hàng, yêu cầu tư vấn hoặc báo giá sang CRM (chạy đồng bộ)';

    public function handle(): int
    {
        $type = (string) $this->argument('type');
        $id = (int) $this->argument('id');

        $record = match ($type) {
            'order' => Order::query()->find($id),
            'lead' => Lead::query()->find($id),
            'quote' => QuoteRequest::query()->find($id),
            default => null,
        };

        if (! in_array($type, ['order', 'lead', 'quote'], true)) {
            $this->error('Loại không hợp lệ: dùng order, lead hoặc quote.');

            return self::FAILURE;
        }

        if ($record === null) {
            $this->error("Không tìm thấy {$type} #{$id}.");

            return self::FAILURE;
        }

        if (! config('crm.enabled')) {
            $this->error('CRM đang tắt (CRM_ENABLED=false).');

            return self::FAILURE;
        }

        if ($record->isSyncedToCrm()) {
            $this->warn("{$type} #{$id} đã đồng bộ (CRM id: {$record->crm_order_id}).");

            return self::SUCCESS;
        }

        try {
            match ($type) {
                'order' => PushOrderToCrm::dispatchSync($record),
                'lead' => PushLeadToCrm::dispatchSync($record),
                'quote' => PushQuoteToCrm::dispatchSync($record),
            };
        } catch (Throwable $e) {
            $this->error('Đẩy sang CRM thất bại: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Đã đẩy {$type} #{$id} sang CRM (CRM id: {$record->fresh()->crm_order_id}).");

        return self::SUCCESS;
    }
}
