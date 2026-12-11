<?php

use App\Models\MonitorAlert;
use App\Models\MonitorCheck;
use App\Models\MonitorHostSample;
use App\Models\User;
use App\Services\MonitorCollector;
use App\Services\MonitorDashboard;
use App\Services\Probes\CertificateProbe;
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

function dockerContainer(string $id, string $service, string $state = 'running', int $restarts = 0, string $health = 'healthy', string $started = '2026-12-11T10:00:00Z', ?string $finished = null): array
{
    return ['Id' => $id.str_repeat('0', 52), 'Names' => ["/infra-abrasil-{$service}-1"], 'Image' => "{$service}:latest", 'State' => $state,
        'Labels' => ['com.docker.compose.project' => 'infra-abrasil', 'com.docker.compose.service' => $service, 'com.docker.compose.oneoff' => 'False'],
        '_inspect' => ['RestartCount' => $restarts, 'State' => ['Status' => $state, 'Health' => ['Status' => $health], 'OOMKilled' => false, 'ExitCode' => $state === 'running' ? 0 : 137, 'StartedAt' => $started, 'FinishedAt' => $finished ?? '0001-01-01T00:00:00Z']]];
}

function fakeDocker(array ...$snapshots): void
{
    $lists = Http::sequence();
    $inspects = Http::sequence();
    foreach ($snapshots as $containers) {
        $lists->push(array_map(fn (array $c): array => array_diff_key($c, ['_inspect' => 1]), $containers));
        foreach ($containers as $c) {
            $inspects->push($c['_inspect']);
        }
    }
    Http::fake([
        'docker.test/containers/json*' => $lists,
        'docker.test/containers/*/json' => $inspects,
        'leads.example.test/*' => Http::response(leadsPayload()),
        'sales.example.test/up' => Http::response('ok'),
    ]);
}

test('a container stopped for two collections opens a critical alert that resolves when it comes back', function () {
    config(['monitor.containers.docker_url' => 'http://docker.test', 'monitor.containers.projects' => ['infra-abrasil']]);
    fakeDocker(
        [dockerContainer('aaaaaaaaaaaa', 'nginx'), dockerContainer('bbbbbbbbbbbb', 'vetoros-worker')],
        [dockerContainer('aaaaaaaaaaaa', 'nginx'), dockerContainer('bbbbbbbbbbbb', 'vetoros-worker', 'exited')],
        [dockerContainer('aaaaaaaaaaaa', 'nginx'), dockerContainer('bbbbbbbbbbbb', 'vetoros-worker', 'exited')],
        [dockerContainer('aaaaaaaaaaaa', 'nginx'), dockerContainer('bbbbbbbbbbbb', 'vetoros-worker')],
    );
    $collector = app(MonitorCollector::class);

    $collector->run();
    $this->travel(1)->minutes();
    $collector->run();
    expect(MonitorAlert::query()->active()->where('category', 'container')->count())->toBe(0);

    $this->travel(1)->minutes();
    $collector->run();
    $alert = MonitorAlert::query()->active()->sole();
    expect($alert->key)->toBe('container:infra-abrasil/vetoros-worker:down')
        ->and($alert->severity)->toBe('critical')
        ->and($alert->detail)->toContain('código de saída 137');

    $infra = app(MonitorDashboard::class)->infrastructure()['containers'];
    expect($infra['items'][0]['service'])->toBe('vetoros-worker')->and($infra['items'][0]['problem'])->toBe('stopped');

    $this->travel(1)->minutes();
    $collector->run();
    expect(MonitorAlert::query()->active()->count())->toBe(0);
});

test('an automatic restart opens a warning and docker access failures are reported', function () {
    config(['monitor.containers.docker_url' => 'http://docker.test', 'monitor.containers.projects' => ['infra-abrasil']]);
    fakeDocker(
        [dockerContainer('cccccccccccc', 'waha', 'running', 0, 'healthy', '2026-12-11T10:00:00Z')],
        [dockerContainer('cccccccccccc', 'waha', 'running', 1, 'healthy', '2026-12-11T10:03:00Z', '2026-12-11T10:02:00Z')],
    );
    $collector = app(MonitorCollector::class);
    $collector->run();
    $this->travel(1)->minutes();
    $collector->run();

    expect(MonitorAlert::query()->active()->pluck('key')->all())->toBe(['container:infra-abrasil/waha:restarting']);
    expect(MonitorAlert::query()->active()->sole()->detail)->toContain('rodou só 2 min');

    Http::fake(['docker.test/*' => Http::response('', 403), 'leads.example.test/*' => Http::response(leadsPayload()), 'sales.example.test/up' => Http::response('ok')]);
    $this->travel(1)->minutes();
    $collector->run();
    expect(MonitorAlert::query()->active()->pluck('key')->sort()->values()->all())->toBe(['container:infra-abrasil/waha:restarting', 'containers:access']);
});

test('alerts whose keys contain dots or colons stay open while the condition persists', function () {
    config(['monitor.tls.domains' => ['vetoros.com.br']]);
    $this->mock(CertificateProbe::class)->shouldReceive('check')
        ->andReturn(['domain' => 'vetoros.com.br', 'ok' => true, 'expires_at' => now()->addDays(3)->toIso8601String(), 'days_left' => 3, 'issuer' => "Let's Encrypt", 'error' => null]);
    Http::fake(['leads.example.test/*' => Http::response(leadsPayload()), 'sales.example.test/up' => Http::response('ok')]);

    $collector = app(MonitorCollector::class);
    $collector->run();
    $this->travel(1)->minutes();
    $collector->certificates(force: true);
    $collector->run();

    expect(MonitorAlert::query()->count())->toBe(1)
        ->and(MonitorAlert::query()->sole()->key)->toBe('tls:vetoros.com.br')
        ->and(MonitorAlert::query()->sole()->resolved_at)->toBeNull();
});

test('a planned worker exit after a long run does not open an alert', function () {
    config(['monitor.containers.docker_url' => 'http://docker.test', 'monitor.containers.projects' => ['infra-abrasil']]);
    fakeDocker(
        [dockerContainer('dddddddddddd', 'vetorflex-worker', 'running', 4, 'healthy', '2026-12-11T09:00:00Z', '2026-12-11T08:59:59Z')],
        [dockerContainer('dddddddddddd', 'vetorflex-worker', 'running', 5, 'healthy', '2026-12-11T10:00:01Z', '2026-12-11T10:00:00Z')],
    );
    $collector = app(MonitorCollector::class);
    $collector->run();
    $this->travel(1)->minutes();
    $collector->run();

    expect(MonitorAlert::query()->count())->toBe(0);
});
