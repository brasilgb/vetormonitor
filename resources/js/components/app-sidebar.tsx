import { Link, usePage } from '@inertiajs/react';
import { Bell, Boxes, LayoutGrid, Server } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { activeAlerts } = usePage().props;
    const mainNavItems: NavItem[] = [
        { title: 'Visão geral', href: '/monitor', icon: LayoutGrid },
        { title: 'Produtos', href: '/monitor/products', icon: Boxes },
        {
            title: 'Infraestrutura',
            href: '/monitor/infrastructure',
            icon: Server,
        },
        {
            title: 'Alertas',
            href: '/monitor/alerts',
            icon: Bell,
            badge: activeAlerts,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/monitor" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>
        </Sidebar>
    );
}
