<?php

namespace Database\Factories;

use App\Models\MonitorProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorProduct>
 */
class MonitorProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'slug' => fake()->unique()->slug(),
            'environment' => 'Local',
            'version' => '1.0.0',
        ];
    }
}
