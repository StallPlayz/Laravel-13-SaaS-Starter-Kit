<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import {
    index as mailboxIndex,
    show as showMailboxMessage,
} from '@/routes/mailbox';

type MailboxMessage = {
    id: number;
    from_name: string | null;
    from_address: string | null;
    subject: string;
    html_body: string;
    action_url: string | null;
    created_at: string;
    read_at: string | null;
};

const props = defineProps<{
    message: MailboxMessage;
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
        {
            title: props.message.subject,
            href: showMailboxMessage(props.message.id),
        },
    ],
});
</script>

<template>
    <Head :title="message.subject" />

    <div class="space-y-6">
        <div class="flex items-center justify-between gap-3">
            <Button variant="ghost" size="sm" as-child>
                <Link :href="mailboxIndex()">
                    <ArrowLeft class="mr-2 size-4" />
                    Back to inbox
                </Link>
            </Button>

            <a
                v-if="message.action_url"
                :href="message.action_url"
                class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow transition-colors hover:bg-primary/90"
            >
                Open invitation
            </a>
        </div>

        <article class="space-y-4 rounded-xl border bg-card p-6">
            <div class="border-b pb-4">
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ message.subject }}
                </h1>
                <p class="mt-2 text-sm text-muted-foreground">
                    From
                    {{ message.from_name || message.from_address || 'Unknown' }}
                    <span v-if="message.from_name && message.from_address">
                        &lt;{{ message.from_address }}&gt;
                    </span>
                </p>
                <time
                    class="mt-1 block text-xs text-muted-foreground"
                    :datetime="message.created_at"
                >
                    {{ new Date(message.created_at).toLocaleString() }}
                </time>
            </div>

            <iframe
                :srcdoc="message.html_body"
                title="Captured email content"
                sandbox=""
                referrerpolicy="no-referrer"
                class="min-h-[32rem] w-full rounded-md border bg-white"
            />
        </article>
    </div>
</template>
