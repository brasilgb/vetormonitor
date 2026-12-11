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

test('live dashboard keeps the last metrics when VetorLeads is unavailable', function () {
    config(['monitor.mode' => 'live', 'monitor.vetorleads_url' => 'https://leads.example.test', 'monitor.vetorleads_token' => 'test-token']);
    Http::fakeSequence()->push([
        'data' => [[
            'tenant_id' => '7', 'display_name' => 'Empresa teste', 'active_connections' => 1,
            'connection_limit' => 1, 'blocked_attempts' => 1, 'status' => 'limit',
            'last_updated_at' => '2026-12-11T12:00:00+00:00',
        ]],
        'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
    ])->pushStatus(503);

    $first = app(MonitorMetricsService::class)->dashboard();
    expect($first['dashboard']['indicators']['active_connections'])->toBe(1)
        ->and($first['dashboard']['tenants'][0]['status'])->toBe('blocked')
        ->and($first['dashboard']['connection_history'])->toBe([]);

    $second = app(MonitorMetricsService::class)->dashboard();
    expect($second['dashboard']['indicators']['active_connections'])->toBe(1)
        ->and($second['dashboard']['tenants'][0]['status'])->toBe('unavailable')
        ->and($second['source'])->toContain('indisponível');

    $product = MonitorProduct::factory()->create();
    $this->actingAs(User::factory()->internal()->create())->post(route('monitor.simulate', $product), ['action' => 'blocked'])->assertNotFound();
});
