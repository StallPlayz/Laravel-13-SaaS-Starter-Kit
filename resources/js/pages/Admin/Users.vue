<script setup lang="ts">
import { Head, router, Link } from '@inertiajs/vue3';
import debounce from 'lodash/debounce';
import { watch, ref, onMounted, onUnmounted } from 'vue';
import TokenSearch from '@/components/TokenSearch.vue';
import { index } from '@/routes/admin/users';

const props = defineProps<{
    users: {
        data: Array<{
            id: number;
            name: string;
            email: string;
            workspaces_count: number;
            created_at: string;
            support_pin_expires_at: string | null;
            platform_role: string | null;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { search?: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Platform Users',
                href: index(),
            },
        ],
    },
});

const searchQuery = ref(props.filters?.search || '');

const executeSearch = () => {
    router.get(
        index(),
        { search: searchQuery.value },
        {
            preserveState: true,
            replace: true,
        },
    );
};

watch(
    searchQuery,
    debounce(() => {
        executeSearch();
    }, 300),
);

const initiateImpersonation = (user: { id: number; name: string }) => {
    const pin = window.prompt(
        `Enter the 6-digit Support PIN provided by ${user.name}:`,
    );

    if (pin) {
        router.post(
            `/admin/users/${user.id}/impersonate`,
            { pin },
            {
                preserveScroll: true,
            },
        );
    }
};

onMounted(() => {
    if (typeof window !== 'undefined' && window.Echo) {
        window.Echo.private('admin.health').listen(
            '.AdminDataUpdated',
            (e: { type: string }) => {
                if (e.type === 'user') {
                    router.reload({ only: ['users'] });
                }
            },
        );
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined' && window.Echo) {
        window.Echo.leave('admin.health');
    }
});
</script>

<template>
    <Head title="Super Admin - Users" />

    <div class="p-8">
        <h1 class="mb-6 text-3xl font-bold tracking-tight text-foreground">
            Platform Users
        </h1>

        <div class="rounded-xl border bg-card text-card-foreground shadow-sm">
            <div
                class="flex flex-col gap-4 border-b px-6 py-5 md:flex-row md:items-center md:justify-between"
            >
                <div>
                    <h3 class="text-lg font-medium">Global User Directory</h3>
                    <p class="text-sm text-muted-foreground">
                        Manage accounts and initiate secure impersonation
                        sessions via Support PINs.
                    </p>
                </div>

                <div class="relative w-full sm:w-72">
                    <TokenSearch
                        v-model="searchQuery"
                        @search="executeSearch"
                        :filters="[
                            {
                                key: 'joined',
                                label: 'Joined Date',
                                type: 'date',
                            },
                            { key: 'workspaces', label: 'Workspaces Count' },
                            {
                                key: 'role',
                                label: 'Role',
                                options: ['super_admin', 'user'],
                            },
                        ]"
                    />
                </div>
            </div>

            <div class="overflow-x-auto rounded-b-xl">
                <table class="w-full text-left text-sm">
                    <thead
                        class="bg-muted text-xs text-muted-foreground uppercase"
                    >
                        <tr>
                            <th class="px-6 py-3">Name</th>
                            <th class="px-6 py-3">Email</th>
                            <th class="px-6 py-3">Role</th>
                            <th class="px-6 py-3">Workspaces</th>
                            <th class="px-6 py-3">Joined</th>
                            <th class="px-6 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="user in users.data"
                            :key="user.id"
                            class="hover:bg-muted/50"
                        >
                            <td class="px-6 py-4 font-medium">
                                {{ user.name }}
                            </td>
                            <td class="px-6 py-4 text-muted-foreground">
                                {{ user.email }}
                            </td>
                            <td class="px-6 py-4">
                                <span
                                    v-if="user.platform_role === 'super_admin'"
                                    class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-semibold text-primary"
                                >
                                    Super Admin
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground"
                                >
                                    User
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                {{ user.workspaces_count }}
                            </td>
                            <td class="px-6 py-4 text-muted-foreground">
                                {{
                                    new Date(
                                        user.created_at,
                                    ).toLocaleDateString()
                                }}
                            </td>
                            <td class="space-x-2 px-6 py-4 text-right">
                                <button
                                    @click="initiateImpersonation(user)"
                                    :disabled="
                                        user.platform_role === 'super_admin'
                                    "
                                    class="inline-flex items-center justify-center rounded-md px-3 py-1.5 text-xs font-medium text-white focus:ring-2 focus:outline-none"
                                    :class="
                                        user.platform_role === 'super_admin'
                                            ? 'cursor-not-allowed bg-muted-foreground opacity-50'
                                            : 'bg-amber-600 hover:bg-amber-500 focus:ring-amber-500'
                                    "
                                >
                                    Impersonate
                                </button>
                            </td>
                        </tr>
                        <tr v-if="users.data.length === 0">
                            <td
                                colspan="6"
                                class="px-6 py-4 text-center text-muted-foreground"
                            >
                                No users found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div
            v-if="users.links && users.links.length > 3"
            class="mt-6 flex flex-wrap justify-center gap-1"
        >
            <template v-for="(link, pIndex) in users.links" :key="pIndex">
                <div
                    v-if="link.url === null"
                    class="mr-1 mb-1 rounded-md border px-3 py-2 text-sm text-muted-foreground"
                    v-html="link.label"
                />
                <Link
                    v-else
                    :href="link.url ?? ''"
                    class="mr-1 mb-1 rounded-md border px-3 py-2 text-sm hover:bg-muted focus:border-primary focus:text-primary"
                    :class="{
                        'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground':
                            link.active,
                    }"
                >
                    <span v-html="link.label"></span>
                </Link>
            </template>
        </div>
    </div>
</template>
