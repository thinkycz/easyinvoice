<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { calculateCreditNotePreview } from '@/lib/creditNoteCalculator';
import type { Invoice, InvoiceItem, SharedProps } from '@/types';

const props = defineProps<{
    credit_note: Invoice | null;
    original_invoice: Invoice;
    defaults: { issue_date: string; correction_date: string } | null;
}>();
const { t } = useI18n();
const page = usePage<SharedProps>();
type CreditItem = InvoiceItem & { corrected_invoice_item_id: number };
const positive = (value: string) => String(Math.abs(Number(value)).toFixed(2));
const fromOriginal = (item: InvoiceItem): CreditItem => ({
    corrected_invoice_item_id: item.id ?? 0,
    description: item.description,
    quantity: item.quantity,
    unit: item.unit,
    unit_price_without_vat: positive(item.unit_price_without_vat),
    vat_rate: item.vat_rate,
});
const existingItems = props.credit_note?.items?.map((item) => ({
    ...item,
    corrected_invoice_item_id: item.corrected_invoice_item_id ?? 0,
    unit_price_without_vat: positive(item.unit_price_without_vat),
})) as CreditItem[] | undefined;
const form = reactive({
    issue_date:
        props.credit_note?.issue_date ?? props.defaults?.issue_date ?? '',
    correction_date:
        props.credit_note?.correction_date ??
        props.defaults?.correction_date ??
        '',
    correction_reason: props.credit_note?.correction_reason ?? '',
    items:
        existingItems ??
        (props.original_invoice.items?.[0]
            ? [fromOriginal(props.original_invoice.items[0])]
            : []),
});
const availableItems = computed(() =>
    (props.original_invoice.items ?? []).filter(
        (candidate) =>
            !form.items.some(
                (item) => item.corrected_invoice_item_id === candidate.id,
            ),
    ),
);
const preview = computed(() => calculateCreditNotePreview(form.items, true));
const money = (value: number) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
    }).format(value);
const addItem = (item: InvoiceItem) => form.items.push(fromOriginal(item));
const removeItem = (index: number) => form.items.splice(index, 1);
const submit = () =>
    router.post(
        props.credit_note
            ? `/credit-notes/${props.credit_note.id}`
            : `/invoices/${props.original_invoice.id}/credit-notes`,
        form,
    );
</script>

<template>
    <AppLayout :title="t('corrections.credit_note')">
        <div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="
                    credit_note
                        ? t('corrections.edit_credit_note')
                        : t('corrections.new_credit_note')
                "
                :description="`${t('corrections.corrects_invoice')} ${original_invoice.number}`"
            />
            <form class="space-y-5" @submit.prevent="submit">
                <Card class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <Label for="credit_issue_date" required>{{
                            t('fields.issue_date')
                        }}</Label>
                        <Input
                            id="credit_issue_date"
                            v-model="form.issue_date"
                            type="date"
                            required
                        />
                        <FieldError :message="page.props.errors.issue_date" />
                    </div>
                    <div>
                        <Label for="credit_correction_date" required>{{
                            t('corrections.correction_date')
                        }}</Label>
                        <Input
                            id="credit_correction_date"
                            v-model="form.correction_date"
                            type="date"
                            required
                        />
                        <FieldError
                            :message="page.props.errors.correction_date"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <Label for="credit_reason" required>{{
                            t('corrections.reason')
                        }}</Label>
                        <textarea
                            id="credit_reason"
                            v-model="form.correction_reason"
                            required
                            class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                        />
                        <FieldError
                            :message="page.props.errors.correction_reason"
                        />
                    </div>
                </Card>
                <Card>
                    <div class="mb-4">
                        <h2 class="font-heading font-bold">
                            {{ t('corrections.items') }}
                        </h2>
                        <p class="text-xs text-on-surface-variant">
                            {{ t('corrections.positive_entry_hint') }}
                        </p>
                    </div>
                    <div
                        v-for="(item, index) in form.items"
                        :key="item.corrected_invoice_item_id"
                        class="mb-4 grid gap-3 border-b border-outline-glass pb-4 sm:grid-cols-12"
                    >
                        <div class="sm:col-span-4">
                            <Label :for="`credit_description_${index}`">{{
                                t('fields.description')
                            }}</Label>
                            <Input
                                :id="`credit_description_${index}`"
                                v-model="item.description"
                                required
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label :for="`credit_quantity_${index}`">{{
                                t('fields.quantity')
                            }}</Label>
                            <Input
                                :id="`credit_quantity_${index}`"
                                v-model="item.quantity"
                                type="number"
                                min="0.001"
                                step="0.001"
                                required
                            />
                        </div>
                        <div class="sm:col-span-1">
                            <Label :for="`credit_unit_${index}`">{{
                                t('fields.unit')
                            }}</Label>
                            <Input
                                :id="`credit_unit_${index}`"
                                v-model="item.unit"
                                required
                            />
                        </div>
                        <div class="sm:col-span-3">
                            <Label :for="`credit_price_${index}`">{{
                                t('fields.unit_price')
                            }}</Label>
                            <Input
                                :id="`credit_price_${index}`"
                                v-model="item.unit_price_without_vat"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                            />
                        </div>
                        <div class="sm:col-span-1">
                            <Label>{{ t('fields.vat') }}</Label>
                            <div class="pt-2 text-xs">
                                {{ item.vat_rate }} %
                            </div>
                        </div>
                        <button
                            type="button"
                            class="text-xs text-error-red sm:col-span-1"
                            @click="removeItem(index)"
                        >
                            ×
                        </button>
                    </div>
                    <div
                        v-if="availableItems.length"
                        class="mb-5 flex flex-wrap gap-2"
                    >
                        <button
                            v-for="item in availableItems"
                            :key="item.id"
                            type="button"
                            class="rounded-xl border border-primary px-3 py-2 text-xs text-primary"
                            @click="addItem(item)"
                        >
                            + {{ item.description }}
                        </button>
                    </div>
                    <FieldError :message="page.props.errors.items" />
                    <div class="flex flex-wrap justify-end gap-6 text-sm">
                        <span
                            >{{ t('invoices.net') }}:
                            <strong>{{
                                money(preview.withoutVat)
                            }}</strong></span
                        >
                        <span
                            >{{ t('fields.vat') }}:
                            <strong>{{ money(preview.vat) }}</strong></span
                        >
                        <span
                            >{{ t('invoices.total') }}:
                            <strong>{{ money(preview.withVat) }}</strong></span
                        >
                    </div>
                </Card>
                <div class="flex justify-end">
                    <Button type="submit" :disabled="form.items.length === 0">
                        {{ t('common.save') }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
