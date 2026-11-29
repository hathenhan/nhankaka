<?php

namespace Tests\Unit\B2b;

use App\Enums\QuoteNeed;
use App\Enums\RentalContractStatus;
use App\Enums\RentalUnit;
use App\Models\RentalContract;
use App\Services\B2b\QuoteService;
use App\Services\B2b\RentalContractService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class NextBillingDateTest extends TestCase
{
    private function contract(RentalUnit $unit, string $start, string $end, RentalContractStatus $status = RentalContractStatus::Active): RentalContract
    {
        return new RentalContract(['unit' => $unit, 'start_date' => $start, 'end_date' => $end, 'status' => $status]);
    }

    public function test_monthly_billing_skips_past_periods_and_stops_before_the_end(): void
    {
        $service = new RentalContractService;
        $contract = $this->contract(RentalUnit::Month, '2026-01-31', '2026-06-30');

        $this->assertSame('2026-02-28', $service->nextBillingDate($contract, CarbonImmutable::parse('2026-02-01'))->toDateString());
        $this->assertSame('2026-02-28', $service->nextBillingDate($contract, CarbonImmutable::parse('2026-02-28'))->toDateString());
        $this->assertSame('2026-03-31', $service->nextBillingDate($contract, CarbonImmutable::parse('2026-03-01'))->toDateString());
        $this->assertSame('2026-05-31', $service->nextBillingDate($contract, CarbonImmutable::parse('2026-05-01'))->toDateString());
        $this->assertNull($service->nextBillingDate($contract, CarbonImmutable::parse('2026-06-01')));
    }

    public function test_only_monthly_ongoing_contracts_have_a_billing_date(): void
    {
        $service = new RentalContractService;

        $this->assertNull($service->nextBillingDate($this->contract(RentalUnit::Day, '2026-01-01', '2026-03-01'), CarbonImmutable::parse('2026-01-02')));
        $this->assertNull($service->nextBillingDate($this->contract(RentalUnit::Week, '2026-01-01', '2026-03-01'), CarbonImmutable::parse('2026-01-02')));
        $this->assertNull($service->nextBillingDate($this->contract(RentalUnit::Month, '2026-01-01', '2026-09-01', RentalContractStatus::Returned), CarbonImmutable::parse('2026-01-02')));
    }

    public function test_rental_needs(): void
    {
        $quotes = app(QuoteService::class);

        $this->assertTrue($quotes->rents(QuoteNeed::Rent));
        $this->assertTrue($quotes->rents(QuoteNeed::BatteryRent));
        $this->assertFalse($quotes->rents(QuoteNeed::Buy));
        $this->assertFalse($quotes->rents(QuoteNeed::Maintenance));
    }
}
