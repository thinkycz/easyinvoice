<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type {
    AdvanceTaxComplianceItem,
    AdvanceTaxDeliveryIssue,
    AdvanceTaxRefundIssue,
    Invoice,
    Pagination as PaginationType,
} from '@/types';

defineProps<{
    documents: PaginationType<Invoice>;
    compliance_items: AdvanceTaxComplianceItem[];
    delivery_issues: AdvanceTaxDeliveryIssue[];
    refund_issues: AdvanceTaxRefundIssue[];
    compliance_count: number;
}>();
const { t } = useI18n();
const processingPayment = ref<number | null>(null);
const money = (value: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
    }).format(Number(value));
const generate = (item: AdvanceTaxComplianceItem) => {
    processingPayment.value = item.payment_id;
    router.post(
        `/proformas/${item.proforma_id}/payments/${item.payment_id}/advance-tax-document`,
        {},
        { onFinish: () => (processingPayment.value = null) },
    );
};
</script>

<template>
    <AppLayout :title="t('advance_tax.title')">
        <div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="t('advance_tax.title')"
                :description="t('advance_tax.subtitle')"
            />

            <Card v-if="compliance_count" class="border-warning-yellow/40">
                <h2 class="font-heading font-bold">
                    {{ t('advance_tax.compliance_queue') }} ({{
                        compliance_count
                    }})
                </h2>
                <div class="mt-4 divide-y divide-outline-glass">
                    <div
                        v-for="item in compliance_items"
                        :key="item.payment_id"
                        class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="text-sm">
                            <Link
                                :href="`/invoices/${item.proforma_id}`"
                                class="font-semibold text-primary"
                                >{{ item.proforma_number }}</Link
                            >
                            · {{ money(item.amount) }} · {{ item.paid_on }}
                            <p
                                v-if="item.state === 'manual_review'"
                                class="mt-1 text-xs text-error-red"
                            >
                                {{
                                    t(
                                        `advance_tax.review_reason.${item.reason}`,
                                    )
                                }}
                            </p>
                        </div>
                        <button
                            v-if="item.state === 'eligible'"
                            class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white disabled:opacity-50"
                            :disabled="processingPayment === item.payment_id"
                            @click="generate(item)"
                        >
                            {{ t('advance_tax.generate') }}
                        </button>
                        <StatusBadge v-else status="cancelled">{{
                            t('advance_tax.manual_review')
                        }}</StatusBadge>
                    </div>
                    <Link
                        v-for="issue in delivery_issues"
                        :key="`${issue.invoice_id}-${issue.state}`"
                        :href="`/invoices/${issue.invoice_id}`"
                        class="flex items-center justify-between gap-3 py-3 text-sm"
                    >
                        <span
                            >{{ issue.number }} ·
                            {{ t(`advance_tax.${issue.state}`) }}</span
                        >
                        <span class="text-primary">{{ t('common.view') }}</span>
                    </Link>
                    <Link
                        v-for="issue in refund_issues"
                        :key="`refund-${issue.refund_id}-${issue.state}`"
                        :href="`/invoices/${issue.proforma_id}`"
                        class="flex items-center justify-between gap-3 py-3 text-sm"
                    >
                        <span
                            >{{ issue.proforma_number }} ·
                            {{ money(issue.amount) }} ·
                            {{ t(`advance_tax.${issue.state}`) }}</span
                        >
                        <span class="text-primary">{{ t('common.view') }}</span>
                    </Link>
                </div>
            </Card>

            <EmptyState
                v-else
                :title="t('advance_tax.compliant')"
                :description="t('advance_tax.compliant_description')"
            />

            <Card>
                <h2 class="font-heading font-bold">
                    {{ t('advance_tax.documents') }}
                </h2>
                <div
                    v-if="documents.data.length"
                    class="mt-4 divide-y divide-outline-glass"
                >
                    <Link
                        v-for="document in documents.data"
                        :key="document.id"
                        :href="`/invoices/${document.id}`"
                        class="grid gap-2 py-3 text-sm sm:grid-cols-[1fr_1fr_auto]"
                    >
                        <strong>{{ document.number }}</strong>
                        <span>{{ document.client_name }}</span>
                        <span>{{ money(document.total_with_vat) }}</span>
                    </Link>
                </div>
                <p v-else class="mt-4 text-sm text-on-surface-variant">
                    {{ t('advance_tax.no_documents') }}
                </p>
                <Pagination
                    class="mt-4"
                    :current-page="documents.current_page"
                    :last-page="documents.last_page"
                    :previous="documents.prev_page_url"
                    :next="documents.next_page_url"
                />
            </Card>
        </div>
    </AppLayout>
</template>
