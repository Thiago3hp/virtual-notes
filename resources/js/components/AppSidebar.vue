<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BookOpen, FolderGit2, LayoutGrid, Megaphone, Presentation } from 'lucide-vue-next';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import {
    dashboard,
    chamadoshome,
    statistics } from '@/routes';

import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Virtual notes',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Chamados',
        href: chamadoshome(),
        icon: LayoutGrid,
    },
    {
        title: 'Clientes',
        href: '/clientes',
        icon: LayoutGrid,
    },
    {
        title: 'Equipamentos',
        href: '/equipamentos',
        icon: LayoutGrid,
    },
    {
        title: 'Statistics',
        href: statistics(),
        icon: LayoutGrid,
    },
    {
        title: 'Problemas frequentes',
        href: '/problemas-frequentes',
        icon: LayoutGrid,
    },
    {
        title: 'Apresentação',
        href: '/apresentacao',
        icon: Presentation,
    },
    {
        title: 'Comunicados',
        href: '/comunicados',
        icon: Megaphone,
    },
];
</script>
<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
