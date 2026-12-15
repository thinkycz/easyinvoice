<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import {
    Copy,
    Download,
    SlidersHorizontal,
    FileText,
    Clock,
    CircleAlert,
    CheckCircle,
    FilePen,
    Files,
    Ban,
} from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { Invoice, Pagination as PaginationType } from '@/types';
const props = defineProps<{
    today: string;
    summaries: Record<
        string,
        { records: number; currency: string; amount: string | number | null }[]
    >;
    invoices: PaginationType<Invoice>;
    filters: {
        sort: string;
        from: string | null;
        to: string | null;
        view: string | null;
        currency: string | null;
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
const { t, locale } = useI18n();
const shortcuts = [
    ['all', 'common.all', ''],
    ['open', 'invoicing.dashboard.unpaid', '?view=open'],
    ['overdue', 'ui.overdue', '?view=overdue'],
    ['paid', 'status.paid', '?status=paid&document_type=invoice'],
    ['draft', 'ui.drafts', '?status=draft'],
    [
        'proforma',
        'corrections.document_type.proforma',
        '?document_type=proforma',
    ],
    ['cancelled', 'status.cancelled', '?status=cancelled'],
] as const;
const lateDays = (date: string) =>
    Math.round((Date.parse(props.today) - Date.parse(date)) / 86400000);

const filters = reactive({
    sort: props.filters.sort,
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    currency: props.filters.currency ?? '',
    view: props.filters.view ?? '',
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    client_id: props.filters.client_id ?? '',
    settlement: props.filters.settlement ?? '',
    document_type: props.filters.document_type ?? '',
});
import { useSharedProps } from '@/composables/useSharedProps';
const { activeCompany } = useSharedProps();
const filterKey = 'invoice-filter-' + activeCompany.value?.id;
const saved = reactive({ available: !!sessionStorage.getItem(filterKey) });
function saveFilter() {
    sessionStorage.setItem(filterKey, JSON.stringify(filters));
    saved.available = true;
}
function loadFilter() {
    Object.assign(
        filters,
        JSON.parse(sessionStorage.getItem(filterKey) ?? '{}'),
    );
    advanced.value = true;
    search();
}
const selected = ref<number[]>([]);
const eligible = computed(() =>
    props.invoices.data
        .filter((doc) => ['paid', 'issued'].includes(doc.status))
        .map((doc) => doc.id),
);
watch(
    () => props.invoices,
    () => (selected.value = []),
);
function datePreset(offset: number) {
    const [year, month] = props.today.split('-').map(Number);
    filters.from = new Date(Date.UTC(year!, month! - 1 + offset, 1))
        .toISOString()
        .slice(0, 10);
    filters.to = new Date(Date.UTC(year!, month! + offset, 0))
        .toISOString()
        .slice(0, 10);
    search();
}
const icons = {
    all: Files,
    open: Clock,
    overdue: CircleAlert,
    paid: CheckCircle,
    draft: FilePen,
    proforma: FileText,
    cancelled: Ban,
};
const activeShortcut = computed(() => {
    const { view, status, document_type: type } = props.filters;
    if (view === 'open' || view === 'overdue') return view;
    if (view) return null;
    if (status === 'draft' || status === 'cancelled') return status;
    if (status === 'paid' && type === 'invoice') return 'paid';
    if (type === 'proforma') return 'proforma';
    return !status && !type ? 'all' : null;
});
const activeFilters = computed(() =>
    Object.entries(props.filters).some(
        ([key, value]) => key !== 'sort' && !!value,
    ),
);
const advanced = ref(
    activeShortcut.value === null ||
        !!(
            props.filters.from ||
            props.filters.to ||
            props.filters.currency ||
            props.filters.client_id ||
            props.filters.settlement
        ),
);
const search = () =>
    router.get(
        '/invoices',
        Object.fromEntries(
            Object.entries(filters).filter(
                ([k, val]) => val !== '' && !(k === 'sort' && val === 'latest'),
            ),
        ),
        { preserveState: true },
    );
const money = (v: string, currency: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: currency,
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
        ><div class="flex h-full flex-col gap-4 overflow-y-auto pb-8">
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
            <div
                class="shortcuts grid grid-cols-2 lg:grid-cols-7 border rounded-xl bg-surface-container-lowest overflow-hidden shrink-0"
            >
                <Link
                    v-for="[key, label, url] in shortcuts"
                    :key="key"
                    :href="'/invoices' + url"
                    class="p-3 text-xs hover:bg-surface-container-low [overflow-wrap:anywhere]"
                    :aria-current="activeShortcut === key ? 'page' : undefined"
                >
                    <component
                        :is="icons[key]"
                        class="mb-2 hidden lg:block text-primary"
                        :size="19"
                    />
                    <span
                        class="flex justify-between gap-1 font-semibold"
                        :class="{
                            'text-error-red':
                                key === 'overdue' && summaries[key].length,
                        }"
                        >{{ t(label) }}
                        <b>{{
                            summaries[key].reduce(
                                (n, g) => n + Number(g.records),
                                0,
                            )
                        }}</b></span
                    >
                    <template v-if="key !== 'all'"
                        ><div
                            v-for="group in summaries[key]"
                            :key="group.currency"
                            class="tabular-nums mt-1 text-on-surface-variant"
                        >
                            {{ money(String(group.amount), group.currency) }}
                        </div></template
                    >
                </Link>
            </div>
            <form
                class="toolbar flex gap-2 flex-wrap text-sm"
                @submit.prevent="search"
            >
                <input
                    type="search"
                    v-model="filters.search"
                    class="flex-1 min-w-32 h-10 rounded-xl border border-outline-glass px-3 text-xs"
                    :aria-label="t('common.search')"
                    :placeholder="t('common.search')"
                /><button class="rounded-xl bg-primary px-4 text-xs text-white">
                    {{ t('common.search') }}
                </button>
                <button
                    type="button"
                    class="flex items-center px-3 gap-2 rounded-lg border font-medium"
                    :aria-expanded="advanced"
                    aria-controls="invoice-filters"
                    @click="advanced = !advanced"
                >
                    <SlidersHorizontal :size="16" />{{ t('ui.filters') }}
                </button>
                <select
                    v-model="filters.sort"
                    :aria-label="t('ui.sort')"
                    @change="search"
                    class="ml-auto"
                >
                    <option
                        v-for="sort in ['latest', 'oldest', 'due']"
                        :key="sort"
                        :value="sort"
                    >
                        {{ t('ui.' + sort) }}
                    </option>
                </select>
                <Link
                    v-if="activeFilters"
                    href="/invoices"
                    class="text-primary underline self-center px-2"
                    >{{ t('ui.clear') }}</Link
                >
                <div
                    id="invoice-filters"
                    v-show="advanced"
                    class="w-full p-4 mt-2 rounded-xl border bg-surface-container-lowest"
                >
                    <div class="grid gap-3 sm:grid-cols-4">
                        <div
                            class="flex flex-wrap items-end gap-3 text-xs sm:col-span-4"
                        >
                            <select
                                v-model="filters.currency"
                                class="rounded-lg border p-2"
                                :aria-label="t('workspace.currency')"
                            >
                                <option value="">
                                    {{ t('workspace.currency') }}
                                </option>
                                <option
                                    v-for="c in ['CZK', 'EUR', 'USD', 'GBP']"
                                    :key="c"
                                >
                                    {{ c }}
                                </option></select
                            ><label
                                >{{ t('workspace.from')
                                }}<input
                                    type="date"
                                    class="block rounded border bg-white p-2"
                                    v-model="filters.from"
                            /></label>
                            <label
                                >{{ t('workspace.to')
                                }}<input
                                    type="date"
                                    class="block rounded border bg-white p-2"
                                    v-model="filters.to"
                            /></label>
                            <button
                                v-if="filters.view"
                                type="button"
                                class="text-primary underline"
                                @click="
                                    filters.view = '';
                                    search();
                                "
                            >
                                {{ t('common.view_all') }}
                            </button>
                            <button type="button" @click="datePreset(0)">
                                {{ t('invoicing_tools.this_month') }}
                            </button>
                            <button type="button" @click="datePreset(-1)">
                                {{ t('invoicing_tools.last_month') }}
                            </button>
                            <button type="button" @click="saveFilter">
                                {{ t('workspace.filter') }}
                            </button>
                            <button
                                v-if="saved.available"
                                type="button"
                                @click="loadFilter"
                            >
                                {{ t('workspace.load') }}
                            </button>
                        </div>
                        <select
                            v-model="filters.status"
                            @change="filters.view = ''"
                            :aria-label="t('ui.filter_status')"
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
                            @change="filters.view = ''"
                            :aria-label="t('corrections.all_document_types')"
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
                                {{
                                    t(
                                        `corrections.document_type.${documentType}`,
                                    )
                                }}
                            </option></select
                        ><select
                            v-model="filters.settlement"
                            :aria-label="t('payments.all_states')"
                            class="rounded-xl border border-outline-glass px-3 text-xs"
                        >
                            <option value="">
                                {{ t('payments.all_states') }}
                            </option>
                            <option
                                v-for="state in settlement_states"
                                :key="state"
                                :value="state"
                            >
                                {{ t(`status.${state}`) }}
                            </option></select
                        ><select
                            v-model="filters.client_id"
                            :aria-label="t('common.all_clients')"
                            class="rounded-xl border border-outline-glass px-3 text-xs"
                        >
                            <option value="">
                                {{ t('common.all_clients') }}
                            </option>
                            <option
                                v-for="client in clients"
                                :key="client.id"
                                :value="client.id"
                            >
                                {{ client.name }}
                            </option>
                        </select>
                    </div>
                    <button
                        class="mt-4 rounded-lg bg-primary px-4 py-2 text-white"
                    >
                        {{ t('ui.apply') }}
                    </button>
                </div>
            </form>
            <div
                v-if="eligible.length"
                class="flex items-center flex-wrap gap-3 text-sm px-3"
            >
                <label class="flex gap-2 items-center py-1"
                    ><input
                        type="checkbox"
                        class="size-4"
                        :checked="selected.length === eligible.length"
                        :indeterminate="
                            selected.length > 0 &&
                            selected.length < eligible.length
                        "
                        @change="
                            selected =
                                selected.length === eligible.length
                                    ? []
                                    : [...eligible]
                        "
                    />{{ t('invoicing_tools.select') }}</label
                >
                <a
                    v-if="selected.length"
                    download
                    :href="
                        '/invoices/pdfs?' +
                        selected.map((id) => 'ids[]=' + id).join('&')
                    "
                    class="font-semibold underline"
                    >{{ t('invoicing_tools.download') }} ({{
                        selected.length
                    }}
                    PDF)</a
                >
            </div>
            <div
                v-if="invoices.data.length"
                class="shrink-0 overflow-hidden rounded-xl border border-outline-glass bg-white"
            >
                <div
                    v-for="invoice in invoices.data"
                    :key="invoice.id"
                    class="invoice-row flex flex-wrap items-center gap-2 p-3 border-b last:border-0 hover:bg-surface-container-low"
                >
                    <input
                        v-if="eligible.includes(invoice.id)"
                        type="checkbox"
                        class="size-4"
                        v-model="selected"
                        :value="invoice.id"
                        :aria-label="
                            t('invoicing_tools.select_one') +
                            ' ' +
                            invoice.number
                        "
                    />
                    <Link
                        :href="`/invoices/${invoice.id}`"
                        class="invoice-info grid flex-1 min-w-0 grid-cols-2 items-center gap-3 text-sm [overflow-wrap:anywhere] lg:grid-cols-[1fr_1.4fr_1fr_1fr_110px]"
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
                        ><span
                            class="text-xs text-on-surface-variant"
                            :class="{ 'text-error-red': invoice.overdue }"
                            ><template v-if="invoice.due_date">{{
                                invoice.overdue
                                    ? t('ui.late', {
                                          days: lateDays(invoice.due_date),
                                      })
                                    : t('fields.due_date') +
                                      ' ' +
                                      new Date(
                                          invoice.due_date,
                                      ).toLocaleDateString(locale, {
                                          timeZone: 'UTC',
                                      })
                            }}</template></span
                        ><span class="font-semibold text-right tabular-nums"
                            >{{ money(invoice.total_with_vat, invoice.currency)
                            }}<small
                                class="block text-on-surface-variant"
                                v-if="
                                    invoice.payment_summary?.state === 'partial'
                                "
                                >{{ t('payments.remaining') }}
                                {{
                                    money(
                                        invoice.payment_summary.amount_due,
                                        invoice.currency,
                                    )
                                }}</small
                            ></span
                        ><StatusBadge
                            class="justify-self-end"
                            :status="badgeStatus(invoice)"
                            >{{
                                t(`status.${badgeStatus(invoice)}`)
                            }}</StatusBadge
                        ></Link
                    >
                    <div
                        class="row-actions flex items-center justify-end gap-1 text-primary sm:w-24"
                    >
                        <a
                            v-if="invoice.status !== 'draft'"
                            :href="'/invoices/' + invoice.id + '/pdf'"
                            download
                            class="p-2 rounded-lg hover:bg-surface-container"
                            :title="t('ui.download_pdf')"
                            :aria-label="
                                t('ui.download_pdf') + ' ' + invoice.number
                            "
                            ><Download :size="17"
                        /></a>
                        <button
                            v-if="
                                ['invoice', 'proforma'].includes(
                                    invoice.document_type,
                                )
                            "
                            type="button"
                            class="p-2 rounded-lg hover:bg-surface-container"
                            :title="t('workspace.duplicate')"
                            :aria-label="
                                t('workspace.duplicate') +
                                ' ' +
                                (invoice.number ?? invoice.client_name)
                            "
                            @click="
                                router.post(
                                    '/invoices/' + invoice.id + '/duplicate',
                                )
                            "
                        >
                            <Copy :size="17" />
                        </button>
                    </div>
                </div>
            </div>
            <EmptyState
                v-else
                :title="t('invoices.empty')"
                :description="activeFilters ? t('ui.empty_hint') : undefined"
            /><Pagination
                :current-page="invoices.current_page"
                :last-page="invoices.last_page"
                :previous="invoices.prev_page_url"
                :next="invoices.next_page_url"
            /></div
    ></AppLayout>
</template>
<style scoped>
@media (max-width: 1023px) {
    .invoice-info {
        grid-template-columns: minmax(0, 1fr) minmax(0, auto);
        gap: 5px 10px;
    }
    .invoice-info > strong {
        color: var(--color-primary);
    }
    .invoice-info > :nth-child(2) {
        grid-column: 1;
        grid-row: 2;
        font-weight: 600;
    }
    .invoice-info > :nth-child(3) {
        grid-column: 1/-1;
        grid-row: 3;
    }
    .invoice-info > :nth-child(4) {
        grid-column: 2;
        grid-row: 1;
    }
    .invoice-info > :last-child {
        grid-column: 2;
        grid-row: 2;
    }
}
@media (max-width: 639px) {
    .invoice-row {
        position: relative;
    }
    .invoice-info > :nth-child(3) {
        padding-right: 86px;
        min-height: 32px;
        display: flex;
        align-items: center;
    }
    .row-actions {
        position: absolute;
        bottom: 6px;
        right: 8px;
    }
    .row-actions a,
    .row-actions button {
        padding: 10px;
    }
}

@media (max-width: 639px) {
    .toolbar input[type='search'] {
        flex-basis: 65%;
    }
    .toolbar > select {
        max-width: 60%;
        margin-left: 0;
    }
    .toolbar > button {
        flex-grow: 1;
    }
}

.shortcuts {
    gap: 1px;
    background: var(--color-outline-glass);
}
.shortcuts a {
    background: var(--color-surface-container-lowest);
}
.shortcuts a:hover,
.shortcuts a[aria-current] {
    background: var(--color-surface-container);
}
.shortcuts a[aria-current] {
    box-shadow: inset 0 -3px var(--color-primary);
    color: var(--color-primary);
}
@media (max-width: 1023px) {
    .shortcuts a:first-child {
        grid-column: span 2;
    }
    .shortcuts a {
        padding: 9px 13px;
    }
}
</style>
