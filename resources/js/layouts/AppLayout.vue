<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Toaster } from '@/components/ui/sonner';
import { useWorkspaceContext } from '@/composables/useWorkspaceContext';
import AdminSidebarLayout from '@/layouts/app/AdminSidebarLayout.vue';
import GlobalSidebarLayout from '@/layouts/app/GlobalSidebarLayout.vue';
import MemberClientSidebarLayout from '@/layouts/app/MemberClientSidebarLayout.vue';
import OwnerSidebarLayout from '@/layouts/app/OwnerSidebarLayout.vue';
import PlatformAdminLayout from '@/layouts/app/PlatformAdminLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

const page = usePage();
const { currentRole } = useWorkspaceContext();

watch(
    () => page.props.flash as { success?: string; error?: string } | undefined,
    (flash) => {
        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    },
    { deep: true, immediate: true },
);

const LayoutComponent = computed(() => {
    const user = page.props.auth?.user;
    const role = currentRole.value;
    const isGlobalDashboard =
        page.url.startsWith('/dashboard') ||
        page.url.startsWith('/settings') ||
        page.url.startsWith('/my-tasks') ||
        page.url.startsWith('/notifications') ||
        page.url.startsWith('/mailbox');

    if (user?.platform_role === 'super_admin' && !role) {
        return PlatformAdminLayout;
    }

    if (isGlobalDashboard) {
        return GlobalSidebarLayout;
    }

    switch (role) {
        case 'owner':
            return OwnerSidebarLayout;
        case 'admin':
            return AdminSidebarLayout;
        case 'member':
        case 'client':
            return MemberClientSidebarLayout;
        default:
            return GlobalSidebarLayout;
    }
});
</script>

<template>
    <component :is="LayoutComponent" :breadcrumbs="breadcrumbs">
        <slot />
    </component>

    <Toaster position="top-center" rich-colors />
</template>
