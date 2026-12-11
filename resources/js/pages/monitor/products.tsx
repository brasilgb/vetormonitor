import { Head } from '@inertiajs/react';
import { Boxes, Clock, MessageCircle, Radio } from 'lucide-react';
import { MonitorShell } from '@/components/monitor-shell';
import { Badge } from '@/components/ui/badge';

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
};

const labels = {
    available: 'Disponível',
    unavailable: 'Indisponível',
    not_configured: 'Sem integração',
};
const colors = {
    available: 'bg-emerald-100 text-emerald-800',
    unavailable: 'bg-red-100 text-red-800',
    not_configured: 'bg-slate-100 text-slate-800',
};
const formatDate = (value: string | null) =>
    value ? new Date(value).toLocaleString('pt-BR') : 'nenhuma';

export default function Products({
    products,
    fetchedAt,
    pollSeconds,
}: {
    products: Product[];
    fetchedAt: string | null;
    pollSeconds: number;
}) {
    return (
        <>
            <Head title="Produtos" />
            <MonitorShell pollSeconds={pollSeconds} liveMode>
                <section>
                    <h1 className="text-2xl font-bold">Produtos</h1>
                    <p className="text-muted-foreground">
                        Coleta independente por produto · última consulta:{' '}
                        {formatDate(fetchedAt)}
                    </p>
                </section>
                {products.length === 0 ? (
                    <div className="mt-6 rounded-xl border border-dashed p-10 text-center text-muted-foreground">
                        Nenhum produto configurado.
                    </div>
                ) : (
                    <div className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {products.map((item) => (
                            <article
                                key={item.slug}
                                data-product={item.slug}
                                className={`rounded-xl border p-5 ${item.status === 'unavailable' ? 'border-red-300 dark:border-red-900' : ''}`}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-2">
                                        <Boxes className="size-5 text-blue-600" />
                                        <h2 className="text-lg font-semibold">
                                            {item.product}
                                        </h2>
                                    </div>
                                    <Badge
                                        variant="outline"
                                        className={colors[item.status]}
                                    >
                                        {labels[item.status]}
                                    </Badge>
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {item.kind === 'whatsapp'
                                        ? 'API interna de conexões WhatsApp'
                                        : 'Health check da aplicação'}
                                </p>
                                <dl className="mt-4 space-y-2 text-sm">
                                    <div className="flex justify-between gap-3">
                                        <dt className="flex items-center gap-1 text-muted-foreground">
                                            <Radio className="size-4" />
                                            Tempo de resposta
                                        </dt>
                                        <dd className="font-medium">
                                            {item.response_time_ms === null
                                                ? '—'
                                                : `${item.response_time_ms} ms`}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-3">
                                        <dt className="flex items-center gap-1 text-muted-foreground">
                                            <Clock className="size-4" />
                                            Última coleta
                                        </dt>
                                        <dd className="font-medium">
                                            {formatDate(item.last_success_at)}
                                        </dd>
                                    </div>
                                    {item.kind === 'whatsapp' && (
                                        <div className="border-t pt-2">
                                            <dt className="mb-1 flex items-center gap-1 text-muted-foreground">
                                                <MessageCircle className="size-4" />
                                                WhatsApp
                                            </dt>
                                            {item.whatsapp ? (
                                                <dd className="grid grid-cols-2 gap-x-3 gap-y-1">
                                                    <span>
                                                        Tenants:{' '}
                                                        <b>
                                                            {
                                                                item.whatsapp
                                                                    .tenants
                                                            }
                                                        </b>
                                                    </span>
                                                    <span>
                                                        Conexões ativas:{' '}
                                                        <b>
                                                            {
                                                                item.whatsapp
                                                                    .active_connections
                                                            }
                                                        </b>
                                                    </span>
                                                    <span>
                                                        No limite:{' '}
                                                        <b>
                                                            {
                                                                item.whatsapp
                                                                    .at_limit
                                                            }
                                                        </b>
                                                    </span>
                                                    <span>
                                                        Bloqueios:{' '}
                                                        <b>
                                                            {
                                                                item.whatsapp
                                                                    .blocked_attempts
                                                            }
                                                        </b>
                                                    </span>
                                                </dd>
                                            ) : (
                                                <dd className="text-muted-foreground">
                                                    Sem amostra.
                                                </dd>
                                            )}
                                        </div>
                                    )}
                                </dl>
                                {item.status === 'unavailable' && (
                                    <p className="mt-3 text-xs text-red-700 dark:text-red-400">
                                        Falha na verificação de{' '}
                                        {formatDate(item.checked_at)}. Exibindo
                                        a última amostra.
                                    </p>
                                )}
                            </article>
                        ))}
                    </div>
                )}
            </MonitorShell>
        </>
    );
}
