import { useRef, useState } from 'react';
import { formatTime } from '@/components/monitor/format';
import { cn } from '@/lib/utils';

export type Bar = {
    at: string;
    total: number;
    failed: number;
    state: 'up' | 'partial' | 'down' | 'none';
};

const barColor: Record<Bar['state'], string> = {
    up: 'bg-emerald-500/85 hover:bg-emerald-500',
    partial: 'bg-amber-500 hover:bg-amber-600',
    down: 'bg-red-500 hover:bg-red-600',
    none: 'bg-muted hover:bg-muted-foreground/30',
};
const barLabel: Record<Bar['state'], string> = {
    up: 'sem falhas',
    partial: 'falhas parciais',
    down: 'fora do ar',
    none: 'sem coleta',
};

/** Barra de disponibilidade das últimas 24 h em blocos de 30 min (o padrão das status pages). */
export function UptimeBars({ bars, label }: { bars: Bar[]; label: string }) {
    const [hover, setHover] = useState<number | null>(null);
    const item = hover === null ? null : bars[hover];
    return (
        <div className="relative">
            <div
                className="flex h-7 items-stretch gap-[2px]"
                role="img"
                aria-label={`${label}: disponibilidade nas últimas 24 horas`}
                onMouseLeave={() => setHover(null)}
            >
                {bars.map((bar, index) => (
                    <div
                        key={bar.at}
                        className={cn(
                            'flex-1 rounded-[2px] transition-colors',
                            barColor[bar.state],
                        )}
                        onMouseEnter={() => setHover(index)}
                    />
                ))}
            </div>
            {item && (
                <div
                    className="pointer-events-none absolute bottom-full z-10 mb-2 -translate-x-1/2 rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                    style={{ left: `${((hover! + 0.5) / bars.length) * 100}%` }}
                >
                    <p className="font-medium">
                        {formatTime(item.at)}–
                        {formatTime(
                            new Date(
                                new Date(item.at).getTime() + 30 * 60000,
                            ).toISOString(),
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {item.total === 0
                            ? 'Sem coleta'
                            : `${item.total - item.failed}/${item.total} verificações ok · ${barLabel[item.state]}`}
                    </p>
                </div>
            )}
            <div className="mt-1 flex justify-between text-[11px] text-muted-foreground">
                <span>24 h atrás</span>
                <span>agora</span>
            </div>
        </div>
    );
}

export type Point = { at: string; value: number | null };

/**
 * Série única ao longo de 24 h: linha de 2px numa só cor, limiar tracejado opcional e cursor
 * com tooltip. Valores ausentes interrompem a linha em vez de inventar dados.
 */
export function Sparkline({
    points,
    format,
    threshold,
    max,
    height = 64,
    label,
}: {
    points: Point[];
    format: (value: number) => string;
    threshold?: number;
    max?: number;
    height?: number;
    label: string;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const [hover, setHover] = useState<number | null>(null);
    const values = points
        .map((p) => p.value)
        .filter((v): v is number => v !== null);
    if (values.length === 0) {
        return (
            <div
                className="flex items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground"
                style={{ height }}
            >
                Sem histórico ainda
            </div>
        );
    }
    const top = max ?? (Math.max(...values, threshold ?? 0) * 1.15 || 1);
    const width = Math.max(points.length - 1, 1);
    const y = (value: number) => 100 - (Math.min(value, top) / top) * 100;
    const segments: string[] = [];
    let current: string[] = [];
    points.forEach((point, index) => {
        if (point.value === null) {
            if (current.length) segments.push(current.join(' '));
            current = [];
        } else current.push(`${index},${y(point.value)}`);
    });
    if (current.length) segments.push(current.join(' '));
    const active = hover !== null ? points[hover] : null;

    return (
        <div
            ref={ref}
            className="relative"
            role="img"
            aria-label={`${label}: último valor ${format(values[values.length - 1])}, máximo em 24 h ${format(Math.max(...values))}`}
            onMouseMove={(event) => {
                const box = ref.current?.getBoundingClientRect();
                if (!box) return;
                setHover(
                    Math.max(
                        0,
                        Math.min(
                            points.length - 1,
                            Math.round(
                                ((event.clientX - box.left) / box.width) *
                                    width,
                            ),
                        ),
                    ),
                );
            }}
            onMouseLeave={() => setHover(null)}
        >
            <svg
                viewBox={`0 0 ${width} 100`}
                preserveAspectRatio="none"
                className="w-full overflow-visible"
                style={{ height }}
            >
                {threshold !== undefined && threshold < top && (
                    <line
                        x1="0"
                        x2={width}
                        y1={y(threshold)}
                        y2={y(threshold)}
                        className="stroke-amber-500"
                        strokeDasharray="4 3"
                        strokeWidth="1"
                        vectorEffect="non-scaling-stroke"
                    />
                )}
                {segments.map((segment) =>
                    segment.includes(' ') ? (
                        <polyline
                            key={segment}
                            points={segment}
                            fill="none"
                            className="stroke-blue-600 dark:stroke-blue-400"
                            strokeWidth="2"
                            strokeLinejoin="round"
                            vectorEffect="non-scaling-stroke"
                        />
                    ) : (
                        <circle
                            key={segment}
                            cx={segment.split(',')[0]}
                            cy={segment.split(',')[1]}
                            r="1.5"
                            className="fill-blue-600"
                            vectorEffect="non-scaling-stroke"
                        />
                    ),
                )}
                {hover !== null && (
                    <line
                        x1={hover}
                        x2={hover}
                        y1="0"
                        y2="100"
                        className="stroke-muted-foreground/50"
                        strokeWidth="1"
                        vectorEffect="non-scaling-stroke"
                    />
                )}
            </svg>
            {active && (
                <div
                    className="pointer-events-none absolute -top-2 z-10 -translate-x-1/2 -translate-y-full rounded-md border bg-popover px-2 py-1 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                    style={{ left: `${(hover! / width) * 100}%` }}
                >
                    <span className="text-muted-foreground">
                        {formatTime(active.at)}
                    </span>{' '}
                    ·{' '}
                    <b>
                        {active.value === null
                            ? 'sem dado'
                            : format(active.value)}
                    </b>
                </div>
            )}
        </div>
    );
}

/** Medidor de utilização com faixa de aviso: cor segue o estado e o texto sempre traz o valor. */
export function Meter({
    value,
    warning,
    critical,
    label,
}: {
    value: number | null;
    warning: number;
    critical?: number;
    label: string;
}) {
    const state =
        value === null
            ? 'none'
            : critical !== undefined && value >= critical
              ? 'critical'
              : value >= warning
                ? 'warning'
                : 'ok';
    return (
        <div>
            <div
                className="relative h-2 overflow-hidden rounded-full bg-muted"
                role="meter"
                aria-label={label}
                aria-valuenow={value ?? undefined}
                aria-valuemin={0}
                aria-valuemax={100}
            >
                <div
                    className={cn(
                        'h-full rounded-full transition-all',
                        state === 'critical'
                            ? 'bg-red-500'
                            : state === 'warning'
                              ? 'bg-amber-500'
                              : 'bg-blue-600 dark:bg-blue-500',
                    )}
                    style={{ width: `${Math.min(100, value ?? 0)}%` }}
                />
                <div
                    className="absolute inset-y-0 w-px bg-foreground/40"
                    style={{ left: `${warning}%` }}
                    title={`Aviso a partir de ${warning}%`}
                />
            </div>
        </div>
    );
}
