<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import {
    index as mailboxIndex,
    notifications as mailboxNotifications,
} from '@/routes/mailbox';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Inbox',
        href: mailboxIndex(),
    },
    {
        title: 'Notifications',
        href: mailboxNotifications(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
const isInboxActive = computed(
    () =>
        isCurrentOrParentUrl(mailboxIndex()) &&
        !isCurrentOrParentUrl(mailboxNotifications()),
);

const isItemActive = (item: NavItem): boolean =>
    item.title === 'Inbox'
        ? isInboxActive.value
        : isCurrentOrParentUrl(item.href);
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            title="Mailbox"
            description="Review simulation emails, connected Gmail collaboration messages, and workspace notifications."
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    class="flex flex-col space-y-1 space-x-0"
                    aria-label="Mailbox"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            { 'bg-muted': isItemActive(item) },
                        ]"
                        as-child
                    >
                        <Link :href="item.href">
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div class="flex-1 md:max-w-2xl">
                <section class="max-w-xl space-y-12">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
