import { router } from '@inertiajs/react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatRelative } from '@/components/monitor/format';
import { Button } from '@/components/ui/button';

type Collector = { last_run_at: string | null; stale: boolean };

/**
 * Moldura das telas do monitor: título, frescor dos dados, atualização manual e automática,
 * e o aviso de coletor parado (sem ele, números antigos parecem atuais).
 */
export function MonitorShell({
    title,
    description,
    children,
    poll = true,
    pollSeconds = 30,
    collector,
    updatedAt,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
    poll?: boolean;
    pollSeconds?: number;
    liveMode?: boolean;
    collector?: Collector;
    updatedAt?: string | null;
}) {
    const [, tick] = useState(0);
    const [refreshing, setRefreshing] = useState(false);

    useEffect(() => {
        if (!poll) return;
        const timer = window.setInterval(
            () => router.reload(),
            pollSeconds * 1000,
        );
        return () => window.clearInterval(timer);
    }, [poll, pollSeconds]);

    useEffect(() => {
        const timer = window.setInterval(
            () => tick((value) => value + 1),
            10_000,
        );
        return () => window.clearInterval(timer);
    }, []);

    const freshness = collector?.last_run_at ?? updatedAt ?? null;

    return (
        <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-8">
            {title && (
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    <div className="flex items-center gap-3 text-xs text-muted-foreground">
                        <span aria-live="polite">
                            {freshness
                                ? `Dados de ${formatRelative(freshness)}`
                                : 'Sem dados ainda'}{' '}
                            · atualiza a cada {pollSeconds}s
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={refreshing}
                            onClick={() =>
                                router.reload({
                                    onStart: () => setRefreshing(true),
                                    onFinish: () => setRefreshing(false),
                                })
                            }
                        >
                            <RefreshCw
                                className={refreshing ? 'animate-spin' : ''}
                            />{' '}
                            Atualizar
                        </Button>
                    </div>
                </header>
            )}
            {collector?.stale && (
                <div
                    role="alert"
                    className="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                >
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                    <div>
                        <p className="font-medium">
                            O coletor não está rodando
                        </p>
                        <p>
                            {collector.last_run_at
                                ? `A última coleta foi ${formatRelative(collector.last_run_at)}. Os números abaixo podem estar desatualizados e nenhum alerta novo será aberto.`
                                : 'Nenhuma coleta registrada ainda. O histórico e os alertas aparecem depois da primeira execução de monitor:collect.'}{' '}
                            Verifique o serviço{' '}
                            <code className="font-mono">
                                a1-monitor-scheduler
                            </code>
                            .
                        </p>
                    </div>
                </div>
            )}
            <main className="flex flex-col gap-6">{children}</main>
        </div>
    );
}
