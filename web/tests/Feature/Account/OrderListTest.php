<?php

namespace Tests\Feature\Account;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderListTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_shows_only_own_orders_with_badges(): void
    {
        $me = $this->actingAsCustomer();
        $mine = Order::factory()->create(['customer_id' => $me->id, 'status' => OrderStatus::Shipping]);
        $theirs = Order::factory()->create(['customer_id' => Customer::factory()->create()->id]);
        $guest = Order::factory()->create(['customer_id' => null, 'customer_phone' => $me->phone]);

        $this->get('/tai-khoan/don-hang')
            ->assertOk()
            ->assertSee($mine->code)
            ->assertSee('Đang giao')
            ->assertDontSee($theirs->code)
            ->assertDontSee($guest->code);
    }

    public function test_the_list_is_paginated(): void
    {
        $me = $this->actingAsCustomer();
        Order::factory()->count(12)->create(['customer_id' => $me->id]);

        $this->get('/tai-khoan/don-hang')->assertOk();
        $this->get('/tai-khoan/don-hang?page=2')->assertOk();
        $this->assertSame(12, $me->orders()->count());
    }

    public function test_empty_state(): void
    {
        $this->actingAsCustomer();

        $this->get('/tai-khoan/don-hang')->assertOk()->assertSee('Bạn chưa có đơn hàng nào');
    }

    public function test_the_detail_redirects_to_the_order_page_where_the_owner_is_authorised(): void
    {
        $me = $this->actingAsCustomer();
        $order = Order::factory()->create(['customer_id' => $me->id]);

        $this->get('/tai-khoan/don-hang/'.$order->code)->assertRedirect('/don-hang/'.$order->code);
        $this->get('/don-hang/'.$order->code)->assertOk()->assertSee($order->code);
    }

    public function test_another_customers_order_is_a_404(): void
    {
        $this->actingAsCustomer();
        $order = Order::factory()->create(['customer_id' => Customer::factory()->create()->id]);
        $guest = Order::factory()->create(['customer_id' => null]);

        $this->get('/tai-khoan/don-hang/'.$order->code)->assertNotFound();
        $this->get('/tai-khoan/don-hang/'.$guest->code)->assertNotFound();
        $this->get('/tai-khoan/don-hang/KHONG-TON-TAI')->assertNotFound();
    }

    public function test_the_dashboard_lists_recent_orders_and_the_default_address(): void
    {
        $me = $this->actingAsCustomer();
        $order = Order::factory()->create(['customer_id' => $me->id]);
        $me->addresses()->create(['recipient_name' => 'Người Nhận', 'phone' => '0981580001', 'province_code' => 'ha-noi', 'address_line' => '12 Phố Cổ', 'is_default' => true]);

        $this->get('/tai-khoan')
            ->assertOk()
            ->assertSee($order->code)
            ->assertSee('12 Phố Cổ')
            ->assertSee('Người Nhận');
    }

    public function test_the_dashboard_of_a_new_customer_renders(): void
    {
        $this->actingAsCustomer(Customer::factory()->withoutEmail()->create());

        $this->get('/tai-khoan')->assertOk()->assertSee('Bạn chưa có đơn hàng nào')->assertSee('Chưa có địa chỉ nào');
    }
}
