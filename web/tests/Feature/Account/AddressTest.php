<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'recipient_name' => 'Nguyễn Văn An',
            'phone' => '0981 580 001',
            'province_code' => 'ha-noi',
            'ward' => 'Phường Láng Hạ',
            'address_line' => '45 Nguyễn Chí Thanh',
        ], $override);
    }

    public function test_the_list_shows_only_own_addresses(): void
    {
        $me = $this->actingAsCustomer();
        $mine = CustomerAddress::factory()->create(['customer_id' => $me->id, 'address_line' => '1 Đường Của Tôi']);
        $theirs = CustomerAddress::factory()->create(['customer_id' => Customer::factory()->create()->id, 'address_line' => '2 Đường Người Khác']);

        $this->get('/tai-khoan/dia-chi')->assertOk()->assertSee('1 Đường Của Tôi')->assertDontSee('2 Đường Người Khác');
    }

    public function test_create_normalises_the_phone_and_the_first_address_is_default(): void
    {
        $me = $this->actingAsCustomer();

        $this->post('/tai-khoan/dia-chi', $this->payload())->assertRedirect('/tai-khoan/dia-chi');

        $address = $me->addresses()->firstOrFail();
        $this->assertSame('0981580001', $address->phone);
        $this->assertSame($me->id, $address->customer_id);
        $this->assertTrue($address->is_default);
    }

    public function test_a_new_default_replaces_the_old_one(): void
    {
        $me = $this->actingAsCustomer();
        $first = CustomerAddress::factory()->create(['customer_id' => $me->id, 'is_default' => true]);

        $this->post('/tai-khoan/dia-chi', $this->payload(['is_default' => '1']));
        $this->post('/tai-khoan/dia-chi', $this->payload(['address_line' => 'Số 9 phố Huế']));

        $this->assertSame(1, $me->addresses()->where('is_default', true)->count());
        $this->assertFalse($first->fresh()->is_default);
        $this->assertSame(3, $me->addresses()->count());
    }

    public function test_validation(): void
    {
        $this->actingAsCustomer();

        $this->post('/tai-khoan/dia-chi', [])->assertSessionHasErrors(['recipient_name', 'phone', 'province_code', 'address_line']);
        $this->post('/tai-khoan/dia-chi', $this->payload(['province_code' => 'atlantis']))->assertSessionHasErrors('province_code');
        $this->post('/tai-khoan/dia-chi', $this->payload(['phone' => '123']))->assertSessionHasErrors('phone');
        $this->assertSame(0, CustomerAddress::query()->count());
    }

    public function test_at_most_ten_addresses(): void
    {
        $me = $this->actingAsCustomer();
        CustomerAddress::factory()->count(10)->create(['customer_id' => $me->id]);

        $this->post('/tai-khoan/dia-chi', $this->payload())->assertRedirect('/tai-khoan/dia-chi')->assertSessionHas('error');
        $this->get('/tai-khoan/dia-chi/them')->assertRedirect('/tai-khoan/dia-chi');

        $this->assertSame(10, $me->addresses()->count());
    }

    public function test_update_and_make_default(): void
    {
        $me = $this->actingAsCustomer();
        $a = CustomerAddress::factory()->create(['customer_id' => $me->id, 'is_default' => true]);
        $b = CustomerAddress::factory()->create(['customer_id' => $me->id, 'is_default' => false]);

        $this->get('/tai-khoan/dia-chi/'.$b->id.'/sua')->assertOk()->assertSee($b->address_line);
        $this->put('/tai-khoan/dia-chi/'.$b->id, $this->payload(['address_line' => '77 Phố Mới']))->assertRedirect('/tai-khoan/dia-chi');
        $this->assertSame('77 Phố Mới', $b->fresh()->address_line);

        $this->patch('/tai-khoan/dia-chi/'.$b->id.'/mac-dinh')->assertRedirect('/tai-khoan/dia-chi');
        $this->assertTrue($b->fresh()->is_default);
        $this->assertFalse($a->fresh()->is_default);
    }

    public function test_deleting_the_default_promotes_another(): void
    {
        $me = $this->actingAsCustomer();
        $a = CustomerAddress::factory()->create(['customer_id' => $me->id, 'is_default' => true]);
        $b = CustomerAddress::factory()->create(['customer_id' => $me->id, 'is_default' => false]);

        $this->delete('/tai-khoan/dia-chi/'.$a->id)->assertRedirect('/tai-khoan/dia-chi');

        $this->assertModelMissing($a);
        $this->assertTrue($b->fresh()->is_default);
    }

    public function test_another_customers_address_is_a_404_for_every_action(): void
    {
        $this->actingAsCustomer();
        $theirs = CustomerAddress::factory()->create(['customer_id' => Customer::factory()->create()->id, 'address_line' => 'Địa chỉ cũ']);

        $this->get('/tai-khoan/dia-chi/'.$theirs->id.'/sua')->assertNotFound();
        $this->put('/tai-khoan/dia-chi/'.$theirs->id, $this->payload())->assertNotFound();
        $this->patch('/tai-khoan/dia-chi/'.$theirs->id.'/mac-dinh')->assertNotFound();
        $this->delete('/tai-khoan/dia-chi/'.$theirs->id)->assertNotFound();

        $this->assertSame('Địa chỉ cũ', $theirs->fresh()->address_line);
        $this->get('/tai-khoan/dia-chi/999999/sua')->assertNotFound();
    }

    public function test_the_customer_id_in_the_form_is_ignored(): void
    {
        $me = $this->actingAsCustomer();
        $other = Customer::factory()->create();

        $this->post('/tai-khoan/dia-chi', $this->payload(['customer_id' => $other->id]));

        $this->assertSame(1, $me->addresses()->count());
        $this->assertSame(0, $other->addresses()->count());
    }
}
