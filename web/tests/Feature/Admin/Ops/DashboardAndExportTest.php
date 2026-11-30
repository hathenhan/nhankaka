<?php

namespace Tests\Feature\Admin\Ops;

use App\Enums\OrderStatus;
use App\Filament\Resources\Sales\Leads\Pages\ManageLeads;
use App\Filament\Resources\Sales\Orders\OrderResource;
use App\Filament\Resources\Sales\Orders\Pages\ListOrders;
use App\Filament\Widgets\LatestLeads;
use App\Filament\Widgets\LatestOrders;
use App\Filament\Widgets\OpsStats;
use App\Filament\Widgets\OrdersChart;
use App\Models\Lead;
use App\Models\Order;
use App\Models\QuoteRequest;
use App\Models\RentalContract;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_with_an_empty_database(): void
    {
        $this->actingAsAdmin();

        $this->get('/backend')->assertOk()->assertSeeLivewire(OpsStats::class)->assertSeeLivewire(OrdersChart::class)->assertSeeLivewire(LatestOrders::class)->assertSeeLivewire(LatestLeads::class);

        Livewire::test(OpsStats::class)->assertOk()->assertSee('Doanh thu tháng này');
        Livewire::test(OrdersChart::class)->assertOk();
        Livewire::test(LatestOrders::class)->assertOk();
        Livewire::test(LatestLeads::class)->assertOk();
    }

    public function test_dashboard_numbers_come_from_the_database(): void
    {
        $this->actingAsAdmin();

        Order::factory()->paid()->withItems(1)->create(['placed_at' => now()]);
        Order::factory()->create(['placed_at' => now(), 'paid_total' => 5_000_000]);
        Order::factory()->cancelled()->create(['placed_at' => now(), 'paid_total' => 9_000_000]);
        Order::factory()->create(['placed_at' => now()->subMonths(2), 'paid_total' => 7_000_000]);
        Lead::factory()->count(2)->create();
        QuoteRequest::factory()->create();
        RentalContract::factory()->active()->create(['end_date' => today()->addDays(2)]);
        RentalContract::factory()->active()->create(['end_date' => today()->addDays(40)]);

        $paidThisMonth = (int) Order::query()
            ->where('placed_at', '>=', now()->startOfMonth())
            ->where('status', '!=', 'cancelled')
            ->sum('paid_total');

        $component = Livewire::test(OpsStats::class);
        $component->assertSee('Đơn hôm nay')
            ->assertSee('Khách tiềm năng mới hôm nay')
            ->assertSee('Báo giá chờ xử lý')
            ->assertSee('Hợp đồng thuê sắp hết hạn')
            ->assertSee(Money::format($paidThisMonth));

        $this->get('/backend')->assertOk();
        Livewire::test(OrdersChart::class)->assertOk();
        Livewire::test(LatestOrders::class)->assertCanSeeTableRecords(Order::query()->latest('placed_at')->limit(3)->get());
    }

    public function test_dashboard_uses_a_fixed_number_of_queries_regardless_of_data(): void
    {
        $this->actingAsAdmin();
        Order::factory()->count(3)->create();

        DB::enableQueryLog();
        Livewire::test(OpsStats::class);
        Livewire::test(OrdersChart::class);
        $small = count(DB::getQueryLog());

        Order::factory()->count(30)->create();
        Lead::factory()->count(30)->create();
        DB::flushQueryLog();
        Livewire::test(OpsStats::class);
        Livewire::test(OrdersChart::class);
        $large = count(DB::getQueryLog());

        $this->assertSame($small, $large);
    }

    public function test_widgets_follow_permissions(): void
    {
        Order::factory()->create();

        $this->actingAs(User::factory()->content()->create());
        $this->get('/backend')->assertOk()->assertDontSeeLivewire(OpsStats::class)->assertDontSeeLivewire(LatestOrders::class);
        $this->assertFalse(OpsStats::canView());
        $this->assertFalse(LatestOrders::canView());

        $this->actingAs(User::factory()->sales()->create());
        $this->get('/backend')->assertOk()->assertSeeLivewire(OpsStats::class)->assertSeeLivewire(LatestOrders::class);
        $this->assertTrue(OrdersChart::canView());
    }

    public function test_orders_csv_has_bom_headings_and_neutralised_formulas(): void
    {
        $this->actingAsAdmin();

        Order::factory()->create(['code' => 'DH251129-AAAAA', 'customer_name' => '=HYPERLINK("http://evil")', 'note' => '@cmd', 'customer_phone' => '0981580000', 'grand_total' => 27_990_000, 'subtotal' => 27_990_000]);

        $response = Livewire::test(ListOrders::class)->callAction('exportCsv', ['from' => null, 'until' => null])->assertFileDownloaded();

        $content = $this->downloaded($response);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('Mã đơn', $content);
        $this->assertStringContainsString('DH251129-AAAAA', $content);
        $this->assertStringContainsString('27990000', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringContainsString("'@cmd", $content);
        $this->assertStringNotContainsString(',=HYPERLINK', $content);
        $this->assertStringContainsString('Chờ xác nhận', $content);
        // Excel would turn 0981580000 into 981580000: the phone is written as a text formula.
        $this->assertStringContainsString('"=""0981580000"""', $content);
        $this->assertStringNotContainsString(',cod,', $content);
    }

    public function test_orders_csv_respects_the_date_range(): void
    {
        $this->actingAsAdmin();

        Order::factory()->create(['code' => 'DH-TRONG-KHOANG', 'placed_at' => '2026-11-10 10:00:00']);
        Order::factory()->create(['code' => 'DH-NGOAI-KHOANG', 'placed_at' => '2026-10-01 10:00:00']);
        Order::factory()->create(['code' => 'DH-CUOI-NGAY', 'placed_at' => '2026-11-20 23:30:00']);

        $content = $this->downloaded(Livewire::test(ListOrders::class)->callAction('exportCsv', ['from' => '2026-11-01', 'until' => '2026-11-20']));

        $this->assertStringContainsString('DH-TRONG-KHOANG', $content);
        $this->assertStringContainsString('DH-CUOI-NGAY', $content);
        $this->assertStringNotContainsString('DH-NGOAI-KHOANG', $content);
    }

    public function test_leads_csv_export(): void
    {
        $this->actingAsAdmin();
        Lead::factory()->create(['name' => '+84 hack', 'phone' => '0912345678', 'message' => 'Cần tư vấn ghế massage']);

        $content = $this->downloaded(Livewire::test(ManageLeads::class)->callAction('exportCsv', ['from' => null, 'until' => null]));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("'+84 hack", $content);
        $this->assertStringContainsString('0912345678', $content);
        $this->assertStringContainsString('Cần tư vấn ghế massage', $content);
    }

    public function test_export_is_limited_to_roles_that_can_view_the_list(): void
    {
        $this->actingAs(User::factory()->sales()->create());
        Livewire::test(ListOrders::class)->assertActionVisible('exportCsv');

        $this->actingAs(User::factory()->content()->create());
        $this->get('/backend/orders')->assertForbidden();
    }

    public function test_pending_order_count_in_navigation_badge(): void
    {
        $this->actingAsAdmin();
        Order::factory()->count(2)->create();
        Order::factory()->completed()->create();

        $this->assertSame('2', OrderResource::getNavigationBadge());
        $this->assertSame(OrderStatus::Pending, Order::query()->first()->status);
    }

    /**
     * Content of the file the last action streamed.
     */
    private function downloaded(Testable $component): string
    {
        $effects = $component->effects;
        $download = $effects['download'] ?? null;
        $this->assertNotNull($download, 'the action did not return a download');

        return base64_decode((string) $download['content']);
    }
}
