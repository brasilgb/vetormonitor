import { Link, router } from '@inertiajs/react';
import { Activity, Bell, Boxes, Gauge, RefreshCw, Server } from 'lucide-react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';

const navigation = [
    ['Visão geral', '/monitor', Gauge], ['Produtos', '/monitor/products', Boxes], ['Infraestrutura', '/monitor/infrastructure', Server], ['Alertas', '/monitor/alerts', Bell],
] as const;

export function MonitorShell({ children, poll = true, pollSeconds = 30, liveMode = false }: { children: React.ReactNode; poll?: boolean; pollSeconds?: number; liveMode?: boolean }) {
    useEffect(() => {
        if (!poll) return;
        const timer = window.setInterval(() => router.reload({ only: ['dashboard', 'products', 'product', 'latestSample', 'events', 'source', 'sources', 'fetchedAt'] }), pollSeconds * 1000);
        return () => window.clearInterval(timer);
    }, [poll, pollSeconds]);

    return <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-8">
        <header className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div><div className="flex items-center gap-2 text-primary"><Activity className="size-5" /><span className="font-semibold">Monitor ABrasil</span></div><p className="text-sm text-muted-foreground">Central interna · atualização a cada {pollSeconds} segundos</p></div>
            <Button variant="outline" size="sm" onClick={() => router.reload()}><RefreshCw /> Atualizar agora</Button>
        </header>
        <nav className="grid grid-cols-2 gap-2 sm:flex" aria-label="Navegação do monitor">{(liveMode ? navigation.slice(0, 2) : navigation).map(([label, href, Icon]) => <Button key={href} variant="ghost" className="justify-start" asChild><Link href={href}><Icon />{label}</Link></Button>)}</nav>
        <main>{children}</main>
    </div>;
}
