<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { formatDate } from '@/lib/date';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useSharedProps } from '@/composables/useSharedProps';
import type { Invoice } from '@/types';

const props = defineProps<{
    failed_deliveries?: { id: number; number: string }[];
    currency?: string;
    history?: { month: string; issued: number; received: number }[];
    month?: string;
    last_day?: string;
    matches?: { url: string; label: string | null }[];
    search?: string;
    upcoming?: { id: number; number: string; due: string }[];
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
const term = ref(props.search ?? '');
const currency = ref(props.currency ?? 'CZK');
const selected = ref(props.month ?? '');
const peak = computed(() =>
    Math.max(
        1,
        ...(props.history ?? []).flatMap((row) => [
            Math.abs(row.issued),
            Math.abs(row.received),
        ]),
    ),
);
const update = () =>
    router.get(
        '/dashboard',
        { search: term.value, month: selected.value, currency: currency.value },
        { preserveState: true },
    );
const { t, locale } = useI18n();
const monthLabel = (value: string) =>
    new Date(value + '-01T00:00:00Z').toLocaleDateString(locale.value, {
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
const { companyOnboardingRequired, auth } = useSharedProps();
const money = (value: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: props.currency ?? 'CZK',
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
        <div class="flex h-full flex-col gap-4 overflow-y-auto pb-8">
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
                <form
                    class="report-tools flex flex-wrap gap-2 text-sm"
                    @submit.prevent="update"
                >
                    <input
                        v-model="term"
                        type="search"
                        class="min-w-40 flex-1 rounded-xl border bg-white px-3 py-2"
                        :aria-label="t('workspace.find')"
                        :placeholder="t('workspace.find')"
                    />
                    <button
                        type="submit"
                        class="rounded-xl border px-3 font-semibold"
                    >
                        {{ t('common.search') }}
                    </button>
                    <select
                        v-model="currency"
                        class="rounded-lg border p-2"
                        :aria-label="t('workspace.currency')"
                        @change="update"
                    >
                        <option
                            v-for="c in ['CZK', 'EUR', 'USD', 'GBP']"
                            :key="c"
                        >
                            {{ c }}
                        </option></select
                    ><input
                        v-model="selected"
                        type="month"
                        class="rounded-xl border bg-white p-2"
                        :aria-label="t('workspace.period')"
                        @change="update"
                    />
                </form>
                <Card v-if="search"
                    ><Link
                        v-for="match in matches"
                        :key="match.url"
                        :href="match.url"
                        class="block border-b py-2 text-sm"
                        >{{ match.label ?? t('invoices.draft') }} ·
                        {{ t('nav.' + match.url.split('/')[1]) }}</Link
                    >
                    <p v-if="!matches?.length">{{ t('common.none') }}</p></Card
                >
                <Card
                    v-if="metrics.advance_tax_compliance_count"
                    class="flex flex-wrap gap-3 items-center border-amber-300"
                    ><p class="text-xs text-on-surface-variant">
                        {{ t('advance_tax.compliance_queue') }}
                    </p>
                    <p
                        class="text-xl font-bold"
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
                        class="inline-block text-xs font-semibold text-primary"
                    >
                        {{ t('common.view_all') }}
                    </Link></Card
                >
                <div
                    class="metrics grid gap-px grid-cols-2 lg:grid-cols-5 rounded-xl border border-outline-glass bg-outline-glass overflow-hidden shrink-0"
                >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('workspace.sales') }} ·
                            {{ month && monthLabel(month) }}
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            <Link
                                :href="
                                    '/invoices?view=sales&currency=' +
                                    currency +
                                    '&from=' +
                                    month +
                                    '-01&to=' +
                                    last_day
                                "
                                class="hover:underline"
                                >{{ money(metrics.current_month_issued) }}</Link
                            >
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('workspace.received') }} ·
                            {{ month && monthLabel(month) }}
                        </p>
                        <p class="mt-2 text-xl font-bold text-success">
                            {{ money(String(history?.at(-1)?.received ?? 0)) }}
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.unpaid') }}
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            <Link
                                :href="
                                    '/invoices?view=open&currency=' + currency
                                "
                                class="hover:underline"
                                >{{ money(metrics.unpaid) }}</Link
                            >
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.overdue') }} ({{
                                metrics.overdue_count
                            }})
                        </p>
                        <p
                            class="mt-2 text-xl font-bold"
                            :class="{ 'text-error-red': metrics.overdue_count }"
                        >
                            <Link
                                :href="
                                    '/invoices?view=overdue&currency=' +
                                    currency
                                "
                                class="hover:underline"
                                >{{ money(metrics.overdue) }}</Link
                            >
                        </p></Card
                    >
                    <Card
                        ><p class="text-xs text-on-surface-variant">
                            {{ t('invoicing.dashboard.open_proformas') }} ({{
                                metrics.open_proformas_count
                            }})
                        </p>
                        <p class="mt-2 text-xl font-bold">
                            <Link
                                :href="
                                    '/invoices?view=advances&currency=' +
                                    currency
                                "
                                class="hover:underline"
                                >{{ money(metrics.open_proformas) }}</Link
                            >
                        </p></Card
                    >
                </div>
                <Card
                    v-if="failed_deliveries?.length"
                    class="flex flex-wrap gap-3 text-sm"
                    ><strong>{{ t('invoicing_tools.failed') }}</strong>
                    <Link
                        v-for="doc in failed_deliveries"
                        :key="doc.id"
                        :href="'/invoices/' + doc.id"
                        class="font-semibold underline"
                        >{{ doc.number }}</Link
                    >
                </Card>
                <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
                    <Card
                        ><h2 class="font-semibold mb-3">
                            {{ t('ui.period') }}
                        </h2>
                        <p
                            v-if="history?.length === 6"
                            class="text-sm text-on-surface-variant mb-4"
                        >
                            {{
                                t('invoicing_tools.change', {
                                    month: monthLabel(history[4]!.month),
                                })
                            }}
                            · {{ t('workspace.sales') }}
                            {{
                                money(
                                    String(
                                        history[5]!.issued - history[4]!.issued,
                                    ),
                                )
                            }}
                            · {{ t('workspace.received') }}
                            {{
                                money(
                                    String(
                                        history[5]!.received -
                                            history[4]!.received,
                                    ),
                                )
                            }}
                        </p>
                        <div
                            class="mb-5 flex flex-wrap gap-4 text-sm font-semibold"
                        >
                            <span class="flex items-center gap-2"
                                ><i class="h-2 w-2 rounded-full bg-primary" />{{
                                    t('workspace.sales')
                                }}</span
                            >
                            <span class="flex items-center gap-2"
                                ><i
                                    class="h-2 w-2 rounded-full bg-emerald-400"
                                />{{ t('workspace.received') }}</span
                            >
                        </div>
                        <div
                            v-for="row in history"
                            :key="row.month"
                            class="mb-3 grid grid-cols-[6.8rem_1fr_auto] items-center gap-2 text-xs tabular-nums"
                        >
                            <span>{{ monthLabel(row.month) }}</span>
                            <div class="tracks space-y-1">
                                <div
                                    class="h-2 rounded-full"
                                    :class="
                                        row.issued < 0
                                            ? 'bg-error-red'
                                            : 'bg-primary'
                                    "
                                    :style="{
                                        width:
                                            (Math.abs(row.issued) / peak) *
                                                100 +
                                            '%',
                                    }"
                                ></div>
                                <div
                                    class="h-2 rounded-full"
                                    :class="
                                        row.received < 0
                                            ? 'bg-error-red'
                                            : 'bg-emerald-400'
                                    "
                                    :style="{
                                        width:
                                            (Math.abs(row.received) / peak) *
                                                100 +
                                            '%',
                                    }"
                                ></div>
                            </div>
                            <div class="text-right">
                                {{ money(String(row.issued)) }}<br /><span
                                    class="text-success"
                                    >{{ money(String(row.received)) }}</span
                                >
                            </div>
                        </div>
                    </Card>
                    <Card
                        ><h2 class="mb-3 font-semibold">
                            {{ t('workspace.upcoming') }}
                        </h2>
                        <Link
                            v-for="entry in upcoming"
                            :key="entry.id"
                            :href="'/invoices/' + entry.id"
                            class="flex justify-between gap-2 border-b py-3 text-sm"
                            ><strong>{{ entry.number }}</strong
                            >{{ formatDate(entry.due, locale) }}</Link
                        >
                        <p v-if="!upcoming?.length">
                            {{ t('common.none') }}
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
                                <p
                                    v-if="invoice.due_date"
                                    class="text-xs text-on-surface-variant"
                                    :class="{
                                        'text-error-red': invoice.overdue,
                                    }"
                                >
                                    {{
                                        invoice.overdue
                                            ? t('ui.overdue')
                                            : t('fields.due_date')
                                    }}
                                    · {{ formatDate(invoice.due_date, locale) }}
                                </p>
                            </div>
                            <div
                                class="flex flex-col items-end gap-2 sm:flex-row sm:items-center"
                            >
                                <strong>{{
                                    money(invoice.total_with_vat)
                                }}</strong><StatusBadge
                                    :status="badgeStatus(invoice)"
                                    >{{
                                        t(`status.${badgeStatus(invoice)}`)
                                    }}</StatusBadge
                                >
                            </div>
                        </Link>
                    </div>
                    <p v-else class="text-sm text-on-surface-variant">
                        {{ t('invoices.empty') }}
                    </p>
                </Card>
                <div class="flex flex-wrap gap-3">
                    <Link
                        v-if="auth.user"
                        href="/recurring-invoices"
                        class="text-xs font-semibold text-primary"
                        >{{ t('workspace.schedules') }}</Link
                    >
                    <Link
                        href="/clients"
                        class="text-xs font-semibold text-primary"
                        >{{ t('nav.clients') }}</Link><Link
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
<style scoped>
@media (max-width: 639px) {
    .report-tools {
        display: grid;
        grid-template-columns: 1fr auto;
    }
    .report-tools input {
        min-width: 0;
        width: 100%;
    }
    .report-tools select {
        grid-row: 2;
        grid-column: 2;
    }
    .report-tools input[type='month'] {
        grid-row: 2;
        grid-column: 1;
    }
}

.tracks {
    background: linear-gradient(
        to bottom,
        var(--color-surface-container-low) 0 40%,
        transparent 40% 60%,
        var(--color-surface-container-low) 60%
    );
}

.metrics > section {
    border: 0;
    border-radius: 0;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}
@media (max-width: 1023px) {
    .metrics > section:last-child {
        grid-column: span 2;
    }
}
.metrics > section {
    padding: 16px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
}
.metrics a:after {
    content: '';
    position: absolute;
    inset: 0;
}
.metrics a:focus-visible:after {
    outline: 2px solid var(--color-primary);
    outline-offset: -3px;
}
.metrics > section:has(a):hover {
    background: var(--color-surface-container-low);
}
</style>
