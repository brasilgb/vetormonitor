<?php

namespace Database\Factories;

use App\Models\MonitorEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitorEvent>
 */
class MonitorEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'sample_received',
            'message' => 'Nova amostra de telemetria recebida.',
            'occurred_at' => now(),
        ];
    }
}
