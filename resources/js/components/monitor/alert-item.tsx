import { Link } from '@inertiajs/react';
import { formatDuration, formatRelative } from '@/components/monitor/format';
import {
    type Severity,
    SeverityBadge,
    severityMeta,
} from '@/components/monitor/status';
import { cn } from '@/lib/utils';

export type Alert = {
    id: number;
    severity: Severity;
    category: string;
    title: string;
    detail: string | null;
    link: string | null;
    opened_at: string;
    resolved_at: string | null;
    duration_seconds: number;
};

export function AlertItem({
    alert,
    compact = false,
}: {
    alert: Alert;
    compact?: boolean;
}) {
    const Icon = severityMeta[alert.severity].icon;
    const body = (
        <div
            className={cn(
                'flex gap-3 border-l-4 py-3 pr-3 pl-3',
                severityMeta[alert.severity].border,
            )}
        >
            <Icon
                className={cn(
                    'mt-0.5 size-4 shrink-0',
                    alert.severity === 'critical'
                        ? 'text-red-600'
                        : 'text-amber-600',
                )}
            />
            <div className="min-w-0 flex-1">
                <p className="text-sm font-medium">{alert.title}</p>
                {alert.detail && (
                    <p
                        className={cn(
                            'text-xs text-muted-foreground',
                            compact && 'line-clamp-2',
                        )}
                    >
                        {alert.detail}
                    </p>
                )}
                <p className="mt-1 text-[11px] text-muted-foreground">
                    <SeverityBadge severity={alert.severity} />{' '}
                    <span className="ml-1">
                        aberto {formatRelative(alert.opened_at)} · há{' '}
                        {formatDuration(alert.duration_seconds)}
                    </span>
                </p>
            </div>
        </div>
    );
    return alert.link ? (
        <Link
            href={alert.link}
            className="block rounded-md transition-colors hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            {body}
        </Link>
    ) : (
        body
    );
}
