<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import MemberClientSidebar from '@/components/MemberClientSidebar.vue';
import { useWorkspaceContext } from '@/composables/useWorkspaceContext';
import { leave as leaveImpersonation } from '@/routes/admin/impersonation';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const { activeWorkspace } = useWorkspaceContext();
</script>

<template>
    <AppShell variant="sidebar">
        <MemberClientSidebar />
        <AppContent variant="sidebar">
            <div
                v-if="$page.props.auth?.isGhostMode"
                class="sticky top-0 z-50 flex w-full items-center justify-center gap-4 bg-red-600 px-4 py-2 text-center text-sm font-medium text-white shadow-md"
            >
                <span>You are in Ghost Mode (Read-Only).</span>
                <Link
                    href="/admin/workspaces/ghost/exit"
                    method="post"
                    as="button"
                    class="rounded bg-white px-3 py-1 text-xs font-bold text-red-600 transition hover:bg-gray-100"
                >
                    Exit Ghost Mode
                </Link>
            </div>

            <div
                v-if="
                    !$page.props.auth?.isGhostMode &&
                    activeWorkspace?.is_suspended
                "
                class="sticky top-0 z-50 flex w-full items-center justify-center border-b border-red-900 bg-red-950 px-4 py-2 text-center text-sm font-medium text-red-200 shadow-md"
            >
                <span
                    >This workspace has been suspended by the platform
                    administrator. Access is read-only.</span
                >
            </div>

            <div
                v-if="$page.props.auth?.isImpersonating"
                class="sticky top-0 z-50 flex w-full items-center justify-center gap-4 bg-amber-600 px-4 py-2 text-center text-sm font-medium text-white shadow-md"
            >
                <span v-if="$page.props.auth?.isSimulationMode"
                    >Simulation mode is active. Actions are performed as this
                    simulation account.</span
                >
                <span v-else
                    >You are currently impersonating a user. All actions are
                    logged.</span
                >
                <Link
                    :href="leaveImpersonation()"
                    method="post"
                    as="button"
                    class="rounded bg-white px-3 py-1 text-xs font-bold text-amber-700 transition hover:bg-amber-50"
                >
                    {{
                        $page.props.auth?.isSimulationMode
                            ? 'Switch account'
                            : 'Leave Impersonation'
                    }}
                </Link>
            </div>

            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
    </AppShell>
</template>
