<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useSharedProps } from '@/composables/useSharedProps';
import type { Invoice } from '@/types';

defineProps<{
    metrics: {
        current_month_issued: string;
        unpaid: string;
        overdue: string;
        overdue_count: number;
        open_proformas: string;
        open_proformas_count: number;
        advance_tax_compliance_count: number;
    } | null;
    recent_invoices: Invoice[];
}>();
const { t } = useI18n();
const { companyOnboardingRequired } = useSharedProps();
const money = (value: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
    }).format(Number(value));
const badgeStatus = (invoice: Invoice) =>
    invoice.status === 'draft' ||
    invoice.status === 'cancelled' ||
    invoice.document_type === 'credit_note'
        ? invoice.status
        : (invoice.payment_summary?.state ?? invoice.status);
</script>

<template>
    <AppLayout :title="t('invoicing.dashboard.title')">
        <div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="t('invoicing.dashboard.title')"
                :description="t('invoicing.dashboard.subtitle')"
            >
                <template #actions
                    ><Link
                        v-if="!companyOnboardingRequired"
                        href="/proformas/create"
                        class="rounded-xl border border-primary px-4 py-2 text-xs font-semibold text-primary"
                        >{{ t('proformas.new') }}</Link
                    ><Link
                        v-if="!companyOnboardingRequired"
                        href="/invoices/create"
                        class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white"
                        >{{ t('invoices.new') }}</Link
                    ></template
                >
            </PageHeader>
            <EmptyState
                v-if="companyOnboardingRequired"
                :title="t('company.onboarding_title')"
                :description="t('company.onboarding_description')"
            >
                <Link
                    href="/invoicing/company"
                    class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white"
                    >{{ t('company.configure') }}</Link
                >
            </EmptyState>
            <template v-else-if="metrics">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.month') }}
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            {{ money(metrics.current_month_issued) }}
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('advance_tax.compliance_queue') }}
                        </p>
                        <p
                            class="mt-2 text-xl font-bold"
                            :class="
                                metrics.advance_tax_compliance_count
                                    ? 'text-error-red'
                                    : ''
                            "
                        >
                            {{ metrics.advance_tax_compliance_count }}
                        </p>
                        <Link
                            href="/advance-tax-documents"
                            class="mt-2 inline-block text-xs font-semibold text-primary"
                        >
                            {{ t('common.view_all') }}
                        </Link></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.unpaid') }}
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            {{ money(metrics.unpaid) }}
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.overdue') }} ({{
                                metrics.overdue_count
                            }})
                        </p>
                        <p class="mt-2 text-xl font-bold text-error-red">
                            {{ money(metrics.overdue) }}
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.open_proformas') }} ({{
                                metrics.open_proformas_count
                            }})
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            {{ money(metrics.open_proformas) }}
                        </p></Card
                    >
                </div>
                <Card>
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="font-heading font-bold">
                            {{ t('invoicing.dashboard.recent') }}
                        </h2>
                        <Link href="/invoices" class="text-xs text-primary">{{
                            t('common.view_all')
                        }}</Link>
                    </div>
                    <div
                        v-if="recent_invoices.length"
                        class="divide-y divide-outline-glass"
                    >
                        <Link
                            v-for="invoice in recent_invoices"
                            :key="invoice.id"
                            :href="`/invoices/${invoice.id}`"
                            class="flex items-center justify-between gap-4 py-3 text-sm"
                        >
                            <div>
                                <p class="font-semibold">
                                    {{ invoice.number ?? t('invoices.draft') }}
                                    · {{ invoice.client_name }}
                                </p>
                                <p class="text-xs text-on-surface-variant">
                                    {{ invoice.due_date || '—' }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <strong>{{
                                    money(invoice.total_with_vat)
                                }}</strong
                                ><StatusBadge :status="badgeStatus(invoice)">{{
                                    t(`status.${badgeStatus(invoice)}`)
                                }}</StatusBadge>
                            </div>
                        </Link>
                    </div>
                    <p v-else class="text-sm text-on-surface-variant">
                        {{ t('invoices.empty') }}
                    </p>
                </Card>
                <div class="flex flex-wrap gap-3">
                    <Link
                        href="/clients"
                        class="text-xs font-semibold text-primary"
                        >{{ t('nav.clients') }}</Link
                    ><Link
                        href="/projects"
                        class="text-xs font-semibold text-primary"
                        >{{ t('nav.projects') }}</Link
                    ><Link
                        href="/invoicing/company"
                        class="text-xs font-semibold text-primary"
                        >{{ t('nav.company') }}</Link
                    >
                </div>
            </template>
        </div>
    </AppLayout>
</template>
