<?php

namespace Database\Factories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'test.'.Str::lower(Str::random(10)),
            'value' => '0981 580 000',
            'is_encrypted' => false,
        ];
    }

    /**
     * A secret stored encrypted (gateway keys, CRM password…).
     */
    public function encrypted(): static
    {
        return $this->state(['is_encrypted' => true]);
    }
}
