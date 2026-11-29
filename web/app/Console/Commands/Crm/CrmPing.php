<?php

namespace App\Console\Commands\Crm;

use App\Services\Crm\CrmException;
use App\Services\Crm\ToshikoCrmClient;
use Illuminate\Console\Command;

class CrmPing extends Command
{
    protected $signature = 'crm:ping';

    protected $description = 'Kiểm tra đăng nhập vào CRM Toshiko';

    public function handle(ToshikoCrmClient $client): int
    {
        try {
            $client->login();
        } catch (CrmException $e) {
            $this->error('Đăng nhập CRM thất bại: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Đăng nhập CRM thành công ('.config('crm.base_url').').');

        return self::SUCCESS;
    }
}
