import { Head } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { useMemo, useState } from 'react';
import { MonitorShell } from '@/components/monitor-shell';
import { type Bar, UptimeBars } from '@/components/monitor/charts';
import {
    formatDateTime,
    formatMs,
    formatUptime,
} from '@/components/monitor/format';
import { type ServiceStatus, StatusLabel } from '@/components/monitor/status';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type TenantStatus = 'normal' | 'limit' | 'blocked' | 'stale' | 'unavailable';
type Tenant = {
    id: string;
    name: string;
    product: { name: string; slug: string };
    active_connections: number;
    connection_limit: number | null;
    blocked_attempts: number;
    status: TenantStatus;
    last_updated_at: string;
};
type Product = {
    slug: string;
    product: string;
    kind: 'whatsapp' | 'health';
    status: 'available' | 'unavailable' | 'not_configured';
    response_time_ms: number | null;
    last_success_at: string | null;
    checked_at: string;
    whatsapp: {
        tenants: number;
        active_connections: number;
        at_limit: number;
        blocked_attempts: number;
    } | null;
    tenants: Tenant[];
};
type History = Record<
    string,
    {
        uptime_24h: number | null;
        uptime_7d: number | null;
        p95_24h: number | null;
        bars: Bar[];
    }
>;

const tenantLabel: Record<TenantStatus, string> = {
    normal: 'Normal',
    limit: 'No limite',
    blocked: 'Recusando conexões',
    stale: 'Dados desatualizados',
    unavailable: 'Produto sem resposta',
};
const tenantTone: Record<TenantStatus, string> = {
    normal: 'text-emerald-700 dark:text-emerald-400',
    limit: 'text-amber-700 dark:text-amber-400',
    blocked: 'text-red-700 dark:text-red-400 font-medium',
    stale: 'text-muted-foreground',
    unavailable: 'text-muted-foreground',
};

function statusOf(product: Product, slowMs = 2000): ServiceStatus {
    if (product.status === 'not_configured') return 'not_configured';
    if (product.status === 'unavailable') return 'down';
    return product.response_time_ms !== null &&
        product.response_time_ms > slowMs
        ? 'degraded'
        : 'up';
}

export default function Products({
    products,
    history,
    fetchedAt,
    pollSeconds,
}: {
    products: Product[];
    history: History;
    fetchedAt: string | null;
    pollSeconds: number;
}) {
    const [filter, setFilter] = useState<'attention' | 'all'>('attention');
    const tenants = useMemo(
        () => products.flatMap((p) => p.tenants ?? []),
        [products],
    );
    const attention = tenants.filter(
        (t) => t.status === 'blocked' || t.status === 'limit',
    );
    const rows = filter === 'attention' ? attention : tenants;

    return (
        <>
            <Head title="Produtos" />
            <MonitorShell
                title="Produtos"
                description="Verificação ao vivo de cada produto, histórico de 24 h e uso das conexões WhatsApp por cliente."
                pollSeconds={pollSeconds}
                updatedAt={fetchedAt}
            >
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {products.map((item) => {
                        const status = statusOf(item);
                        const h = history?.[item.slug];
                        return (
                            <article
                                key={item.slug}
                                data-product={item.slug}
                                className={cn(
                                    'flex flex-col gap-4 rounded-xl border p-5',
                                    status === 'down' &&
                                        'border-red-300 dark:border-red-900',
                                )}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 className="text-lg font-semibold">
                                            {item.product}
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            {item.kind === 'whatsapp'
                                                ? 'API interna de conexões WhatsApp'
                                                : 'Health check da aplicação (/up)'}
                                        </p>
                                    </div>
                                    <StatusLabel status={status} />
                                </div>
                                {status === 'not_configured' ? (
                                    <p className="text-sm text-muted-foreground">
                                        Integração não configurada para este
                                        produto.
                                    </p>
                                ) : (
                                    <>
                                        {h && (
                                            <UptimeBars
                                                bars={h.bars}
                                                label={item.product}
                                            />
                                        )}
                                        <dl className="grid grid-cols-3 gap-2 text-center">
                                            {[
                                                [
                                                    'Agora',
                                                    formatMs(
                                                        item.response_time_ms,
                                                    ),
                                                ],
                                                [
                                                    'Uptime 24 h',
                                                    formatUptime(
                                                        h?.uptime_24h ?? null,
                                                    ),
                                                ],
                                                [
                                                    'Uptime 7 d',
                                                    formatUptime(
                                                        h?.uptime_7d ?? null,
                                                    ),
                                                ],
                                            ].map(([label, value]) => (
                                                <div
                                                    key={label}
                                                    className="rounded-md bg-muted/50 px-2 py-1.5"
                                                >
                                                    <dd className="font-semibold tabular-nums">
                                                        {value}
                                                    </dd>
                                                    <dt className="text-[11px] text-muted-foreground">
                                                        {label}
                                                    </dt>
                                                </div>
                                            ))}
                                        </dl>
                                        {item.whatsapp && (
                                            <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                                <MessageCircle className="size-4" />
                                                <b className="text-foreground">
                                                    {
                                                        item.whatsapp
                                                            .active_connections
                                                    }
                                                </b>{' '}
                                                conexões ·{' '}
                                                {item.whatsapp.tenants} clientes
                                                {item.whatsapp.at_limit > 0 && (
                                                    <span className="text-amber-700 dark:text-amber-400">
                                                        ·{' '}
                                                        {item.whatsapp.at_limit}{' '}
                                                        no limite
                                                    </span>
                                                )}
                                            </p>
                                        )}
                                        {status === 'down' && (
                                            <p className="text-xs text-red-700 dark:text-red-400">
                                                Falhou na verificação de{' '}
                                                {formatDateTime(
                                                    item.checked_at,
                                                )}
                                                . Última resposta boa:{' '}
                                                {formatDateTime(
                                                    item.last_success_at,
                                                )}
                                                .
                                            </p>
                                        )}
                                    </>
                                )}
                            </article>
                        );
                    })}
                </div>

                <section id="whatsapp" className="scroll-mt-6">
                    <div className="mb-3 flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
                        <div>
                            <h2 className="text-lg font-semibold">
                                Conexões WhatsApp por cliente
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Clientes no limite não conseguem conectar mais
                                um número; "recusando" significa que alguém já
                                tentou e foi barrado.
                            </p>
                        </div>
                        <div
                            className="flex gap-1.5"
                            role="group"
                            aria-label="Filtrar clientes"
                        >
                            <Button
                                size="sm"
                                variant={
                                    filter === 'attention'
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={filter === 'attention'}
                                onClick={() => setFilter('attention')}
                            >
                                Precisam de atenção ({attention.length})
                            </Button>
                            <Button
                                size="sm"
                                variant={
                                    filter === 'all' ? 'default' : 'outline'
                                }
                                aria-pressed={filter === 'all'}
                                onClick={() => setFilter('all')}
                            >
                                Todos ({tenants.length})
                            </Button>
                        </div>
                    </div>
                    {rows.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            {filter === 'attention'
                                ? 'Nenhum cliente no limite de conexões.'
                                : 'Nenhum cliente com WhatsApp nas integrações.'}
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2.5 font-medium">
                                            Cliente
                                        </th>
                                        <th className="w-56 px-4 py-2.5 font-medium">
                                            Uso
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Recusadas
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Situação
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Atualizado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((tenant) => {
                                        const ratio = tenant.connection_limit
                                            ? Math.min(
                                                  1,
                                                  tenant.active_connections /
                                                      tenant.connection_limit,
                                              )
                                            : null;
                                        return (
                                            <tr
                                                key={tenant.id}
                                                className={cn(
                                                    tenant.status ===
                                                        'blocked' &&
                                                        'bg-red-50/70 dark:bg-red-950/20',
                                                )}
                                            >
                                                <td className="px-4 py-2.5">
                                                    <p className="font-medium">
                                                        {tenant.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {tenant.product.name}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                                                            {ratio !== null && (
                                                                <div
                                                                    className={cn(
                                                                        'h-full rounded-full',
                                                                        tenant.status ===
                                                                            'blocked'
                                                                            ? 'bg-red-500'
                                                                            : ratio >=
                                                                                1
                                                                              ? 'bg-amber-500'
                                                                              : 'bg-blue-600',
                                                                    )}
                                                                    style={{
                                                                        width: `${ratio * 100}%`,
                                                                    }}
                                                                />
                                                            )}
                                                        </div>
                                                        <span className="w-14 text-right tabular-nums">
                                                            {
                                                                tenant.active_connections
                                                            }
                                                            /
                                                            {tenant.connection_limit ??
                                                                '∞'}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">
                                                    {tenant.blocked_attempts}
                                                </td>
                                                <td
                                                    className={cn(
                                                        'px-4 py-2.5',
                                                        tenantTone[
                                                            tenant.status
                                                        ],
                                                    )}
                                                >
                                                    {tenantLabel[tenant.status]}
                                                </td>
                                                <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground">
                                                    {formatDateTime(
                                                        tenant.last_updated_at,
                                                    )}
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
