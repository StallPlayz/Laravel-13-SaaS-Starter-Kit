<script setup lang="ts">
import { Head, Link, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import { onBeforeUnmount, toRefs } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as mailboxIndex,
    show as showMailboxMessage,
} from '@/routes/mailbox';
import {
    connect as connectGoogleAccount,
    disconnect as disconnectGoogleAccount,
} from '@/routes/mailbox/google';

type MailboxMessageSummary = {
    id: number;
    from_name: string | null;
    from_address: string | null;
    subject: string;
    created_at: string;
    read_at: string | null;
};

const props = defineProps<{
    messages: MailboxMessageSummary[];
    accountMode: 'simulation' | 'real';
    gmailConfigured: boolean;
    gmailConnection: {
        email: string;
        status: 'syncing' | 'connected' | 'error';
        error: string | null;
        last_synced_at: string | null;
    } | null;
}>();
const { messages, accountMode, gmailConfigured, gmailConnection } =
    toRefs(props);

const mailboxChannel = `users.${usePage().props.auth.user.id}.mailbox`;

if (typeof window !== 'undefined' && props.gmailConnection) {
    window.Echo.private(mailboxChannel).listen(
        '.gmail.message.received',
        () => {
            router.reload({
                only: ['messages', 'gmailConnection'],
            });
        },
    );

    onBeforeUnmount(() => {
        window.Echo.leave(mailboxChannel);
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
                {{
                    accountMode === 'simulation'
                        ? 'Simulation inbox'
                        : 'Gmail inbox'
                }}
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    accountMode === 'simulation'
                        ? 'Collaboration invitations for simulation accounts are captured here.'
                        : 'Collaboration and invitation messages from your connected Gmail inbox.'
                }}
            </p>
        </div>

        <div
            v-if="accountMode === 'real'"
            class="flex flex-col gap-4 rounded-xl border bg-card p-5 text-card-foreground shadow-sm sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="space-y-1">
                <h2 class="font-medium">
                    {{
                        gmailConnection
                            ? 'Connected Gmail account'
                            : 'Connect a Gmail account'
                    }}
                </h2>
                <p v-if="gmailConnection" class="text-sm text-muted-foreground">
                    {{ gmailConnection.email }}
                    <span v-if="gmailConnection.status === 'syncing'">
                        · Initial sync in progress
                    </span>
                    <span v-else-if="gmailConnection.status === 'connected'">
                        · Sync active
                    </span>
                </p>
                <p v-else class="max-w-xl text-sm text-muted-foreground">
                    Gmail sync requires Google OAuth and a verified Pub/Sub push
                    subscription. Only collaboration-related messages are
                    stored.
                </p>
                <p
                    v-if="gmailConnection?.error"
                    class="text-sm text-destructive"
                >
                    {{ gmailConnection.error }}
                </p>
                <p
                    v-else-if="gmailConnection?.last_synced_at"
                    class="text-xs text-muted-foreground"
                >
                    Last synced
                    {{
                        new Date(
                            gmailConnection.last_synced_at,
                        ).toLocaleString()
                    }}
                </p>
            </div>

            <div class="flex shrink-0 gap-2">
                <Button v-if="!gmailConnection && gmailConfigured" as-child>
                    <Link :href="connectGoogleAccount()"> Connect Gmail </Link>
                </Button>
                <Button v-if="gmailConnection" variant="outline" as-child>
                    <Link
                        :href="disconnectGoogleAccount()"
                        method="delete"
                        as="button"
                    >
                        Disconnect
                    </Link>
                </Button>
            </div>

            <p
                v-if="!gmailConfigured && !gmailConnection"
                class="text-sm text-muted-foreground"
            >
                Google OAuth and Pub/Sub are not configured yet.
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
                    {{
                        accountMode === 'simulation'
                            ? 'Send a workspace invitation to a simulation account to receive it here.'
                            : 'Matching messages from Gmail will appear here after the initial sync.'
                    }}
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
