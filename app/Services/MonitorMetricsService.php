<?php

namespace App\Services;

use App\Models\MonitorEvent;
use App\Models\MonitorProduct;
use App\Models\MonitorSample;
use App\Models\MonitorTenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class MonitorMetricsService
{
    /** @return Collection<int, MonitorProduct> */
    public function products(): Collection
    {
        return MonitorProduct::query()->with(['samples' => fn ($query) => $query->latest('recorded_at')->limit(1), 'tenants'])->orderBy('name')->get();
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        if (config('monitor.mode') !== 'simulator' || ! app()->environment(['local', 'testing'])) {
            return $this->liveDashboard();
        }

        $tenants = MonitorTenant::query()->with(['product:id,name,slug', 'events' => fn ($query) => $query->latest('occurred_at')->limit(1)])->get()
            ->map(function (MonitorTenant $tenant): array {
                $status = $tenant->blocked_attempts > 0 && $tenant->connection_limit !== null && $tenant->active_connections >= $tenant->connection_limit
                    ? 'blocked'
                    : ($tenant->connection_limit !== null && $tenant->active_connections >= $tenant->connection_limit ? 'limit' : 'normal');

                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'product' => $tenant->product->only(['name', 'slug']),
                    'active_connections' => $tenant->active_connections,
                    'connection_limit' => $tenant->connection_limit,
                    'blocked_attempts' => $tenant->blocked_attempts,
                    'status' => $status,
                    'last_updated_at' => ($tenant->events->first()?->occurred_at ?? $tenant->updated_at),
                ];
            })
            ->sortByDesc(fn (array $tenant): bool => $tenant['status'] === 'blocked')
            ->values();
        $activeConnections = $tenants->sum('active_connections');

        return [
            'dashboard' => [
                'indicators' => [
                    'tenants' => $tenants->count(),
                    'active_connections' => $activeConnections,
                    'at_limit' => $tenants->whereIn('status', ['limit', 'blocked'])->count(),
                    'blocked_attempts' => $tenants->sum('blocked_attempts'),
                ],
                'tenants' => $tenants,
                'connection_history' => collect(range(6, 0))->map(fn (int $daysAgo): array => [
                    'label' => now()->subDays($daysAgo)->translatedFormat('D'),
                    'connections' => max(0, $activeConnections - ($daysAgo * 2)),
                ])->values(),
            ],
            'canSimulate' => app()->environment(['local', 'testing']) && config('monitor.mode') === 'simulator',
            'source' => 'Simulador de desenvolvimento',
            'fetchedAt' => now()->toIso8601String(),
            'pollSeconds' => (int) config('monitor.poll_seconds'),
            'sources' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function liveDashboard(): array
    {
        $rows = collect();
        $sources = [];

        foreach (config('monitor.providers') as $slug => $provider) {
            $snapshot = $this->providerSnapshot($slug, $provider);
            $rows = $rows->concat($snapshot['rows']);
            $sources[] = $snapshot['source'];
        }

        $rows = $rows->sortByDesc(fn (array $tenant): bool => $tenant['status'] === 'blocked')->values();

        return [
            'dashboard' => [
                'indicators' => [
                    'tenants' => $rows->count(),
                    'active_connections' => $rows->sum('active_connections'),
                    'at_limit' => $rows->whereIn('status', ['limit', 'blocked'])->count(),
                    'blocked_attempts' => $rows->sum('blocked_attempts'),
                ],
                'tenants' => $rows->all(),
                'connection_history' => [],
            ],
            'canSimulate' => false,
            'source' => 'APIs internas',
            'sources' => $sources,
            'fetchedAt' => now()->utc()->toIso8601String(),
            'pollSeconds' => (int) config('monitor.poll_seconds'),
        ];
    }

    /**
     * Visão Produtos em modo live: exatamente os produtos de monitor.products, cada um coletado de forma
     * independente. VetorOS e VetorLeads vêm da API de conexões WhatsApp; os demais, do health check.
     *
     * @return array<int, array<string, mixed>>
     */
    public function liveProducts(): array
    {
        $providers = (array) config('monitor.providers');
        $healthChecks = (array) config('monitor.health_checks');

        return collect((array) config('monitor.products'))
            ->map(function (string $slug) use ($providers, $healthChecks): ?array {
                if (isset($providers[$slug])) {
                    $snapshot = $this->providerSnapshot($slug, $providers[$slug]);
                    $rows = collect($snapshot['rows']);

                    return [
                        ...$snapshot['source'],
                        'slug' => $slug,
                        'kind' => 'whatsapp',
                        'whatsapp' => $snapshot['source']['last_success_at'] === null ? null : [
                            'tenants' => $rows->count(),
                            'active_connections' => $rows->sum('active_connections'),
                            'at_limit' => $rows->filter(fn (array $row): bool => $row['connection_limit'] !== null && $row['active_connections'] >= $row['connection_limit'])->count(),
                            'blocked_attempts' => $rows->sum('blocked_attempts'),
                        ],
                        'tenants' => $rows->sortBy(fn (array $row): int => ['blocked' => 0, 'limit' => 1, 'unavailable' => 2, 'stale' => 3][$row['status']] ?? 4)->values()->all(),
                    ];
                }

                if (isset($healthChecks[$slug])) {
                    return [...$this->healthSnapshot($slug, $healthChecks[$slug]), 'slug' => $slug, 'kind' => 'health', 'whatsapp' => null, 'tenants' => []];
                }

                return null;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Health check do Laravel (GET /up) pela rede interna. Falha de um produto não afeta os demais;
     * a última amostra bem-sucedida fica em cache e continua exibida.
     *
     * @param  array{name: string, url: ?string}  $check
     * @return array<string, mixed>
     */
    private function healthSnapshot(string $slug, array $check): array
    {
        $cacheKey = 'monitor:health:'.$slug;
        $url = rtrim((string) ($check['url'] ?? ''), '/');
        $checkedAt = now()->utc()->toIso8601String();

        if ($url === '') {
            return ['product' => $check['name'], 'status' => 'not_configured', 'response_time_ms' => null, 'last_success_at' => null, 'checked_at' => $checkedAt];
        }

        try {
            $started = hrtime(true);
            Http::timeout(5)->connectTimeout(3)->get($url.'/up')->throw();
            $responseTime = (int) round((hrtime(true) - $started) / 1_000_000);
            $sample = ['response_time_ms' => $responseTime, 'fetched_at' => now()->utc()->toIso8601String()];
            Cache::put($cacheKey, $sample, now()->addDay());

            return ['product' => $check['name'], 'status' => 'available', 'response_time_ms' => $responseTime, 'last_success_at' => $sample['fetched_at'], 'checked_at' => $checkedAt];
        } catch (Throwable) {
            $previous = Cache::get($cacheKey);

            return ['product' => $check['name'], 'status' => 'unavailable', 'response_time_ms' => $previous['response_time_ms'] ?? null, 'last_success_at' => $previous['fetched_at'] ?? null, 'checked_at' => $checkedAt];
        }
    }

    /** @param array{name: string, url: ?string, token: ?string} $provider
     * @return array{rows: array<int, array<string, mixed>>, source: array<string, mixed>}
     */
    private function providerSnapshot(string $slug, array $provider): array
    {
        $cacheKey = 'monitor:connections:'.$slug;
        $checkedAt = now()->utc()->toIso8601String();
        $url = rtrim((string) ($provider['url'] ?? ''), '/');
        $token = (string) ($provider['token'] ?? '');

        if ($url === '' || $token === '') {
            return ['rows' => [], 'source' => ['product' => $provider['name'], 'status' => 'not_configured', 'response_time_ms' => null, 'last_success_at' => null, 'checked_at' => $checkedAt]];
        }

        try {
            $started = hrtime(true);
            $rows = [];
            $page = 1;
            do {
                $response = Http::withToken($token)->timeout(5)->connectTimeout(3)->get($url.'/api/internal/v1/monitor/connections', ['page' => $page, 'per_page' => 100])->throw()->json();
                if (! is_array($response) || ! is_array($response['data'] ?? null) || ! is_array($response['meta'] ?? null)) {
                    throw new \RuntimeException('Resposta inválida do provedor.');
                }
                foreach ($response['data'] as $tenant) {
                    if (! is_array($tenant) || ! isset($tenant['tenant_id'], $tenant['display_name'], $tenant['active_connections'], $tenant['blocked_attempts'], $tenant['last_updated_at']) || ! array_key_exists('connection_limit', $tenant)) {
                        throw new \RuntimeException('Tenant inválido do provedor.');
                    }
                    $active = (int) $tenant['active_connections'];
                    $limit = $tenant['connection_limit'] === null ? null : (int) $tenant['connection_limit'];
                    $blocked = (int) $tenant['blocked_attempts'];
                    $status = $tenant['status'] === 'stale' ? 'stale' : ($blocked > 0 && $limit !== null && $active >= $limit ? 'blocked' : ($limit !== null && $active >= $limit ? 'limit' : 'normal'));
                    $rows[] = [
                        'id' => $slug.':'.$tenant['tenant_id'],
                        'name' => (string) $tenant['display_name'],
                        'product' => ['name' => $provider['name'], 'slug' => $slug],
                        'active_connections' => $active,
                        'connection_limit' => $limit,
                        'blocked_attempts' => $blocked,
                        'status' => $status,
                        'last_updated_at' => (string) $tenant['last_updated_at'],
                    ];
                }
                $lastPage = (int) ($response['meta']['last_page'] ?? 0);
                if ($lastPage < $page || $lastPage > 1000) {
                    throw new \RuntimeException('Paginação inválida do provedor.');
                }
                $page++;
            } while ($page <= $lastPage);

            $responseTime = (int) round((hrtime(true) - $started) / 1_000_000);
            $fetchedAt = now()->utc()->toIso8601String();
            Cache::put($cacheKey, ['rows' => $rows, 'fetched_at' => $fetchedAt, 'response_time_ms' => $responseTime], now()->addDay());

            return ['rows' => $rows, 'source' => ['product' => $provider['name'], 'status' => 'available', 'response_time_ms' => $responseTime, 'last_success_at' => $fetchedAt, 'checked_at' => $checkedAt]];
        } catch (Throwable) {
            $previous = Cache::get($cacheKey);
            $lastRows = is_array($previous['rows'] ?? null) ? $previous['rows'] : [];

            return [
                'rows' => array_map(fn (array $tenant): array => [...$tenant, 'status' => 'unavailable'], $lastRows),
                'source' => ['product' => $provider['name'], 'status' => 'unavailable', 'response_time_ms' => $previous['response_time_ms'] ?? null, 'last_success_at' => $previous['fetched_at'] ?? null, 'checked_at' => $checkedAt],
            ];
        }
    }

    /** @return array<string, mixed> */
    public function product(MonitorProduct $product): array
    {
        $product->load(['samples' => fn ($query) => $query->latest('recorded_at')->limit(12), 'tenants.events' => fn ($query) => $query->latest('occurred_at')->limit(8)]);

        return ['product' => $product, 'latestSample' => $product->samples->first(), 'events' => $product->events()->latest('occurred_at')->limit(12)->get()];
    }

    public function recordSample(MonitorProduct $product): MonitorSample
    {
        $sample = $product->samples()->create([
            'health' => 'healthy', 'response_time_ms' => fake()->numberBetween(85, 220), 'error_count' => 0,
            'queue_size' => fake()->numberBetween(0, 4), 'scheduler_healthy' => true, 'cpu_percent' => fake()->numberBetween(22, 48),
            'ram_percent' => fake()->numberBetween(38, 61), 'disk_total_mb' => 81920, 'disk_free_mb' => fake()->numberBetween(38100, 42800),
            'database_size_mb' => fake()->numberBetween(180, 1200), 'recorded_at' => now(),
        ]);
        $this->event($product, null, 'sample_received', 'Nova amostra de telemetria recebida.');

        return $sample;
    }

    public function blockedAttempt(MonitorProduct $product): void
    {
        $tenant = $product->tenants()->whereNotNull('connection_limit')->orderByDesc('active_connections')->firstOrFail();
        $tenant->update(['active_connections' => $tenant->connection_limit]);
        $tenant->increment('blocked_attempts');
        $this->event($product, $tenant, 'connection_blocked', 'Tentativa de conexão bloqueada: limite atingido.');
    }

    public function connectSession(MonitorProduct $product): void
    {
        $tenant = $product->tenants()->whereNotNull('connection_limit')->orderByDesc('active_connections')->firstOrFail();
        $connections = min($tenant->connection_limit, $tenant->active_connections + 1);
        $tenant->update(['active_connections' => $connections, 'peak_connections' => max($tenant->peak_connections, $connections)]);
        $this->event($product, $tenant, 'session_connected', 'Sessão simulada conectada.');
    }

    public function releaseConnection(MonitorProduct $product): void
    {
        $tenant = $product->tenants()->whereNotNull('connection_limit')->orderByDesc('active_connections')->firstOrFail();
        $tenant->update(['active_connections' => max(0, $tenant->active_connections - 1)]);
        $this->event($product, $tenant, 'connection_released', 'Vaga liberada; alerta de limite encerrado.');
    }

    private function event(MonitorProduct $product, ?MonitorTenant $tenant, string $type, string $message): void
    {
        MonitorEvent::query()->create(['monitor_product_id' => $product->id, 'monitor_tenant_id' => $tenant?->id, 'type' => $type, 'message' => $message, 'occurred_at' => now()]);
    }
}
