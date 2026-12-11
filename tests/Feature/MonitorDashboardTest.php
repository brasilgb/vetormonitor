<?php

use App\Models\MonitorProduct;
use App\Models\MonitorSample;
use App\Models\MonitorTenant;
use App\Models\User;
use App\Services\MonitorMetricsService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['monitor.mode' => 'simulator']);
});

test('guests are redirected from the monitor', function () {
    $this->get(route('monitor.overview'))->assertRedirect(route('login'));
});

test('non internal users cannot view the monitor', function () {
    $this->actingAs(User::factory()->create())->get(route('monitor.overview'))->assertForbidden();
});

test('internal users can view the products and stale samples are available to the interface', function () {
    $product = MonitorProduct::factory()->create(['slug' => 'vetoros']);
    MonitorSample::factory()->for($product, 'product')->create(['recorded_at' => now()->subMinutes(3)]);
    $this->actingAs(User::factory()->internal()->create())->get(route('monitor.overview'))->assertOk()->assertSee('connection_history');
});

test('the simulator demonstrates the connection limit sequence', function () {
    $product = MonitorProduct::factory()->create(['slug' => 'vetoros']);
    $tenant = MonitorTenant::factory()->for($product, 'product')->create(['active_connections' => 9, 'connection_limit' => 10, 'blocked_attempts' => 0]);

    $this->actingAs(User::factory()->internal()->create())->post(route('monitor.simulate', $product), ['action' => 'connect'])->assertRedirect();
    expect($tenant->refresh())->active_connections->toBe(10)->and($tenant->blocked_attempts)->toBe(0);

    $this->actingAs(User::factory()->internal()->create())->post(route('monitor.simulate', $product), ['action' => 'blocked'])->assertRedirect();
    expect($tenant->refresh())->active_connections->toBe(10)->and($tenant->blocked_attempts)->toBe(1);

    $this->actingAs(User::factory()->internal()->create())->post(route('monitor.simulate', $product), ['action' => 'release'])->assertRedirect();
    expect($tenant->refresh())->active_connections->toBe(9);
});

test('live dashboard isolates tenants and preserves each provider independently', function () {
    config([
        'monitor.mode' => 'live',
        'monitor.providers.vetorleads' => ['name' => 'VetorLeads', 'url' => 'https://leads.example.test', 'token' => 'leads-token'],
        'monitor.providers.vetoros' => ['name' => 'VetorOS', 'url' => 'https://os.example.test', 'token' => 'os-token'],
    ]);
    $leads = [
        'data' => [[
            'tenant_id' => '7', 'display_name' => 'Empresa teste', 'active_connections' => 1,
            'connection_limit' => 1, 'blocked_attempts' => 1, 'status' => 'limit',
            'last_updated_at' => '2026-12-11T12:00:00+00:00',
        ]],
        'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
    ];
    $os = [
        'data' => [[
            'tenant_id' => '7', 'display_name' => 'Oficina teste', 'active_connections' => 1,
            'connection_limit' => 1, 'blocked_attempts' => 0, 'status' => 'limit',
            'last_updated_at' => '2026-12-11T12:00:00+00:00',
        ]],
        'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
    ];
    Http::fake([
        'leads.example.test/*' => Http::sequence()->push($leads)->pushStatus(503)->push($leads),
        'os.example.test/*' => Http::sequence()->push($os)->push($os)->pushStatus(503),
    ]);

    $first = app(MonitorMetricsService::class)->dashboard();
    expect($first['dashboard']['indicators']['active_connections'])->toBe(2)
        ->and($first['dashboard']['tenants'][0]['status'])->toBe('blocked')
        ->and(collect($first['dashboard']['tenants'])->pluck('id')->all())->toBe(['vetorleads:7', 'vetoros:7'])
        ->and($first['dashboard']['connection_history'])->toBe([]);

    $second = app(MonitorMetricsService::class)->dashboard();
    expect($second['dashboard']['indicators']['active_connections'])->toBe(2)
        ->and($second['dashboard']['tenants'][0]['status'])->toBe('unavailable')
        ->and($second['dashboard']['tenants'][1]['status'])->toBe('limit')
        ->and($second['sources'][0]['status'])->toBe('unavailable')
        ->and($second['sources'][1]['status'])->toBe('available')
        ->and($second['sources'][0]['last_success_at'])->toBe($first['sources'][0]['last_success_at']);

    $third = app(MonitorMetricsService::class)->dashboard();
    expect($third['dashboard']['indicators']['active_connections'])->toBe(2)
        ->and($third['dashboard']['tenants'][0]['status'])->toBe('blocked')
        ->and($third['dashboard']['tenants'][1]['status'])->toBe('unavailable')
        ->and($third['sources'][0]['status'])->toBe('available')
        ->and($third['sources'][1]['status'])->toBe('unavailable');

    $product = MonitorProduct::factory()->create();
    $this->actingAs(User::factory()->internal()->create())->post(route('monitor.simulate', $product), ['action' => 'blocked'])->assertNotFound();
});
