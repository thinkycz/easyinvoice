<script setup lang="ts">
import {
    computed,
    reactive,
    watch,
    ref,
    onBeforeUnmount,
    onMounted,
} from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PdfPreview from '@/components/ui/PdfPreview.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import {
    FileText,
    Building2,
    UserRound,
    Copy,
    ChevronUp,
    Trash2,
    Eye,
} from '@lucide/vue';
import Select from '@/components/ui/Select.vue';
import ModalOverlay from '@/components/ui/ModalOverlay.vue';
import {
    adjustedUnitPrice,
    calculateInvoicePreview,
} from '@/lib/invoiceCalculator';
import type { Invoice, InvoiceItem } from '@/types';
import SupplierFields from '@/components/SupplierFields.vue';
import CustomerFields from '@/components/CustomerFields.vue';
import { blankSupplier, blankCustomer } from '@/lib/parties';
import { workspaceRequest } from '@/lib/workspace';
import { useSharedProps } from '@/composables/useSharedProps';
const { activeCompany } = useSharedProps();
const props = defineProps<{
    catalog?: {
        description: string;
        unit: string;
        unit_price_without_vat: number | string;
        vat_rate: number | string;
    }[];
    workspace_scope?: string;
    revision?: number;
    working_copy?: string | null;
    invoice: Invoice | null;
    document_type?: 'invoice' | 'proforma';
    clients: {
        search?: string;
        id: number;
        name: string;
        payment_due_days: number | null;
    }[];
    projects: {
        id: number;
        client_id: number;
        name: string;
        payment_due_days: number | null;
    }[];
    vat_rates: string[];
    is_vat_payer: boolean;
    default_due_days: number;
    defaults: {
        issue_date: string;
        tax_date: string | null;
        due_date: string;
    } | null;
}>();
const { t } = useI18n();
const isProforma = computed(
    () =>
        props.document_type === 'proforma' ||
        props.invoice?.document_type === 'proforma',
);
const pageTitle = computed(() =>
    isProforma.value
        ? props.invoice
            ? t('proformas.edit')
            : t('proformas.new')
        : props.invoice
          ? t('invoices.edit')
          : t('invoices.new'),
);
const supplier = reactive(blankSupplier());
const customer = reactive(blankCustomer());
const inline = ref(props.clients.length === 0);
const instant = computed(() => !props.invoice && !isProforma.value);
const payer = computed(() =>
    activeCompany.value ? props.is_vat_payer : supplier.is_vat_payer,
);
const blankItem = (): InvoiceItem => ({
    description: '',
    quantity: '1.000',
    unit: 'ks',
    unit_price_without_vat: '0.00',
    vat_rate: payer.value ? '21.00' : '0.00',
});
const form = reactive({
    currency: props.invoice?.currency ?? 'CZK',
    exchange_rate: props.invoice?.exchange_rate ?? '',
    rate_date:
        props.invoice?.rate_date ??
        props.defaults?.tax_date ??
        props.invoice?.tax_date ??
        '',
    client_id: props.invoice?.client_id ?? '',
    project_id: props.invoice?.project_id ?? '',
    issue_date: props.invoice?.issue_date ?? props.defaults?.issue_date ?? '',
    tax_date: props.invoice?.tax_date ?? props.defaults?.tax_date ?? '',
    due_date: props.invoice?.due_date ?? props.defaults?.due_date ?? '',
    notes: props.invoice?.notes ?? '',
    items: props.invoice?.items?.map(
        ({
            description,
            quantity,
            unit,
            unit_price_without_vat,
            vat_rate,
        }) => ({
            description,
            quantity,
            unit,
            unit_price_without_vat,
            vat_rate,
        }),
    ) ?? [blankItem()],
});
const clientOptions = computed(() =>
    props.clients
        .filter(
            (c) =>
                c.id === Number(form.client_id) ||
                (c.name + ' ' + (c.search ?? ''))
                    .toLowerCase()
                    .includes(clientSearch.value.toLowerCase()),
        )
        .map((c) => ({ value: String(c.id), label: c.name })),
);
const projectOptions = computed(() =>
    props.projects
        .filter((p) => p.client_id === Number(form.client_id))
        .map((p) => ({ value: String(p.id), label: p.name })),
);
const rateOptions = computed(() =>
    (payer.value
        ? props.vat_rates.filter((rate) => Number(rate) > 0)
        : ['0.00']
    ).map((v) => ({
        value: v,
        label: `${Number(v)} %`,
    })),
);
const preview = computed(() =>
    calculateInvoicePreview(form.items, payer.value),
);
const money = (v: number) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: form.currency,
    }).format(v);
watch(
    () => form.client_id,
    () => {
        if (
            !props.projects.some(
                (p) =>
                    p.id === Number(form.project_id) &&
                    p.client_id === Number(form.client_id),
            )
        )
            form.project_id = '';
    },
);
const quoteError = ref(false),
    gettingRate = ref(false);
async function quote() {
    const { currency, rate_date } = form;
    gettingRate.value = true;
    quoteError.value = false;
    try {
        const response = await workspaceRequest('/exchange-rates', {
            currency,
            date: rate_date,
        });
        if (!response.ok) throw Error();
        const data = await response.json();
        if (currency === form.currency && rate_date === form.rate_date) {
            form.exchange_rate = data.rate;
            form.rate_date = data.date;
        }
    } catch {
        quoteError.value = true;
    } finally {
        gettingRate.value = false;
    }
}
const updateDueDate = () => {
    if (!form.issue_date) return;
    const project = props.projects.find(
        (candidate) => candidate.id === Number(form.project_id),
    );
    const client = props.clients.find(
        (candidate) => candidate.id === Number(form.client_id),
    );
    const days = Number(
        (inline.value && String(customer.payment_due_days) !== ''
            ? customer.payment_due_days
            : null) ??
            project?.payment_due_days ??
            client?.payment_due_days ??
            (!activeCompany.value
                ? supplier.default_due_days
                : props.default_due_days) ??
            14,
    );
    if (!Number.isFinite(days) || days < 0 || days > 365) return;
    const due = new Date(`${form.issue_date}T00:00:00Z`);
    if (Number.isNaN(due.getTime())) return;
    due.setUTCDate(due.getUTCDate() + days);
    form.due_date = due.toISOString().slice(0, 10);
};
const requestedClient = new URLSearchParams(usePage().url.split('?')[1]).get(
    'client_id',
);
if (
    !props.invoice &&
    requestedClient &&
    props.clients.some((client) => String(client.id) === requestedClient)
) {
    form.client_id = requestedClient;
}
let workspaceScope = props.workspace_scope;
const revision = ref(props.revision ?? 0);
const status = ref(''),
    submitting = ref(false),
    pdfDialog = ref<InstanceType<typeof PdfPreview>>(),
    clientSearch = ref('');
const term = computed(() =>
    Math.round(
        (Date.parse(form.due_date) - Date.parse(form.issue_date)) / 86400000,
    ),
);
function terms(event: Event) {
    const days = (event.target as HTMLSelectElement).value;
    if (!days || !form.issue_date) {
        document.getElementById('invoice_due_date')?.focus();
        return;
    }
    const date = new Date(form.issue_date);
    date.setUTCDate(date.getUTCDate() + Number(days));
    form.due_date = date.toISOString().slice(0, 10);
}
function reveal(el: EventTarget | null) {
    if (el instanceof HTMLElement) {
        for (
            let parent = el.parentElement;
            parent;
            parent = parent.parentElement
        )
            if (parent instanceof HTMLDetailsElement) parent.open = true;
        el.scrollIntoView({ block: 'center' });
        el.focus();
    }
}
let focusing = false;
function invalid(event: Event) {
    if (focusing) return;
    focusing = true;
    reveal(event.target);
    queueMicrotask(() => {
        focusing = false;
    });
}
function showErrors(errors: Record<string, string>) {
    const key = Object.keys(errors)[0] ?? '';
    const field = key
        .replace(/^(supplier|customer)\./, '$1_')
        .replace(
            /^items\.(\d+)\.(.*)$/,
            (_, n, k) =>
                'item_' +
                (k === 'unit_price_without_vat'
                    ? 'price'
                    : k === 'vat_rate'
                      ? 'vat'
                      : k) +
                '_' +
                n,
        );
    reveal(
        document.getElementById(field) ||
            document.getElementById('invoice_' + field) ||
            document.getElementById('supplier_' + field) ||
            document.getElementById('customer_' + field) ||
            document.querySelector('.sheet [role=alert]'),
    );
}
const moving = ref<number | null>(null);
function dropLine(index: number) {
    const start = moving.value;
    moving.value = null;
    if (start === null || start === index) return;
    form.items.splice(index, 0, ...form.items.splice(start, 1));
}
function moveUp(index: number) {
    if (index > 0)
        form.items.splice(index - 1, 0, ...form.items.splice(index, 1));
}

if (instant.value && props.working_copy) {
    try {
        const copy = JSON.parse(props.working_copy);
        if (
            copy?.form &&
            Array.isArray(copy.form.items) &&
            copy.form.items.length
        ) {
            Object.assign(form, copy.form);
            Object.assign(customer, copy.customer);
            if (!activeCompany.value) Object.assign(supplier, copy.supplier);
            inline.value = copy.inline || !props.clients.length;
            status.value = 'saved';
        }
    } catch {
        status.value = 'error';
    }
}
watch(() => [form.client_id, form.project_id], updateDueDate);
watch(
    () => form.issue_date,
    (date, oldDate) => {
        if (!date) return;
        const duration = Date.parse(form.due_date) - Date.parse(oldDate);
        if (!Number.isFinite(duration) || duration < 0) {
            updateDueDate();
            return;
        }
        form.due_date = new Date(Date.parse(date) + duration)
            .toISOString()
            .slice(0, 10);
    },
);
watch(
    () => [supplier.default_due_days, customer.payment_due_days],
    updateDueDate,
);
watch(payer, (value) => {
    for (const item of form.items) item.vat_rate = value ? '21.00' : '0.00';
});
watch(
    () => form.currency,
    () => {
        form.exchange_rate = '';
        form.rate_date = form.tax_date;
        quoteError.value = false;
    },
);
const serialize = () =>
    JSON.stringify({ form, customer, supplier, inline: inline.value });
let previous = serialize(),
    timer: number | undefined;
let saving = Promise.resolve();
function persist(discard = false) {
    window.clearTimeout(timer);
    saving = saving.then(async () => {
        if (!instant.value || status.value === 'conflict') return;
        const payload = discard ? null : serialize();
        if (payload === previous) return;
        status.value = 'saving';
        try {
            const response = await workspaceRequest('/invoice-drafts', {
                workspace_scope: workspaceScope,
                revision: revision.value,
                payload,
            });
            if (response.status === 409) {
                status.value = 'conflict';
                return;
            }
            if (!response.ok) throw Error();
            const saved = await response.json();
            revision.value = saved.revision;
            workspaceScope = saved.workspace_scope;
            previous = payload ?? serialize();
            status.value = 'saved';
        } catch {
            status.value = 'error';
        }
    });
    return saving;
}
watch(serialize, () => {
    if (!instant.value || submitting.value || status.value === 'conflict')
        return;
    window.clearTimeout(timer);
    timer = window.setTimeout(() => persist(), 500);
});
function leaving(event: BeforeUnloadEvent) {
    if (instant.value && !submitting.value && serialize() !== previous)
        event.preventDefault();
}
const proposalUrl = usePage().url;
onMounted(() => {
    if (
        !activeCompany.value ||
        !instant.value ||
        !proposalUrl.includes('proposal=1')
    )
        return;
    const key = 'proposal-' + activeCompany.value.id;
    const saved = sessionStorage.getItem(key);
    if (!saved) return;
    sessionStorage.removeItem(key);
    if (props.working_copy && !window.confirm(t('workspace.confirm'))) return;
    const data = JSON.parse(saved);
    if (!props.clients.some((c) => c.id === data.client_id)) return;
    inline.value = false;
    form.client_id = data.client_id;
    form.project_id = '';
    form.items = data.items;
    form.currency = 'CZK';
    form.notes = '';
    updateDueDate();
});
onMounted(() => window.addEventListener('beforeunload', leaving));
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', leaving);
    window.clearTimeout(timer);
    if (!submitting.value && serialize() !== previous) void persist();
});
async function discard() {
    if (!window.confirm(t('workspace.confirm'))) return;
    await persist(true);
    if (status.value === 'saved') router.get('/invoices/create');
}
const payload = () => ({
    ...form,
    workspace_scope: workspaceScope,
    ...(!activeCompany.value ? { supplier } : {}),
    ...(inline.value ? { customer, project_id: null } : {}),
    revision: revision.value,
});
const pdfError = ref(false),
    rendering = ref(false);
async function pdfPreview() {
    rendering.value = true;
    pdfError.value = false;
    try {
        const response = await workspaceRequest('/invoices/preview', payload());
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('application/pdf')
        )
            throw Error();
        const blob = await response.blob();
        pdfDialog.value?.show(blob);
    } catch {
        pdfError.value = true;
    } finally {
        rendering.value = false;
    }
}
async function submit(event: Event) {
    if (submitting.value) return;
    const issue =
        (event as SubmitEvent).submitter?.getAttribute('value') === 'issue';
    submitting.value = true;
    if (instant.value) {
        await persist();
        if (['error', 'conflict'].includes(status.value)) {
            submitting.value = false;
            return;
        }
    }
    const base = isProforma.value ? '/proformas' : '/invoices';
    router.post(
        props.invoice ? base + '/' + props.invoice.id : base,
        instant.value ? { ...payload(), issue } : form,
        { onError: showErrors, onFinish: () => (submitting.value = false) },
    );
}
function applyCatalog(item: InvoiceItem, event: Event) {
    const choice = props.catalog?.find(
        (c) => c.description === (event.target as HTMLInputElement).value,
    );
    if (choice && form.currency === 'CZK') {
        item.unit = choice.unit;
        item.unit_price_without_vat = Number(
            choice.unit_price_without_vat,
        ).toFixed(2);
        item.vat_rate = payer.value
            ? Number(choice.vat_rate).toFixed(2)
            : '0.00';
    }
}
const pricing = ref<InvoiceItem | null>(null),
    basePrice = ref(''),
    discount = ref('0'),
    percent = ref(true),
    gross = ref(false);
function priceEditor(item: InvoiceItem) {
    pricing.value = item;
    basePrice.value = String(item.unit_price_without_vat);
    discount.value = '0';
    percent.value = true;
    gross.value = false;
}
const adjusted = computed(() =>
    pricing.value
        ? adjustedUnitPrice(
              String(basePrice.value),
              String(pricing.value.vat_rate),
              gross.value,
              String(discount.value),
              percent.value,
          )
        : null,
);
const adjustedTotal = computed(() =>
    pricing.value && adjusted.value !== null
        ? calculateInvoicePreview(
              [{ ...pricing.value, unit_price_without_vat: adjusted.value }],
              payer.value,
          ).withVat
        : 0,
);
function applyPrice() {
    if (!pricing.value || adjusted.value === null) return;
    pricing.value.unit_price_without_vat = adjusted.value;
    pricing.value = null;
}
const remove = (index: number) => {
    if (form.items.length > 1) form.items.splice(index, 1);
};
</script>

<template>
    <AppLayout :title="pageTitle"
        ><div class="overflow-y-auto h-full">
            <div class="sheet">
                <div class="sheet-head">
                    <h1 class="flex items-center gap-3 text-2xl">
                        <FileText class="text-primary" />{{ pageTitle }}
                    </h1>
                    <Link
                        v-if="activeCompany"
                        class="ml-auto text-sm font-semibold text-primary"
                        :href="
                            invoice ? '/invoices/' + invoice.id : '/invoices'
                        "
                        >←
                        {{
                            invoice
                                ? invoice.number || t('invoices.draft')
                                : t('ui.back')
                        }}</Link
                    >
                    <div
                        v-if="instant"
                        class="flex flex-wrap items-center gap-3 text-xs"
                    >
                        <span
                            v-if="status"
                            role="status"
                            :class="
                                ['error', 'conflict'].includes(status)
                                    ? 'text-error-red'
                                    : 'text-primary'
                            "
                            >{{ t('workspace.' + status) }}</span
                        >
                        <button v-if="revision" type="button" @click="discard">
                            {{ t('workspace.discard') }}
                        </button>
                    </div>
                </div>
                <Card
                    v-if="isProforma"
                    class="border-amber-300 bg-amber-50 text-sm text-amber-900"
                >
                    <strong>{{ t('proformas.not_tax_document') }}</strong>
                    <p class="mt-1">{{ t('proformas.informational_vat') }}</p>
                    <p v-if="is_vat_payer" class="mt-2 font-semibold">
                        {{ t('proformas.vat_compliance_warning') }}
                    </p>
                </Card>

                <form @submit.prevent="submit" @invalid.capture="invalid">
                    <FormErrors />
                    <details class="text-xs text-on-surface-variant">
                        <summary class="cursor-pointer">
                            {{ t('invoicing_tools.scope') }}
                        </summary>
                        <p class="mt-2">{{ t('invoicing_tools.excluded') }}</p>
                    </details>
                    <datalist id="catalog-items">
                        <option
                            v-for="entry in catalog"
                            :key="entry.description"
                            :value="entry.description"
                        />
                    </datalist>

                    <div class="parties">
                        <details
                            v-if="!activeCompany"
                            open
                            data-testid="supplier"
                        >
                            <summary>
                                <Building2 />{{ t('workspace.supplier')
                                }}<small>{{ supplier.legal_name }}</small>
                            </summary>
                            <div class="party">
                                <SupplierFields
                                    prefix="supplier_"
                                    :form="supplier"
                                />
                            </div>
                        </details>
                        <section v-else>
                            <h2>
                                <Building2 />{{ t('workspace.supplier')
                                }}<Link
                                    href="/invoicing/company"
                                    class="ml-auto text-sm text-primary"
                                    >{{ t('common.edit') }}</Link
                                >
                            </h2>
                            <strong>{{ activeCompany.legal_name }}</strong>
                            <Link
                                v-if="!activeCompany.register_entry"
                                class="block underline text-amber-700"
                                href="/invoicing/company"
                                >{{ t('invoicing_tools.complete') }}</Link
                            >
                            <p>
                                {{ activeCompany.street }},
                                {{ activeCompany.city }}
                                {{ activeCompany.postal_code }}
                            </p>
                            <p>{{ activeCompany.email }}</p>
                        </section>
                        <details open data-testid="customer">
                            <summary>
                                <UserRound />{{ t('workspace.customer')
                                }}<small>{{
                                    inline
                                        ? customer.name
                                        : clients.find(
                                              (c) =>
                                                  c.id ===
                                                  Number(form.client_id),
                                          )?.name
                                }}</small>
                            </summary>
                            <div v-if="instant && inline" class="party">
                                <button
                                    v-if="clients.length"
                                    type="button"
                                    class="text-xs text-primary"
                                    @click="inline = false"
                                >
                                    {{ t('workspace.existing') }}
                                </button>
                                <CustomerFields
                                    prefix="customer_"
                                    :form="customer"
                                />
                            </div>
                            <div v-else class="space-y-3">
                                <input
                                    v-if="
                                        clients.length > 1 &&
                                        (!instant || !inline)
                                    "
                                    v-model="clientSearch"
                                    type="search"
                                    class="w-full"
                                    :placeholder="t('common.search')"
                                    :aria-label="t('common.search')"
                                />
                                <div v-if="!instant || !inline">
                                    <button
                                        v-if="instant"
                                        type="button"
                                        class="float-right text-xs text-primary"
                                        @click="
                                            inline = true;
                                            form.client_id = '';
                                            form.project_id = '';
                                        "
                                    >
                                        {{ t('clients.new') }}
                                    </button>
                                    <Label for="invoice_client" required>{{
                                        t('fields.client')
                                    }}</Label><Select
                                        id="invoice_client"
                                        v-model="form.client_id"
                                        :options="clientOptions"
                                        required
                                        :disabled="
                                            Boolean(invoice?.source_proforma_id)
                                        "
                                        :placeholder="t('common.select')"
                                    />
                                </div>
                                <div v-if="projectOptions.length">
                                    <Label for="invoice_project">{{
                                        t('fields.project')
                                    }}</Label><Select
                                        id="invoice_project"
                                        v-model="form.project_id"
                                        :options="projectOptions"
                                        :placeholder="t('common.none')"
                                    />
                                </div>
                                <Link
                                    v-if="!clients.length"
                                    class="text-primary"
                                    href="/clients/create"
                                    >{{ t('clients.new') }}</Link
                                >
                            </div>
                        </details>
                    </div>
                    <div class="dates">
                        <div>
                            <Label for="invoice_issue_date" required>{{
                                t('fields.issue_date')
                            }}</Label><Input
                                id="invoice_issue_date"
                                v-model="form.issue_date"
                                type="date"
                                required
                            />
                        </div>
                        <div v-if="!isProforma">
                            <Label for="invoice_tax_date" required>{{
                                t('fields.tax_date')
                            }}</Label><Input
                                id="invoice_tax_date"
                                v-model="form.tax_date"
                                type="date"
                                required
                            />
                            <p
                                role="status"
                                v-if="
                                    payer &&
                                    Date.parse(form.issue_date) -
                                        Date.parse(form.tax_date) >
                                        15 * 86400000
                                "
                                class="text-sm text-amber-700"
                            >
                                {{ t('invoicing_tools.late') }}
                            </p>
                        </div>
                        <div>
                            <Label for="terms">{{ t('ui.term') }}</Label><select
                                class="w-full"
                                id="terms"
                                :value="
                                    [0, 7, 14, 21, 30, 60].includes(term)
                                        ? term
                                        : ''
                                "
                                @change="terms"
                            >
                                <option value="">{{ t('ui.custom') }}</option>
                                <option
                                    v-for="n in [0, 7, 14, 21, 30, 60]"
                                    :key="n"
                                    :value="n"
                                >
                                    {{
                                        n === 0
                                            ? t('ui.same_day')
                                            : t('ui.days', { days: n })
                                    }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label for="invoice_due_date" required>{{
                                t('fields.due_date')
                            }}</Label><Input
                                id="invoice_due_date"
                                v-model="form.due_date"
                                type="date"
                                required
                            />
                        </div>
                        <div>
                            <div
                                v-if="
                                    !isProforma && !invoice?.source_proforma_id
                                "
                                class="space-y-2"
                            >
                                <label class="text-xs"
                                    >{{ t('workspace.currency')
                                    }}<select
                                        v-model="form.currency"
                                        class="block w-full rounded-lg border p-2"
                                    >
                                        <option
                                            v-for="c in [
                                                'CZK',
                                                'EUR',
                                                'USD',
                                                'GBP',
                                            ]"
                                            :key="c"
                                        >
                                            {{ c }}
                                        </option>
                                    </select></label
                                >
                                <template v-if="form.currency !== 'CZK'">
                                    <label class="block text-xs"
                                        >{{ t('workspace.rateDate')
                                        }}<Input
                                            type="date"
                                            v-model="form.rate_date"
                                            required
                                    /></label>
                                    <label class="block text-xs"
                                        >{{ t('workspace.rate')
                                        }}<Input
                                            v-model="form.exchange_rate"
                                            required
                                    /></label>
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-primary"
                                        :disabled="gettingRate"
                                        @click="quote"
                                    >
                                        {{ t('workspace.quote') }}
                                    </button>
                                    <p v-if="quoteError" class="text-xs">
                                        {{ t('workspace.manual') }}
                                    </p>
                                </template>
                            </div>
                        </div>
                    </div>
                    <section class="items">
                        <h2>{{ t('invoices.items') }}</h2>
                        <div
                            v-for="(item, index) in form.items"
                            :key="index"
                            class="line"
                            @dragover.prevent
                            @drop.prevent="dropLine(index)"
                        >
                            <div>
                                <Label :for="`item_description_${index}`">{{
                                    t('fields.description')
                                }}</Label><Input
                                    :id="`item_description_${index}`"
                                    v-model="item.description"
                                    list="catalog-items"
                                    @change="applyCatalog(item, $event)"
                                    required
                                />
                            </div>
                            <div>
                                <Label :for="`item_quantity_${index}`">{{
                                    t('fields.quantity')
                                }}</Label><Input
                                    :id="`item_quantity_${index}`"
                                    v-model="item.quantity"
                                    type="number"
                                    step="0.001"
                                    min="0.001"
                                    required
                                />
                            </div>
                            <div>
                                <Label :for="`item_unit_${index}`">{{
                                    t('fields.unit')
                                }}</Label><Input
                                    :id="`item_unit_${index}`"
                                    v-model="item.unit"
                                    required
                                />
                            </div>
                            <div>
                                <Label :for="`item_price_${index}`">{{
                                    t('fields.unit_price')
                                }}</Label><Input
                                    :id="`item_price_${index}`"
                                    v-model="item.unit_price_without_vat"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    required
                                />
                                <button
                                    type="button"
                                    class="text-primary text-xs font-semibold py-1"
                                    @click="priceEditor(item)"
                                >
                                    {{ t('invoicing_tools.adjust') }}
                                </button>
                            </div>
                            <div>
                                <Label :for="`item_vat_${index}`">{{
                                    t('fields.vat')
                                }}</Label><Select
                                    :id="`item_vat_${index}`"
                                    v-model="item.vat_rate"
                                    :options="rateOptions"
                                />
                            </div>

                            <div class="text-right tabular-nums self-center">
                                <span
                                    class="block text-xs text-on-surface-variant"
                                    >{{ t('invoices.total') }}</span><strong>{{
                                    money(
                                        calculateInvoicePreview([item], payer)
                                            .withVat,
                                    )
                                }}</strong>
                            </div>
                            <div class="tools">
                                <span
                                    v-if="form.items.length > 1"
                                    draggable="true"
                                    @dragstart="moving = index"
                                    @dragend="moving = null"
                                    aria-hidden="true"
                                    class="cursor-grab px-1"
                                    >⠿</span
                                >
                                <button
                                    v-if="index"
                                    type="button"
                                    @click="moveUp(index)"
                                    :aria-label="t('ui.move')"
                                >
                                    <ChevronUp />
                                </button>
                                <button
                                    type="button"
                                    @click="
                                        form.items.splice(index + 1, 0, {
                                            ...item,
                                        })
                                    "
                                    :aria-label="t('workspace.duplicate')"
                                >
                                    <Copy />
                                </button>
                                <button
                                    type="button"
                                    :disabled="form.items.length === 1"
                                    @click="remove(index)"
                                    :aria-label="t('common.delete')"
                                >
                                    <Trash2 />
                                </button>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="flex items-center gap-2 text-primary font-semibold py-2"
                            @click="form.items.push(blankItem())"
                        >
                            ＋ {{ t('invoices.add_item') }}
                        </button>
                    </section>
                    <div class="flex flex-wrap gap-6 justify-between">
                        <details class="grow" :open="!!form.notes">
                            <summary>{{ t('fields.notes') }}</summary>
                            <textarea
                                class="w-full"
                                rows="3"
                                id="invoice_notes"
                                v-model="form.notes"
                                :aria-label="t('fields.notes')"
                            />
                        </details>
                        <dl
                            class="min-w-60 grow sm:grow-0 grid grid-cols-2 gap-2 tabular-nums"
                        >
                            <dt>{{ t('invoices.net') }}</dt>
                            <dd>{{ money(preview.withoutVat) }}</dd>
                            <dt>{{ t('fields.vat') }}</dt>
                            <dd>{{ money(preview.vat) }}</dd>
                        </dl>
                    </div>
                    <footer>
                        <span class="mr-auto"
                            ><small>{{ t('invoices.total') }}</small
                            ><b
                                class="block text-lg text-primary tabular-nums"
                                >{{ money(preview.withVat) }}</b
                            ></span
                        >
                        <button
                            type="button"
                            v-if="instant"
                            class="preview"
                            :disabled="rendering"
                            @click="pdfPreview"
                            :aria-label="t('workspace.preview') + ' PDF'"
                        >
                            <Eye :size="17" /><span class="hidden sm:inline"
                                >{{ t('workspace.preview') }} PDF</span
                            >
                        </button>
                        <button
                            type="submit"
                            class="preview border"
                            :disabled="submitting"
                        >
                            {{ t(instant ? 'ui.save' : 'common.save') }}
                        </button>
                        <Button
                            v-if="instant"
                            value="issue"
                            type="submit"
                            :disabled="submitting"
                            >{{ t('workspace.issue') }}</Button
                        >

                        <p
                            v-if="pdfError"
                            role="alert"
                            class="w-full text-error-red"
                        >
                            {{ t('workspace.incomplete') }}
                        </p>
                    </footer>
                </form>
            </div>
            <ModalOverlay
                :open="!!pricing"
                labelled-by="price-title"
                @close="pricing = null"
            >
                <form class="grid gap-4 text-sm" @submit.prevent="applyPrice">
                    <h2 class="text-lg font-bold" id="price-title">
                        {{ t('invoicing_tools.adjust') }}
                    </h2>
                    <label
                        >{{ t('invoicing_tools.base')
                        }}<Input
                            type="number"
                            step="0.01"
                            min="0"
                            v-model="basePrice"
                            required
                    /></label>
                    <label v-if="payer"
                        ><input type="checkbox" v-model="gross" />
                        {{ t('invoicing_tools.gross') }} ({{
                            pricing?.vat_rate
                        }}
                        %)</label
                    >
                    <label
                        >{{ t('invoicing_tools.discount')
                        }}<Input
                            type="number"
                            step="0.01"
                            min="0"
                            v-model="discount"
                            required
                    /></label>
                    <div class="flex gap-4">
                        <label
                            ><input
                                type="radio"
                                v-model="percent"
                                :value="true"
                            />
                            %</label
                        ><label
                            ><input
                                type="radio"
                                v-model="percent"
                                :value="false"
                            />
                            {{ form.currency }}</label
                        >
                    </div>
                    <output
                        class="bg-teal-500/10 p-4 rounded-lg"
                        aria-live="polite"
                        >{{ t('fields.unit_price') }} · {{ adjusted ?? '—' }}
                        {{ form.currency }}<br />{{ t('invoicing_tools.line') }}
                        ·
                        {{
                            adjusted === null ? '—' : money(adjustedTotal)
                        }}</output
                    >
                    <p>{{ t('invoicing_tools.rounding') }}</p>
                    <div class="flex justify-between">
                        <button type="button" @click="pricing = null">
                            {{ t('common.cancel') }}</button><Button
                            type="submit"
                            :disabled="adjusted === null"
                            >{{ t('common.save') }}</Button
                        >
                    </div>
                </form>
            </ModalOverlay>
            <PdfPreview
                ref="pdfDialog"
                :close-label="t('common.edit')"
                filename="preview.pdf"
            /></div
    ></AppLayout>
</template>
<style scoped>
.sheet {
    max-width: 1120px;
    margin: 0 auto 30px;
    background: var(--color-surface-container-lowest);
    border: 1px solid var(--color-outline-glass);
    border-radius: 14px;
    box-shadow: 0 6px 24px #123b3108;
    font-size: 14px;
    --pad: clamp(16px, 3vw, 34px);
}
.sheet-head,
.sheet form > *,
.parties > * {
    padding: 20px var(--pad);
}
.sheet-head,
footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.sheet-head {
    border-top: 4px solid var(--color-primary);
    border-radius: 14px 14px 0 0;
    border-bottom: 1px solid var(--color-outline-glass);
}
.sheet form > .parties {
    padding: 0;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
}
.parties > :last-child {
    border-left: 1px solid var(--color-outline-glass);
}
summary,
h2 {
    display: flex;
    align-items: center;
    gap: 9px;
    font-weight: 600;
    font-size: 16px;
    margin-bottom: 12px;
}
.sheet summary:after {
    content: '+';
    margin-left: auto;
    color: var(--color-primary);
}
.sheet details[open] > summary:after {
    content: '−';
}
summary small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 52%;
    color: var(--color-on-surface-variant);
}
details[open] > summary small {
    display: none;
}
summary svg,
h2 svg,
.tools svg {
    width: 18px;
    height: 18px;
    color: var(--color-primary);
}
.party,
.dates,
.line {
    display: grid;
    gap: 9px 15px;
    grid-template-columns: repeat(2, minmax(0, 1fr));
}
.dates {
    background: var(--color-surface-container-low);
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    border-block: 1px solid var(--color-outline-glass);
}
.sheet :deep(input:not([type='checkbox'])),
.sheet :deep(select) {
    height: 37px;
    width: 100%;
}
.line {
    grid-template-columns:
        minmax(130px, 3fr) minmax(78px, 1fr) minmax(65px, 1fr)
        minmax(98px, 1.6fr) minmax(74px, 1fr) minmax(95px, auto) 105px;
    align-items: end;
    margin-bottom: 8px;
}
.tools,
.preview {
    display: flex;
    align-items: center;
    gap: 5px;
}
.line + .line {
    border-top: 1px solid var(--color-outline-glass);
    padding-top: 12px;
}
.line strong {
    overflow-wrap: anywhere;
}
.tools button {
    padding: 6px;
    min-height: 37px;
}
.tools button:disabled {
    opacity: 0.3;
}
.items {
    border-bottom: 1px solid var(--color-outline-glass);
}
dd {
    text-align: right;
    font-weight: 600;
}
footer {
    position: sticky;
    bottom: 0;
    background: var(--color-surface-container-lowest);
    border-top: 1px solid var(--color-outline-glass);
    box-shadow: 0 -4px 16px #16393107;
    z-index: 3;
}
.preview {
    padding: 9px 12px;
    border-radius: 8px;
    font-weight: 600;
}
.sheet :deep(input) {
    scroll-margin: 120px;
}
.party :deep(details) {
    grid-column: 1/-1;
    color: var(--color-primary);
    font-size: 13px;
    font-weight: 500;
}
.party :deep(details > summary) {
    padding: 6px 0;
}
.sheet-head h1 {
    color: var(--color-primary);
}
.sheet :deep(input:not([type='checkbox'])) {
    background: color-mix(
        in srgb,
        var(--color-surface-container-low) 30%,
        var(--color-surface-container-lowest)
    );
}
.sheet :deep(input:not([type='checkbox']):focus) {
    background: var(--color-surface-container-lowest);
}
.tools button:not(:disabled):hover,
.preview:hover {
    background: var(--color-surface-container-low);
}
@media (min-width: 941px) {
    .sheet form > .dates {
        padding-block: 14px;
    }
    .sheet-head,
    .parties > * {
        padding-block: 16px;
    }
}
@media (max-width: 440px) {
    .sheet form > footer > span {
        display: flex;
        width: 100%;
        justify-content: space-between;
        align-items: center;
        padding-inline: 5px;
    }
    .sheet form > footer .preview > span {
        display: inline;
    }
    .sheet form > footer .preview {
        font-size: 11px;
        padding-inline: 4px;
    }
}
@media (max-width: 940px) {
    .sheet form > .parties {
        grid-template-columns: 1fr;
    }
    .parties > :last-child {
        border-left: 0;
        border-top: 1px solid var(--color-outline-glass);
    }
    .line {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .line > :first-child,
    .line > .tools {
        grid-column: 1/-1;
    }
    .line > * {
        grid-column: span 1;
    }
    .sheet-head,
    .sheet form > *,
    .parties > * {
        padding: 14px;
    }
    .sheet form > footer {
        gap: 5px;
        padding: 8px;
        font-size: 12px;
    }
    .preview {
        padding: 6px;
    }
    .sheet form > footer :deep(button) {
        font-size: 12px;
        padding-inline: 7px;
    }
    .sheet form > footer b {
        font-size: 15px;
    }
    .party :deep(.sm\:col-span-2) {
        grid-column: 1/-1;
    }
}
</style>
