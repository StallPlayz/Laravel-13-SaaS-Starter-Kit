<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowUpRight, Sparkles } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    workspace: {
        name: string;
        slug: string;
        tier: string;
        settings?: {
            description?: string;
            theme_color?: string;
            website_url?: string;
        };
    };
}>();

const themeColor = computed(
    () => props.workspace.settings?.theme_color || '#475569',
);
const accentSurface = computed(
    () => `color-mix(in srgb, ${themeColor.value} 10%, transparent)`,
);
</script>

<template>
    <Head :title="workspace.name">
        <meta
            name="description"
            :content="
                workspace.settings?.description ||
                `Learn more about ${workspace.name}.`
            "
        />
        <meta property="og:title" :content="workspace.name" />
        <meta
            property="og:description"
            :content="
                workspace.settings?.description ||
                `Learn more about ${workspace.name}.`
            "
        />
    </Head>

    <div class="min-h-screen bg-muted/40 text-foreground">
        <header class="border-b bg-background/90">
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl text-lg font-semibold"
                        :style="{
                            color: themeColor,
                            backgroundColor: accentSurface,
                        }"
                    >
                        {{ workspace.name.charAt(0).toUpperCase() }}
                    </div>
                    <span class="truncate font-semibold">
                        {{ workspace.name }}
                    </span>
                </div>

                <a
                    v-if="workspace.settings?.website_url"
                    :href="workspace.settings.website_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex shrink-0 items-center gap-2 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                >
                    Visit website
                    <ArrowUpRight class="size-4" />
                </a>
            </div>
        </header>

        <main
            class="mx-auto grid min-h-[calc(100vh-81px)] max-w-6xl content-center gap-10 px-6 py-16 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16"
        >
            <section class="flex flex-col items-start justify-center gap-7">
                <div
                    class="inline-flex items-center gap-2 rounded-full border bg-background px-3 py-1.5 text-sm text-muted-foreground"
                >
                    <Sparkles
                        class="size-4"
                        :style="{ color: themeColor }"
                    />
                    <span>A closer look at our workspace</span>
                </div>

                <div class="space-y-5">
                    <h1
                        class="max-w-3xl text-4xl leading-tight font-semibold tracking-tight sm:text-5xl lg:text-6xl"
                    >
                        {{ workspace.name }}
                    </h1>
                    <p
                        class="max-w-2xl text-lg leading-relaxed text-muted-foreground sm:text-xl"
                    >
                        {{
                            workspace.settings?.description ||
                            `Welcome to ${workspace.name}.`
                        }}
                    </p>
                </div>

                <a
                    v-if="workspace.settings?.website_url"
                    :href="workspace.settings.website_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-foreground px-5 py-3 text-sm font-medium text-background transition-opacity hover:opacity-90"
                >
                    Explore our website
                    <ArrowUpRight class="size-4" />
                </a>
            </section>

            <aside
                class="relative flex min-h-80 flex-col justify-between overflow-hidden rounded-3xl border bg-card p-8 shadow-sm sm:p-10"
            >
                <div
                    class="absolute -top-20 -right-16 size-64 rounded-full blur-3xl"
                    :style="{ backgroundColor: accentSurface }"
                    aria-hidden="true"
                />

                <div class="relative space-y-6">
                    <div
                        class="flex size-14 items-center justify-center rounded-2xl text-2xl font-semibold"
                        :style="{
                            color: themeColor,
                            backgroundColor: accentSurface,
                        }"
                    >
                        {{ workspace.name.charAt(0).toUpperCase() }}
                    </div>
                    <div class="space-y-3">
                        <p
                            class="text-sm font-medium tracking-wide text-muted-foreground uppercase"
                        >
                            Welcome
                        </p>
                        <h2 class="text-2xl font-semibold tracking-tight">
                            Get to know {{ workspace.name }}.
                        </h2>
                        <p class="leading-relaxed text-muted-foreground">
                            {{
                                workspace.settings?.website_url
                                    ? 'Visit our website to learn more and find out how to get in touch.'
                                    : 'This is the public profile for this workspace.'
                            }}
                        </p>
                    </div>
                </div>

                <p class="relative pt-10 text-sm text-muted-foreground">
                    Shared with you by {{ workspace.name }}
                </p>
            </aside>
        </main>

        <footer
            v-if="workspace.tier === 'free'"
            class="border-t bg-background"
        >
            <p
                class="mx-auto max-w-6xl px-6 py-5 text-center text-sm text-muted-foreground"
            >
                Powered by Syncdesk
            </p>
        </footer>
    </div>
</template>
