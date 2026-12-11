<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimulateTelemetryRequest;
use App\Models\MonitorProduct;
use App\Models\MonitorTenant;
use App\Services\MonitorDashboard;
use App\Services\MonitorMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class MonitorController extends Controller
{
    public function __construct(private MonitorMetricsService $metrics, private MonitorDashboard $panel) {}

    private function simulator(): bool
    {
        return config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']);
    }

    public function overview(): Response
    {
        if ($this->simulator()) {
            return Inertia::render('monitor/simulator', $this->metrics->dashboard());
        }

        return Inertia::render('monitor/overview', [...$this->panel->overview(), 'pollSeconds' => (int) config('monitor.poll_seconds')]);
    }

    public function products(): Response
    {
        if (! $this->simulator()) {
            return Inertia::render('monitor/products', [
                'products' => $this->metrics->liveProducts(),
                'history' => collect($this->panel->services())->keyBy('slug')->map(fn (array $service): array => Arr::only($service, ['uptime_24h', 'uptime_7d', 'p95_24h', 'bars']))->all(),
                'fetchedAt' => now()->utc()->toIso8601String(),
                'pollSeconds' => (int) config('monitor.poll_seconds'),
            ]);
        }

        return Inertia::render('monitor/simulator', $this->metrics->dashboard());
    }

    public function product(MonitorProduct $product): Response
    {
        abort_unless(config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']), 404);

        return Inertia::render('monitor/product', [
            ...$this->metrics->product($product),
            'canSimulate' => app()->environment(['local', 'testing']),
        ]);
    }

    public function tenant(MonitorProduct $product, MonitorTenant $tenant): Response
    {
        abort_unless(config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']), 404);

        $tenant->load('events');

        return Inertia::render('monitor/tenant', ['product' => $product, 'tenant' => $tenant]);
    }

    public function infrastructure(): Response
    {
        return Inertia::render('monitor/infrastructure', [...$this->panel->infrastructure(), 'pollSeconds' => (int) config('monitor.poll_seconds')]);
    }

    public function alerts(): Response
    {
        return Inertia::render('monitor/alerts', [...$this->panel->alerts(), 'pollSeconds' => (int) config('monitor.poll_seconds')]);
    }

    public function simulate(SimulateTelemetryRequest $request, MonitorProduct $product): RedirectResponse
    {
        abort_unless(config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']), 404);

        match ($request->validated('action')) {
            'sample' => $this->metrics->recordSample($product),
            'pause' => $product->update(['telemetry_paused' => ! $product->telemetry_paused]),
            'connect' => $this->metrics->connectSession($product),
            'blocked' => $this->metrics->blockedAttempt($product),
            'release' => $this->metrics->releaseConnection($product),
        };

        return back();
    }
}
