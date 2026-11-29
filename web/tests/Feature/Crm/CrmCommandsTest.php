<?php

namespace Tests\Feature\Crm;

use App\Jobs\Crm\PushLeadToCrm;
use App\Jobs\Crm\PushOrderToCrm;
use App\Models\Lead;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CrmCommandsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://crm.test';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['crm.enabled' => true, 'crm.base_url' => self::BASE, 'crm.email' => 'a@b.c', 'crm.password' => 'pw']);
    }

    public function test_ping_succeeds(): void
    {
        Http::fake([self::BASE.'/api/login' => Http::response(['access_token' => 't'])]);

        $this->artisan('crm:ping')->expectsOutputToContain('thành công')->assertExitCode(0);
    }

    public function test_ping_fails_with_non_zero_exit_code(): void
    {
        Http::fake([self::BASE.'/api/login' => Http::response(['status_code' => 500, 'message' => 'Unauthorized'])]);

        $this->artisan('crm:ping')->expectsOutputToContain('Unauthorized')->assertExitCode(1);
    }

    public function test_ping_without_credentials_fails_without_http(): void
    {
        config(['crm.email' => null, 'crm.password' => null]);
        Http::fake();

        $this->artisan('crm:ping')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_retry_failed_redispatches_only_failed_unsynced_models(): void
    {
        Queue::fake();
        $failedOrder = Order::factory()->create(['crm_sync_error' => 'boom', 'crm_sync_attempts' => 5]);
        Order::factory()->create();
        Order::factory()->create(['crm_sync_error' => 'old', 'crm_synced_at' => now()]);
        $failedLead = Lead::factory()->create(['crm_sync_error' => 'boom']);
        Lead::factory()->create(['crm_sync_error' => 'boom']);

        $this->artisan('crm:retry-failed', ['--limit' => 1])->assertExitCode(0);

        Queue::assertPushed(PushOrderToCrm::class, 1);
        Queue::assertPushed(PushOrderToCrm::class, fn ($j) => $j->record->is($failedOrder));
        Queue::assertPushed(PushLeadToCrm::class, 1);
        Queue::assertPushed(PushLeadToCrm::class, fn ($j) => $j->record->is($failedLead));
    }

    public function test_retry_failed_does_nothing_when_disabled(): void
    {
        config(['crm.enabled' => false]);
        Queue::fake();
        Order::factory()->create(['crm_sync_error' => 'boom']);

        $this->artisan('crm:retry-failed')->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_push_sends_the_record_synchronously(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(['access_token' => 't']),
            self::BASE.'/api/ords/create' => Http::response(['id' => 99]),
        ]);
        $lead = Lead::factory()->create();

        $this->artisan('crm:push', ['type' => 'lead', 'id' => $lead->id])->assertExitCode(0);

        $this->assertSame('99', $lead->fresh()->crm_order_id);
    }

    public function test_push_reports_failure(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(['access_token' => 't']),
            self::BASE.'/api/ords/create' => Http::response(['message' => 'boom'], 500),
        ]);
        $order = Order::factory()->create();

        $this->artisan('crm:push', ['type' => 'order', 'id' => $order->id])->assertExitCode(1);

        $this->assertNotNull($order->fresh()->crm_sync_error);
    }

    public function test_push_rejects_unknown_type_and_missing_record(): void
    {
        Http::fake();

        $this->artisan('crm:push', ['type' => 'banana', 'id' => 1])->assertExitCode(1);
        $this->artisan('crm:push', ['type' => 'order', 'id' => 999999])->assertExitCode(1);
        Http::assertNothingSent();
    }
}
