<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { setLayoutProps } from '@inertiajs/vue3';
import { Briefcase, Receipt, Inbox, CheckSquare } from '@lucide/vue';
import { show as billingShow } from '@/routes/billing';

const props = defineProps<{
    workspace: any;
    role: string;
    stats?: {
        active_projects: number;
        pending_requests: number;
        outstanding_invoices: number;
    };
    recent_requests?: any[];
    my_tasks?: any[];
    active_projects?: any[];
    pending_approvals?: any[];
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Workspace Dashboard',
            href: `/workspaces/${props.workspace.slug}/dashboard`,
        },
    ],
});

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
};
</script>

<template>
    <Head :title="`${workspace.name} Dashboard`" />

    <div class="mx-auto w-full max-w-6xl p-8">
        <div class="mb-8 flex items-center justify-between">
            <div>
                <div class="flex items-center gap-3">
                    <h1
                        class="text-3xl font-bold tracking-tight text-foreground"
                    >
                        {{ workspace.name }}
                    </h1>
                    <span
                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold tracking-wider uppercase"
                        :class="
                            workspace.tier === 'pro'
                                ? 'border border-primary/20 bg-primary/10 text-primary'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        {{
                            workspace.tier === 'pro' ? 'Pro Plan' : 'Free Plan'
                        }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    <span class="capitalize">{{ role }}</span> Dashboard
                </p>
            </div>

            <Link
                v-if="role === 'owner' && workspace.tier !== 'pro'"
                :href="billingShow()"
                class="inline-flex items-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition-colors hover:bg-primary/90"
            >
                Upgrade account to Pro (Rp 490k/month)
            </Link>
        </div>

        <!-- Owner / Admin View -->
        <template v-if="role === 'owner' || role === 'admin'">
            <div class="mb-8 grid gap-6 md:grid-cols-3">
                <div
                    class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-medium text-muted-foreground">
                            Active Projects
                        </h3>
                        <Briefcase class="h-4 w-4 text-muted-foreground" />
                    </div>
                    <div class="text-2xl font-bold">
                        {{ stats?.active_projects || 0 }}
                    </div>
                </div>
                <div
                    class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-medium text-muted-foreground">
                            Pending Requests
                        </h3>
                        <Inbox class="h-4 w-4 text-amber-500" />
                    </div>
                    <div class="text-2xl font-bold">
                        {{ stats?.pending_requests || 0 }}
                    </div>
                </div>
                <div
                    class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
                >
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="text-sm font-medium text-muted-foreground">
                            Outstanding Invoices
                        </h3>
                        <Receipt class="h-4 w-4 text-emerald-500" />
                    </div>
                    <div class="text-2xl font-bold">
                        {{ formatCurrency(stats?.outstanding_invoices || 0) }}
                    </div>
                </div>
            </div>

            <div
                class="rounded-xl border bg-card text-card-foreground shadow-sm"
            >
                <div class="flex items-center justify-between border-b p-6">
                    <h3 class="text-lg font-semibold">
                        Recent Service Requests
                    </h3>
                    <Link
                        :href="`/workspaces/${workspace.slug}/service-requests`"
                        class="text-sm text-primary hover:underline"
                    >
                        View All
                    </Link>
                </div>
                <div class="p-0">
                    <div
                        v-if="!recent_requests || recent_requests.length === 0"
                        class="p-6 text-center text-sm text-muted-foreground"
                    >
                        No pending service requests.
                    </div>
                    <div v-else class="divide-y">
                        <div
                            v-for="request in recent_requests"
                            :key="request.id"
                            class="flex items-center justify-between p-4 transition-colors hover:bg-muted/50"
                        >
                            <div>
                                <p class="font-medium">{{ request.title }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    From {{ request.client?.name }}
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200"
                            >
                                PENDING
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Member View -->
        <template v-else-if="role === 'member'">
            <div
                class="rounded-xl border bg-card text-card-foreground shadow-sm"
            >
                <div class="flex items-center gap-2 border-b p-6">
                    <CheckSquare class="h-5 w-5 text-primary" />
                    <h3 class="text-lg font-semibold">My Active Tasks</h3>
                </div>
                <div class="p-0">
                    <div
                        v-if="!my_tasks || my_tasks.length === 0"
                        class="p-6 text-center text-sm text-muted-foreground"
                    >
                        You don't have any active tasks in this workspace.
                    </div>
                    <div v-else class="divide-y">
                        <div
                            v-for="task in my_tasks"
                            :key="task.id"
                            class="flex items-center justify-between p-4 transition-colors hover:bg-muted/50"
                        >
                            <div>
                                <p class="font-medium">{{ task.title }}</p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Project: {{ task.project?.name }}
                                </p>
                            </div>
                            <Link
                                :href="`/workspaces/${workspace.slug}/projects/${task.project?.slug}/tasks`"
                                class="text-sm text-primary hover:underline"
                            >
                                View Task
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- Client View -->
        <template v-else-if="role === 'client'">
            <div class="mb-8 grid gap-6 md:grid-cols-2">
                <div
                    class="rounded-xl border bg-card text-card-foreground shadow-sm"
                >
                    <div class="flex items-center justify-between border-b p-6">
                        <h3 class="text-lg font-semibold">My Projects</h3>
                        <Link
                            :href="`/workspaces/${workspace.slug}/projects`"
                            class="text-sm text-primary hover:underline"
                        >
                            View All
                        </Link>
                    </div>
                    <div class="p-0">
                        <div
                            v-if="
                                !active_projects || active_projects.length === 0
                            "
                            class="p-6 text-center text-sm text-muted-foreground"
                        >
                            No active projects.
                        </div>
                        <div v-else class="divide-y">
                            <div
                                v-for="project in active_projects"
                                :key="project.id"
                                class="p-4 transition-colors hover:bg-muted/50"
                            >
                                <div
                                    class="mb-2 flex items-center justify-between"
                                >
                                    <Link
                                        :href="`/workspaces/${workspace.slug}/projects/${project.slug}`"
                                        class="font-medium hover:underline"
                                    >
                                        {{ project.name }}
                                    </Link>
                                    <span class="text-xs text-muted-foreground"
                                        >{{ project.completed_tasks_count }} /
                                        {{ project.total_tasks_count }}
                                        Tasks</span
                                    >
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-secondary"
                                >
                                    <div
                                        class="h-full bg-primary transition-all"
                                        :style="{
                                            width: `${project.total_tasks_count > 0 ? (project.completed_tasks_count / project.total_tasks_count) * 100 : 0}%`,
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="rounded-xl border bg-card text-card-foreground shadow-sm"
                >
                    <div class="flex items-center gap-2 border-b p-6">
                        <CheckSquare class="h-5 w-5 text-amber-500" />
                        <h3 class="text-lg font-semibold">Pending Approvals</h3>
                    </div>
                    <div class="p-0">
                        <div
                            v-if="
                                !pending_approvals ||
                                pending_approvals.length === 0
                            "
                            class="p-6 text-center text-sm text-muted-foreground"
                        >
                            No tasks require your approval right now.
                        </div>
                        <div v-else class="divide-y">
                            <div
                                v-for="task in pending_approvals"
                                :key="task.id"
                                class="flex items-center justify-between p-4 transition-colors hover:bg-muted/50"
                            >
                                <div>
                                    <p class="font-medium">{{ task.title }}</p>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Project: {{ task.project?.name }}
                                    </p>
                                </div>
                                <Link
                                    :href="`/workspaces/${workspace.slug}/projects/${task.project?.slug}/tasks`"
                                    class="text-sm text-primary hover:underline"
                                >
                                    Review
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
