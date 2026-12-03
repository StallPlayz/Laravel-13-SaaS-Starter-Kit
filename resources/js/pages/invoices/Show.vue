<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { setLayoutProps } from '@inertiajs/vue3';
import {
    FileText,
    Download,
    Send,
    CheckCircle2,
    AlertCircle,
    XCircle,
    CreditCard,
    Loader2,
} from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { loadSnapScript } from '@/lib/midtrans';

const props = defineProps<{
    workspace: any;
    invoice: any;
}>();

setLayoutProps({
    breadcrumbs: [
        {
            title: 'Invoices',
            href: `/workspaces/${props.workspace.slug}/invoices`,
        },
        {
            title: props.invoice.invoice_number,
            href: `/workspaces/${props.workspace.slug}/invoices/${props.invoice.id}`,
        },
    ],
});

const formatCurrency = (amount: number) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
};

const page = usePage();
const currentRole = computed(() => page.props.auth.currentRole as string);
const canManage = computed(
    () => currentRole.value === 'owner' || currentRole.value === 'admin',
);
const isPaying = ref(false);

const payWithMidtrans = async () => {
    if (props.invoice.status === 'paid' || isPaying.value) {
        return;
    }

    isPaying.value = true;

    try {
        const response = await axios.post(
            `/workspaces/${props.workspace.slug}/invoices/${props.invoice.id}/pay`,
        );

        const { snap_token, client_key, snap_url } = response.data;
        await loadSnapScript(snap_url, client_key);

        if (!window.snap) {
            toast.error('Midtrans Snap SDK could not be loaded.');

            return;
        }

        window.snap.pay(snap_token, {
            onSuccess: () => {
                toast.success('Payment completed successfully!');
                router.reload();
            },
            onPending: () => {
                toast.info('Payment pending. Please complete transaction.');
                router.reload();
            },
            onError: () => {
                toast.error('Payment failed. Please try again.');
            },
            onClose: () => {
                toast.info('Payment popup closed.');
            },
        });
    } catch (error: any) {
        toast.error(
            error?.response?.data?.message || 'Failed to initiate payment.',
        );
    } finally {
        isPaying.value = false;
    }
};

const updateStatus = (status: string) => {
    router.patch(
        `/workspaces/${props.workspace.slug}/invoices/${props.invoice.id}/status`,
        {
            status,
        },
        {
            preserveScroll: true,
        },
    );
};

const getStatusColor = (status: string) => {
    switch (status) {
        case 'paid':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200';
        case 'sent':
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200';
        case 'overdue':
            return 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200';
        case 'cancelled':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-200';
        default:
            return 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-200';
    }
};
</script>

<template>
    <Head :title="`Invoice ${invoice.invoice_number}`" />

    <div class="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="mb-8 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <h1 class="text-3xl font-bold tracking-tight text-foreground">
                    {{ invoice.invoice_number }}
                </h1>
                <span
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                    :class="getStatusColor(invoice.status)"
                >
                    {{ invoice.status.toUpperCase() }}
                </span>
            </div>

            <div class="flex items-center gap-2">
                <Button
                    v-if="invoice.status !== 'paid'"
                    variant="default"
                    class="bg-emerald-600 font-medium text-white shadow hover:bg-emerald-700"
                    :disabled="isPaying"
                    @click="payWithMidtrans"
                >
                    <Loader2
                        v-if="isPaying"
                        class="mr-2 h-4 w-4 animate-spin"
                    />
                    <CreditCard v-else class="mr-2 h-4 w-4" />
                    Pay Now
                </Button>

                <DropdownMenu v-if="canManage">
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline"> Update Status </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            @click="updateStatus('draft')"
                            :disabled="invoice.status === 'draft'"
                        >
                            <FileText class="mr-2 h-4 w-4" />
                            <span>Draft</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="updateStatus('sent')"
                            :disabled="invoice.status === 'sent'"
                        >
                            <Send class="mr-2 h-4 w-4 text-blue-500" />
                            <span>Mark as Sent</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="updateStatus('paid')"
                            :disabled="invoice.status === 'paid'"
                        >
                            <CheckCircle2
                                class="mr-2 h-4 w-4 text-emerald-500"
                            />
                            <span>Mark as Paid</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="updateStatus('overdue')"
                            :disabled="invoice.status === 'overdue'"
                        >
                            <AlertCircle class="mr-2 h-4 w-4 text-amber-500" />
                            <span>Mark as Overdue</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            @click="updateStatus('cancelled')"
                            :disabled="invoice.status === 'cancelled'"
                        >
                            <XCircle class="mr-2 h-4 w-4 text-red-500" />
                            <span>Cancel Invoice</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <Button variant="default">
                    <Download class="mr-2 h-4 w-4" />
                    Download PDF
                </Button>
            </div>
        </div>

        <div
            class="overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm"
        >
            <div class="p-8 sm:p-12">
                <div class="mb-12 flex items-start justify-between">
                    <div>
                        <h2 class="mb-2 text-2xl font-bold text-primary">
                            {{ workspace.name }}
                        </h2>
                        <p class="max-w-xs text-sm text-muted-foreground">
                            {{
                                workspace.settings?.description ||
                                'Workspace description'
                            }}
                        </p>
                    </div>
                    <div class="text-right">
                        <h3
                            class="mb-2 text-xl font-bold text-muted-foreground"
                        >
                            INVOICE
                        </h3>
                        <p class="font-medium">{{ invoice.invoice_number }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Issued:
                            {{
                                new Date(
                                    invoice.issue_date,
                                ).toLocaleDateString()
                            }}
                        </p>
                        <p
                            class="text-sm text-muted-foreground"
                            v-if="invoice.due_date"
                        >
                            Due:
                            {{
                                new Date(invoice.due_date).toLocaleDateString()
                            }}
                        </p>
                    </div>
                </div>

                <div class="mb-12">
                    <h4
                        class="mb-4 text-sm font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        Bill To
                    </h4>
                    <p class="text-lg font-medium">{{ invoice.client_name }}</p>
                    <p class="text-muted-foreground">
                        {{ invoice.client_email }}
                    </p>
                    <p
                        class="mt-2 text-muted-foreground"
                        v-if="invoice.project"
                    >
                        Project:
                        <span class="font-medium">{{
                            invoice.project.name
                        }}</span>
                    </p>
                </div>

                <div class="mb-12">
                    <table class="w-full text-left">
                        <thead class="border-b-2 border-muted">
                            <tr>
                                <th
                                    class="py-3 font-semibold text-muted-foreground"
                                >
                                    Description
                                </th>
                                <th
                                    class="py-3 text-center font-semibold text-muted-foreground"
                                >
                                    Qty
                                </th>
                                <th
                                    class="py-3 text-right font-semibold text-muted-foreground"
                                >
                                    Price
                                </th>
                                <th
                                    class="py-3 text-right font-semibold text-muted-foreground"
                                >
                                    Total
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-muted">
                            <tr v-for="item in invoice.items" :key="item.id">
                                <td class="py-4">{{ item.description }}</td>
                                <td class="py-4 text-center">
                                    {{ item.quantity }}
                                </td>
                                <td class="py-4 text-right">
                                    {{ formatCurrency(item.unit_price) }}
                                </td>
                                <td class="py-4 text-right font-medium">
                                    {{ formatCurrency(item.total) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end">
                    <div class="w-full max-w-sm space-y-3">
                        <div class="flex justify-between text-muted-foreground">
                            <span>Subtotal</span>
                            <span>{{ formatCurrency(invoice.subtotal) }}</span>
                        </div>
                        <div class="flex justify-between text-muted-foreground">
                            <span>Tax</span>
                            <span>{{ formatCurrency(invoice.tax) }}</span>
                        </div>
                        <div
                            class="flex justify-between border-t pt-3 text-xl font-bold"
                        >
                            <span>Total</span>
                            <span>{{ formatCurrency(invoice.total) }}</span>
                        </div>
                    </div>
                </div>

                <div
                    class="mt-16 border-t pt-8 text-sm text-muted-foreground"
                    v-if="invoice.notes"
                >
                    <h4 class="mb-2 font-semibold text-foreground">Notes</h4>
                    <p class="whitespace-pre-wrap">{{ invoice.notes }}</p>
                </div>
            </div>
        </div>
    </div>
</template>
