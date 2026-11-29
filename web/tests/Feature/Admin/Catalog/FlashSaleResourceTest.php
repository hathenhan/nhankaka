<?php

namespace Tests\Feature\Admin\Catalog;

use App\Filament\Resources\FlashSales\Pages\CreateFlashSale;
use App\Filament\Resources\FlashSales\Pages\EditFlashSale;
use App\Filament\Resources\FlashSales\Pages\ListFlashSales;
use App\Filament\Resources\FlashSales\RelationManagers\ItemsRelationManager;
use App\Models\FlashSale;
use App\Models\FlashSaleItem;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FlashSaleResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_renders_and_filters_running_sales(): void
    {
        $this->actingAsAdmin();

        $running = FlashSale::factory()->create(['name' => 'Sale giờ vàng']);
        $upcoming = FlashSale::factory()->upcoming()->create();

        Livewire::test(ListFlashSales::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$running, $upcoming])
            ->assertSee('Đang chạy')
            ->filterTable('running', true)
            ->assertCanSeeTableRecords([$running])
            ->assertCanNotSeeTableRecords([$upcoming]);

        $this->get('/backend/flash-sales')->assertOk()->assertSee('Sale giờ vàng');
    }

    public function test_end_must_be_after_start(): void
    {
        $this->actingAsAdmin();

        Livewire::test(CreateFlashSale::class)
            ->fillForm(['name' => 'Sale lỗi', 'starts_at' => '2026-12-10 10:00', 'ends_at' => '2026-12-10 09:00'])
            ->call('create')
            ->assertHasFormErrors(['ends_at']);

        Livewire::test(CreateFlashSale::class)
            ->fillForm(['name' => 'Sale 12.12', 'starts_at' => '2026-12-12 00:00', 'ends_at' => '2026-12-13 00:00'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('flash_sales', ['name' => 'Sale 12.12']);
    }

    public function test_items_need_a_sale_price_below_the_product_price(): void
    {
        $this->actingAsAdmin();

        $sale = FlashSale::factory()->create();
        $product = Product::factory()->create(['price' => 20_000_000, 'price_on_request' => false]);

        $this->get("/backend/flash-sales/{$sale->id}/edit")->assertOk();

        $manager = fn () => Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $sale, 'pageClass' => EditFlashSale::class]);

        $manager()
            ->callAction(TestAction::make('create')->table(), ['product_id' => $product->id, 'sale_price' => '20.000.000'])
            ->assertHasFormErrors(['sale_price']);

        $manager()
            ->callAction(TestAction::make('create')->table(), ['product_id' => $product->id, 'sale_price' => '17.990.000', 'quantity_limit' => 5])
            ->assertHasNoFormErrors();

        $item = FlashSaleItem::query()->sole();
        $this->assertSame([$sale->id, $product->id, 17_990_000, 5], [$item->flash_sale_id, $item->product_id, $item->sale_price, $item->quantity_limit]);

        // The same product cannot be added twice to one sale.
        $manager()
            ->callAction(TestAction::make('create')->table(), ['product_id' => $product->id, 'sale_price' => '15.000.000'])
            ->assertHasFormErrors(['product_id']);

        $manager()->assertCanSeeTableRecords([$item])->assertSee('-10%');
    }

    public function test_sales_role_reads_but_cannot_change_flash_sales(): void
    {
        $this->actingAs(User::factory()->sales()->create());
        $sale = FlashSale::factory()->create();

        $this->get('/backend/flash-sales')->assertOk();
        $this->get('/backend/flash-sales/create')->assertForbidden();
        $this->get("/backend/flash-sales/{$sale->id}/edit")->assertForbidden();
    }
}
