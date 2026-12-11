<?php

use App\Models\MonitorAlert;
use App\Models\MonitorCheck;
use App\Models\MonitorHostSample;
use App\Models\User;
use App\Services\MonitorCollector;
use App\Services\MonitorDashboard;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $proc = sys_get_temp_dir().'/a1-proc-'.uniqid();
    mkdir($proc);
    file_put_contents($proc.'/loadavg', "0.80 0.70 0.60 1/300 1234\n");
    file_put_contents($proc.'/stat', "cpu  1 2 3\ncpu0 1 2 3\ncpu1 1 2 3\n");
    file_put_contents($proc.'/meminfo', "MemTotal:       8000000 kB\nMemAvailable:   2000000 kB\nSwapTotal:      1000000 kB\nSwapFree:        750000 kB\n");
    file_put_contents($proc.'/uptime', "3600.5 100.0\n");

    config([
        'monitor.mode' => 'live',
        'monitor.collector.proc_path' => $proc,
        'monitor.collector.disk_path' => sys_get_temp_dir(),
        'monitor.thresholds.disk_warning' => 101,
        'monitor.thresholds.disk_critical' => 101,
        'monitor.tls.domains' => [],
        'monitor.alert_mail_to' => null,
        'monitor.providers.vetorleads' => ['name' => 'VetorLeads', 'url' => 'https://leads.example.test', 'token' => 't'],
        'monitor.providers.vetoros' => ['name' => 'VetorOS', 'url' => null, 'token' => null],
        'monitor.health_checks.vetorsales' => ['name' => 'VetorSales', 'url' => 'http://sales.example.test'],
        'monitor.health_checks.vetorsmart' => ['name' => 'VetorSmart', 'url' => null],
        'monitor.health_checks.vetorflex' => ['name' => 'VetorFlex', 'url' => null],
    ]);
});

function leadsPayload(int $active = 1, int $limit = 2, int $blocked = 0): array
{
    return [
        'data' => [[
            'tenant_id' => '9', 'display_name' => 'Loja Centro', 'active_connections' => $active,
            'connection_limit' => $limit, 'blocked_attempts' => $blocked, 'status' => 'ok',
            'last_updated_at' => '2026-12-11T12:00:00+00:00',
        ]],
        'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
    ];
}

test('collector records checks and host sample, and reads the host from /proc', function () {
    Http::fake(['leads.example.test/*' => Http::response(leadsPayload()), 'sales.example.test/up' => Http::response('ok')]);

    $result = app(MonitorCollector::class)->run();

    expect($result['products'])->toBe(5)
        ->and(MonitorCheck::query()->pluck('target')->sort()->values()->all())->toBe(['vetorleads', 'vetorsales'])
        ->and(MonitorCheck::query()->where('ok', true)->count())->toBe(2);

    $sample = MonitorHostSample::query()->sole();
    expect($sample->load1)->toBe(0.8)->and($sample->cpu_count)->toBe(2)
        ->and($sample->mem_used_pct)->toBe(75.0)->and($sample->swap_used_pct)->toBe(25.0)
        ->and($sample->uptime_seconds)->toBe(3600)->and($sample->db_ms)->toBeInt();

    expect(app(MonitorDashboard::class)->collector()['stale'])->toBeFalse();
});

test('a product is declared down after two consecutive failures and the alert resolves on recovery', function () {
    Http::fake([
        'leads.example.test/*' => Http::response(leadsPayload()),
        'sales.example.test/up' => Http::sequence()->pushStatus(500)->pushStatus(500)->push('ok'),
    ]);
    $collector = app(MonitorCollector::class);

    $collector->run();
    expect(MonitorAlert::query()->active()->count())->toBe(0);

    $this->travel(1)->minutes();
    $collector->run();
    $alert = MonitorAlert::query()->active()->sole();
    expect($alert->key)->toBe('product:vetorsales:down')->and($alert->severity)->toBe('critical')->and($alert->title)->toBe('VetorSales fora do ar');

    $this->travel(1)->minutes();
    $collector->run();
    expect(MonitorAlert::query()->active()->count())->toBe(0)
        ->and($alert->refresh()->resolved_at)->not->toBeNull();

    $sales = collect(app(MonitorDashboard::class)->services())->firstWhere('slug', 'vetorsales');
    expect($sales['status'])->toBe('up')
        ->and($sales['uptime_24h'])->toBe(33.33)
        ->and(collect($sales['bars'])->whereIn('state', ['partial', 'down'])->count())->toBeGreaterThan(0)
        ->and($sales['bars'])->toHaveCount(48);
});

test('whatsapp tenants refusing connections and host pressure open alerts', function () {
    config(['monitor.thresholds.memory_warning' => 70]);
    Http::fake(['leads.example.test/*' => Http::response(leadsPayload(2, 2, 3)), 'sales.example.test/up' => Http::response('ok')]);

    app(MonitorCollector::class)->run();

    expect(MonitorAlert::query()->active()->pluck('key')->sort()->values()->all())->toBe(['host:memory', 'whatsapp:vetorleads:9:blocked']);
    expect(app(MonitorDashboard::class)->overview()['whatsapp']['attention'][0]['name'])->toBe('Loja Centro');
});

test('internal users open overview, infrastructure and alerts with collected data', function () {
    Http::fake(['leads.example.test/*' => Http::response(leadsPayload()), 'sales.example.test/up' => Http::response('ok')]);
    app(MonitorCollector::class)->run();
    $user = User::factory()->internal()->create();

    $this->actingAs($user)->get(route('monitor.overview'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('monitor/overview')->has('services', 5)->where('collector.stale', false)->where('services.0.slug', 'vetoros')->where('services.0.status', 'not_configured')->where('activeAlerts', 0));

    $this->actingAs($user)->get(route('monitor.infrastructure'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('monitor/infrastructure')->where('host.cpu_count', 2)->has('hostSeries.cpu', 96)->has('latency', 5));

    $this->actingAs($user)->get(route('monitor.alerts'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('monitor/alerts')->has('active', 0)->has('history', 0));
});

test('the panel warns when the collector has never run', function () {
    $this->actingAs(User::factory()->internal()->create())->get(route('monitor.overview'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('collector.stale', true)->where('collector.last_run_at', null));
});

test('non internal users cannot open infrastructure or alerts', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('monitor.infrastructure'))->assertForbidden();
    $this->actingAs($user)->get(route('monitor.alerts'))->assertForbidden();
});
