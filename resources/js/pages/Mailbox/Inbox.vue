<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    index as mailboxIndex,
    show as showMailboxMessage,
} from '@/routes/mailbox';

type MailboxMessageSummary = {
    id: number;
    from_name: string | null;
    from_address: string | null;
    subject: string;
    created_at: string;
    read_at: string | null;
};

defineProps<{
    messages: MailboxMessageSummary[];
}>();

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
            title: 'Inbox',
            href: mailboxIndex(),
        },
    ],
});
</script>

<template>
    <Head title="Mailbox inbox" />

    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-foreground">
                Inbox
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Collaboration invitations sent to simulation accounts are
                captured here instead of being delivered externally.
            </p>
        </div>

        <div class="rounded-xl border bg-card text-card-foreground shadow-sm">
            <div
                v-if="messages.length === 0"
                class="flex flex-col items-center justify-center p-12 text-center"
            >
                <div class="mb-4 rounded-full bg-primary/10 p-4">
                    <Mail class="h-8 w-8 text-primary" />
                </div>
                <h2 class="text-lg font-medium">Your inbox is empty</h2>
                <p class="mt-1 max-w-md text-sm text-muted-foreground">
                    Send a workspace invitation to a simulation account to
                    receive it here. Invitations to other email addresses
                    continue to use normal email delivery.
                </p>
            </div>

            <div v-else class="divide-y">
                <Link
                    v-for="message in messages"
                    :key="message.id"
                    :href="showMailboxMessage(message.id)"
                    class="flex items-start gap-4 p-4 transition-colors hover:bg-muted/50"
                    :class="{ 'bg-primary/5': !message.read_at }"
                >
                    <div class="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                        <span v-if="!message.read_at" class="sr-only">
                            Unread
                        </span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="truncate text-sm font-medium">
                                {{ message.from_name || message.from_address }}
                            </p>
                            <time
                                class="text-xs text-muted-foreground"
                                :datetime="message.created_at"
                            >
                                {{
                                    new Date(
                                        message.created_at,
                                    ).toLocaleString()
                                }}
                            </time>
                        </div>
                        <p class="mt-1 truncate text-sm">
                            {{ message.subject }}
                        </p>
                        <p
                            v-if="message.from_name && message.from_address"
                            class="mt-1 truncate text-xs text-muted-foreground"
                        >
                            {{ message.from_address }}
                        </p>
                    </div>
                </Link>
            </div>
        </div>
    </div>
</template>
