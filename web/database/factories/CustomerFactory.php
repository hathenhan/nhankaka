<?php

namespace Database\Factories;

use App\Models\Customer;
use Database\Factories\Concerns\VietnameseData;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The password of every generated customer is "password".
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    use VietnameseData;

    protected static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->vnName();

        return [
            'name' => $name,
            'phone' => $this->vnUniquePhone(),
            'email' => $this->vnUniqueEmail($name),
            'password' => static::$password ??= Hash::make('password'),
            'company_name' => null,
            'tax_code' => null,
            'is_active' => true,
            'last_login_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Registered with a phone number only.
     */
    public function withoutEmail(): static
    {
        return $this->state(['email' => null]);
    }

    /**
     * Created from a guest order: no password yet.
     */
    public function guest(): static
    {
        return $this->state(['password' => null, 'remember_token' => null]);
    }

    public function business(): static
    {
        return $this->state(fn (): array => [
            'company_name' => $this->vnCompany(),
            'tax_code' => $this->vnTaxCode(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
