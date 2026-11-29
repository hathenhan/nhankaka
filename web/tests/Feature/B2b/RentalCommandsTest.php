<?php

namespace Tests\Feature\B2b;

use App\Enums\RentalContractStatus;
use App\Mail\B2b\RentalExpiryDigestMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalContract;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RentalCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo(now()->setDate(2026, 3, 10)->startOfDay()->addHours(8));
        Settings::set('checkout.order_notify_email', 'admin@toshiko.test');
    }

    private function contract(string $end, array $state = []): RentalContract
    {
        $product = Product::factory()->create(['name' => 'Xe nâng stacker '.$end]);
        $order = Order::factory()->create(['customer_name' => 'Khách '.$end, 'customer_phone' => '0912345678']);

        return RentalContract::factory()->active()->create(['order_id' => $order->id, 'product_id' => $product->id, 'start_date' => '2026-01-01', 'end_date' => $end, ...$state]);
    }

    public function test_sync_command_activates_due_contracts(): void
    {
        $pending = RentalContract::factory()->create(['start_date' => '2026-03-10', 'end_date' => '2026-06-10']);

        $this->artisan('rentals:sync-status')->assertSuccessful();

        $this->assertSame(RentalContractStatus::Active, $pending->fresh()->status);
    }

    public function test_remind_command_queues_digest_with_expiring_and_overdue_contracts(): void
    {
        $this->contract('2026-03-12');
        $this->contract('2026-03-17');
        $this->contract('2026-03-18');
        $this->contract('2026-03-08');
        $this->contract('2026-06-01');
        RentalContract::factory()->returned()->create(['end_date' => '2026-03-11']);

        $this->artisan('rentals:remind-expiring')->assertSuccessful();

        Mail::assertQueued(RentalExpiryDigestMail::class, function (RentalExpiryDigestMail $mail): bool {
            return $mail->hasTo('admin@toshiko.test')
                && count($mail->expiring) === 2
                && count($mail->overdue) === 1
                && $mail->expiring[0]['end_date'] === '12/03/2026'
                && $mail->expiring[0]['days'] === 2
                && $mail->expiring[0]['customer'] === 'Khách 2026-03-12'
                && $mail->overdue[0]['days'] === 2;
        });
    }

    public function test_digest_html_lists_contracts(): void
    {
        $contract = $this->contract('2026-03-12');
        $overdue = $this->contract('2026-03-08');
        $this->artisan('rentals:remind-expiring')->assertSuccessful();

        Mail::assertQueued(RentalExpiryDigestMail::class, function (RentalExpiryDigestMail $mail) use ($contract, $overdue): bool {
            $mail->assertSeeInHtml($contract->code);
            $mail->assertSeeInHtml($overdue->code);
            $mail->assertSeeInHtml('Xe nâng stacker 2026-03-12');
            $mail->assertSeeInHtml('0912345678');
            $mail->assertSeeInHtml('Quá hạn chưa trả thiết bị (1)');

            return $mail->envelope()->subject === '[Toshiko] Hợp đồng thuê: 1 sắp hết hạn, 1 quá hạn trả';
        });
    }

    public function test_nothing_is_sent_when_nothing_is_due_or_no_address_is_set(): void
    {
        $this->contract('2026-08-01');
        $this->artisan('rentals:remind-expiring')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->contract('2026-03-11');
        Settings::set('checkout.order_notify_email', '');
        $this->artisan('rentals:remind-expiring')->assertSuccessful();
        Mail::assertNothingQueued();
    }

    public function test_both_commands_are_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())->pluck('command', 'expression');

        $this->assertTrue($events->contains(fn ($command) => str_contains((string) $command, 'rentals:sync-status')));
        $this->assertTrue($events->contains(fn ($command) => str_contains((string) $command, 'rentals:remind-expiring')));
    }
}
