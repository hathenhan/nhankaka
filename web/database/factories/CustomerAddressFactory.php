<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    use VietnameseData;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'recipient_name' => $this->vnName(),
            'phone' => $this->vnPhone(),
            'province_code' => $this->vnProvince()['code'],
            'ward' => $this->vnWard(),
            'address_line' => $this->vnStreetAddress(),
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(['is_default' => true]);
    }
}
