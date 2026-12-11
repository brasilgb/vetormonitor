<?php

namespace App\Http\Controllers;

use App\Http\Requests\SimulateTelemetryRequest;
use App\Models\MonitorProduct;
use App\Models\MonitorTenant;
use App\Services\MonitorMetricsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MonitorController extends Controller
{
    public function __construct(private MonitorMetricsService $metrics) {}

    public function overview(): Response
    {
        return Inertia::render('monitor/overview', $this->metrics->dashboard());
    }

    public function products(): Response
    {
        if (config('monitor.mode') !== 'simulator' || ! app()->environment(['local', 'testing'])) {
            return Inertia::render('monitor/products', [
                'products' => $this->metrics->liveProducts(),
                'fetchedAt' => now()->utc()->toIso8601String(),
                'pollSeconds' => (int) config('monitor.poll_seconds'),
            ]);
        }

        return Inertia::render('monitor/overview', ['products' => $this->metrics->products(), 'showAllProducts' => true]);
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
        abort_unless(config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']), 404);

        return Inertia::render('monitor/infrastructure', ['products' => $this->metrics->products()]);
    }

    public function alerts(): Response
    {
        abort_unless(config('monitor.mode') === 'simulator' && app()->environment(['local', 'testing']), 404);

        return Inertia::render('monitor/alerts', ['events' => MonitorTenant::query()
            ->with(['product', 'events' => fn ($query) => $query->where('type', 'connection_blocked')->latest('occurred_at')->limit(1)])
            ->whereNotNull('connection_limit')->whereColumn('active_connections', '>=', 'connection_limit')->where('blocked_attempts', '>', 0)->get()]);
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
