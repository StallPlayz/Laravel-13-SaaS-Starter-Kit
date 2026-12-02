<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowLeftRight, Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    destroy,
    impersonate,
    index,
    store,
} from '@/routes/admin/simulation-accounts';

type SimulationAccount = {
    id: number;
    name: string;
    email: string;
    created_at: string;
};

defineProps<{
    accounts: SimulationAccount[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Simulation Accounts',
                href: index(),
            },
        ],
    },
});

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(store.url(), {
        onSuccess: () => form.reset('password', 'password_confirmation'),
    });
};

const startSimulation = (account: SimulationAccount) => {
    router.post(impersonate.url({ user: account.id }));
};

const deleteAccount = (account: SimulationAccount) => {
    if (
        window.confirm(
            `Delete simulation account "${account.name}"? Its simulation data will also be deleted.`,
        )
    ) {
        router.delete(destroy.url({ user: account.id }));
    }
};
</script>

<template>
    <Head title="Simulation Accounts" />

    <div class="space-y-6 p-8">
        <header class="space-y-2">
            <h1 class="text-3xl font-bold tracking-tight text-foreground">
                Simulation Accounts
            </h1>
            <p class="max-w-3xl text-sm text-muted-foreground">
                Create dedicated accounts for testing user flows. They are
                pre-verified, excluded from Global Users, and can be removed
                here.
            </p>
        </header>

        <div
            class="grid gap-6 xl:grid-cols-[minmax(18rem,0.8fr)_minmax(0,1.2fr)]"
        >
            <Card class="h-fit">
                <CardHeader>
                    <CardTitle>Create account</CardTitle>
                    <CardDescription>
                        Use an email in the format syncdesk.name@gmail.com. No
                        verification code is required.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="grid gap-4" @submit.prevent="submit">
                        <div class="grid gap-2">
                            <Label for="name">Name</Label>
                            <Input
                                id="name"
                                v-model="form.name"
                                type="text"
                                autocomplete="name"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="email">Simulation email</Label>
                            <Input
                                id="email"
                                v-model="form.email"
                                type="email"
                                autocomplete="off"
                                placeholder="syncdesk.demo@gmail.com"
                                required
                            />
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="password">Password</Label>
                            <Input
                                id="password"
                                v-model="form.password"
                                type="password"
                                autocomplete="new-password"
                                required
                            />
                            <InputError :message="form.errors.password" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="password_confirmation"
                                >Confirm password</Label
                            >
                            <Input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                required
                            />
                        </div>

                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Creating…'
                                    : 'Create simulation account'
                            }}
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Saved accounts</CardTitle>
                    <CardDescription>
                        Switch into an account to test the application, then use
                        “Switch account” to return to the admin dashboard.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div v-if="accounts.length" class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead
                                class="text-xs text-muted-foreground uppercase"
                            >
                                <tr class="border-b">
                                    <th class="px-3 py-3">Name</th>
                                    <th class="px-3 py-3">Email</th>
                                    <th class="px-3 py-3">Created</th>
                                    <th class="px-3 py-3 text-right">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="account in accounts"
                                    :key="account.id"
                                >
                                    <td class="px-3 py-4 font-medium">
                                        {{ account.name }}
                                    </td>
                                    <td class="px-3 py-4 text-muted-foreground">
                                        {{ account.email }}
                                    </td>
                                    <td class="px-3 py-4 text-muted-foreground">
                                        {{
                                            new Date(
                                                account.created_at,
                                            ).toLocaleDateString()
                                        }}
                                    </td>
                                    <td class="space-x-2 px-3 py-4 text-right">
                                        <Button
                                            type="button"
                                            size="sm"
                                            @click="startSimulation(account)"
                                        >
                                            <ArrowLeftRight
                                                class="mr-2 size-4"
                                            />
                                            Login as
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="destructive"
                                            :aria-label="`Delete ${account.name}`"
                                            @click="deleteAccount(account)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p
                        v-else
                        class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
                    >
                        No simulation accounts yet.
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
