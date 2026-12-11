import {
    AlertOctagon,
    AlertTriangle,
    CheckCircle2,
    CircleDashed,
    CircleHelp,
    Clock,
} from 'lucide-react';
import { cn } from '@/lib/utils';

export type ServiceStatus =
    | 'up'
    | 'degraded'
    | 'down'
    | 'unknown'
    | 'not_configured';
export type Severity = 'critical' | 'warning';

export const serviceStatus: Record<
    ServiceStatus,
    { label: string; dot: string; text: string; icon: typeof CheckCircle2 }
> = {
    up: {
        label: 'Operacional',
        dot: 'bg-emerald-500',
        text: 'text-emerald-700 dark:text-emerald-400',
        icon: CheckCircle2,
    },
    degraded: {
        label: 'Lento',
        dot: 'bg-amber-500',
        text: 'text-amber-700 dark:text-amber-400',
        icon: Clock,
    },
    down: {
        label: 'Fora do ar',
        dot: 'bg-red-500',
        text: 'text-red-700 dark:text-red-400',
        icon: AlertOctagon,
    },
    unknown: {
        label: 'Aguardando coleta',
        dot: 'bg-slate-400',
        text: 'text-muted-foreground',
        icon: CircleHelp,
    },
    not_configured: {
        label: 'Sem integração',
        dot: 'bg-slate-300 dark:bg-slate-600',
        text: 'text-muted-foreground',
        icon: CircleDashed,
    },
};

export function StatusLabel({
    status,
    className,
}: {
    status: ServiceStatus;
    className?: string;
}) {
    const meta = serviceStatus[status];
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 text-sm font-medium',
                meta.text,
                className,
            )}
        >
            <span className="relative flex size-2.5">
                {status === 'down' && (
                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-red-400 opacity-60" />
                )}
                <span
                    className={cn(
                        'relative inline-flex size-2.5 rounded-full',
                        meta.dot,
                    )}
                />
            </span>
            {meta.label}
        </span>
    );
}

export const severityMeta: Record<
    Severity,
    { label: string; icon: typeof AlertOctagon; badge: string; border: string }
> = {
    critical: {
        label: 'Crítico',
        icon: AlertOctagon,
        badge: 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950 dark:text-red-300 dark:border-red-900',
        border: 'border-l-red-500',
    },
    warning: {
        label: 'Aviso',
        icon: AlertTriangle,
        badge: 'bg-amber-100 text-amber-900 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-900',
        border: 'border-l-amber-500',
    },
};

export function SeverityBadge({ severity }: { severity: Severity }) {
    const meta = severityMeta[severity];
    const Icon = meta.icon;
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-md border px-1.5 py-0.5 text-xs font-medium',
                meta.badge,
            )}
        >
            <Icon className="size-3" />
            {meta.label}
        </span>
    );
}

export const categoryLabel: Record<string, string> = {
    disponibilidade: 'Disponibilidade',
    desempenho: 'Desempenho',
    whatsapp: 'WhatsApp',
    servidor: 'Servidor',
    certificado: 'Certificado TLS',
    container: 'Container',
};
