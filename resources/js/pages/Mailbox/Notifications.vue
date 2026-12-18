<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { Bell, Check } from '@lucide/vue';
import { onBeforeUnmount } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as mailboxIndex,
    notifications as mailboxNotifications,
} from '@/routes/mailbox';
import { read as markNotificationRead } from '@/routes/notifications';

type Notification = {
    id: string;
    data: {
        message?: string;
        url?: string;
    };
    read_at: string | null;
    created_at: string;
};

defineProps<{
    notifications: Notification[];
}>();

const userId = usePage().props.auth.user.id;
const notificationChannel = `users.${userId}.notifications`;

if (typeof window !== 'undefined') {
    window.Echo.private(notificationChannel).notification(() => {
        router.reload({
            only: ['notifications'],
        });
    });

    onBeforeUnmount(() => {
        window.Echo.leave(notificationChannel);
    });
}

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Global Dashboard',
            href: dashboard(),
        },
        {
            title: 'Mailbox',
            href: mailboxIndex(),
        },
        {
            title: 'Notifications',
            href: mailboxNotifications(),
        },
    ],
});

const markAsRead = (id: string): void => {
    router.post(
        markNotificationRead(id),
        {},
        {
            preserveScroll: true,
        },
    );
};
</script>

<template>
    <Head title="Notifications" />

    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-foreground">
                Notifications
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Workspace activity and account updates.
            </p>
        </div>

        <div class="rounded-xl border bg-card text-card-foreground shadow-sm">
            <div
                v-if="notifications.length === 0"
                class="flex flex-col items-center justify-center p-12 text-center"
            >
                <div class="mb-4 rounded-full bg-primary/10 p-4">
                    <Bell class="h-8 w-8 text-primary" />
                </div>
                <h2 class="text-lg font-medium">You're all caught up!</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    You don't have any notifications right now.
                </p>
            </div>

            <div v-else class="divide-y">
                <div
                    v-for="notification in notifications"
                    :key="notification.id"
                    class="flex items-start gap-4 p-4 transition-colors hover:bg-muted/50"
                    :class="{ 'bg-primary/5': !notification.read_at }"
                >
                    <div class="mt-1">
                        <div
                            v-if="!notification.read_at"
                            class="size-2 rounded-full bg-primary"
                        />
                    </div>
                    <div class="flex-1">
                        <p class="text-sm font-medium">
                            {{
                                notification.data.message || 'New Notification'
                            }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                new Date(
                                    notification.created_at,
                                ).toLocaleString()
                            }}
                        </p>
                        <div v-if="notification.data.url" class="mt-2">
                            <a
                                :href="notification.data.url"
                                class="text-xs font-medium text-primary hover:underline"
                            >
                                View Details &rarr;
                            </a>
                        </div>
                    </div>
                    <Button
                        v-if="!notification.read_at"
                        variant="ghost"
                        size="sm"
                        @click="markAsRead(notification.id)"
                    >
                        <Check class="mr-2 size-4" />
                        Mark as Read
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
