<?php

namespace Tests\Feature\Admin\Catalog;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CouponResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_renders_and_filters_usable_coupons(): void
    {
        $this->actingAsAdmin();

        $usable = Coupon::factory()->create(['code' => 'TOSHIKO500K']);
        $expired = Coupon::factory()->expired()->create();

        Livewire::test(ManageCoupons::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$usable, $expired])
            ->searchTable('TOSHIKO')
            ->assertCanSeeTableRecords([$usable])
            ->assertCanNotSeeTableRecords([$expired])
            ->searchTable()
            ->filterTable('usable', true)
            ->assertCanSeeTableRecords([$usable])
            ->assertCanNotSeeTableRecords([$expired]);

        $this->get('/backend/coupons')->assertOk()->assertSee('TOSHIKO500K');
    }

    public function test_admin_creates_a_percent_coupon_scoped_to_categories(): void
    {
        $this->actingAsAdmin();
        $category = Category::factory()->create();

        Livewire::test(ManageCoupons::class)
            ->callAction('create', [
                'code' => ' tet2027 ',
                'type' => CouponType::Percent->value,
                'value' => '10',
                'max_discount' => '1.000.000',
                'min_order_amount' => '5.000.000',
                'scope' => CouponScope::Categories->value,
                'scope_ids' => [$category->id],
            ])
            ->assertHasNoFormErrors();

        $coupon = Coupon::query()->sole();
        $this->assertSame('TET2027', $coupon->code);
        $this->assertSame(CouponType::Percent, $coupon->type);
        $this->assertSame(10, $coupon->value);
        $this->assertSame(1_000_000, $coupon->max_discount);
        $this->assertSame(5_000_000, $coupon->min_order_amount);
        $this->assertSame([$category->id], $coupon->scope_ids);
    }

    public function test_validation_rejects_duplicate_codes_and_percent_over_100(): void
    {
        $this->actingAsAdmin();
        $existing = Coupon::factory()->create(['code' => 'SALE10']);

        Livewire::test(ManageCoupons::class)
            ->callAction('create', ['code' => 'sale10', 'type' => CouponType::Fixed->value, 'value' => '100.000', 'scope' => 'all'])
            ->assertHasFormErrors(['code']);

        Livewire::test(ManageCoupons::class)
            ->callAction('create', ['code' => 'SALE200', 'type' => CouponType::Percent->value, 'value' => '200', 'scope' => 'all'])
            ->assertHasFormErrors(['value']);

        // Editing keeps its own code; switching to a fixed amount drops the percent cap.
        $existing->update(['type' => CouponType::Percent, 'value' => 10, 'max_discount' => 500_000]);

        Livewire::test(ManageCoupons::class)
            ->callAction(TestAction::make('edit')->table($existing), ['type' => CouponType::Fixed->value, 'value' => '300.000'])
            ->assertHasNoFormErrors();

        $existing->refresh();
        $this->assertSame([CouponType::Fixed, 300_000, null], [$existing->type, $existing->value, $existing->max_discount]);
    }

    public function test_content_role_cannot_see_coupons(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/backend/coupons')->assertForbidden();
    }
}
