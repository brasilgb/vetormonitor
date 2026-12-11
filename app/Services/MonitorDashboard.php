<?php

namespace App\Services;

use App\Models\MonitorAlert;
use App\Models\MonitorCheck;
use App\Models\MonitorHostSample;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Leitura do painel: só consulta o que o coletor gravou (banco e cache), então abre rápido e não
 * depende de nenhum produto estar no ar.
 */
class MonitorDashboard
{
    private const BUCKET_MINUTES = 30;

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $services = $this->services();
        $alerts = $this->activeAlerts();
        $tenants = $this->whatsappTenants();
        $certificates = $this->certificates();

        return [
            'collector' => $this->collector(),
            'services' => $services,
            'alerts' => $alerts,
            'whatsapp' => [
                'tenants' => $tenants->count(),
                'active_connections' => $tenants->sum('active_connections'),
                'attention' => $tenants->whereIn('status', ['blocked', 'limit'])->values()->take(8)->all(),
                'attention_total' => $tenants->whereIn('status', ['blocked', 'limit'])->count(),
            ],
            'host' => $this->latestHost(),
            'certificates' => [
                'total' => count($certificates['items']),
                'next' => collect($certificates['items'])->whereNotNull('days_left')->sortBy('days_left')->first(),
                'failing' => collect($certificates['items'])->filter(fn (array $c): bool => ! $c['ok'])->count(),
            ],
            'containers' => $this->containerSummary(),
            'thresholds' => config('monitor.thresholds'),
        ];
    }

    /** @return array<string, mixed> */
    public function infrastructure(): array
    {
        $since = now()->subDay();
        $samples = MonitorHostSample::query()->where('recorded_at', '>=', $since)->orderBy('recorded_at')->get();
        $buckets = $this->bucketStarts($since, 15);
        $grouped = $samples->groupBy(fn (MonitorHostSample $s): int => $this->bucketIndex($s->recorded_at, $since, 15));
        $series = fn (callable $value) => collect($buckets)->map(function (CarbonInterface $start, int $index) use ($grouped, $value): array {
            $points = $grouped->get($index, collect())->map($value)->filter(fn ($v) => $v !== null);

            return ['at' => $start->utc()->toIso8601String(), 'value' => $points->isEmpty() ? null : round((float) $points->max(), 1)];
        })->values()->all();

        $checks = MonitorCheck::query()->where('checked_at', '>=', $since)->where('ok', true)->whereNotNull('response_ms')->get(['target', 'response_ms', 'checked_at'])->groupBy('target');
        $latency = collect($this->productCatalog())->map(function (array $product, string $slug) use ($checks, $since): array {
            $byBucket = $checks->get($slug, collect())->groupBy(fn (MonitorCheck $c): int => $this->bucketIndex($c->checked_at, $since, self::BUCKET_MINUTES));
            $values = $checks->get($slug, collect())->pluck('response_ms');

            return [
                'slug' => $slug,
                'name' => $product['name'],
                'p50' => $this->percentile($values, 50),
                'p95' => $this->percentile($values, 95),
                'series' => collect($this->bucketStarts($since, self::BUCKET_MINUTES))->map(fn (CarbonInterface $start, int $i): array => [
                    'at' => $start->utc()->toIso8601String(),
                    'value' => $byBucket->has($i) ? (int) round($byBucket->get($i)->avg('response_ms')) : null,
                ])->values()->all(),
            ];
        })->values()->all();

        $certificates = $this->certificates();

        return [
            'collector' => $this->collector(),
            'host' => $this->latestHost(),
            'hostSeries' => [
                'cpu' => $series(fn (MonitorHostSample $s) => $s->load1 !== null && $s->cpu_count ? 100 * $s->load1 / $s->cpu_count : null),
                'memory' => $series(fn (MonitorHostSample $s) => $s->mem_used_pct),
                'disk' => $series(fn (MonitorHostSample $s) => $s->disk_used_pct),
                'db' => $series(fn (MonitorHostSample $s) => $s->db_ms),
            ],
            'latency' => $latency,
            'certificates' => [
                'checked_at' => $certificates['checked_at'],
                'items' => collect($certificates['items'])->sortBy(fn (array $c): int => $c['ok'] ? (int) ($c['days_left'] ?? -1) : -1000)->values()->all(),
            ],
            'containers' => $this->containers(),
            'thresholds' => config('monitor.thresholds'),
        ];
    }

    /** @return array<string, mixed> */
    public function alerts(): array
    {
        return [
            'collector' => $this->collector(),
            'active' => $this->activeAlerts(),
            'history' => MonitorAlert::query()->whereNotNull('resolved_at')->where('opened_at', '>=', now()->subDays(30))
                ->latest('opened_at')->limit(200)->get()->map->toPanel()->all(),
        ];
    }

    public function activeAlertCount(): int
    {
        return MonitorAlert::query()->active()->count();
    }

    /** @return array{last_run_at: ?string, stale: bool} */
    public function collector(): array
    {
        $last = Cache::get(MonitorCollector::LAST_RUN_KEY);

        return [
            'last_run_at' => $last,
            'stale' => $last === null || Carbon::parse($last)->lt(now()->subSeconds((int) config('monitor.collector.stale_after_seconds'))),
        ];
    }

    /** @return array<string, array{name: string, kind: string, configured: bool}> */
    private function productCatalog(): array
    {
        $providers = (array) config('monitor.providers');
        $health = (array) config('monitor.health_checks');

        return collect((array) config('monitor.products'))->mapWithKeys(function (string $slug) use ($providers, $health): array {
            $entry = $providers[$slug] ?? $health[$slug] ?? null;
            if ($entry === null) {
                return [];
            }
            $configured = isset($providers[$slug]) ? ! empty($entry['url']) && ! empty($entry['token']) : ! empty($entry['url']);

            return [$slug => ['name' => $entry['name'], 'kind' => isset($providers[$slug]) ? 'whatsapp' : 'health', 'configured' => $configured]];
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function services(): array
    {
        $since = now()->subDay();
        $checks24 = MonitorCheck::query()->where('checked_at', '>=', $since)->orderBy('checked_at')->get(['target', 'ok', 'response_ms', 'checked_at'])->groupBy('target');
        $week = MonitorCheck::query()->where('checked_at', '>=', now()->subDays(7))
            ->selectRaw('target, count(*) as total, sum(case when ok then 1 else 0 end) as ok_count')->groupBy('target')->get()->keyBy('target');
        $slowMs = (int) config('monitor.thresholds.slow_ms');
        $starts = $this->bucketStarts($since, self::BUCKET_MINUTES);

        return collect($this->productCatalog())->map(function (array $product, string $slug) use ($checks24, $week, $slowMs, $starts, $since): array {
            $checks = $checks24->get($slug, collect());
            $last = $checks->last();
            $byBucket = $checks->groupBy(fn (MonitorCheck $c): int => $this->bucketIndex($c->checked_at, $since, self::BUCKET_MINUTES));
            $weekRow = $week->get($slug);
            $connections = Cache::get('monitor:connections:'.$slug);

            $status = match (true) {
                ! $product['configured'] => 'not_configured',
                $last === null => 'unknown',
                ! $last->ok => 'down',
                $last->response_ms !== null && $last->response_ms > $slowMs => 'degraded',
                default => 'up',
            };

            return [
                'slug' => $slug,
                'name' => $product['name'],
                'kind' => $product['kind'],
                'status' => $status,
                'response_ms' => $last?->response_ms,
                'last_check_at' => $last?->checked_at->utc()->toIso8601String(),
                'uptime_24h' => $checks->isEmpty() ? null : round(100 * $checks->where('ok', true)->count() / $checks->count(), 2),
                'uptime_7d' => $weekRow && $weekRow->total > 0 ? round(100 * $weekRow->ok_count / $weekRow->total, 2) : null,
                'p95_24h' => $this->percentile($checks->where('ok', true)->pluck('response_ms')->filter(), 95),
                'bars' => collect($starts)->map(function (CarbonInterface $start, int $i) use ($byBucket): array {
                    $bucket = $byBucket->get($i, collect());
                    $failed = $bucket->where('ok', false)->count();

                    return [
                        'at' => $start->utc()->toIso8601String(),
                        'total' => $bucket->count(),
                        'failed' => $failed,
                        'state' => $bucket->isEmpty() ? 'none' : ($failed === 0 ? 'up' : ($failed === $bucket->count() ? 'down' : 'partial')),
                    ];
                })->values()->all(),
                'whatsapp' => $product['kind'] === 'whatsapp' && is_array($connections['rows'] ?? null) ? [
                    'tenants' => count($connections['rows']),
                    'active_connections' => array_sum(array_column($connections['rows'], 'active_connections')),
                ] : null,
            ];
        })->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function activeAlerts(): array
    {
        return MonitorAlert::query()->active()->get()
            ->sortBy([fn (MonitorAlert $a, MonitorAlert $b): int => ($a->severity === 'critical' ? 0 : 1) <=> ($b->severity === 'critical' ? 0 : 1), fn (MonitorAlert $a, MonitorAlert $b): int => $b->opened_at <=> $a->opened_at])
            ->map->toPanel()->values()->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function whatsappTenants(): Collection
    {
        return collect(array_keys((array) config('monitor.providers')))
            ->flatMap(fn (string $slug): array => (array) (Cache::get('monitor:connections:'.$slug)['rows'] ?? []))
            ->sortBy(fn (array $row): int => ['blocked' => 0, 'limit' => 1][$row['status']] ?? 2)
            ->values();
    }

    /** @return ?array<string, mixed> */
    private function latestHost(): ?array
    {
        $sample = MonitorHostSample::query()->latest('recorded_at')->latest('id')->first();

        return $sample ? [...$sample->toArray(), 'recorded_at' => $sample->recorded_at->utc()->toIso8601String(),
            'cpu_pct' => $sample->load1 !== null && $sample->cpu_count ? round(100 * $sample->load1 / $sample->cpu_count, 1) : null] : null;
    }

    /**
     * Containers da última coleta, com o problema de cada um (o pior primeiro).
     *
     * @return array{enabled: bool, ok: bool, error: ?string, checked_at: ?string, items: array<int, array<string, mixed>>}
     */
    private function containers(): array
    {
        $cached = Cache::get(MonitorCollector::CONTAINERS_KEY);
        if (! is_array($cached)) {
            return ['enabled' => filled(config('monitor.containers.docker_url')), 'ok' => false, 'error' => null, 'checked_at' => null, 'items' => []];
        }

        $rank = ['stopped' => 0, 'unhealthy' => 1, 'starting' => 2, 'ok' => 3];
        $items = collect((array) $cached['items'])->map(fn (array $item): array => [...$item, 'problem' => match (true) {
            $item['state'] !== 'running' => 'stopped',
            $item['health'] === 'unhealthy' => 'unhealthy',
            $item['health'] === 'starting' => 'starting',
            default => 'ok',
        }])->sortBy(fn (array $item): string => $rank[$item['problem']].$item['project'].$item['service'])->values()->all();

        return ['enabled' => true, 'ok' => (bool) $cached['ok'], 'error' => $cached['error'] ?? null, 'checked_at' => $cached['checked_at'] ?? null, 'items' => $items];
    }

    /** @return array{enabled: bool, ok: bool, total: int, running: int, problems: array<int, array<string, mixed>>} */
    private function containerSummary(): array
    {
        $data = $this->containers();
        $items = collect($data['items']);

        return [
            'enabled' => $data['enabled'],
            'ok' => $data['ok'],
            'total' => $items->count(),
            'running' => $items->where('state', 'running')->count(),
            'problems' => $items->whereIn('problem', ['stopped', 'unhealthy'])->values()->take(5)->all(),
        ];
    }

    /** @return array{checked_at: ?string, items: array<int, array<string, mixed>>} */
    private function certificates(): array
    {
        /** @var array{checked_at: ?string, items: array<int, array<string, mixed>>}|null $cached */
        $cached = Cache::get(MonitorCollector::CERTIFICATES_KEY);

        return is_array($cached) ? $cached : ['checked_at' => null, 'items' => []];
    }

    /** @return array<int, CarbonInterface> */
    private function bucketStarts(CarbonInterface $since, int $minutes): array
    {
        $count = (int) ceil(1440 / $minutes);

        return array_map(fn (int $i): CarbonInterface => $since->copy()->addMinutes($i * $minutes), range(0, $count - 1));
    }

    private function bucketIndex(CarbonInterface $at, CarbonInterface $since, int $minutes): int
    {
        return min((int) floor($since->diffInSeconds($at, true) / ($minutes * 60)), (int) ceil(1440 / $minutes) - 1);
    }

    /** @param Collection<int, mixed> $values */
    private function percentile(Collection $values, int $percentile): ?int
    {
        $sorted = $values->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->sort()->values();
        if ($sorted->isEmpty()) {
            return null;
        }

        return $sorted[(int) min($sorted->count() - 1, ceil($percentile / 100 * $sorted->count()) - 1)];
    }
}
