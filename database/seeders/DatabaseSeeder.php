<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        // User::factory(10)->create();

        User::factory()->internal()->create(['name' => 'Equipe ABrasil', 'email' => 'monitor@abrasil.local']);
        $this->call(MonitorDemoSeeder::class);
    }
}
