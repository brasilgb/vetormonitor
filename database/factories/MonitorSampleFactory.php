<?php

namespace Database\Factories;

use App\Models\MonitorSample;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorSample>
 */
class MonitorSampleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'health' => 'healthy',
            'response_time_ms' => 120,
            'error_count' => 0,
            'queue_size' => 0,
            'scheduler_healthy' => true,
            'cpu_percent' => 30,
            'ram_percent' => 45,
            'disk_total_mb' => 81920,
            'disk_free_mb' => 40960,
            'database_size_mb' => 300,
            'recorded_at' => now(),
        ];
    }
}
