<?php

namespace Tests\Feature\Admin\Ops;

use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Resources\Sales\Orders\Pages\ViewOrder;
use App\Filament\Resources\System\Users\Pages\ManageUsers;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Role limits must hold for Livewire calls, not only for hidden buttons. */
class RoleProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_cannot_delete_coupons_through_livewire(): void
    {
        $coupon = Coupon::factory()->create();
        $this->actingAs(User::factory()->sales()->create());

        Livewire::test(ManageCoupons::class)->assertActionHidden(TestAction::make('delete')->table($coupon));

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id]);
    }

    public function test_content_cannot_mount_order_or_users_pages(): void
    {
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->create());

        Livewire::test(ViewOrder::class, ['record' => $order->getKey()])->assertForbidden();
        Livewire::test(ManageUsers::class)->assertForbidden();
    }

    public function test_manager_cannot_open_users(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        Livewire::test(ManageUsers::class)->assertForbidden();
    }
}
