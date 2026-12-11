<?php

namespace App\Services;

use App\Models\MonitorAlert;
use App\Models\MonitorCheck;
use App\Models\MonitorHostSample;
use App\Services\Probes\CertificateProbe;
use App\Services\Probes\ContainerProbe;
use App\Services\Probes\HostProbe;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Executado a cada minuto (monitor:collect). Grava o histórico que o painel lê e mantém os alertas:
 * uma condição presente abre (ou mantém) o alerta; ausente, resolve. O painel nunca chama as APIs
 * dos produtos para desenhar a visão geral: lê só o que está gravado aqui.
 */
class MonitorCollector
{
    public const LAST_RUN_KEY = 'monitor:collector:last_run';

    public const CERTIFICATES_KEY = 'monitor:certificates';

    public const CONTAINERS_KEY = 'monitor:containers';

    private const CONTAINER_TRACK_KEY = 'monitor:containers:track';

    public function __construct(
        private MonitorMetricsService $metrics,
        private HostProbe $host,
        private CertificateProbe $certificates,
        private ContainerProbe $containers,
    ) {}

    /** @return array{products: int, alerts_opened: int, alerts_resolved: int} */
    public function run(): array
    {
        $now = now();
        $products = $this->metrics->liveProducts();

        foreach ($products as $product) {
            if ($product['status'] === 'not_configured') {
                continue;
            }
            MonitorCheck::query()->create([
                'target' => $product['slug'],
                'ok' => $product['status'] === 'available',
                'response_ms' => $product['status'] === 'available' ? $product['response_time_ms'] : null,
                'checked_at' => $now,
            ]);
        }

        $sample = $this->host->read();
        $sample['db_ms'] = $this->databaseLatency();
        $hostSample = MonitorHostSample::query()->create([...$sample, 'recorded_at' => $now]);

        $certificates = $this->certificates();
        $containers = $this->containers->read();

        $conditions = [
            ...$this->productConditions($products),
            ...$this->hostConditions($hostSample),
            ...$this->certificateConditions($certificates['items']),
            ...$this->containerConditions($containers, $now),
        ];
        [$opened, $resolved] = $this->reconcile($conditions, $now);

        $retention = $now->copy()->subDays((int) config('monitor.collector.retention_days'));
        MonitorCheck::query()->where('checked_at', '<', $retention)->delete();
        MonitorHostSample::query()->where('recorded_at', '<', $retention)->delete();
        MonitorAlert::query()->whereNotNull('resolved_at')->where('resolved_at', '<', $now->copy()->subDays(90))->delete();

        Cache::forever(self::LAST_RUN_KEY, $now->utc()->toIso8601String());

        return ['products' => count($products), 'alerts_opened' => $opened, 'alerts_resolved' => $resolved];
    }

    private function databaseLatency(): ?int
    {
        try {
            $started = hrtime(true);
            DB::select('select 1');

            return (int) round((hrtime(true) - $started) / 1_000_000);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{checked_at: ?string, items: array<int, array<string, mixed>>} */
    public function certificates(bool $force = false): array
    {
        $cached = Cache::get(self::CERTIFICATES_KEY);
        $domains = (array) config('monitor.tls.domains');
        $fresh = is_array($cached) && isset($cached['checked_at'])
            && Carbon::parse($cached['checked_at'])->gt(now()->subMinutes((int) config('monitor.tls.check_every_minutes')))
            && array_column($cached['items'], 'domain') === $domains;

        if ($fresh && ! $force) {
            /** @var array{checked_at: ?string, items: array<int, array<string, mixed>>} $cached */
            return $cached;
        }

        $result = ['checked_at' => now()->utc()->toIso8601String(), 'items' => array_map(fn (string $domain): array => $this->certificates->check($domain), $domains)];
        Cache::forever(self::CERTIFICATES_KEY, $result);

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<string, array{severity: string, category: string, title: string, detail: string, link: ?string}>
     */
    private function productConditions(array $products): array
    {
        $conditions = [];
        $failures = (int) config('monitor.thresholds.down_after_failures');
        $slowMs = (int) config('monitor.thresholds.slow_ms');

        foreach ($products as $product) {
            $slug = $product['slug'];
            $name = $product['product'];
            if ($product['status'] === 'not_configured') {
                continue;
            }

            $recent = MonitorCheck::query()->where('target', $slug)->latest('checked_at')->latest('id')->limit(max($failures, 3))->get();
            $failedInRow = $recent->takeWhile(fn (MonitorCheck $check): bool => ! $check->ok)->count();

            if ($failedInRow >= $failures) {
                $since = $recent->take($failedInRow)->last()?->checked_at;
                $conditions["product:{$slug}:down"] = [
                    'severity' => 'critical', 'category' => 'disponibilidade', 'title' => "{$name} fora do ar",
                    'detail' => "Sem resposta da aplicação desde {$since?->timezone((string) config('monitor.display_timezone'))->format('d/m H:i')} ({$failedInRow} verificações seguidas falharam).",
                    'link' => '/monitor/products',
                ];
            } elseif ($recent->count() >= 3 && $recent->take(3)->every(fn (MonitorCheck $check): bool => $check->ok && $check->response_ms !== null && $check->response_ms > $slowMs)) {
                $conditions["product:{$slug}:slow"] = [
                    'severity' => 'warning', 'category' => 'desempenho', 'title' => "{$name} respondendo devagar",
                    'detail' => "Resposta acima de {$slowMs} ms nas últimas 3 verificações (última: {$recent->first()->response_ms} ms).",
                    'link' => '/monitor/products',
                ];
            }

            foreach ($product['tenants'] ?? [] as $tenant) {
                if ($tenant['status'] !== 'blocked') {
                    continue;
                }
                $conditions["whatsapp:{$tenant['id']}:blocked"] = [
                    'severity' => 'warning', 'category' => 'whatsapp', 'title' => "{$tenant['name']} sem vaga de conexão WhatsApp",
                    'detail' => "{$name}: {$tenant['active_connections']}/{$tenant['connection_limit']} conexões em uso e {$tenant['blocked_attempts']} tentativa(s) recusada(s). Avaliar aumento de limite.",
                    'link' => '/monitor/products#whatsapp',
                ];
            }
        }

        return $conditions;
    }

    /** @return array<string, array{severity: string, category: string, title: string, detail: string, link: ?string}> */
    private function hostConditions(MonitorHostSample $sample): array
    {
        $t = (array) config('monitor.thresholds');
        $conditions = [];

        if ($sample->disk_used_pct !== null && $sample->disk_used_pct >= $t['disk_warning']) {
            $free = $sample->disk_total_gb !== null ? round($sample->disk_total_gb * (100 - $sample->disk_used_pct) / 100) : null;
            $conditions['host:disk'] = [
                'severity' => $sample->disk_used_pct >= $t['disk_critical'] ? 'critical' : 'warning', 'category' => 'servidor',
                'title' => 'Disco da VPS quase cheio',
                'detail' => "{$sample->disk_used_pct}% em uso".($free !== null ? " ({$free} GB livres)" : '').'. Backups, logs e imagens Docker antigas são os suspeitos usuais.',
                'link' => '/monitor/infrastructure',
            ];
        }

        if ($sample->mem_used_pct !== null && $sample->mem_used_pct >= $t['memory_warning']) {
            $conditions['host:memory'] = [
                'severity' => 'warning', 'category' => 'servidor', 'title' => 'Memória da VPS no limite',
                'detail' => "{$sample->mem_used_pct}% da RAM em uso (desconsiderando cache). Risco de OOM derrubar containers.",
                'link' => '/monitor/infrastructure',
            ];
        }

        $recentLoad = MonitorHostSample::query()->where('recorded_at', '>=', now()->subMinutes(5))->get(['load1', 'cpu_count']);
        if ($recentLoad->count() >= 5 && $recentLoad->every(fn (MonitorHostSample $s): bool => $s->load1 !== null && $s->cpu_count && $s->load1 / $s->cpu_count >= $t['load_per_cpu_warning'])) {
            $conditions['host:load'] = [
                'severity' => 'warning', 'category' => 'servidor', 'title' => 'CPU da VPS sobrecarregada',
                'detail' => "Load {$sample->load1} em {$sample->cpu_count} núcleos há mais de 5 minutos.",
                'link' => '/monitor/infrastructure',
            ];
        }

        return $conditions;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, array{severity: string, category: string, title: string, detail: string, link: ?string}>
     */
    private function certificateConditions(array $items): array
    {
        $t = (array) config('monitor.thresholds');
        $conditions = [];

        foreach ($items as $item) {
            $domain = $item['domain'];
            if ($item['days_left'] === null) {
                $conditions["tls:{$domain}"] = ['severity' => 'critical', 'category' => 'certificado', 'title' => "HTTPS com falha em {$domain}", 'detail' => (string) $item['error'], 'link' => '/monitor/infrastructure#certificados'];
            } elseif ($item['days_left'] < $t['cert_warning_days'] || ! $item['ok']) {
                $conditions["tls:{$domain}"] = [
                    'severity' => $item['days_left'] < $t['cert_critical_days'] ? 'critical' : 'warning', 'category' => 'certificado',
                    'title' => $item['ok'] ? "Certificado de {$domain} vence em {$item['days_left']} dia(s)" : "Certificado errado em {$domain}",
                    'detail' => $item['ok'] ? 'A renovação automática (cron 03:00) não renovou a tempo. Conferir certbot e recarregar o nginx.' : (string) $item['error'],
                    'link' => '/monitor/infrastructure#certificados',
                ];
            }
        }

        return $conditions;
    }

    /**
     * Estado por serviço do compose, com memória entre coletas (cache): coletas seguidas sem container
     * rodando, healthcheck falhando e aumento do RestartCount (reinício automático = crash).
     *
     * @param  array{ok: bool, error: ?string, items: array<int, array<string, mixed>>}  $snapshot
     * @return array<string, array{severity: string, category: string, title: string, detail: string, link: ?string}>
     */
    private function containerConditions(array $snapshot, CarbonInterface $now): array
    {
        if ($snapshot['error'] === 'not_configured') {
            Cache::forget(self::CONTAINERS_KEY);

            return [];
        }

        $link = '/monitor/infrastructure#containers';
        if (! $snapshot['ok']) {
            $previous = Cache::get(self::CONTAINERS_KEY);
            Cache::forever(self::CONTAINERS_KEY, [...(is_array($previous) ? $previous : ['items' => []]), 'ok' => false, 'error' => $snapshot['error'], 'checked_at' => $now->utc()->toIso8601String()]);

            // Sem leitura não há como saber se os problemas acabaram: mantém os alertas de container abertos.
            $kept = MonitorAlert::query()->active()->where('key', 'like', 'container:%')->get()
                ->mapWithKeys(fn (MonitorAlert $alert): array => [$alert->key => $alert->only(['severity', 'category', 'title', 'detail', 'link'])])->all();

            return [...$kept, 'containers:access' => ['severity' => 'warning', 'category' => 'container', 'title' => 'Monitor sem acesso aos containers', 'detail' => (string) $snapshot['error'].'. Verifique o serviço a1-docker-proxy.', 'link' => $link]];
        }

        $config = (array) config('monitor.containers');
        /** @var array<string, array<string, mixed>> $track */
        $track = (array) Cache::get(self::CONTAINER_TRACK_KEY, []);
        $groups = collect($snapshot['items'])->groupBy(fn (array $item): string => $item['project'].'/'.$item['service']);
        $conditions = [];

        foreach ($groups->keys()->merge(array_keys($track))->unique() as $key) {
            $items = $groups->get($key, collect());
            $state = $track[$key] ?? ['bad' => 0, 'unhealthy' => 0, 'restarts' => [], 'last_restart_at' => null, 'last_running_at' => null];
            [$project, $service] = explode('/', (string) $key, 2);
            $running = $items->where('state', 'running');

            if ($items->isEmpty() && ($state['last_running_at'] === null || Carbon::parse($state['last_running_at'])->lt($now->copy()->subMinutes((int) $config['forget_after_minutes'])))) {
                unset($track[$key]);

                continue;
            }

            $state['bad'] = $running->isEmpty() ? $state['bad'] + 1 : 0;
            if ($running->isNotEmpty()) {
                $state['last_running_at'] = $now->utc()->toIso8601String();
            }
            $state['unhealthy'] = $running->contains('health', 'unhealthy') ? $state['unhealthy'] + 1 : 0;

            // RestartCount sobe a cada reinício pela restart policy, inclusive saídas planejadas
            // (worker com --max-time). Conta como instável quando a execução anterior foi curta ou
            // quando houve 3+ reinícios na janela. Container recriado (deploy) muda de ID e zera a conta.
            $restarts = [];
            $recent = array_values(array_filter((array) ($state['restart_times'] ?? []), fn (string $at): bool => Carbon::parse($at)->gte($now->copy()->subMinutes((int) $config['restart_window_minutes']))));
            foreach ($items as $item) {
                $before = $state['restarts'][$item['id']] ?? null;
                if (is_array($before) && $item['restart_count'] > $before['count']) {
                    $recent[] = $now->utc()->toIso8601String();
                    $ranSeconds = $before['started_at'] && $item['finished_at'] ? Carbon::parse($before['started_at'])->diffInSeconds(Carbon::parse($item['finished_at']), false) : null;
                    if (($ranSeconds !== null && $ranSeconds >= 0 && $ranSeconds < (int) $config['short_run_minutes'] * 60) || count($recent) >= 3) {
                        $state['last_restart_at'] = $now->utc()->toIso8601String();
                        $state['last_run_seconds'] = $ranSeconds;
                    }
                }
                $restarts[$item['id']] = ['count' => $item['restart_count'], 'started_at' => $item['started_at']];
            }
            $state['restart_times'] = $recent;
            $state['restarts'] = $restarts;
            $track[$key] = $state;

            $worst = $items->first(fn (array $item): bool => $item['state'] !== 'running') ?? $items->first();
            if ($state['bad'] >= (int) $config['down_after_checks']) {
                $detail = $worst === null
                    ? "{$project}: nenhum container deste serviço existe mais (removido ou falhou ao recriar)."
                    : "{$project}: estado {$worst['state']}, código de saída {$worst['exit_code']}".($worst['oom_killed'] ? ', encerrado por falta de memória (OOM)' : '').'.';
                $conditions["container:{$key}:down"] = ['severity' => 'critical', 'category' => 'container', 'title' => "Container {$service} parado", 'detail' => $detail, 'link' => $link];
            } elseif ($state['unhealthy'] >= (int) $config['down_after_checks']) {
                $conditions["container:{$key}:unhealthy"] = ['severity' => 'warning', 'category' => 'container', 'title' => "Container {$service} com healthcheck falhando", 'detail' => "{$project}: o container está rodando, mas o próprio healthcheck reporta falha.", 'link' => $link];
            }

            if ($state['last_restart_at'] !== null && Carbon::parse($state['last_restart_at'])->gte($now->copy()->subMinutes((int) $config['restart_window_minutes']))) {
                $ran = $state['last_run_seconds'] ?? null;
                $conditions["container:{$key}:restarting"] = [
                    'severity' => 'warning', 'category' => 'container', 'title' => "Container {$service} caindo e reiniciando",
                    'detail' => "{$project}: ".($ran !== null ? 'rodou só '.max(1, (int) round($ran / 60)).' min antes de sair; ' : '').count($state['restart_times'])." reinício(s) automático(s) nos últimos {$config['restart_window_minutes']} min. O Docker sobe de novo, mas algo está derrubando o processo: veja os logs do container.",
                    'link' => $link,
                ];
            }
        }

        Cache::forever(self::CONTAINER_TRACK_KEY, $track);
        Cache::forever(self::CONTAINERS_KEY, ['ok' => true, 'error' => null, 'checked_at' => $now->utc()->toIso8601String(), 'items' => $snapshot['items']]);

        return $conditions;
    }

    /**
     * @param  array<string, array{severity: string, category: string, title: string, detail: string, link: ?string}>  $conditions
     * @return array{0: int, 1: int}
     */
    private function reconcile(array $conditions, CarbonInterface $now): array
    {
        $active = MonitorAlert::query()->active()->get()->keyBy('key');
        $opened = 0;
        $resolved = 0;

        foreach ($conditions as $key => $condition) {
            $alert = $active->get($key);
            if ($alert) {
                $alert->update([...$condition, 'last_seen_at' => $now]);

                continue;
            }
            $alert = MonitorAlert::query()->create([...$condition, 'key' => $key, 'opened_at' => $now, 'last_seen_at' => $now]);
            $opened++;
            $this->notify($alert, false);
        }

        // Comparação direta: except() usa notação de ponto e confunde chaves como "tls:vetoros.com.br".
        foreach ($active->reject(fn (MonitorAlert $alert, string $key): bool => array_key_exists($key, $conditions)) as $alert) {
            $alert->update(['resolved_at' => $now]);
            $resolved++;
            $this->notify($alert, true);
        }

        return [$opened, $resolved];
    }

    private function notify(MonitorAlert $alert, bool $resolved): void
    {
        $to = config('monitor.alert_mail_to');
        if (! $to || $alert->category === 'whatsapp') {
            return;
        }

        $subject = ($resolved ? '[Resolvido] ' : ($alert->severity === 'critical' ? '[CRÍTICO] ' : '[Aviso] ')).$alert->title;
        $body = $alert->title."\n\n".$alert->detail."\n\n"
            .($resolved ? 'Resolvido após '.$alert->opened_at->diffForHumans($alert->resolved_at, CarbonInterface::DIFF_ABSOLUTE).".\n" : 'Aberto em '.$alert->opened_at->timezone((string) config('monitor.display_timezone'))->format('d/m/Y H:i').".\n")
            .rtrim((string) config('app.url'), '/').'/monitor/alerts';

        try {
            Mail::raw($body, fn ($message) => $message->to(array_map('trim', explode(',', (string) $to)))->subject($subject));
        } catch (Throwable $exception) {
            Log::warning('A1 Monitor: falha ao enviar e-mail de alerta.', ['alert' => $alert->key, 'error' => $exception->getMessage()]);
        }
    }
}
