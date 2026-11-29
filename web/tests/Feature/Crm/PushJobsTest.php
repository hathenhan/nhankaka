<?php

namespace Tests\Feature\Crm;

use App\Enums\LeadType;
use App\Events\LeadCreated;
use App\Events\OrderPlaced;
use App\Events\QuoteRequested;
use App\Jobs\Crm\PushLeadToCrm;
use App\Jobs\Crm\PushOrderToCrm;
use App\Jobs\Crm\PushQuoteToCrm;
use App\Models\CrmSyncLog;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuoteRequest;
use App\Services\Crm\CrmException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PushJobsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://crm.test';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'crm.enabled' => true,
            'crm.base_url' => self::BASE,
            'crm.email' => 'a@b.c',
            'crm.password' => 'secret-pw',
        ]);
    }

    private function fakeCrm(mixed $create = null): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(['status_code' => 200, 'access_token' => 'tok-secret']),
            self::BASE.'/api/ords/create' => $create ?? Http::response(['status_code' => 200, 'id' => 535155]),
        ]);
    }

    public function test_order_push_stores_id_timestamp_and_log(): void
    {
        $this->fakeCrm();
        $order = Order::factory()->create(['customer_phone' => '+84 983 609 090', 'customer_name' => 'Lê Đặng Nguyên', 'address_line' => '12 Láng Hạ', 'ward' => 'Láng Hạ', 'province_name' => 'Hà Nội', 'utm_source' => 'facebook']);

        PushOrderToCrm::dispatchSync($order);

        $order->refresh();
        $this->assertSame('535155', $order->crm_order_id);
        $this->assertNotNull($order->crm_synced_at);
        $this->assertSame(1, $order->crm_sync_attempts);
        $this->assertNull($order->crm_sync_error);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/api/ords/create')
            && $r->data() === ['PhoneNumber' => '0983609090', 'CustomerName' => 'Lê Đặng Nguyên', 'Address' => '12 Láng Hạ, Láng Hạ, Hà Nội', 'Source' => 'FB']);

        $log = CrmSyncLog::query()->sole();
        $this->assertTrue($log->success);
        $this->assertSame(200, $log->http_status);
        $this->assertSame(Order::class, $log->syncable_type);
        $this->assertSame($order->id, $log->syncable_id);
        $this->assertSame('FB', $log->request['Source']);
        $this->assertSame(535155, $log->response['id']);
        $this->assertStringNotContainsString('secret', json_encode([$log->request, $log->response]));
    }

    public function test_id_is_found_in_nested_and_alternative_keys(): void
    {
        $this->fakeCrm(Http::sequence()->push(['data' => ['id' => 77]])->push(['order_id' => 'ORD-9']));
        $first = Lead::factory()->create();
        $second = Lead::factory()->create();

        PushLeadToCrm::dispatchSync($first);
        PushLeadToCrm::dispatchSync($second);

        $this->assertSame('77', $first->fresh()->crm_order_id);
        $this->assertSame('ORD-9', $second->fresh()->crm_order_id);
    }

    public function test_failure_records_error_and_log_and_rethrows(): void
    {
        $this->fakeCrm(Http::response(['message' => 'Số điện thoại không hợp lệ'], 422));
        $quote = QuoteRequest::factory()->create();

        try {
            PushQuoteToCrm::dispatchSync($quote);
            $this->fail('CrmException expected');
        } catch (CrmException $e) {
            $this->assertSame(422, $e->status);
        }

        $quote->refresh();
        $this->assertNull($quote->crm_synced_at);
        $this->assertSame(1, $quote->crm_sync_attempts);
        $this->assertStringContainsString('Số điện thoại không hợp lệ', $quote->crm_sync_error);

        $log = CrmSyncLog::query()->sole();
        $this->assertFalse($log->success);
        $this->assertSame(422, $log->http_status);
        $this->assertSame('push_quote', $log->action);
        $this->assertStringContainsString('Số điện thoại', $log->error);
    }

    public function test_retry_increments_attempts_and_clears_error_on_success(): void
    {
        Http::fake([
            self::BASE.'/api/login' => Http::response(['access_token' => 'tok']),
            self::BASE.'/api/ords/create' => Http::sequence()->push(['message' => 'boom'], 500)->push(['id' => 5]),
        ]);
        $lead = Lead::factory()->create();

        try {
            PushLeadToCrm::dispatchSync($lead);
        } catch (CrmException) {
            // first attempt fails
        }
        PushLeadToCrm::dispatchSync($lead->fresh());

        $lead->refresh();
        $this->assertSame(2, $lead->crm_sync_attempts);
        $this->assertNull($lead->crm_sync_error);
        $this->assertSame('5', $lead->crm_order_id);
        $this->assertSame(2, CrmSyncLog::query()->count());
    }

    public function test_disabled_config_is_a_noop(): void
    {
        config(['crm.enabled' => false]);
        Http::fake();
        $order = Order::factory()->create();

        PushOrderToCrm::dispatchSync($order);

        Http::assertNothingSent();
        $this->assertSame(0, CrmSyncLog::query()->count());
        $this->assertSame(0, $order->fresh()->crm_sync_attempts);
    }

    public function test_already_synced_is_skipped(): void
    {
        Http::fake();
        $order = Order::factory()->create(['crm_synced_at' => now(), 'crm_order_id' => '1']);

        PushOrderToCrm::dispatchSync($order);

        Http::assertNothingSent();
        $this->assertSame(0, CrmSyncLog::query()->count());
    }

    public function test_long_response_is_trimmed_to_4kb(): void
    {
        $this->fakeCrm(Http::response(['id' => 1, 'blob' => str_repeat('Đ', 6000)]));
        $lead = Lead::factory()->create();

        PushLeadToCrm::dispatchSync($lead);

        $stored = CrmSyncLog::query()->sole()->response;
        $this->assertTrue($stored['truncated']);
        $this->assertLessThanOrEqual(4096, strlen($stored['body']));
    }

    public function test_lead_context_goes_into_address(): void
    {
        $this->fakeCrm();
        $product = Product::factory()->create(['name' => 'Ghế massage Toshiko X9']);
        $withProduct = Lead::factory()->create(['type' => LeadType::Consult, 'product_id' => $product->id, 'name' => null]);
        $withoutProduct = Lead::factory()->create(['page_url' => '/ghe-massage']);

        PushLeadToCrm::dispatchSync($withProduct);
        PushLeadToCrm::dispatchSync($withoutProduct);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/create')
            && $r['Address'] === 'Tư vấn: Ghế massage Toshiko X9' && $r['CustomerName'] === 'Khách hàng website');
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/create') && $r['Address'] === '/ghe-massage');
    }

    public function test_quote_payload(): void
    {
        $this->fakeCrm();
        $quote = QuoteRequest::factory()->create(['customer_name' => 'Công ty ABC', 'company_name' => 'ABC', 'province_code' => null, 'product_id' => null]);

        PushQuoteToCrm::dispatchSync($quote);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/create')
            && str_starts_with($r['Address'], 'Báo giá: ') && str_ends_with($r['Address'], ' - ABC') && $r['CustomerName'] === 'Công ty ABC');
    }

    public function test_job_configuration(): void
    {
        $job = new PushOrderToCrm(Order::factory()->create());

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame(5, $job->tries);
        $this->assertTrue($job->afterCommit);
        $this->assertSame([60, 300, 900, 3600], $job->backoff());
        $this->assertSame((new PushOrderToCrm($job->record))->uniqueId(), $job->uniqueId());
    }

    public function test_listeners_dispatch_the_right_job_through_real_events(): void
    {
        Queue::fake();
        $order = Order::factory()->create();
        $lead = Lead::factory()->create();
        $quote = QuoteRequest::factory()->create();

        OrderPlaced::dispatch($order);
        LeadCreated::dispatch($lead);
        QuoteRequested::dispatch($quote);

        Queue::assertPushed(PushOrderToCrm::class, fn (PushOrderToCrm $j): bool => $j->record->is($order));
        Queue::assertPushed(PushLeadToCrm::class, fn (PushLeadToCrm $j): bool => $j->record->is($lead));
        Queue::assertPushed(PushQuoteToCrm::class, fn (PushQuoteToCrm $j): bool => $j->record->is($quote));
        Queue::assertCount(3);
    }
}
