import { Head, Link } from '@inertiajs/react';
import {
    AlertOctagon,
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    HardDrive,
    Lock,
    MessageCircle,
} from 'lucide-react';
import { MonitorShell } from '@/components/monitor-shell';
import { type Bar, Meter, UptimeBars } from '@/components/monitor/charts';
import { formatMs, formatUptime } from '@/components/monitor/format';
import { type Alert, AlertItem } from '@/components/monitor/alert-item';
import { type ServiceStatus, StatusLabel } from '@/components/monitor/status';
import { cn } from '@/lib/utils';

type Service = {
    slug: string;
    name: string;
    kind: 'whatsapp' | 'health';
    status: ServiceStatus;
    response_ms: number | null;
    last_check_at: string | null;
    uptime_24h: number | null;
    uptime_7d: number | null;
    p95_24h: number | null;
    bars: Bar[];
    whatsapp: { tenants: number; active_connections: number } | null;
};

type Tenant = {
    id: string;
    name: string;
    product: { name: string };
    active_connections: number;
    connection_limit: number | null;
    blocked_attempts: number;
    status: string;
};
type Host = {
    cpu_pct: number | null;
    load1: number | null;
    cpu_count: number | null;
    mem_used_pct: number | null;
    mem_total_mb: number | null;
    disk_used_pct: number | null;
    disk_total_gb: number | null;
    recorded_at: string;
} | null;
type Certificate = {
    domain: string;
    days_left: number | null;
    ok: boolean;
} | null;
type Thresholds = {
    disk_warning: number;
    disk_critical: number;
    memory_warning: number;
    load_per_cpu_warning: number;
    cert_warning_days: number;
    cert_critical_days: number;
};

type Props = {
    collector: { last_run_at: string | null; stale: boolean };
    services: Service[];
    alerts: Alert[];
    whatsapp: {
        tenants: number;
        active_connections: number;
        attention: Tenant[];
        attention_total: number;
    };
    host: Host;
    certificates: { total: number; next: Certificate; failing: number };
    containers: {
        enabled: boolean;
        ok: boolean;
        total: number;
        running: number;
        problems: {
            id: string;
            service: string;
            project: string;
            problem: string;
        }[];
    };
    thresholds: Thresholds;
    pollSeconds: number;
};

function StatusHero({
    services,
    alerts,
}: {
    services: Service[];
    alerts: Alert[];
}) {
    const monitored = services.filter((s) => s.status !== 'not_configured');
    const down = monitored.filter((s) => s.status === 'down');
    const critical = alerts.filter((a) => a.severity === 'critical').length;
    const tone =
        down.length || critical
            ? 'critical'
            : alerts.length || monitored.some((s) => s.status === 'degraded')
              ? 'warning'
              : 'ok';
    const Icon =
        tone === 'critical'
            ? AlertOctagon
            : tone === 'warning'
              ? AlertTriangle
              : CheckCircle2;
    const title =
        tone === 'critical'
            ? down.length
                ? `${down.map((s) => s.name).join(', ')} fora do ar`
                : `${critical} problema${critical > 1 ? 's' : ''} crítico${critical > 1 ? 's' : ''}`
            : tone === 'warning'
              ? `${alerts.length || 'Há'} ${alerts.length === 1 ? 'ponto' : 'pontos'} de atenção`
              : 'Tudo operacional';
    const up = monitored.filter(
        (s) => s.status === 'up' || s.status === 'degraded',
    ).length;

    return (
        <section
            className={cn(
                'flex flex-col gap-3 rounded-xl border p-5 sm:flex-row sm:items-center sm:justify-between',
                tone === 'critical' &&
                    'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/30',
                tone === 'warning' &&
                    'border-amber-300 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30',
                tone === 'ok' &&
                    'border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/30',
            )}
        >
            <div className="flex items-center gap-3">
                <Icon
                    className={cn(
                        'size-8 shrink-0',
                        tone === 'critical'
                            ? 'text-red-600'
                            : tone === 'warning'
                              ? 'text-amber-600'
                              : 'text-emerald-600',
                    )}
                />
                <div>
                    <p className="text-lg font-semibold">{title}</p>
                    <p className="text-sm text-muted-foreground">
                        {up} de {monitored.length} produtos respondendo ·{' '}
                        {alerts.length === 0
                            ? 'nenhum alerta ativo'
                            : `${alerts.length} alerta${alerts.length > 1 ? 's' : ''} ativo${alerts.length > 1 ? 's' : ''}`}
                    </p>
                </div>
            </div>
            {alerts.length > 0 && (
                <Link
                    href="/monitor/alerts"
                    className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                >
                    Ver alertas <ArrowRight className="size-4" />
                </Link>
            )}
        </section>
    );
}

function ServiceRow({ service }: { service: Service }) {
    const idle = service.status === 'not_configured';
    return (
        <li className="grid gap-3 px-5 py-4 md:grid-cols-[minmax(0,11rem)_minmax(0,1fr)_7.5rem] md:items-center md:gap-6">
            <div className="min-w-0">
                <p className="truncate font-medium">{service.name}</p>
                <StatusLabel status={service.status} className="text-xs" />
            </div>
            <div className={cn(idle && 'opacity-40')}>
                <UptimeBars bars={service.bars} label={service.name} />
            </div>
            <dl className="grid grid-cols-3 gap-2 text-sm md:grid-cols-1 md:gap-0.5 md:text-right">
                <div>
                    <dt className="sr-only">Disponibilidade 24 h</dt>
                    <dd className="font-semibold tabular-nums">
                        {formatUptime(service.uptime_24h)}
                    </dd>
                    <dd className="text-[11px] text-muted-foreground">
                        uptime 24 h
                    </dd>
                </div>
                <div className="md:mt-1">
                    <dt className="sr-only">Tempo de resposta</dt>
                    <dd className="tabular-nums">
                        {formatMs(service.response_ms)}
                    </dd>
                    <dd className="text-[11px] text-muted-foreground">
                        p95 {formatMs(service.p95_24h)}
                    </dd>
                </div>
            </dl>
        </li>
    );
}

function Tile({
    title,
    icon: Icon,
    href,
    children,
}: {
    title: string;
    icon: typeof HardDrive;
    href: string;
    children: React.ReactNode;
}) {
    return (
        <section className="flex flex-col rounded-xl border p-5">
            <div className="mb-4 flex items-center justify-between">
                <h2 className="flex items-center gap-2 text-sm font-semibold">
                    <Icon className="size-4 text-muted-foreground" /> {title}
                </h2>
                <Link
                    href={href}
                    className="text-xs text-primary hover:underline"
                >
                    Detalhes
                </Link>
            </div>
            <div className="flex-1">{children}</div>
        </section>
    );
}

function MeterRow({
    label,
    value,
    detail,
    warning,
    critical,
}: {
    label: string;
    value: number | null;
    detail?: string;
    warning: number;
    critical?: number;
}) {
    return (
        <div>
            <div className="mb-1 flex justify-between text-sm">
                <span>{label}</span>
                <span className="tabular-nums">
                    <b>{value === null ? '—' : `${Math.round(value)}%`}</b>
                    {detail && (
                        <span className="text-muted-foreground"> {detail}</span>
                    )}
                </span>
            </div>
            <Meter
                value={value}
                warning={warning}
                critical={critical}
                label={label}
            />
        </div>
    );
}

export default function Overview({
    collector,
    services,
    alerts,
    whatsapp,
    host,
    certificates,
    containers,
    thresholds,
    pollSeconds,
}: Props) {
    const cpuWarning =
        thresholds.load_per_cpu_warning * 100 > 100
            ? 90
            : thresholds.load_per_cpu_warning * 100;
    const next = certificates.next;

    return (
        <>
            <Head title="Visão geral" />
            <MonitorShell
                title="Visão geral"
                description="Saúde dos produtos, do servidor e o que precisa de ação agora."
                pollSeconds={pollSeconds}
                collector={collector}
            >
                <StatusHero services={services} alerts={alerts} />

                <div className="grid gap-6 lg:grid-cols-3">
                    <section className="overflow-hidden rounded-xl border lg:col-span-2">
                        <div className="flex items-center justify-between border-b px-5 py-3">
                            <h2 className="font-semibold">Produtos</h2>
                            <div
                                className="flex items-center gap-3 text-[11px] text-muted-foreground"
                                aria-hidden
                            >
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-[2px] bg-emerald-500" />
                                    ok
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-[2px] bg-amber-500" />
                                    falha parcial
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-[2px] bg-red-500" />
                                    fora
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-[2px] bg-muted" />
                                    sem dado
                                </span>
                            </div>
                        </div>
                        <ul className="divide-y">
                            {services.map((service) => (
                                <ServiceRow
                                    key={service.slug}
                                    service={service}
                                />
                            ))}
                        </ul>
                    </section>

                    <section className="flex flex-col rounded-xl border">
                        <div className="flex items-center justify-between border-b px-5 py-3">
                            <h2 className="font-semibold">Alertas ativos</h2>
                            <Link
                                href="/monitor/alerts"
                                className="text-xs text-primary hover:underline"
                            >
                                Histórico
                            </Link>
                        </div>
                        {alerts.length === 0 ? (
                            <div className="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center">
                                <CheckCircle2 className="size-8 text-emerald-600" />
                                <p className="font-medium">Nada exige ação</p>
                                <p className="text-xs text-muted-foreground">
                                    Quedas, lentidão, disco, memória,
                                    certificados e limites do WhatsApp são
                                    verificados a cada minuto.
                                </p>
                            </div>
                        ) : (
                            <div className="flex flex-col gap-1 p-2">
                                {alerts.slice(0, 6).map((alert) => (
                                    <AlertItem
                                        key={alert.id}
                                        alert={alert}
                                        compact
                                    />
                                ))}
                                {alerts.length > 6 && (
                                    <Link
                                        href="/monitor/alerts"
                                        className="p-2 text-center text-xs text-primary hover:underline"
                                    >
                                        + {alerts.length - 6} alertas
                                    </Link>
                                )}
                            </div>
                        )}
                    </section>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <Tile
                        title="Servidor"
                        icon={HardDrive}
                        href="/monitor/infrastructure"
                    >
                        {host ? (
                            <div className="space-y-3">
                                <MeterRow
                                    label="CPU"
                                    value={host.cpu_pct}
                                    detail={
                                        host.load1 !== null
                                            ? `load ${host.load1.toFixed(2)}`
                                            : undefined
                                    }
                                    warning={cpuWarning}
                                />
                                <MeterRow
                                    label="Memória"
                                    value={host.mem_used_pct}
                                    detail={
                                        host.mem_total_mb
                                            ? `de ${Math.round(host.mem_total_mb / 1024)} GB`
                                            : undefined
                                    }
                                    warning={thresholds.memory_warning}
                                />
                                <MeterRow
                                    label="Disco"
                                    value={host.disk_used_pct}
                                    detail={
                                        host.disk_total_gb
                                            ? `de ${Math.round(host.disk_total_gb)} GB`
                                            : undefined
                                    }
                                    warning={thresholds.disk_warning}
                                    critical={thresholds.disk_critical}
                                />
                                {containers.enabled && containers.total > 0 && (
                                    <Link
                                        href="/monitor/infrastructure#containers"
                                        className="flex items-center justify-between border-t pt-3 text-sm hover:underline"
                                    >
                                        <span>Containers</span>
                                        <span
                                            className={cn(
                                                'tabular-nums',
                                                containers.problems.length > 0
                                                    ? 'font-semibold text-red-600'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {containers.running}/
                                            {containers.total} rodando
                                            {containers.problems.length > 0 &&
                                                ` · ${containers.problems.map((c) => c.service).join(', ')}`}
                                        </span>
                                    </Link>
                                )}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Aguardando a primeira coleta.
                            </p>
                        )}
                    </Tile>

                    <Tile
                        title="Certificados HTTPS"
                        icon={Lock}
                        href="/monitor/infrastructure#certificados"
                    >
                        {certificates.total === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Nenhum domínio configurado em
                                A1_MONITOR_TLS_DOMAINS.
                            </p>
                        ) : (
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    Próximo vencimento
                                </p>
                                <p
                                    className={cn(
                                        'text-3xl font-semibold tabular-nums',
                                        next &&
                                            next.days_left !== null &&
                                            next.days_left <
                                                thresholds.cert_warning_days &&
                                            'text-amber-600',
                                        next &&
                                            next.days_left !== null &&
                                            next.days_left <
                                                thresholds.cert_critical_days &&
                                            'text-red-600',
                                    )}
                                >
                                    {next?.days_left ?? '—'}{' '}
                                    <span className="text-base font-normal text-muted-foreground">
                                        dias
                                    </span>
                                </p>
                                <p className="truncate text-sm">
                                    {next?.domain}
                                </p>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {certificates.failing > 0 ? (
                                        <span className="font-medium text-red-600">
                                            {certificates.failing} domínio(s)
                                            com problema ·{' '}
                                        </span>
                                    ) : null}
                                    {certificates.total} domínios verificados no
                                    nginx
                                </p>
                            </div>
                        )}
                    </Tile>

                    <Tile
                        title="WhatsApp"
                        icon={MessageCircle}
                        href="/monitor/products#whatsapp"
                    >
                        <p className="text-sm text-muted-foreground">
                            <b className="text-2xl font-semibold text-foreground tabular-nums">
                                {whatsapp.active_connections}
                            </b>{' '}
                            conexões ativas em {whatsapp.tenants} clientes
                        </p>
                        {whatsapp.attention_total === 0 ? (
                            <p className="mt-3 flex items-center gap-1.5 text-sm text-emerald-700 dark:text-emerald-400">
                                <CheckCircle2 className="size-4" /> Nenhum
                                cliente no limite
                            </p>
                        ) : (
                            <ul className="mt-3 space-y-1.5 text-sm">
                                {whatsapp.attention.map((tenant) => (
                                    <li
                                        key={tenant.id}
                                        className="flex items-center justify-between gap-2"
                                    >
                                        <span className="min-w-0 truncate">
                                            {tenant.name}{' '}
                                            <span className="text-xs text-muted-foreground">
                                                · {tenant.product.name}
                                            </span>
                                        </span>
                                        <span
                                            className={cn(
                                                'shrink-0 text-xs font-medium tabular-nums',
                                                tenant.status === 'blocked'
                                                    ? 'text-red-600'
                                                    : 'text-amber-600',
                                            )}
                                        >
                                            {tenant.active_connections}/
                                            {tenant.connection_limit}{' '}
                                            {tenant.status === 'blocked'
                                                ? '· recusando'
                                                : '· no limite'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Tile>
                </div>
            </MonitorShell>
        </>
    );
}
