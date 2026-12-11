<?php

namespace Database\Seeders;

use App\Models\MonitorEvent;
use App\Models\MonitorProduct;
use App\Models\MonitorSample;
use App\Models\MonitorTenant;
use Illuminate\Database\Seeder;

class MonitorDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $products = collect([
            ['name' => 'VetorOS', 'slug' => 'vetoros', 'environment' => 'Local', 'version' => '2.8.4'],
            ['name' => 'VetorLeads', 'slug' => 'vetorleads', 'environment' => 'SaaS', 'version' => '1.16.0'],
            ['name' => 'VetorSales', 'slug' => 'vetorsales', 'environment' => 'SaaS', 'version' => '1.9.2'],
            ['name' => 'VetorSmart', 'slug' => 'vetorsmart', 'environment' => 'SaaS', 'version' => '3.1.0'],
            ['name' => 'VetorFlex', 'slug' => 'vetorflex', 'environment' => 'Local', 'version' => '4.2.1'],
            ['name' => 'VetorML', 'slug' => 'vetorml', 'environment' => 'VPS', 'version' => '0.8.0'],
        ])->map(fn (array $attributes) => MonitorProduct::query()->updateOrCreate(['slug' => $attributes['slug']], $attributes));
        $products->each(function (MonitorProduct $product, int $index): void {
            MonitorSample::query()->updateOrCreate(['monitor_product_id' => $product->id, 'recorded_at' => now()->subSeconds($index === 2 ? 180 : $index * 12)], [
                'health' => $index === 2 ? 'degraded' : 'healthy', 'response_time_ms' => 102 + ($index * 19), 'error_count' => $index === 2 ? 2 : 0, 'queue_size' => $index, 'scheduler_healthy' => $index !== 2, 'cpu_percent' => 24 + ($index * 5), 'ram_percent' => 38 + ($index * 4), 'disk_total_mb' => 81920, 'disk_free_mb' => 42600 - ($index * 1100), 'database_size_mb' => 210 + ($index * 95),
            ]);
        });
        $os = $products->firstWhere('slug', 'vetoros');
        $leads = $products->firstWhere('slug', 'vetorleads');
        $local = MonitorTenant::query()->updateOrCreate(['monitor_product_id' => $os->id, 'name' => 'Smart Workshop — Azenha'], ['kind' => 'Instalação local', 'registered_users' => 42, 'active_users' => 14, 'active_connections' => 9, 'peak_connections' => 10, 'connection_limit' => 10, 'blocked_attempts' => 0]);
        MonitorTenant::query()->updateOrCreate(['monitor_product_id' => $leads->id, 'name' => 'ABrasil Demo SaaS'], ['kind' => 'Tenant SaaS', 'registered_users' => 87, 'active_users' => 26, 'active_connections' => 6, 'peak_connections' => 8, 'connection_limit' => null, 'blocked_attempts' => 0]);
        MonitorEvent::query()->updateOrCreate(['monitor_product_id' => $os->id, 'type' => 'sample_received'], ['monitor_tenant_id' => $local->id, 'message' => 'Cenário inicial: 9/10 conexões ativas.', 'occurred_at' => now()->subMinute()]);
    }
}
