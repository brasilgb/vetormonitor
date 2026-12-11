import { Head } from '@inertiajs/react';
import {
    CheckCircle2,
    Cpu,
    Database,
    HardDrive,
    Lock,
    MemoryStick,
    XCircle,
} from 'lucide-react';
import { MonitorShell } from '@/components/monitor-shell';
import { type Point, Sparkline } from '@/components/monitor/charts';
import {
    formatDateTime,
    formatDuration,
    formatMs,
    formatRelative,
} from '@/components/monitor/format';
import { cn } from '@/lib/utils';

type Host = {
    cpu_pct: number | null;
    load1: number | null;
    cpu_count: number | null;
    mem_used_pct: number | null;
    mem_total_mb: number | null;
    swap_used_pct: number | null;
    disk_used_pct: number | null;
    disk_total_gb: number | null;
    db_ms: number | null;
    uptime_seconds: number | null;
    recorded_at: string;
} | null;
type Latency = {
    slug: string;
    name: string;
    p50: number | null;
    p95: number | null;
    series: Point[];
};
type Certificate = {
    domain: string;
    ok: boolean;
    expires_at: string | null;
    days_left: number | null;
    issuer: string | null;
    error: string | null;
};
type Thresholds = {
    slow_ms: number;
    disk_warning: number;
    disk_critical: number;
    memory_warning: number;
    load_per_cpu_warning: number;
    cert_warning_days: number;
    cert_critical_days: number;
};

type Props = {
    collector: { last_run_at: string | null; stale: boolean };
    host: Host;
    hostSeries: { cpu: Point[]; memory: Point[]; disk: Point[]; db: Point[] };
    latency: Latency[];
    certificates: { checked_at: string | null; items: Certificate[] };
    thresholds: Thresholds;
    pollSeconds: number;
};

const pct = (value: number) => `${Math.round(value)}%`;

function MetricCard({
    icon: Icon,
    title,
    value,
    detail,
    tone,
    children,
}: {
    icon: typeof Cpu;
    title: string;
    value: string;
    detail?: string;
    tone: 'ok' | 'warning' | 'critical';
    children: React.ReactNode;
}) {
    return (
        <article className="rounded-xl border p-5">
            <div className="flex items-center justify-between">
                <h3 className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                    <Icon className="size-4" />
                    {title}
                </h3>
                {tone !== 'ok' && (
                    <span
                        className={cn(
                            'rounded px-1.5 py-0.5 text-[11px] font-medium',
                            tone === 'critical'
                                ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                                : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-300',
                        )}
                    >
                        {tone === 'critical' ? 'Crítico' : 'Atenção'}
                    </span>
                )}
            </div>
            <p className="mt-2 text-3xl font-semibold tabular-nums">{value}</p>
            <p className="mb-4 h-4 text-xs text-muted-foreground">{detail}</p>
            {children}
            <p className="mt-1 text-[11px] text-muted-foreground">
                pico a cada 15 min · últimas 24 h
            </p>
        </article>
    );
}

export default function Infrastructure({
    collector,
    host,
    hostSeries,
    latency,
    certificates,
    thresholds,
    pollSeconds,
}: Props) {
    const t = thresholds;
    const cpuWarning = Math.min(100, t.load_per_cpu_warning * 100);
    const toneOf = (
        value: number | null | undefined,
        warning: number,
        critical?: number,
    ) =>
        value == null
            ? 'ok'
            : critical !== undefined && value >= critical
              ? 'critical'
              : value >= warning
                ? 'warning'
                : 'ok';

    return (
        <>
            <Head title="Infraestrutura" />
            <MonitorShell
                title="Infraestrutura"
                description="A VPS que hospeda todos os produtos, o banco e os certificados HTTPS."
                pollSeconds={pollSeconds}
                collector={collector}
            >
                <section>
                    <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 className="text-lg font-semibold">Servidor</h2>
                        {host && (
                            <p className="text-xs text-muted-foreground">
                                {host.cpu_count} núcleos ·{' '}
                                {host.mem_total_mb
                                    ? `${Math.round(host.mem_total_mb / 1024)} GB RAM`
                                    : ''}{' '}
                                ·{' '}
                                {host.disk_total_gb
                                    ? `${Math.round(host.disk_total_gb)} GB disco`
                                    : ''}
                                {host.uptime_seconds
                                    ? ` · ligado há ${formatDuration(host.uptime_seconds)}`
                                    : ''}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <MetricCard
                            icon={Cpu}
                            title="CPU"
                            value={
                                host?.cpu_pct != null ? pct(host.cpu_pct) : '—'
                            }
                            detail={
                                host?.load1 != null
                                    ? `load 1 min ${host.load1.toFixed(2)}`
                                    : undefined
                            }
                            tone={toneOf(host?.cpu_pct, cpuWarning)}
                        >
                            <Sparkline
                                points={hostSeries.cpu}
                                format={pct}
                                threshold={cpuWarning}
                                max={Math.max(
                                    100,
                                    ...hostSeries.cpu.map((p) => p.value ?? 0),
                                )}
                                label="CPU"
                            />
                        </MetricCard>
                        <MetricCard
                            icon={MemoryStick}
                            title="Memória"
                            value={
                                host?.mem_used_pct != null
                                    ? pct(host.mem_used_pct)
                                    : '—'
                            }
                            detail={
                                host?.swap_used_pct != null
                                    ? `swap ${pct(host.swap_used_pct)} em uso`
                                    : 'sem swap'
                            }
                            tone={toneOf(host?.mem_used_pct, t.memory_warning)}
                        >
                            <Sparkline
                                points={hostSeries.memory}
                                format={pct}
                                threshold={t.memory_warning}
                                max={100}
                                label="Memória"
                            />
                        </MetricCard>
                        <MetricCard
                            icon={HardDrive}
                            title="Disco"
                            value={
                                host?.disk_used_pct != null
                                    ? pct(host.disk_used_pct)
                                    : '—'
                            }
                            detail={
                                host?.disk_used_pct != null &&
                                host.disk_total_gb
                                    ? `${Math.round((host.disk_total_gb * (100 - host.disk_used_pct)) / 100)} GB livres`
                                    : undefined
                            }
                            tone={toneOf(
                                host?.disk_used_pct,
                                t.disk_warning,
                                t.disk_critical,
                            )}
                        >
                            <Sparkline
                                points={hostSeries.disk}
                                format={pct}
                                threshold={t.disk_warning}
                                max={100}
                                label="Disco"
                            />
                        </MetricCard>
                        <MetricCard
                            icon={Database}
                            title="MySQL"
                            value={
                                host?.db_ms != null
                                    ? formatMs(host.db_ms)
                                    : 'sem resposta'
                            }
                            detail="latência de uma consulta simples"
                            tone={
                                host && host.db_ms == null ? 'critical' : 'ok'
                            }
                        >
                            <Sparkline
                                points={hostSeries.db}
                                format={(v) => formatMs(Math.round(v))}
                                label="Latência do MySQL"
                            />
                        </MetricCard>
                    </div>
                </section>

                <section>
                    <h2 className="text-lg font-semibold">
                        Tempo de resposta dos produtos
                    </h2>
                    <p className="mb-3 text-sm text-muted-foreground">
                        Média a cada 30 min pela rede interna. Linha tracejada:{' '}
                        {formatMs(t.slow_ms)}, a partir de onde vira alerta de
                        lentidão.
                    </p>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {latency.map((item) => (
                            <article
                                key={item.slug}
                                className="rounded-xl border p-4"
                            >
                                <div className="mb-3 flex items-baseline justify-between gap-2">
                                    <h3 className="font-medium">{item.name}</h3>
                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        mediana{' '}
                                        <b className="text-foreground">
                                            {formatMs(item.p50)}
                                        </b>{' '}
                                        · p95{' '}
                                        <b className="text-foreground">
                                            {formatMs(item.p95)}
                                        </b>
                                    </p>
                                </div>
                                <Sparkline
                                    points={item.series}
                                    format={(v) => formatMs(Math.round(v))}
                                    threshold={t.slow_ms}
                                    height={56}
                                    label={`Tempo de resposta do ${item.name}`}
                                />
                            </article>
                        ))}
                    </div>
                </section>

                <section id="certificados" className="scroll-mt-6">
                    <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <Lock className="size-4" /> Certificados HTTPS
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                O certificado que o nginx entrega de fato a cada
                                domínio. Aviso com menos de{' '}
                                {t.cert_warning_days} dias.
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {certificates.checked_at
                                ? `verificado ${formatRelative(certificates.checked_at)}`
                                : 'ainda não verificado'}
                        </p>
                    </div>
                    {certificates.items.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            Nenhum domínio configurado (A1_MONITOR_TLS_DOMAINS).
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[560px] text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2.5 font-medium">
                                            Domínio
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Situação
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Dias restantes
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Expira em
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Emissor
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {certificates.items.map((cert) => {
                                        const tone =
                                            !cert.ok ||
                                            cert.days_left === null ||
                                            cert.days_left <
                                                t.cert_critical_days
                                                ? 'critical'
                                                : cert.days_left <
                                                    t.cert_warning_days
                                                  ? 'warning'
                                                  : 'ok';
                                        return (
                                            <tr key={cert.domain}>
                                                <td className="px-4 py-2.5 font-medium">
                                                    {cert.domain}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    {tone === 'ok' ? (
                                                        <span className="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400">
                                                            <CheckCircle2 className="size-4" />{' '}
                                                            Válido
                                                        </span>
                                                    ) : (
                                                        <span
                                                            className={cn(
                                                                'inline-flex items-center gap-1',
                                                                tone ===
                                                                    'critical'
                                                                    ? 'text-red-700 dark:text-red-400'
                                                                    : 'text-amber-700 dark:text-amber-400',
                                                            )}
                                                            title={
                                                                cert.error ??
                                                                undefined
                                                            }
                                                        >
                                                            <XCircle className="size-4" />{' '}
                                                            {cert.error ??
                                                                'Renovar'}
                                                        </span>
                                                    )}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-4 py-2.5 text-right font-semibold tabular-nums',
                                                        tone === 'critical' &&
                                                            'text-red-600',
                                                        tone === 'warning' &&
                                                            'text-amber-600',
                                                    )}
                                                >
                                                    {cert.days_left ?? '—'}
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">
                                                    {formatDateTime(
                                                        cert.expires_at,
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">
                                                    {cert.issuer ?? '—'}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </MonitorShell>
        </>
    );
}
