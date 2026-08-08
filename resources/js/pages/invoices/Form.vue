<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Select from '@/components/ui/Select.vue';
import { calculateInvoicePreview } from '@/lib/invoiceCalculator';
import type { Invoice, InvoiceItem } from '@/types';
const props = defineProps<{
    invoice: Invoice | null;
    document_type?: 'invoice' | 'proforma';
    clients: { id: number; name: string; payment_due_days: number | null }[];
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
const blankItem = (): InvoiceItem => ({
    description: '',
    quantity: '1.000',
    unit: 'ks',
    unit_price_without_vat: '0.00',
    vat_rate: props.is_vat_payer ? '21.00' : '0.00',
});
const form = reactive({
    client_id: props.invoice?.client_id ?? '',
    project_id: props.invoice?.project_id ?? '',
    issue_date: props.invoice?.issue_date ?? props.defaults?.issue_date ?? '',
    tax_date: props.invoice?.tax_date ?? props.defaults?.tax_date ?? '',
    due_date: props.invoice?.due_date ?? props.defaults?.due_date ?? '',
    notes: props.invoice?.notes ?? '',
    items: props.invoice?.items?.map((i) => ({ ...i })) ?? [blankItem()],
});
const clientOptions = computed(() =>
    props.clients.map((c) => ({ value: String(c.id), label: c.name })),
);
const projectOptions = computed(() =>
    props.projects
        .filter((p) => p.client_id === Number(form.client_id))
        .map((p) => ({ value: String(p.id), label: p.name })),
);
const rateOptions = computed(() =>
    props.vat_rates.map((v) => ({ value: v, label: `${Number(v)} %` })),
);
const preview = computed(() =>
    calculateInvoicePreview(form.items, props.is_vat_payer),
);
const money = (v: number) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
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
const updateDueDate = () => {
    if (!form.issue_date) return;
    const project = props.projects.find(
        (candidate) => candidate.id === Number(form.project_id),
    );
    const client = props.clients.find(
        (candidate) => candidate.id === Number(form.client_id),
    );
    const days =
        project?.payment_due_days ??
        client?.payment_due_days ??
        props.default_due_days;
    const due = new Date(`${form.issue_date}T12:00:00`);
    due.setDate(due.getDate() + days);
    form.due_date = due.toISOString().slice(0, 10);
};
watch(() => [form.client_id, form.project_id, form.issue_date], updateDueDate);
const submit = () =>
    router.post(
        isProforma.value
            ? props.invoice
                ? '/proformas/' + props.invoice.id
                : '/proformas'
            : props.invoice
              ? '/invoices/' + props.invoice.id
              : '/invoices',
        form,
    );
const remove = (index: number) => {
    if (form.items.length > 1) form.items.splice(index, 1);
};
</script>
<template>
    <AppLayout :title="pageTitle"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="pageTitle" />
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
            <form class="space-y-5" @submit.prevent="submit">
                <Card class="grid gap-5 sm:grid-cols-2"
                    ><div>
                        <Label for="invoice_client" required>{{
                            t('fields.client')
                        }}</Label
                        ><Select
                            id="invoice_client"
                            v-model="form.client_id"
                            :options="clientOptions"
                            required
                            :disabled="Boolean(invoice?.source_proforma_id)"
                            :placeholder="t('common.select')"
                        />
                    </div>
                    <div>
                        <Label for="invoice_project">{{
                            t('fields.project')
                        }}</Label
                        ><Select
                            id="invoice_project"
                            v-model="form.project_id"
                            :options="projectOptions"
                            :placeholder="t('common.none')"
                        />
                    </div>
                    <div>
                        <Label for="invoice_issue_date" required>{{
                            t('fields.issue_date')
                        }}</Label
                        ><Input
                            id="invoice_issue_date"
                            v-model="form.issue_date"
                            type="date"
                            required
                        />
                    </div>
                    <div v-if="!isProforma">
                        <Label for="invoice_tax_date" required>{{
                            t('fields.tax_date')
                        }}</Label
                        ><Input
                            id="invoice_tax_date"
                            v-model="form.tax_date"
                            type="date"
                            required
                        />
                    </div>
                    <div>
                        <Label for="invoice_due_date" required>{{
                            t('fields.due_date')
                        }}</Label
                        ><Input
                            id="invoice_due_date"
                            v-model="form.due_date"
                            type="date"
                            required
                        />
                    </div>
                    <div>
                        <Label for="invoice_notes">{{
                            t('fields.notes')
                        }}</Label
                        ><Input
                            id="invoice_notes"
                            v-model="form.notes"
                        /></div></Card
                ><Card
                    ><div class="mb-4 flex items-center justify-between">
                        <h2 class="font-heading font-bold">
                            {{ t('invoices.items') }}
                        </h2>
                        <button
                            type="button"
                            class="text-xs font-semibold text-primary"
                            @click="form.items.push(blankItem())"
                        >
                            {{ t('invoices.add_item') }}
                        </button>
                    </div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="index"
                        class="mb-4 grid gap-3 border-b border-outline-glass pb-4 sm:grid-cols-12"
                    >
                        <div class="sm:col-span-4">
                            <Label :for="`item_description_${index}`">{{
                                t('fields.description')
                            }}</Label
                            ><Input
                                :id="`item_description_${index}`"
                                v-model="item.description"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label :for="`item_quantity_${index}`">{{
                                t('fields.quantity')
                            }}</Label
                            ><Input
                                :id="`item_quantity_${index}`"
                                v-model="item.quantity"
                                type="number"
                                step="0.001"
                                min="0.001"
                                required
                            />
                        </div>
                        <div class="sm:col-span-1">
                            <Label :for="`item_unit_${index}`">{{
                                t('fields.unit')
                            }}</Label
                            ><Input
                                :id="`item_unit_${index}`"
                                v-model="item.unit"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label :for="`item_price_${index}`">{{
                                t('fields.unit_price')
                            }}</Label
                            ><Input
                                :id="`item_price_${index}`"
                                v-model="item.unit_price_without_vat"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label :for="`item_vat_${index}`">{{
                                t('fields.vat')
                            }}</Label
                            ><Select
                                :id="`item_vat_${index}`"
                                v-model="item.vat_rate"
                                :options="rateOptions"
                            />
                        </div>
                        <button
                            type="button"
                            class="text-xs text-error-red sm:col-span-1"
                            @click="remove(index)"
                        >
                            ×
                        </button>
                    </div>
                    <div class="flex justify-end gap-6 text-sm">
                        <span
                            >{{ t('invoices.net') }}:
                            <strong>{{
                                money(preview.withoutVat)
                            }}</strong></span
                        ><span
                            >{{ t('fields.vat') }}:
                            <strong>{{ money(preview.vat) }}</strong></span
                        ><span
                            >{{ t('invoices.total') }}:
                            <strong>{{ money(preview.withVat) }}</strong></span
                        >
                    </div></Card
                >
                <div class="flex justify-end">
                    <Button type="submit">{{ t('common.save') }}</Button>
                </div>
            </form>
        </div></AppLayout
    >
</template>
