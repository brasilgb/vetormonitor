<?php

namespace Database\Factories;

use App\Models\MonitorTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorTenant>
 */
class MonitorTenantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'kind' => 'Tenant SaaS',
            'registered_users' => 10,
            'active_users' => 4,
            'active_connections' => 3,
            'peak_connections' => 4,
            'connection_limit' => null,
            'blocked_attempts' => 0,
        ];
    }
}
