const relative = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });

export function formatRelative(iso: string): string {
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const abs = Math.abs(seconds);
    if (abs < 45) return 'agora há pouco';
    if (abs < 3600) return relative.format(Math.round(seconds / 60), 'minute');
    if (abs < 86400) return relative.format(Math.round(seconds / 3600), 'hour');
    return relative.format(Math.round(seconds / 86400), 'day');
}

export function formatDuration(seconds: number): string {
    if (seconds < 60) return `${seconds}s`;
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24)
        return `${hours}h ${minutes % 60 ? `${minutes % 60}min` : ''}`.trim();
    const days = Math.floor(hours / 24);
    return `${days}d ${hours % 24 ? `${hours % 24}h` : ''}`.trim();
}

export function formatDateTime(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('pt-BR', {
              day: '2-digit',
              month: '2-digit',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';
}

export function formatTime(iso: string): string {
    return new Date(iso).toLocaleTimeString('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatUptime(value: number | null): string {
    if (value === null) return '—';
    return `${value >= 99.995 ? '100' : value.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

export function formatMs(value: number | null): string {
    return value === null
        ? '—'
        : value >= 1000
          ? `${(value / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} s`
          : `${value} ms`;
}
