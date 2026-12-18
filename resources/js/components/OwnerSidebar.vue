<script setup lang="ts">
import {
    LayoutGrid,
    Briefcase,
    Receipt,
    Users,
    Settings,
    LifeBuoy,
    Headset,
    Inbox,
} from '@lucide/vue';
import { computed } from 'vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import WorkspaceSwitcher from '@/components/WorkspaceSwitcher.vue';
import { useWorkspaceContext } from '@/composables/useWorkspaceContext';
import type { NavItem } from '@/types';

const { activeWorkspace } = useWorkspaceContext();

const mainNavItems = computed<NavItem[]>(() => {
    const workspace = activeWorkspace.value;
    const dashboardUrl = workspace
        ? `/workspaces/${workspace.slug}/dashboard`
        : '/dashboard';
    const settingsUrl = workspace
        ? `/workspaces/${workspace.slug}/settings`
        : '/dashboard';
    const projectsUrl = workspace
        ? `/workspaces/${workspace.slug}/projects`
        : '/dashboard';
    const invoicesUrl = workspace
        ? `/workspaces/${workspace.slug}/invoices`
        : '/dashboard';
    const requestsUrl = workspace
        ? `/workspaces/${workspace.slug}/service-requests`
        : '/dashboard';
    const directoryUrl = workspace
        ? `/workspaces/${workspace.slug}/directory`
        : '/dashboard';

    return [
        { title: 'Dashboard', href: dashboardUrl, icon: LayoutGrid },
        { title: 'Service Requests', href: requestsUrl, icon: Inbox },
        { title: 'Projects', href: projectsUrl, icon: Briefcase },
        { title: 'Invoices', href: invoicesUrl, icon: Receipt },
        { title: 'Directory', href: directoryUrl, icon: Users },
        { title: 'Workspace Settings', href: settingsUrl, icon: Settings },
    ];
});

const footerNavItems: NavItem[] = [
    { title: 'Help Center', href: '/help', icon: LifeBuoy },
    { title: 'Contact Support', href: '/support', icon: Headset },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <WorkspaceSwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavMain :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
</template>
