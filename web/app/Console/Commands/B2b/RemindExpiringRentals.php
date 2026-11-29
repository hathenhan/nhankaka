<?php

namespace App\Console\Commands\B2b;

use App\Mail\B2b\RentalExpiryDigestMail;
use App\Models\RentalContract;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class RemindExpiringRentals extends Command
{
    protected $signature = 'rentals:remind-expiring {--days=7 : Số ngày tới được coi là sắp hết hạn}';

    protected $description = 'Gửi email tổng hợp hợp đồng thuê sắp hết hạn và hợp đồng quá hạn chưa trả thiết bị cho quản trị viên';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $today = CarbonImmutable::now()->startOfDay();

        $expiring = $this->rows(
            RentalContract::query()->ongoing()->whereDate('end_date', '>=', $today->toDateString())->whereDate('end_date', '<=', $today->addDays($days)->toDateString()),
            $today,
        );
        $overdue = $this->rows(
            RentalContract::query()->ongoing()->whereDate('end_date', '<', $today->toDateString()),
            $today,
        );

        if ($expiring === [] && $overdue === []) {
            $this->info('Không có hợp đồng sắp hết hạn hoặc quá hạn.');

            return self::SUCCESS;
        }

        $to = trim((string) Settings::get('checkout.order_notify_email'));

        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            $this->warn('Chưa cấu hình email nhận thông báo (checkout.order_notify_email), bỏ qua gửi mail.');

            return self::SUCCESS;
        }

        Mail::to($to)->queue(new RentalExpiryDigestMail($expiring, $overdue, $days));
        $this->info(sprintf('Đã gửi nhắc: %d sắp hết hạn, %d quá hạn.', count($expiring), count($overdue)));

        return self::SUCCESS;
    }

    /**
     * @param  Builder<RentalContract>  $query
     * @return list<array<string, mixed>>
     */
    private function rows($query, CarbonImmutable $today): array
    {
        return $query
            ->with(['order:id,customer_name,customer_phone', 'product:id,name'])
            ->orderBy('end_date')
            ->get()
            ->map(fn (RentalContract $contract): array => [
                'code' => $contract->code,
                'customer' => (string) $contract->order?->customer_name,
                'phone' => (string) $contract->order?->customer_phone,
                'product' => (string) ($contract->product?->name ?? 'Thiết bị thuê'),
                'quantity' => $contract->quantity,
                'end_date' => $contract->end_date->format('d/m/Y'),
                'days' => abs((int) $today->diffInDays(CarbonImmutable::instance($contract->end_date)->startOfDay(), false)),
            ])
            ->all();
    }
}
