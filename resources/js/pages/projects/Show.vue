<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { setLayoutProps } from '@inertiajs/vue3';
import {
    Activity,
    Users,
    Zap,
    CheckCircle2,
    Clock,
    AlertCircle,
    Circle,
} from '@lucide/vue';
import { computed } from 'vue';
import { index, show } from '@/routes/projects';

const props = defineProps<{
    workspace: any;
    project: any;
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Projects',
            href: index(props.workspace),
        },
        {
            title: props.project.name,
            href: show([props.workspace, props.project]),
        },
    ],
});

const taskStats = computed(() => {
    const tasks = props.project.tasks || [];
    const total = tasks.length;

    if (total === 0) {
        return { total: 0, done: 0, progress: 0 };
    }

    const done = tasks.filter((t: any) => t.status === 'done').length;

    return {
        total,
        done,
        progress: Math.round((done / total) * 100),
    };
});

const nextMilestone = computed(() => {
    const milestones = props.project.milestones || [];
    const pending = milestones.filter(
        (m: any) => m.status === 'pending' && m.due_date,
    );

    if (pending.length === 0) {
        return null;
    }

    return pending.sort(
        (a: any, b: any) =>
            new Date(a.due_date).getTime() - new Date(b.due_date).getTime(),
    )[0];
});
</script>

<template>
    <Head :title="`${project.name} - Overview`" />

    <div class="flex flex-col space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-bold tracking-tight">Overview</h2>
                <p class="text-sm text-muted-foreground">
                    Project pulse and recent activity.
                </p>
            </div>
        </div>

        <div class="mb-6 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            <div
                class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
            >
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-medium text-muted-foreground">
                        Project Progress
                    </h3>
                    <Activity class="h-4 w-4 text-muted-foreground" />
                </div>
                <div class="text-2xl font-bold">{{ taskStats.progress }}%</div>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ taskStats.done }} of {{ taskStats.total }} tasks
                    completed
                </p>
                <div
                    class="mt-4 h-2 w-full overflow-hidden rounded-full bg-secondary"
                >
                    <div
                        class="h-full bg-primary transition-all"
                        :style="{ width: `${taskStats.progress}%` }"
                    ></div>
                </div>
            </div>

            <div
                class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
            >
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-medium text-muted-foreground">
                        Next Milestone
                    </h3>
                    <Zap class="h-4 w-4 text-muted-foreground" />
                </div>
                <template v-if="nextMilestone">
                    <div
                        class="truncate text-lg font-bold"
                        :title="nextMilestone.title"
                    >
                        {{ nextMilestone.title }}
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Due
                        {{
                            new Date(
                                nextMilestone.due_date,
                            ).toLocaleDateString()
                        }}
                    </p>
                </template>
                <template v-else>
                    <div class="text-lg font-bold text-muted-foreground">
                        No upcoming milestones
                    </div>
                </template>
            </div>

            <div
                class="rounded-xl border bg-card p-6 text-card-foreground shadow-sm"
            >
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="text-sm font-medium text-muted-foreground">
                        Team
                    </h3>
                    <Users class="h-4 w-4 text-muted-foreground" />
                </div>
                <div class="flex -space-x-2 overflow-hidden">
                    <!-- Placeholder for team members -->
                    <div
                        class="flex inline-block h-8 w-8 items-center justify-center rounded-full bg-muted text-xs font-medium ring-2 ring-background"
                    >
                        You
                    </div>
                </div>
                <p class="mt-2 text-xs text-muted-foreground">
                    Workspace members have access
                </p>
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <div
                class="rounded-xl border bg-card text-card-foreground shadow-sm"
            >
                <div class="border-b p-6">
                    <h3 class="font-semibold">Recent Tasks</h3>
                </div>
                <div class="p-0">
                    <div
                        v-if="!project.tasks || project.tasks.length === 0"
                        class="p-6 text-center text-sm text-muted-foreground"
                    >
                        No tasks created yet.
                    </div>
                    <div v-else class="divide-y">
                        <div
                            v-for="task in project.tasks.slice(0, 5)"
                            :key="task.id"
                            class="flex items-center justify-between p-4 transition-colors hover:bg-muted/50"
                        >
                            <div class="flex items-center gap-3">
                                <CheckCircle2
                                    v-if="task.status === 'done'"
                                    class="h-4 w-4 text-emerald-500"
                                />
                                <Clock
                                    v-else-if="task.status === 'in_progress'"
                                    class="h-4 w-4 text-blue-500"
                                />
                                <AlertCircle
                                    v-else-if="task.status === 'review'"
                                    class="h-4 w-4 text-amber-500"
                                />
                                <Circle
                                    v-else
                                    class="h-4 w-4 text-muted-foreground"
                                />
                                <span
                                    class="text-sm font-medium"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            task.status === 'done',
                                    }"
                                    >{{ task.title }}</span
                                >
                            </div>
                            <span
                                class="text-xs text-muted-foreground"
                                v-if="task.due_date"
                            >
                                {{
                                    new Date(task.due_date).toLocaleDateString()
                                }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="rounded-xl border bg-card text-card-foreground shadow-sm"
            >
                <div class="border-b p-6">
                    <h3 class="font-semibold">Activity Feed</h3>
                </div>
                <div class="p-6 text-center text-sm text-muted-foreground">
                    Activity tracking will be implemented here.
                </div>
            </div>
        </div>
    </div>
</template>
