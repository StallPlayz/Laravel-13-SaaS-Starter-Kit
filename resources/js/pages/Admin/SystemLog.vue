<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import debounce from 'lodash/debounce';
import { ref, watch, onMounted, onUnmounted } from 'vue';
import TokenSearch from '@/components/TokenSearch.vue';
import { index } from '@/routes/admin/logs';

interface LogEntry {
    timestamp: string;
    environment: string;
    level: string;
    message: string;
}

const props = defineProps<{
    logs: {
        data: LogEntry[];
        links: any[];
        total: number;
        from: number;
        to: number;
    };
    filters: { search?: string; date?: string };
    availableDownloads: string[];
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'System Logs',
                href: index(),
            },
        ],
    },
});

const searchQuery = ref(props.filters?.search || '');
const selectedDownloadDate = ref(props.filters?.date || props.today);

watch(
    searchQuery,
    debounce((value: string) => {
        router.get(
            '/admin/logs',
            {
                search: value,
                date: selectedDownloadDate.value,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    }, 300),
);

watch(selectedDownloadDate, (newDate) => {
    router.get(
        '/admin/logs',
        { search: searchQuery.value, date: newDate },
        {
            preserveState: true,
            replace: true,
        },
    );
});

const executeSearch = () => {
    router.get(
        '/admin/logs',
        {
            search: searchQuery.value,
            date: selectedDownloadDate.value,
        },
        {
            preserveState: true,
            replace: true,
        },
    );
};

const getBadgeClass = (level?: string) => {
    if (!level) {
        return 'bg-muted text-muted-foreground border border-border';
    }

    const normalized = String(level).toUpperCase();

    switch (normalized) {
        case 'EMERGENCY':
            return 'bg-fuchsia-500/10 text-fuchsia-500 border border-fuchsia-500/20';
        case 'ALERT':
            return 'bg-rose-500/10 text-rose-500 border border-rose-500/20';
        case 'CRITICAL':
            return 'bg-red-500/10 text-red-500 border border-red-500/20';
        case 'ERROR':
            return 'bg-orange-500/10 text-orange-500 border border-orange-500/20';
        case 'WARNING':
            return 'bg-amber-500/10 text-amber-500 border border-amber-500/20';
        case 'NOTICE':
            return 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20';
        case 'INFO':
            return 'bg-blue-500/10 text-blue-500 border border-blue-500/20';
        case 'DEBUG':
            return 'bg-slate-500/10 text-slate-500 border border-slate-500/20';
        default:
            return 'bg-muted text-muted-foreground border border-border';
    }
};

onMounted(() => {
    if (typeof window !== 'undefined' && window.Echo) {
        window.Echo.private('admin.health').listen(
            '.AdminDataUpdated',
            (e: { type: string }) => {
                if (e.type === 'log') {
                    router.reload({ only: ['logs'] });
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
    <Head title="System Logs" />

    <div class="p-8">
        <h1 class="mb-6 text-3xl font-bold tracking-tight text-foreground">
            System Logs
        </h1>

        <div class="rounded-xl border bg-card text-card-foreground shadow-sm">
            <div
                class="flex flex-col gap-4 border-b px-6 py-5 md:flex-row md:items-center md:justify-between"
            >
                <div>
                    <h3 class="text-lg font-medium">Application Logs</h3>
                    <p class="text-sm text-muted-foreground">
                        Showing {{ logs.from || 0 }} to {{ logs.to || 0 }} of
                        {{ logs.total }} entries.
                    </p>
                </div>

                <div
                    class="flex w-full flex-col items-center gap-3 sm:flex-row md:w-auto"
                >
                    <div
                        v-if="
                            availableDownloads && availableDownloads.length > 0
                        "
                        class="flex w-full items-center gap-2 sm:w-auto"
                    >
                        <select
                            v-model="selectedDownloadDate"
                            class="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none sm:w-auto"
                        >
                            <option
                                v-for="date in availableDownloads"
                                :key="date"
                                :value="date"
                                class="bg-background text-foreground"
                            >
                                {{ date === today ? `Today (${date})` : date }}
                            </option>
                        </select>

                        <a
                            :href="`/admin/logs/download/${selectedDownloadDate}`"
                            class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-3 text-sm font-medium whitespace-nowrap text-primary-foreground shadow hover:bg-primary/90"
                            download
                        >
                            <Download class="mr-2 h-4 w-4" />
                            CSV
                        </a>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <TokenSearch
                            v-model="searchQuery"
                            @search="executeSearch"
                            :filters="[
                                {
                                    key: 'severity',
                                    label: 'Severity',
                                    options: [
                                        'debug',
                                        'info',
                                        'notice',
                                        'warning',
                                        'error',
                                        'critical',
                                        'alert',
                                        'emergency',
                                    ],
                                },
                                {
                                    key: 'date',
                                    label: 'Log Date',
                                    type: 'date',
                                },
                            ]"
                        />
                    </div>
                </div>
            </div>

            <div class="max-h-[600px] overflow-auto rounded-b-xl">
                <table class="w-full text-left text-sm">
                    <thead
                        class="sticky top-0 z-10 bg-muted text-xs text-muted-foreground uppercase shadow-sm"
                    >
                        <tr>
                            <th class="w-48 px-6 py-3 font-medium">
                                Timestamp
                            </th>
                            <th class="w-24 px-6 py-3 font-medium">Env</th>
                            <th class="w-32 px-6 py-3 font-medium">Severity</th>
                            <th class="px-6 py-3 font-medium">Message</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="(log, index) in logs.data"
                            :key="index"
                            class="hover:bg-muted/50"
                        >
                            <td
                                class="px-6 py-4 font-mono text-xs whitespace-nowrap text-muted-foreground"
                            >
                                {{ log.timestamp }}
                            </td>
                            <td
                                class="px-6 py-4 text-xs whitespace-nowrap text-muted-foreground uppercase"
                            >
                                {{ log.environment }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center rounded px-2 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                    :class="getBadgeClass(log.level)"
                                >
                                    {{ log.level }}
                                </span>
                            </td>
                            <td
                                class="px-6 py-4 font-mono text-xs break-words text-foreground/80"
                            >
                                {{ log.message }}
                            </td>
                        </tr>

                        <tr v-if="!logs.data || logs.data.length === 0">
                            <td
                                colspan="4"
                                class="px-6 py-4 text-center text-muted-foreground"
                            >
                                No logs found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-if="logs.links && logs.links.length > 3"
            class="mt-6 flex flex-wrap justify-center gap-1"
        >
            <template v-for="(link, pIndex) in logs.links" :key="pIndex">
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
