<?php

namespace Tests\Feature\Admin\Ops;

use App\Filament\Resources\Brands\Pages\ManageBrands;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Models\Brand;
use App\Models\Coupon;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Vietnamese labels keep sentence case in the admin ("Đơn hàng", "Tạo sản phẩm"), where Filament
 * would title-case them ("Đơn Hàng", "Tạo Sản Phẩm").
 */
class SentenceCaseTitlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_create_and_breadcrumbs_read_in_sentence_case(): void
    {
        $this->actingAsAdmin();

        $orders = $this->get('/backend/orders')->assertOk()->assertSee('Đơn hàng')->assertDontSee('Đơn Hàng');
        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*Đơn hàng\s*</h1>#u', $orders->getContent());
        $this->assertMatchesRegularExpression('#<title>\s*Đơn hàng\s#u', $orders->getContent());

        $create = $this->get('/backend/products/create')->assertOk();
        $this->assertMatchesRegularExpression('#<h1[^>]*>\s*Tạo sản phẩm\s*</h1>#u', $create->getContent());
        $create->assertSee('Tạo sản phẩm')
            ->assertDontSee('Tạo Sản Phẩm')
            ->assertDontSee('Sản Phẩm');

        $this->get('/backend/coupons')->assertOk()->assertSee('Mã giảm giá')->assertDontSee('Mã Giảm Giá');
        $this->get('/backend/rental-contracts')->assertOk()->assertSee('Hợp đồng thuê')->assertDontSee('Hợp Đồng Thuê');
    }

    public function test_no_resource_list_page_shows_a_title_cased_label(): void
    {
        $this->actingAsAdmin();

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $label = $resource::getPluralModelLabel();
            $titleCase = Str::ucwords($label);

            if ($titleCase === Str::ucfirst($label) || ! $resource::hasPage('index')) {
                continue;
            }

            $this->get($resource::getUrl('index'))->assertOk()->assertDontSee($titleCase);
        }
    }

    public function test_prebuilt_action_modals_keep_the_label_as_written(): void
    {
        $this->actingAsAdmin();
        $brand = Brand::factory()->create();
        Coupon::factory()->create();

        $this->assertSame(
            'Tạo mã giảm giá',
            Livewire::test(ManageCoupons::class)->mountAction('create')->instance()->getMountedAction()->getModalHeading(),
        );

        $this->assertSame(
            'Tạo thương hiệu',
            Livewire::test(ManageBrands::class)->mountAction('create')->instance()->getMountedAction()->getModalHeading(),
        );

        $bulk = Livewire::test(ManageBrands::class)
            ->selectTableRecords([$brand->id])
            ->mountAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame('Xóa các mục thương hiệu đã chọn', $bulk->instance()->getMountedAction()->getModalHeading());
    }
}
