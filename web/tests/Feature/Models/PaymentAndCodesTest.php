<?php

namespace Tests\Feature\Models;

use App\Enums\DepositStatus;
use App\Enums\LeadStatus;
use App\Enums\LeadType;
use App\Enums\PaymentTxnStatus;
use App\Enums\QuoteNeed;
use App\Enums\QuoteStatus;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Models\CrmSyncLog;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Payment;
use App\Models\QuoteRequest;
use App\Models\RentalContract;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class PaymentAndCodesTest extends ModelTestCase
{
    public function test_txn_ref_is_alphanumeric_and_derived_from_the_order_code(): void
    {
        $order = Order::factory()->create(['code' => 'DH251129-4F7K2']);

        $ref = Payment::generateTxnRef($order);

        $this->assertMatchesRegularExpression('/^DH2511294F7K2P[A-Z2-9]{4}$/', $ref);
        $this->assertLessThanOrEqual(64, strlen($ref));
        $this->assertTrue(ctype_alnum($ref), 'Gateways such as VNPay only accept letters and digits.');
    }

    public function test_numeric_txn_ref_is_a_safe_integer_string(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        $order = Order::factory()->create();

        for ($i = 0; $i < 50; $i++) {
            $ref = Payment::generateTxnRef($order, numeric: true);

            $this->assertMatchesRegularExpression('/^261129\d{9}$/', $ref);
            $this->assertSame($ref, (string) (int) $ref, 'Survives an integer round trip (no leading zero, no overflow).');
            $this->assertLessThanOrEqual(9_007_199_254_740_991, (int) $ref, 'Fits a JavaScript safe integer (PayOS orderCode).');
        }
    }

    public function test_txn_refs_are_unique_per_payment(): void
    {
        $order = Order::factory()->create();
        $refs = [];

        for ($i = 0; $i < 40; $i++) {
            $ref = Payment::generateTxnRef($order, numeric: $i % 2 === 0);
            $this->assertDatabaseMissing('payments', ['txn_ref' => $ref]);
            Payment::factory()->for($order)->create(['txn_ref' => $ref]);
            $refs[] = $ref;
        }

        $this->assertCount(40, array_unique($refs));

        $this->expectException(UniqueConstraintViolationException::class);
        Payment::factory()->for($order)->create(['txn_ref' => $refs[0]]);
    }

    public function test_payment_helpers_and_scopes(): void
    {
        $order = Order::factory()->create();
        $pending = Payment::factory()->for($order)->create();
        $succeeded = Payment::factory()->for($order)->succeeded()->create();
        $stale = Payment::factory()->for($order)->create(['expires_at' => now()->subMinute()]);
        Payment::factory()->for($order)->failed()->create();

        $this->assertTrue($pending->isPending());
        $this->assertFalse($pending->isSucceeded());
        $this->assertFalse($pending->hasExpired());
        $this->assertTrue($stale->hasExpired());
        $this->assertTrue($succeeded->isSucceeded());
        $this->assertFalse($succeeded->hasExpired());
        $this->assertNotNull($succeeded->paid_at);

        $this->assertSame([$succeeded->id], Payment::query()->succeeded()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$pending->id, $stale->id], Payment::query()->pending()->pluck('id')->all());
        $this->assertSame(PaymentTxnStatus::Failed, Payment::query()->latest('id')->first()->status);
    }

    public function test_rental_contract_code_is_generated_on_create(): void
    {
        $this->travelTo('2026-07-04 09:00:00');

        $this->assertMatchesRegularExpression('/^HD-260704-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{5}$/', RentalContract::generateCode());

        $contract = RentalContract::factory()->create();
        $other = RentalContract::factory()->create();
        $explicit = RentalContract::factory()->create(['code' => 'HD-MANUAL-1']);

        $this->assertMatchesRegularExpression('/^HD-260704-[A-Z2-9]{5}$/', $contract->code);
        $this->assertNotSame($contract->code, $other->code);
        $this->assertSame('HD-MANUAL-1', $explicit->code);

        $fresh = $contract->fresh();
        $this->assertSame(RentalUnit::Month, $fresh->unit);
        $this->assertSame(DepositStatus::Pending, $fresh->deposit_status);
        $this->assertSame(RentalContractStatus::Pending, $fresh->status);
        $this->assertTrue($fresh->end_date->isAfter($fresh->start_date));
        $this->assertFalse($fresh->isOngoing());

        $active = RentalContract::factory()->active()->create();
        RentalContract::factory()->returned()->create();
        $this->assertSame([$active->id], RentalContract::query()->ongoing()->pluck('id')->all());
    }

    public function test_quote_request_code_relationships_and_normalisation(): void
    {
        $this->travelTo('2026-07-04 09:00:00');
        $sales = User::factory()->sales()->create();

        $this->assertMatchesRegularExpression('/^BG-260704-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{5}$/', QuoteRequest::generateCode());

        $quote = QuoteRequest::create([
            'customer_name' => 'Trần Thị Bình',
            'phone' => '+84 912 345 678',
            'need' => QuoteNeed::BatteryRent,
            'assigned_user_id' => $sales->id,
            'utm_source' => str_repeat('x', 300),
        ]);

        $this->assertMatchesRegularExpression('/^BG-260704-[A-Z2-9]{5}$/', $quote->code);
        $this->assertSame('0912345678', $quote->phone);

        $fresh = $quote->fresh();
        $this->assertSame(QuoteNeed::BatteryRent, $fresh->need);
        $this->assertSame(QuoteStatus::New, $fresh->status);
        $this->assertSame(1, $fresh->quantity);
        $this->assertSame('web', $fresh->source);
        $this->assertSame(255, strlen($fresh->utm_source));
        $this->assertTrue($fresh->assignedUser->is($sales));
        $this->assertTrue($sales->assignedQuoteRequests->first()->is($quote));
        $this->assertNotSame($quote->code, QuoteRequest::factory()->create()->code);

        $sales->delete();
        $this->assertNull($quote->fresh()->assigned_user_id);
    }

    public function test_lead_defaults_normalisation_and_crm_logs(): void
    {
        $lead = Lead::create(['type' => LeadType::Callback, 'phone' => '098.158.0000', 'name' => 'Lê Hoài Nam']);

        $this->assertSame('0981580000', $lead->phone);

        $fresh = $lead->fresh();
        $this->assertSame(LeadType::Callback, $fresh->type);
        $this->assertSame(LeadStatus::New, $fresh->status);
        $this->assertSame(0, $fresh->crm_sync_attempts);
        $this->assertFalse($fresh->isSyncedToCrm());

        $failed = CrmSyncLog::factory()->forSyncable($lead)->failed()->create();
        $ok = CrmSyncLog::factory()->forSyncable($lead)->create();

        $this->assertSame([$ok->id, $failed->id], $lead->crmSyncLogs->pluck('id')->all(), 'Newest attempt first.');
        $this->assertTrue($ok->success);
        $this->assertFalse($failed->success);
        $this->assertSame(500, $failed->http_status);
        $this->assertIsArray($ok->request);
        $this->assertTrue($ok->syncable->is($lead));
        $this->assertNotNull($ok->created_at);
        $this->assertNull(CrmSyncLog::UPDATED_AT);
    }
}
