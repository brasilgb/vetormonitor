import { Head } from '@inertiajs/react';
import { CheckCircle2, History } from 'lucide-react';
import { useMemo, useState } from 'react';
import { MonitorShell } from '@/components/monitor-shell';
import { type Alert, AlertItem } from '@/components/monitor/alert-item';
import { formatDateTime, formatDuration } from '@/components/monitor/format';
import { SeverityBadge, categoryLabel } from '@/components/monitor/status';
import { Button } from '@/components/ui/button';

type Props = {
    collector: { last_run_at: string | null; stale: boolean };
    active: Alert[];
    history: Alert[];
    pollSeconds: number;
};

export default function Alerts({
    collector,
    active,
    history,
    pollSeconds,
}: Props) {
    const [category, setCategory] = useState<string>('all');
    const categories = useMemo(
        () => Array.from(new Set(history.map((a) => a.category))),
        [history],
    );
    const rows = history.filter(
        (a) => category === 'all' || a.category === category,
    );

    return (
        <>
            <Head title="Alertas" />
            <MonitorShell
                title="Alertas"
                description="Abertos e resolvidos automaticamente pelo coletor a cada minuto."
                pollSeconds={pollSeconds}
                collector={collector}
            >
                <section>
                    <h2 className="mb-3 text-lg font-semibold">
                        Ativos{' '}
                        {active.length > 0 && (
                            <span className="text-muted-foreground">
                                ({active.length})
                            </span>
                        )}
                    </h2>
                    {active.length === 0 ? (
                        <div className="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <CheckCircle2 className="size-6 text-emerald-600" />
                            <div>
                                <p className="font-medium">
                                    Nenhum alerta ativo
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Quando algo sair do normal, aparece aqui com
                                    o que fazer.
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="divide-y overflow-hidden rounded-xl border">
                            {active.map((alert) => (
                                <AlertItem key={alert.id} alert={alert} />
                            ))}
                        </div>
                    )}
                </section>

                <section>
                    <div className="mb-3 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <History className="size-4" /> Resolvidos nos
                            últimos 30 dias
                        </h2>
                        {categories.length > 1 && (
                            <div
                                className="flex flex-wrap gap-1.5"
                                role="group"
                                aria-label="Filtrar por categoria"
                            >
                                {['all', ...categories].map((value) => (
                                    <Button
                                        key={value}
                                        size="sm"
                                        variant={
                                            category === value
                                                ? 'default'
                                                : 'outline'
                                        }
                                        aria-pressed={category === value}
                                        onClick={() => setCategory(value)}
                                    >
                                        {value === 'all'
                                            ? 'Todos'
                                            : (categoryLabel[value] ?? value)}
                                    </Button>
                                ))}
                            </div>
                        )}
                    </div>
                    {rows.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            Nenhum alerta resolvido no período.
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2.5 font-medium">
                                            Início
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Alerta
                                        </th>
                                        <th className="px-4 py-2.5 font-medium">
                                            Categoria
                                        </th>
                                        <th className="px-4 py-2.5 text-right font-medium">
                                            Duração
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((alert) => (
                                        <tr key={alert.id}>
                                            <td className="px-4 py-2.5 whitespace-nowrap text-muted-foreground tabular-nums">
                                                {formatDateTime(
                                                    alert.opened_at,
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <div className="flex items-center gap-2">
                                                    <SeverityBadge
                                                        severity={
                                                            alert.severity
                                                        }
                                                    />
                                                    <span className="font-medium">
                                                        {alert.title}
                                                    </span>
                                                </div>
                                                {alert.detail && (
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {alert.detail}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-muted-foreground">
                                                {categoryLabel[
                                                    alert.category
                                                ] ?? alert.category}
                                            </td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">
                                                {formatDuration(
                                                    alert.duration_seconds,
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </MonitorShell>
        </>
    );
}
