<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { loadSnapScript } from '@/lib/midtrans';
import { checkout, show } from '@/routes/billing';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Billing & plan',
                href: show(),
            },
        ],
    },
});

defineProps<{
    plan: {
        tier: 'free' | 'pro' | 'enterprise';
        expires_at: string | null;
        owned_workspaces: number;
        workspace_limit: number;
        monthly_price: number;
    };
    recentPayments: Array<{
        id: number;
        amount: string;
        status: string;
        settled_at: string | null;
        created_at: string;
    }>;
}>();

const isCheckingOut = ref(false);

const formatDate = (date: string | null): string => {
    if (!date) {
        return 'No expiry date';
    }

    return new Intl.DateTimeFormat('en', {
        dateStyle: 'medium',
    }).format(new Date(date));
};

const formatCurrency = (amount: number | string): string => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount));
};

const startCheckout = async (): Promise<void> => {
    if (isCheckingOut.value) {
        return;
    }

    isCheckingOut.value = true;

    try {
        const response = await axios.post(checkout.url());
        const { snap_token, client_key, snap_url } = response.data;

        await loadSnapScript(snap_url, client_key);

        if (!window.snap) {
            toast.error('Midtrans Snap SDK could not be loaded.');

            return;
        }

        window.snap.pay(snap_token, {
            onSuccess: () => {
                toast.success(
                    'Payment submitted. Pro activates after Midtrans confirms it.',
                );
                window.location.reload();
            },
            onPending: () => {
                toast.info(
                    'Payment pending. Pro activates after Midtrans confirms it.',
                );
                window.location.reload();
            },
            onError: () => {
                toast.error('Pro payment failed.');
            },
            onClose: () => {
                toast.info('Checkout closed. Your plan has not changed.');
            },
        });
    } catch (error: unknown) {
        const message =
            axios.isAxiosError(error) &&
            typeof error.response?.data?.message === 'string'
                ? error.response.data.message
                : 'Failed to start Pro checkout.';

        toast.error(message);
    } finally {
        isCheckingOut.value = false;
    }
};
</script>

<template>
    <Head title="Billing & plan" />

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Billing & plan"
            description="Manage the plan for the workspaces you own."
        />

        <section
            class="space-y-4 rounded-xl border bg-card p-6 text-card-foreground"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold capitalize">
                        {{ plan.tier }} account
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ plan.owned_workspaces }} of
                        {{ plan.workspace_limit }}
                        owned workspaces in use.
                    </p>
                    <p
                        v-if="plan.tier === 'pro'"
                        class="text-sm text-muted-foreground"
                    >
                        Pro access ends {{ formatDate(plan.expires_at) }}. Renew
                        manually to keep Pro.
                    </p>
                    <p
                        v-else-if="plan.tier === 'free'"
                        class="text-sm text-muted-foreground"
                    >
                        Free includes one owned workspace. Invited workspaces do
                        not count toward this limit. If Pro expires while you
                        own more than one, existing workspaces are kept, but
                        you cannot create another until you are back within the
                        Free allowance.
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        Enterprise limits are managed by your Syncdesk
                        agreement.
                    </p>
                </div>

                <Button
                    v-if="plan.tier !== 'enterprise'"
                    :disabled="isCheckingOut"
                    @click="startCheckout"
                >
                    {{
                        isCheckingOut
                            ? 'Starting checkout…'
                            : plan.tier === 'pro'
                              ? 'Renew Pro'
                              : 'Upgrade to Pro'
                    }}
                    · {{ formatCurrency(plan.monthly_price) }}/month
                </Button>
            </div>

            <p class="border-t pt-4 text-sm text-muted-foreground">
                Pro is a one-time monthly payment in this version. Automatic
                renewal is not enabled; the account owner must renew before the
                expiry date. A confirmed Pro account covers up to five owned
                workspaces at the same time. Switching workspaces does not free
                a slot, while workspaces you join as an invitee do not count
                toward your limit. Pro public profiles also hide the "Powered
                by Syncdesk" footer.
            </p>
        </section>

        <section
            class="space-y-4 rounded-xl border bg-card p-6 text-card-foreground"
        >
            <h2 class="text-lg font-semibold">Recent Pro payments</h2>

            <p
                v-if="recentPayments.length === 0"
                class="text-sm text-muted-foreground"
            >
                No Pro payments yet.
            </p>
            <div v-else class="divide-y">
                <div
                    v-for="payment in recentPayments"
                    :key="payment.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                >
                    <span>{{
                        formatDate(payment.settled_at || payment.created_at)
                    }}</span>
                    <span class="capitalize">{{ payment.status }}</span>
                    <span>{{ formatCurrency(payment.amount) }}</span>
                </div>
            </div>
        </section>
    </div>
</template>
