<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { Invoice, Pagination as PaginationType } from '@/types';
const props = defineProps<{
    invoices: PaginationType<Invoice>;
    filters: {
        search: string | null;
        status: string | null;
        client_id: number | null;
        settlement: string | null;
        document_type: string | null;
    };
    clients: { id: number; name: string }[];
    statuses: string[];
    settlement_states: string[];
    document_types: string[];
}>();
const { t } = useI18n();
const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    client_id: props.filters.client_id ?? '',
    settlement: props.filters.settlement ?? '',
    document_type: props.filters.document_type ?? '',
});
const search = () => router.get('/invoices', filters, { preserveState: true });
const money = (v: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
    }).format(Number(v));
const badgeStatus = (invoice: Invoice) =>
    invoice.status === 'draft' ||
    invoice.status === 'cancelled' ||
    invoice.document_type === 'credit_note'
        ? invoice.status
        : (invoice.payment_summary?.state ?? invoice.status);
</script>
<template>
    <AppLayout :title="t('invoices.title')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="t('invoices.title')"
                ><template #actions
                    ><Link
                        href="/proformas/create"
                        class="rounded-xl border border-primary px-4 py-2 text-xs font-semibold text-primary"
                        >{{ t('proformas.new') }}</Link
                    ><Link
                        href="/invoices/create"
                        class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white"
                        >{{ t('invoices.new') }}</Link
                    ></template
                ></PageHeader
            >
            <form class="grid gap-2 sm:grid-cols-6" @submit.prevent="search">
                <input
                    v-model="filters.search"
                    class="h-10 rounded-xl border border-outline-glass px-3 text-xs"
                    :placeholder="t('common.search')"
                /><select
                    v-model="filters.status"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="">{{ t('common.all') }}</option>
                    <option
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ t(`status.${status}`) }}
                    </option></select
                ><select
                    v-model="filters.document_type"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="">
                        {{ t('corrections.all_document_types') }}
                    </option>
                    <option
                        v-for="documentType in document_types"
                        :key="documentType"
                        :value="documentType"
                    >
                        {{ t(`corrections.document_type.${documentType}`) }}
                    </option></select
                ><select
                    v-model="filters.settlement"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="">{{ t('payments.all_states') }}</option>
                    <option
                        v-for="state in settlement_states"
                        :key="state"
                        :value="state"
                    >
                        {{ t(`status.${state}`) }}
                    </option></select
                ><select
                    v-model="filters.client_id"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="">{{ t('common.all_clients') }}</option>
                    <option
                        v-for="client in clients"
                        :key="client.id"
                        :value="client.id"
                    >
                        {{ client.name }}
                    </option></select
                ><button class="rounded-xl bg-primary px-4 text-xs text-white">
                    {{ t('common.search') }}
                </button>
            </form>
            <div
                v-if="invoices.data.length"
                class="overflow-hidden rounded-2xl border border-outline-glass bg-white"
            >
                <Link
                    v-for="invoice in invoices.data"
                    :key="invoice.id"
                    :href="`/invoices/${invoice.id}`"
                    class="grid grid-cols-[1fr_auto] items-center gap-3 border-b border-outline-glass p-4 text-sm last:border-0 sm:grid-cols-[1fr_1fr_auto_auto]"
                    ><strong>
                        {{ invoice.number ?? t('invoices.draft') }}
                        <span
                            v-if="invoice.document_type !== 'invoice'"
                            class="ml-1 text-xs font-normal text-on-surface-variant"
                            >{{
                                t(
                                    'corrections.document_type.' +
                                        invoice.document_type,
                                )
                            }}</span
                        > </strong
                    ><span>{{ invoice.client_name }}</span
                    ><span class="font-semibold">{{
                        money(invoice.total_with_vat)
                    }}</span
                    ><StatusBadge :status="badgeStatus(invoice)">{{
                        t(`status.${badgeStatus(invoice)}`)
                    }}</StatusBadge></Link
                >
            </div>
            <EmptyState v-else :title="t('invoices.empty')" /><Pagination
                :current-page="invoices.current_page"
                :last-page="invoices.last_page"
                :previous="invoices.prev_page_url"
                :next="invoices.next_page_url"
            /></div
    ></AppLayout>
</template>
