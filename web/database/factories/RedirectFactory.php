<?php

namespace Database\Factories;

use App\Models\Redirect;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Redirect>
 */
class RedirectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_path' => '/san-pham-cu-'.Str::lower(Str::random(8)),
            'to_url' => '/ghe-massage',
            'status_code' => 301,
            'hits' => 0,
            'is_active' => true,
        ];
    }

    public function temporary(): static
    {
        return $this->state(['status_code' => 302]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
