<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { setLayoutProps } from '@inertiajs/vue3';
import { ArrowUpRight, Check, Copy } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useReadOnly } from '@/composables/useReadOnly';
import workspaceRoutes from '@/routes/workspace';
import { settings } from '@/routes/workspaces';
import { appearance } from '@/routes/workspaces/settings';
import type { Workspace } from '@/types';

const props = defineProps<{
    workspace: Workspace;
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Workspace Settings',
            href: settings(props.workspace),
        },
        {
            title: 'Appearance',
            href: appearance(props.workspace),
        },
    ],
});

const { isReadOnly } = useReadOnly();
const { copy, copied } = useClipboard();
const publicPagePath = workspaceRoutes.public.url(props.workspace);

type WorkspaceAppearanceForm = {
    name: string;
    slug: string;
    settings: {
        description: string;
        theme_color: string;
        website_url: string;
    };
};

const workspaceForm = useForm<WorkspaceAppearanceForm>({
    name: props.workspace.name,
    slug: props.workspace.slug,
    settings: {
        description: props.workspace.settings?.description || '',
        theme_color: props.workspace.settings?.theme_color || '#ffffff',
        website_url: props.workspace.settings?.website_url || '',
    },
});

const websiteUrl = computed({
    get: () => workspaceForm.settings.website_url,
    set: (value: string) => {
        workspaceForm.settings.website_url = value;
    },
});
const themeColor = computed({
    get: () => workspaceForm.settings.theme_color,
    set: (value: string) => {
        workspaceForm.settings.theme_color = value;
    },
});
const websiteUrlError = computed(
    () => workspaceForm.errors['settings.website_url'],
);
const themeColorError = computed(
    () => workspaceForm.errors['settings.theme_color'],
);
const isSubmitting = computed(() => workspaceForm.processing);

const copyPublicPageLink = async (): Promise<void> => {
    try {
        await copy(
            new URL(publicPagePath, window.location.origin).toString(),
        );

        if (copied.value) {
            toast.success('Public page link copied.');
        } else {
            toast.error(
                'Could not copy the link. Copy the public page URL from your browser.',
            );
        }
    } catch {
        toast.error(
            'Could not copy the link. Copy the public page URL from your browser.',
        );
    }
};

const submit = () => {
    workspaceForm.put(`/workspaces/${props.workspace.slug}`);
};
</script>

<template>
    <Head title="Appearance Settings" />

    <h1 class="sr-only">Appearance Settings</h1>

    <form @submit.prevent="submit">
        <div class="flex flex-col space-y-6">
            <Heading
                variant="small"
                title="Appearance"
                description="Manage your workspace branding."
            />

            <section
                class="space-y-4 rounded-xl border bg-card p-5 text-card-foreground"
            >
                <div class="space-y-1">
                    <h2 class="font-semibold">Public profile</h2>
                    <p class="text-sm text-muted-foreground">
                        Preview your page or share its link with clients. It is
                        public to anyone with the link and is not listed in a
                        Syncdesk directory. Free profiles show a "Powered by
                        Syncdesk" footer; Pro profiles remove it.
                    </p>
                </div>

                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <code
                        class="break-all rounded-md bg-muted px-3 py-2 text-sm"
                    >
                        {{ publicPagePath }}
                    </code>

                    <div class="flex shrink-0 gap-2">
                        <Button variant="outline" as-child>
                            <Link
                                :href="publicPagePath"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Preview
                                <ArrowUpRight class="size-4" />
                            </Link>
                        </Button>
                        <Button type="button" @click="copyPublicPageLink">
                            <Check v-if="copied" class="size-4" />
                            <Copy v-else class="size-4" />
                            {{ copied ? 'Copied' : 'Copy link' }}
                        </Button>
                    </div>
                </div>
            </section>

            <div class="space-y-6">
                <div class="grid gap-2">
                    <Label for="website_url">Website URL</Label>
                    <Input
                        id="website_url"
                        v-model="websiteUrl"
                        :disabled="isReadOnly"
                        type="url"
                        placeholder="https://example.com"
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-2" :message="websiteUrlError" />
                </div>

                <div class="grid gap-2">
                    <Label for="theme_color">Theme Color</Label>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            id="theme_color"
                            v-model="themeColor"
                            :disabled="isReadOnly"
                            type="color"
                            class="h-10 w-14 cursor-pointer rounded border bg-background p-1"
                        />
                        <Input
                            v-model="themeColor"
                            :disabled="isReadOnly"
                            type="text"
                            class="flex-1"
                            placeholder="#ffffff"
                        />
                    </div>
                    <InputError class="mt-2" :message="themeColorError" />
                </div>
            </div>
        </div>

        <div class="mt-10 flex items-center gap-4 border-t border-border pt-10">
            <Button type="submit" :disabled="isReadOnly || isSubmitting">
                Save Changes
            </Button>
        </div>
    </form>
</template>
