<script setup lang="ts">
import { QrCode, ChevronDown } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import PdfPreview from '@/components/ui/PdfPreview.vue';
import { formatDate } from '@/lib/date';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import ModalOverlay from '@/components/ui/ModalOverlay.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { useSharedProps } from '@/composables/useSharedProps';
import type {
    Invoice,
    InvoiceEmailDefaults,
    InvoiceEmailDelivery,
    InvoicePayment,
    InvoicePaymentRefund,
} from '@/types';

const props = defineProps<{
    invoice: Invoice;
    email_defaults: InvoiceEmailDefaults | null;
    previous_id: number | null;
    next_id: number | null;
    annotations: {
        event: 'note' | 'corrected';
        note: string;
        created_at: string;
    }[];
    email_deliveries: InvoiceEmailDelivery[];
    is_vat_payer: boolean;
}>();
const { t, locale } = useI18n();
const { auth } = useSharedProps();
const emailOpen = ref(false);
const emailProcessing = ref(false);
const emailForm = reactive<InvoiceEmailDefaults>({
    recipient: props.email_defaults?.recipient ?? '',
    subject: props.email_defaults?.subject ?? '',
    body: props.email_defaults?.body ?? '',
});
const emailErrors = reactive<Record<string, string>>({});
const paymentOpen = ref(false);
const paymentProcessing = ref(false);
const paymentErrors = reactive<Record<string, string>>({});
const paymentForm = reactive({
    submission_id: '',
    amount: '',
    paid_on: '',
    variable_symbol: '',
    reference: '',
    note: '',
});
const reversalOpen = ref(false);
const reversalProcessing = ref(false);
const reversalErrors = reactive<Record<string, string>>({});
const reversalPayment = ref<InvoicePayment | null>(null);
const reversalForm = reactive({ reason: '' });
const refundOpen = ref(false);
const refundProcessing = ref(false);
const refundErrors = reactive<Record<string, string>>({});
const refundPayment = ref<InvoicePayment | null>(null);
const refundForm = reactive({
    amount: '',
    refunded_on: '',
    reason: '',
    reference: '',
    note: '',
});
const refundReversalOpen = ref(false);
const refundReversalProcessing = ref(false);
const refundReversalErrors = reactive<Record<string, string>>({});
const refundReversalPayment = ref<InvoicePayment | null>(null);
const refundReversal = ref<InvoicePaymentRefund | null>(null);
const refundReversalForm = reactive({ reason: '' });
const cancellationOpen = ref(false);
const cancellationProcessing = ref(false);
const cancellationErrors = reactive<Record<string, string>>({});
const cancellationForm = reactive({ reason: '' });
const canManagePayments = computed(
    () =>
        (props.invoice.status === 'issued' ||
            props.invoice.status === 'paid') &&
        (props.invoice.document_type === 'invoice' ||
            (props.invoice.document_type === 'proforma' &&
                !['issued', 'paid'].includes(
                    props.invoice.final_invoice_status ?? '',
                ))),
);
const isAdvanceTaxDocument =
    props.invoice.document_type === 'advance_tax_document' ||
    props.invoice.document_type === 'advance_tax_correction';

const money = (value: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: props.invoice.currency,
    }).format(Number(value));
const dateTime = (value: string) =>
    new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
const issue = () =>
    router.post(
        props.invoice.document_type === 'credit_note'
            ? `/credit-notes/${props.invoice.id}/issue`
            : props.invoice.document_type === 'proforma'
              ? `/proformas/${props.invoice.id}/issue`
              : `/invoices/${props.invoice.id}/issue`,
    );
const businessDate = () =>
    new Intl.DateTimeFormat('sv-SE', {
        timeZone: 'Europe/Prague',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
const paid = () =>
    router.post(`/invoices/${props.invoice.id}/mark-paid`, {
        paid_at: businessDate(),
    });
const undo = () => router.post(`/invoices/${props.invoice.id}/undo-payment`);
const destroy = () =>
    router.delete(
        props.invoice.document_type === 'credit_note'
            ? `/credit-notes/${props.invoice.id}`
            : props.invoice.document_type === 'proforma'
              ? `/proformas/${props.invoice.id}`
              : `/invoices/${props.invoice.id}`,
    );
const clearErrors = (errors: Record<string, string>) => {
    Object.keys(errors).forEach((key) => delete errors[key]);
};
const openPayment = () => {
    Object.assign(paymentForm, {
        submission_id: crypto.randomUUID(),
        amount: props.invoice.payment_summary?.amount_due ?? '0.00',
        paid_on: businessDate(),
        variable_symbol: props.invoice.variable_symbol ?? '',
        reference: '',
        note: '',
    });
    clearErrors(paymentErrors);
    paymentOpen.value = true;
};
const closePayment = () => {
    if (!paymentProcessing.value) {
        paymentOpen.value = false;
        clearErrors(paymentErrors);
    }
};
const recordPayment = () => {
    if (paymentProcessing.value) return;
    router.post(`/invoices/${props.invoice.id}/payments`, paymentForm, {
        preserveScroll: true,
        onStart: () => {
            paymentProcessing.value = true;
            clearErrors(paymentErrors);
        },
        onError: (errors) => Object.assign(paymentErrors, errors),
        onSuccess: () => {
            paymentOpen.value = false;
        },
        onFinish: () => {
            paymentProcessing.value = false;
        },
    });
};
const openReversal = (payment: InvoicePayment) => {
    reversalPayment.value = payment;
    reversalForm.reason = '';
    clearErrors(reversalErrors);
    reversalOpen.value = true;
};
const closeReversal = () => {
    if (!reversalProcessing.value) {
        reversalOpen.value = false;
        reversalPayment.value = null;
        clearErrors(reversalErrors);
    }
};
const reversePayment = () => {
    if (!reversalPayment.value) {
        return;
    }

    router.post(
        `/invoices/${props.invoice.id}/payments/${reversalPayment.value.id}/reverse`,
        reversalForm,
        {
            preserveScroll: true,
            onStart: () => {
                reversalProcessing.value = true;
                clearErrors(reversalErrors);
            },
            onError: (errors) => Object.assign(reversalErrors, errors),
            onSuccess: () => {
                reversalOpen.value = false;
                reversalPayment.value = null;
            },
            onFinish: () => {
                reversalProcessing.value = false;
            },
        },
    );
};
const openRefund = (payment: InvoicePayment) => {
    refundPayment.value = payment;
    Object.assign(refundForm, {
        amount: payment.refundable_amount,
        refunded_on: businessDate(),
        reason: '',
        reference: '',
        note: '',
    });
    clearErrors(refundErrors);
    refundOpen.value = true;
};
const closeRefund = () => {
    if (!refundProcessing.value) {
        refundOpen.value = false;
        refundPayment.value = null;
        clearErrors(refundErrors);
    }
};
const recordRefund = () => {
    if (!refundPayment.value) {
        return;
    }
    router.post(
        `/proformas/${props.invoice.id}/payments/${refundPayment.value.id}/refunds`,
        refundForm,
        {
            preserveScroll: true,
            onStart: () => {
                refundProcessing.value = true;
                clearErrors(refundErrors);
            },
            onError: (errors) => Object.assign(refundErrors, errors),
            onSuccess: () => {
                refundOpen.value = false;
                refundPayment.value = null;
            },
            onFinish: () => {
                refundProcessing.value = false;
            },
        },
    );
};
const openRefundReversal = (
    payment: InvoicePayment,
    refund: InvoicePaymentRefund,
) => {
    refundReversalPayment.value = payment;
    refundReversal.value = refund;
    refundReversalForm.reason = '';
    clearErrors(refundReversalErrors);
    refundReversalOpen.value = true;
};
const closeRefundReversal = () => {
    if (!refundReversalProcessing.value) {
        refundReversalOpen.value = false;
        refundReversalPayment.value = null;
        refundReversal.value = null;
        clearErrors(refundReversalErrors);
    }
};
const reverseRefund = () => {
    if (!refundReversalPayment.value || !refundReversal.value) {
        return;
    }
    router.post(
        `/proformas/${props.invoice.id}/payments/${refundReversalPayment.value.id}/refunds/${refundReversal.value.id}/reverse`,
        refundReversalForm,
        {
            preserveScroll: true,
            onStart: () => {
                refundReversalProcessing.value = true;
                clearErrors(refundReversalErrors);
            },
            onError: (errors) => Object.assign(refundReversalErrors, errors),
            onSuccess: () => {
                refundReversalOpen.value = false;
                refundReversalPayment.value = null;
                refundReversal.value = null;
            },
            onFinish: () => {
                refundReversalProcessing.value = false;
            },
        },
    );
};
const clearEmailErrors = () => {
    clearErrors(emailErrors);
};
const openEmail = () => {
    if (!props.email_defaults) {
        return;
    }

    Object.assign(emailForm, props.email_defaults);
    clearEmailErrors();
    emailOpen.value = true;
};
const closeEmail = () => {
    if (!emailProcessing.value) {
        emailOpen.value = false;
        clearEmailErrors();
    }
};
const sendEmail = () => {
    router.post(`/invoices/${props.invoice.id}/emails`, emailForm, {
        preserveScroll: true,
        onStart: () => {
            emailProcessing.value = true;
            clearEmailErrors();
        },
        onError: (errors) => Object.assign(emailErrors, errors),
        onSuccess: () => {
            emailOpen.value = false;
        },
        onFinish: () => {
            emailProcessing.value = false;
        },
    });
};
const deliveryTimestamp = (delivery: InvoiceEmailDelivery) =>
    delivery.sent_at ??
    delivery.failed_at ??
    delivery.cancelled_at ??
    delivery.queued_at;
const openCancellation = () => {
    cancellationForm.reason = '';
    clearErrors(cancellationErrors);
    cancellationOpen.value = true;
};
const closeCancellation = () => {
    if (!cancellationProcessing.value) {
        cancellationOpen.value = false;
        clearErrors(cancellationErrors);
    }
};
const cancelInvoice = () => {
    router.post(`/invoices/${props.invoice.id}/cancel`, cancellationForm, {
        preserveScroll: true,
        onStart: () => {
            cancellationProcessing.value = true;
            clearErrors(cancellationErrors);
        },
        onError: (errors) => Object.assign(cancellationErrors, errors),
        onSuccess: () => {
            cancellationOpen.value = false;
        },
        onFinish: () => {
            cancellationProcessing.value = false;
        },
    });
};
const preview = ref<InstanceType<typeof PdfPreview>>();
const loadingPdf = ref(false);
const failedPdf = ref(false);
async function previewIssued() {
    loadingPdf.value = true;
    failedPdf.value = false;
    try {
        const response = await fetch('/invoices/' + props.invoice.id + '/pdf');
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('application/pdf')
        )
            throw Error();
        const blob = await response.blob();
        preview.value?.show(blob);
    } catch {
        failedPdf.value = true;
    } finally {
        loadingPdf.value = false;
    }
}
const internalNote = ref('');
function addNote() {
    router.post(
        '/invoices/' + props.invoice.id + '/notes',
        { note: internalNote.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                internalNote.value = '';
            },
        },
    );
}
const activity = computed(() => {
    const events: { at: string; label: string }[] = [];
    function add(at: string | null, label: string) {
        if (at) events.push({ at, label });
    }
    for (const entry of props.annotations)
        add(
            entry.created_at,
            t('invoicing_tools.' + entry.event) + ' · ' + entry.note,
        );
    add(props.invoice.issued_at, t('status.issued'));
    add(props.invoice.cancelled_at, t('status.cancelled'));
    for (const payment of props.invoice.payments ?? []) {
        add(
            payment.paid_on,
            t('workspace.received') + ' · ' + money(payment.amount),
        );
        add(
            payment.reversed_at,
            t('status.reversed') + ' · ' + money(payment.amount),
        );
        for (const refund of payment.refunds) {
            add(
                refund.refunded_on,
                t('payments.refunded') + ' · ' + money(refund.amount),
            );
            add(
                refund.reversed_at,
                t('payments.refunded') +
                    ' · ' +
                    t('status.reversed') +
                    ' · ' +
                    money(refund.amount),
            );
        }
    }
    for (const delivery of props.email_deliveries) {
        add(
            delivery.sent_at ??
                delivery.failed_at ??
                delivery.cancelled_at ??
                delivery.queued_at,
            t('status.' + delivery.status) + ' · ' + delivery.recipient,
        );
    }
    return events.sort((a, b) => Date.parse(b.at) - Date.parse(a.at));
});
</script>

<template>
    <AppLayout
        :title="
            invoice.number ??
            (invoice.document_type === 'credit_note'
                ? t('corrections.credit_note_draft')
                : invoice.document_type === 'proforma'
                  ? t('proformas.draft')
                  : t('invoices.draft'))
        "
    >
        <div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="
                    invoice.number ??
                    (invoice.document_type === 'credit_note'
                        ? t('corrections.credit_note_draft')
                        : invoice.document_type === 'proforma'
                          ? t('proformas.draft')
                          : t('invoices.draft'))
                "
                :description="invoice.client_name"
            >
                <template #actions>
                    <Link
                        v-if="previous_id"
                        class="p-2 font-semibold text-sm text-primary"
                        :href="'/invoices/' + previous_id"
                        >‹ {{ t('common.previous') }}</Link
                    >
                    <Link
                        v-if="next_id"
                        class="p-2 font-semibold text-sm text-primary"
                        :href="'/invoices/' + next_id"
                        >{{ t('common.next') }} ›</Link
                    >
                    <StatusBadge :status="invoice.status">
                        {{ t(`status.${invoice.status}`) }}
                    </StatusBadge>
                    <Link
                        v-if="invoice.status === 'draft'"
                        :href="
                            invoice.document_type === 'credit_note'
                                ? `/credit-notes/${invoice.id}/edit`
                                : invoice.document_type === 'proforma'
                                  ? `/proformas/${invoice.id}/edit`
                                  : `/invoices/${invoice.id}/edit`
                        "
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                    >
                        {{ t('common.edit') }}
                    </Link>
                    <button
                        v-if="invoice.status === 'draft'"
                        class="rounded-xl bg-primary px-4 py-2 text-xs text-white"
                        @click="issue"
                    >
                        {{ t('invoices.issue') }}
                    </button>
                    <a
                        v-if="invoice.status !== 'draft'"
                        :href="`/invoices/${invoice.id}/pdf`"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                    >
                        {{ t('ui.download_pdf') }}
                    </a>
                    <Link
                        v-if="
                            auth.user &&
                            !auth.user.email_verified_at &&
                            ['issued', 'paid'].includes(invoice.status)
                        "
                        href="/verify-email"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        >{{ t('auth.verify.title') }}</Link
                    >
                    <button
                        v-if="email_defaults"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        @click="openEmail"
                    >
                        {{ t('invoice_email.send') }}
                    </button>
                    <button
                        v-if="canManagePayments"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        @click="openPayment"
                    >
                        {{ t('payments.add') }}
                    </button>
                    <button
                        v-if="
                            canManagePayments &&
                            invoice.status === 'issued' &&
                            invoice.payment_summary?.amount_due !== '0.00'
                        "
                        class="rounded-xl bg-primary px-4 py-2 text-xs text-white"
                        @click="paid"
                    >
                        {{ t('invoices.mark_paid') }}
                    </button>
                    <button
                        v-if="invoice.payment_summary?.can_undo_mark_paid"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        @click="undo"
                    >
                        {{ t('invoices.undo_payment') }}
                    </button>
                    <Link
                        v-if="
                            invoice.document_type === 'proforma' &&
                            (invoice.status === 'issued' ||
                                invoice.status === 'paid') &&
                            !invoice.final_invoice_id &&
                            Number(invoice.payment_summary?.net_paid ?? 0) > 0
                        "
                        :href="'/proformas/' + invoice.id + '/convert'"
                        class="rounded-xl bg-primary px-4 py-2 text-xs text-white"
                    >
                        {{ t('proformas.convert') }}
                    </Link>
                    <Link
                        v-if="
                            invoice.document_type === 'invoice' &&
                            (invoice.status === 'issued' ||
                                invoice.status === 'paid')
                        "
                        :href="`/invoices/${invoice.id}/credit-notes/create`"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                    >
                        {{ t('corrections.create_credit_note') }}
                    </Link>
                </template>
            </PageHeader>
            <PdfPreview
                ref="preview"
                :close-label="t('ui.close')"
                :filename="invoice.number + '.pdf'"
            />
            <div class="flex flex-wrap gap-4 text-sm">
                <button
                    v-if="invoice.status !== 'draft'"
                    class="text-primary font-semibold"
                    :disabled="loadingPdf"
                    @click="previewIssued"
                >
                    {{ t('workspace.preview') }} PDF
                </button>
                <p v-if="failedPdf" role="alert" class="text-error-red">
                    {{ t('errors.failed_response') }}
                </p>
                <details
                    v-if="
                        ['invoice', 'proforma'].includes(invoice.document_type)
                    "
                >
                    <summary class="text-primary font-semibold">
                        {{ t('ui.actions') }}
                    </summary>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Link
                            v-if="
                                auth.user &&
                                invoice.document_type === 'invoice' &&
                                invoice.currency === 'CZK' &&
                                !invoice.source_proforma_id &&
                                ['issued', 'paid'].includes(invoice.status)
                            "
                            :href="'/recurring-invoices?invoice=' + invoice.id"
                            class="rounded-xl border px-3 py-2 text-xs font-semibold"
                            >{{ t('workspace.schedules') }}</Link
                        >
                        <a
                            v-if="
                                invoice.document_type === 'invoice' &&
                                !invoice.source_proforma_id &&
                                ['issued', 'paid'].includes(invoice.status)
                            "
                            :href="'/invoices/' + invoice.id + '/isdoc'"
                            download
                            class="rounded-xl border px-3 py-2 text-xs font-semibold"
                            >ISDOC</a
                        >
                        <button
                            v-if="
                                ['invoice', 'proforma'].includes(
                                    invoice.document_type,
                                )
                            "
                            class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                            @click="
                                router.post(
                                    '/invoices/' + invoice.id + '/duplicate',
                                )
                            "
                        >
                            {{ t('workspace.duplicate') }}
                        </button>
                        <button
                            v-if="invoice.can_cancel"
                            class="rounded-xl border border-error-red px-4 py-2 text-xs text-error-red"
                            @click="openCancellation"
                        >
                            {{ t('corrections.cancel_invoice') }}
                        </button>
                    </div>
                </details>
                <details>
                    <summary class="text-primary font-semibold">
                        {{ t('invoicing_tools.note') }}
                    </summary>
                    <form @submit.prevent="addNote" class="grid gap-3 p-3">
                        <label
                            >{{ t('invoicing_tools.note_hint')
                            }}<textarea
                                required
                                maxlength="1000"
                                class="block border rounded-lg w-full"
                                v-model="internalNote"
                            /></label
                        ><button type="submit" class="text-primary font-bold">
                            {{ t('common.save') }}
                        </button>
                    </form>
                </details>
                <details v-if="activity.length" class="grow">
                    <summary class="text-primary font-semibold">
                        {{ t('ui.timeline') }} ({{ activity.length }})
                    </summary>
                    <ol
                        class="mt-3 rounded-xl border bg-surface-container-lowest p-4"
                    >
                        <li
                            v-for="(event, index) in activity"
                            :key="index"
                            class="flex flex-wrap gap-3 border-l-2 border-primary pl-4 py-2 break-all"
                        >
                            <time
                                class="text-on-surface-variant tabular-nums"
                                >{{
                                    event.at.length === 10
                                        ? new Date(event.at).toLocaleDateString(
                                              locale,
                                              { timeZone: 'UTC' },
                                          )
                                        : dateTime(event.at)
                                }}</time>{{ event.label }}
                        </li>
                    </ol>
                </details>
            </div>
            <Card
                v-if="invoice.document_type === 'proforma'"
                class="border-amber-300 bg-amber-50 text-sm text-amber-900"
            >
                <strong>{{ t('proformas.not_tax_document') }}</strong>
                <p class="mt-1">{{ t('proformas.informational_vat') }}</p>
                <p v-if="is_vat_payer" class="mt-2 font-semibold">
                    {{ t('proformas.vat_compliance_warning') }}
                </p>
            </Card>

            <Card v-if="invoice.source_proforma_id || invoice.final_invoice_id">
                <h2 class="font-heading text-lg font-bold">
                    {{ t('proformas.document_relationship') }}
                </h2>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <Link
                        v-if="invoice.source_proforma_id"
                        :href="'/invoices/' + invoice.source_proforma_id"
                        class="font-semibold text-primary"
                    >
                        {{ t('proformas.source') }}:
                        {{ invoice.source_proforma_number }}
                    </Link>
                    <Link
                        v-if="invoice.final_invoice_id"
                        :href="'/invoices/' + invoice.final_invoice_id"
                        class="font-semibold text-primary"
                    >
                        {{ t('proformas.final') }}:
                        {{
                            invoice.final_invoice_number ?? t('invoices.draft')
                        }}
                    </Link>
                </div>
            </Card>

            <Card v-if="invoice.advance_tax_source">
                <h2 class="font-heading text-lg font-bold">
                    {{ t('advance_tax.source_relationship') }}
                </h2>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <Link
                        :href="`/invoices/${invoice.advance_tax_source.proforma_id}`"
                        class="font-semibold text-primary"
                    >
                        {{ t('advance_tax.source_proforma') }}:
                        {{ invoice.advance_tax_source.proforma_number }}
                    </Link>
                    <Link
                        v-if="
                            invoice.document_type ===
                                'advance_tax_correction' &&
                            invoice.advance_tax_source
                                .current_corrects_document_id
                        "
                        :href="`/invoices/${invoice.advance_tax_source.current_corrects_document_id}`"
                        class="font-semibold text-primary"
                    >
                        {{ t('advance_tax.corrected_document') }}:
                        {{
                            invoice.advance_tax_source
                                .current_corrects_document_number
                        }}
                    </Link>
                    <span
                        v-if="
                            invoice.advance_tax_source.current_correction_cause
                        "
                        class="font-semibold"
                    >
                        {{
                            t(
                                `advance_tax.correction_cause.${invoice.advance_tax_source.current_correction_cause}`,
                            )
                        }}
                    </span>
                </div>
                <div
                    v-if="invoice.advance_tax_source.current_refund_id"
                    class="mt-3 rounded-xl bg-surface-container-low p-3 text-sm"
                >
                    <p>
                        <strong>{{ t('refunds.reason') }}:</strong>
                        {{ invoice.advance_tax_source.current_refund_reason }}
                    </p>
                    <p
                        v-if="
                            invoice.advance_tax_source.current_refund_reference
                        "
                    >
                        <strong>{{ t('refunds.reference') }}:</strong>
                        {{
                            invoice.advance_tax_source.current_refund_reference
                        }}
                    </p>
                    <p
                        v-if="
                            invoice.advance_tax_source
                                .current_refund_reversal_reason
                        "
                    >
                        <strong>{{ t('refunds.reversal_reason') }}:</strong>
                        {{
                            invoice.advance_tax_source
                                .current_refund_reversal_reason
                        }}
                    </p>
                </div>
                <div
                    v-if="invoice.advance_tax_source.corrections.length"
                    class="mt-4 text-sm"
                >
                    <p class="font-semibold">
                        {{ t('advance_tax.correction_history') }}
                    </p>
                    <div class="mt-2 flex flex-wrap gap-3">
                        <Link
                            :href="`/invoices/${invoice.advance_tax_source.original_document_id}`"
                            class="font-semibold text-primary"
                            >{{ t('advance_tax.root_document') }}:
                            {{
                                invoice.advance_tax_source
                                    .original_document_number
                            }}</Link
                        >
                        <Link
                            v-for="correction in invoice.advance_tax_source
                                .corrections"
                            :key="correction.id"
                            :href="`/invoices/${correction.correction_document_id}`"
                            class="font-semibold text-primary"
                        >
                            {{
                                t(
                                    `advance_tax.correction_cause.${correction.cause}`,
                                )
                            }}
                            {{ correction.correction_document_number }}
                        </Link>
                    </div>
                </div>
            </Card>

            <Card
                v-if="
                    invoice.document_type === 'proforma' &&
                    invoice.advance_tax_documents?.length
                "
            >
                <h2 class="font-heading text-lg font-bold">
                    {{ t('advance_tax.documents') }}
                </h2>
                <div class="mt-3 divide-y divide-outline-glass text-sm">
                    <div
                        v-for="document in invoice.advance_tax_documents"
                        :key="document.payment_id"
                        class="flex flex-wrap gap-3 py-3"
                    >
                        <Link
                            :href="`/invoices/${document.original_document_id}`"
                            class="font-semibold text-primary"
                            >{{ document.original_document_number }}</Link
                        >
                        <span>{{ formatDate(document.paid_on, locale) }}</span>
                        <Link
                            v-for="correction in document.corrections"
                            :key="correction.id"
                            :href="`/invoices/${correction.correction_document_id}`"
                            class="font-semibold text-primary"
                        >
                            {{
                                t(
                                    `advance_tax.correction_cause.${correction.cause}`,
                                )
                            }}
                            {{ correction.correction_document_number }}
                        </Link>
                    </div>
                </div>
            </Card>

            <Card class="flex flex-wrap gap-5 items-center">
                <dl
                    class="flex flex-1 flex-wrap items-center gap-x-10 gap-y-3 text-sm"
                >
                    <div v-if="invoice.payment_summary && invoice.payment_qr">
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.remaining') }}
                        </dt>
                        <dd
                            class="font-semibold tabular-nums text-xl text-primary"
                        >
                            {{ money(invoice.payment_summary.amount_due) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.issue_date') }}
                        </dt>
                        <dd>{{ formatDate(invoice.issue_date, locale) }}</dd>
                    </div>
                    <div v-if="isAdvanceTaxDocument">
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('advance_tax.payment_date') }}
                        </dt>
                        <dd>{{ formatDate(invoice.tax_date, locale) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.due_date') }}
                        </dt>
                        <dd
                            :class="
                                invoice.overdue
                                    ? 'font-bold text-error-red'
                                    : ''
                            "
                        >
                            {{ formatDate(invoice.due_date, locale) }}
                        </dd>
                    </div>
                    <div v-if="invoice.project_name">
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.project') }}
                        </dt>
                        <dd>{{ invoice.project_name || '—' }}</dd>
                    </div>
                </dl>
                <details
                    v-if="invoice.payment_qr"
                    class="text-sm font-semibold text-primary"
                >
                    <summary
                        class="flex items-center gap-2 rounded-lg border px-3 py-2"
                    >
                        <QrCode :size="18" />{{ t('ui.qr')
                        }}<ChevronDown :size="15" />
                    </summary>
                    <img
                        class="mt-2 mx-auto"
                        :src="invoice.payment_qr"
                        width="180"
                        height="180"
                        :alt="t('ui.qr')"
                    />
                </details>
            </Card>

            <Card v-if="isAdvanceTaxDocument">
                <h2 class="font-heading text-lg font-bold">
                    {{ t('advance_tax.vat_breakdown') }}
                </h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="text-left text-xs text-on-surface-variant"
                        >
                            <tr>
                                <th class="pb-2">{{ t('fields.vat') }}</th>
                                <th class="pb-2 text-right">
                                    {{ t('invoices.net') }}
                                </th>
                                <th class="pb-2 text-right">
                                    {{ t('fields.vat') }}
                                </th>
                                <th class="pb-2 text-right">
                                    {{ t('invoices.total') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in invoice.advance_tax_lines"
                                :key="line.vat_rate"
                                class="border-t border-outline-glass"
                            >
                                <td class="py-2">{{ line.vat_rate }} %</td>
                                <td class="py-2 text-right">
                                    {{ money(line.base_amount) }}
                                </td>
                                <td class="py-2 text-right">
                                    {{ money(line.vat_amount) }}
                                </td>
                                <td class="py-2 text-right font-semibold">
                                    {{ money(line.gross_amount) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card v-if="invoice.vat_settlement_lines?.length">
                <h2 class="font-heading text-lg font-bold">
                    {{ t('advance_tax.final_vat_settlement') }}
                </h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead
                            class="text-left text-xs text-on-surface-variant"
                        >
                            <tr>
                                <th class="pb-2">{{ t('fields.vat') }}</th>
                                <th class="pb-2 text-right">
                                    {{ t('advance_tax.supply') }}
                                </th>
                                <th class="pb-2 text-right">
                                    {{ t('advance_tax.documented_advances') }}
                                </th>
                                <th class="pb-2 text-right">
                                    {{ t('advance_tax.tax_difference') }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in invoice.vat_settlement_lines"
                                :key="line.vat_rate"
                                class="border-t border-outline-glass"
                            >
                                <td class="py-2">{{ line.vat_rate }} %</td>
                                <td class="py-2 text-right">
                                    {{ money(line.supply_gross_amount) }}
                                </td>
                                <td class="py-2 text-right">
                                    {{ money(line.advance_gross_amount) }}
                                </td>
                                <td class="py-2 text-right font-semibold">
                                    {{ money(line.difference_gross_amount) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card v-if="invoice.document_type === 'credit_note'">
                <h2 class="font-heading text-lg font-bold">
                    {{ t('corrections.credit_note') }}
                </h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('corrections.corrects_invoice') }}
                        </dt>
                        <dd>
                            <Link
                                v-if="invoice.corrected_invoice_id"
                                :href="`/invoices/${invoice.corrected_invoice_id}`"
                                class="font-semibold text-primary"
                                >{{ invoice.corrected_invoice_number }}</Link
                            >
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('corrections.correction_date') }}
                        </dt>
                        <dd>{{ invoice.correction_date }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('corrections.reason') }}
                        </dt>
                        <dd>{{ invoice.correction_reason }}</dd>
                    </div>
                </dl>
            </Card>

            <Card v-if="invoice.status === 'cancelled'">
                <h2 class="font-heading text-lg font-bold text-error-red">
                    {{
                        t(
                            invoice.document_type === 'proforma'
                                ? 'proformas.cancelled'
                                : 'corrections.cancelled_invoice',
                        )
                    }}
                </h2>
                <p class="mt-2 text-sm">{{ invoice.cancellation_reason }}</p>
                <p class="mt-1 text-xs text-on-surface-variant">
                    {{
                        invoice.cancelled_at
                            ? dateTime(invoice.cancelled_at)
                            : ''
                    }}
                </p>
            </Card>

            <Card v-if="!isAdvanceTaxDocument">
                <div
                    v-for="item in invoice.items"
                    :key="item.id"
                    class="grid grid-cols-[1fr_auto] gap-3 border-b border-outline-glass py-3 text-sm"
                >
                    <span>
                        {{ item.description }} · {{ item.quantity }}
                        {{ item.unit }}
                    </span>
                    <strong>{{ money(item.total_with_vat ?? '0') }}</strong>
                </div>
                <div class="mt-4 flex flex-wrap justify-end gap-6 text-sm">
                    <span>
                        {{ t('invoices.net') }}:
                        <strong>{{ money(invoice.total_without_vat) }}</strong>
                    </span>
                    <span>
                        {{ t('fields.vat') }}:
                        <strong>{{ money(invoice.total_vat) }}</strong>
                    </span>
                    <span>
                        {{ t('invoices.total') }}:
                        <strong>{{ money(invoice.total_with_vat) }}</strong>
                    </span>
                </div>
            </Card>

            <Card v-if="invoice.payment_summary">
                <div
                    class="mb-4 flex flex-wrap items-center justify-between gap-3"
                >
                    <div>
                        <h2 class="font-heading text-lg font-bold">
                            {{ t('payments.summary') }}
                        </h2>
                        <p class="text-xs text-on-surface-variant">
                            {{ t('payments.summary_description') }}
                        </p>
                    </div>
                    <StatusBadge :status="invoice.payment_summary!.state">
                        {{ t(`status.${invoice.payment_summary!.state}`) }}
                    </StatusBadge>
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-3 lg:grid-cols-8">
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('invoices.total') }}
                        </dt>
                        <dd class="font-semibold">
                            {{
                                money(invoice.payment_summary!.original_amount)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('corrections.credited') }}
                        </dt>
                        <dd class="font-semibold">
                            {{
                                money(invoice.payment_summary!.credited_amount)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('proformas.advance_applied') }}
                        </dt>
                        <dd class="font-semibold">
                            {{
                                money(
                                    invoice.payment_summary!
                                        .advance_applied_amount,
                                )
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.gross_received') }}
                        </dt>
                        <dd class="font-semibold">
                            {{ money(invoice.payment_summary!.amount_paid) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.refunded') }}
                        </dt>
                        <dd class="font-semibold">
                            {{
                                money(invoice.payment_summary!.amount_refunded)
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.net_received') }}
                        </dt>
                        <dd class="font-semibold">
                            {{ money(invoice.payment_summary!.net_paid) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.remaining') }}
                        </dt>
                        <dd class="font-semibold">
                            {{ money(invoice.payment_summary!.amount_due) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('corrections.adjusted_total') }}
                        </dt>
                        <dd class="font-semibold">
                            {{
                                money(invoice.payment_summary!.adjusted_amount)
                            }}
                        </dd>
                    </div>
                </dl>
                <div
                    v-if="invoice.payment_summary!.overpaid_amount !== '0.00'"
                    class="mt-4 rounded-xl bg-surface-container-low p-3 text-sm"
                >
                    {{ t('payments.overpaid') }}:
                    <strong>{{
                        money(invoice.payment_summary!.overpaid_amount)
                    }}</strong>
                </div>
            </Card>

            <Card v-if="invoice.payment_summary">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="font-heading text-lg font-bold">
                            {{ t('payments.history') }}
                        </h2>
                        <p class="text-xs text-on-surface-variant">
                            {{ t('payments.history_description') }}
                        </p>
                    </div>
                    <Button
                        v-if="canManagePayments"
                        class="shrink-0"
                        @click="openPayment"
                    >
                        {{ t('payments.add') }}
                    </Button>
                </div>
                <EmptyState
                    v-if="!invoice.payments?.length"
                    :title="t('payments.empty')"
                    :description="t('payments.empty_description')"
                />
                <div v-else class="divide-y divide-outline-glass">
                    <div
                        v-for="payment in invoice.payments"
                        :key="payment.id"
                        class="grid gap-3 py-4 text-xs sm:grid-cols-[1fr_auto] sm:items-center"
                        :class="payment.reversed_at ? 'opacity-60' : ''"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <strong class="text-sm">
                                    {{ money(payment.amount) }} ·
                                    {{ formatDate(payment.paid_on, locale) }}
                                </strong>
                                <StatusBadge
                                    :status="
                                        payment.reversed_at
                                            ? 'reversed'
                                            : payment.source
                                    "
                                >
                                    {{
                                        payment.reversed_at
                                            ? t('status.reversed')
                                            : t(
                                                  `payments.source.${payment.source}`,
                                              )
                                    }}
                                </StatusBadge>
                            </div>
                            <p class="mt-1 text-on-surface-variant">
                                {{ t('payments.variable_symbol') }}:
                                {{ payment.variable_symbol || '—' }} ·
                                {{ t('payments.reference') }}:
                                {{ payment.reference || '—' }}
                            </p>
                            <p v-if="payment.note" class="mt-1">
                                {{ payment.note }}
                            </p>
                            <p
                                v-if="payment.reversal_reason"
                                class="mt-1 text-error-red"
                            >
                                {{ t('payments.reversal_reason') }}:
                                {{ payment.reversal_reason }}
                            </p>
                            <div
                                v-if="payment.refunds.length"
                                class="mt-3 rounded-xl bg-surface-container-low p-3"
                            >
                                <p class="font-semibold">
                                    {{ t('refunds.history') }}
                                </p>
                                <div
                                    v-for="refund in payment.refunds"
                                    :key="refund.id"
                                    class="mt-2 border-t border-outline-glass pt-2"
                                    :class="
                                        refund.reversed_at ? 'opacity-60' : ''
                                    "
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <strong
                                            >{{ money(refund.amount) }} ·
                                            {{
                                                formatDate(
                                                    refund.refunded_on,
                                                    locale,
                                                )
                                            }}</strong
                                        >
                                        <StatusBadge
                                            v-if="refund.reversed_at"
                                            status="reversed"
                                            >{{
                                                t('status.reversed')
                                            }}</StatusBadge
                                        >
                                    </div>
                                    <p>{{ refund.reason }}</p>
                                    <p
                                        v-if="refund.reference"
                                        class="text-on-surface-variant"
                                    >
                                        {{ t('refunds.reference') }}:
                                        {{ refund.reference }}
                                    </p>
                                    <div class="mt-1 flex flex-wrap gap-2">
                                        <Link
                                            v-for="correction in refund.corrections"
                                            :key="correction.id"
                                            :href="`/invoices/${correction.document_id}`"
                                            class="font-semibold text-primary"
                                        >
                                            {{
                                                t(
                                                    `advance_tax.correction_cause.${correction.cause}`,
                                                )
                                            }}
                                            {{ correction.document_number }}
                                        </Link>
                                    </div>
                                    <button
                                        v-if="
                                            canManagePayments &&
                                            !payment.allocated &&
                                            !refund.reversed_at
                                        "
                                        class="mt-2 text-error-red"
                                        @click="
                                            openRefundReversal(payment, refund)
                                        "
                                    >
                                        {{ t('refunds.reverse') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="text-on-surface-variant sm:text-right">
                            <div>
                                {{ t('payments.recorded_by') }}:
                                {{ payment.recorded_by }}
                            </div>
                            <div v-if="payment.reversed_by">
                                {{ t('payments.reversed_by') }}:
                                {{ payment.reversed_by }}
                            </div>
                            <p
                                v-if="payment.allocated"
                                class="mt-2 font-semibold text-on-surface"
                            >
                                {{ t('proformas.payment_allocated') }}
                            </p>
                            <Button
                                v-if="
                                    canManagePayments &&
                                    !payment.reversed_at &&
                                    !payment.allocated &&
                                    !payment.refunds.some(
                                        (refund) => !refund.reversed_at,
                                    )
                                "
                                class="mt-2 border-outline-glass bg-white text-error-red shadow-none"
                                @click="openReversal(payment)"
                            >
                                {{ t('payments.reverse') }}
                            </Button>
                            <Button
                                v-if="
                                    invoice.document_type === 'proforma' &&
                                    canManagePayments &&
                                    !payment.reversed_at &&
                                    !payment.allocated &&
                                    Number(payment.refundable_amount) > 0
                                "
                                class="mt-2 ml-2 border-outline-glass bg-white text-primary shadow-none"
                                @click="openRefund(payment)"
                                >{{ t('refunds.add') }}</Button
                            >
                        </div>
                    </div>
                </div>
            </Card>

            <Card
                v-if="
                    invoice.document_type === 'invoice' &&
                    invoice.credit_notes?.length
                "
            >
                <h2 class="font-heading text-lg font-bold">
                    {{ t('corrections.linked_credit_notes') }}
                </h2>
                <div class="mt-3 divide-y divide-outline-glass">
                    <Link
                        v-for="credit in invoice.credit_notes"
                        :key="credit.id"
                        :href="`/invoices/${credit.id}`"
                        class="grid grid-cols-[1fr_auto] gap-3 py-3 text-sm"
                    >
                        <span>{{
                            credit.number ?? t('corrections.credit_note_draft')
                        }}</span>
                        <strong>{{ money(credit.total_with_vat) }}</strong>
                    </Link>
                </div>
            </Card>

            <p
                v-if="!auth.user && invoice.status !== 'draft'"
                class="text-sm text-on-surface-variant"
            >
                {{ t('guest.pdf') }}
                <span v-if="$page.props.guest_until"
                    >{{
                        t('invoicing_tools.expiry', {
                            date: $page.props.guest_until,
                        })
                    }}
                    <Link
                        class="font-semibold underline"
                        href="/guest/workspace"
                        >{{ t('invoicing_tools.recovery') }}</Link
                    >
                    ·
                    <a href="/exports" download class="underline">{{
                        t('workspace.export')
                    }}</a></span
                >
            </p>
            <Card v-if="auth.user && invoice.status !== 'draft'">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="font-heading text-lg font-bold">
                            {{ t('invoice_email.history') }}
                        </h2>
                        <p class="text-xs text-on-surface-variant">
                            {{ t('invoice_email.history_description') }}
                        </p>
                    </div>
                    <Button
                        v-if="email_defaults"
                        class="shrink-0"
                        @click="openEmail"
                    >
                        {{ t('invoice_email.send_again') }}
                    </Button>
                </div>
                <EmptyState
                    v-if="email_deliveries.length === 0"
                    :title="t('invoice_email.empty')"
                    :description="t('invoice_email.empty_description')"
                />
                <div v-else class="divide-y divide-outline-glass">
                    <div
                        v-for="delivery in email_deliveries"
                        :key="delivery.id"
                        class="grid gap-3 py-4 text-xs sm:grid-cols-[1fr_auto] sm:items-center"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <strong class="truncate text-sm">
                                    {{ delivery.recipient }}
                                </strong>
                                <StatusBadge :status="delivery.status">
                                    {{ t(`status.${delivery.status}`) }}
                                </StatusBadge>
                            </div>
                            <p class="mt-1 truncate text-on-surface-variant">
                                {{ delivery.subject }}
                            </p>
                            <p
                                v-if="delivery.failure_summary"
                                class="mt-1 text-error-red"
                            >
                                {{ delivery.failure_summary }}
                            </p>
                        </div>
                        <div class="text-on-surface-variant sm:text-right">
                            <div>
                                {{ dateTime(deliveryTimestamp(delivery)) }}
                            </div>
                            <div>
                                {{ t('invoice_email.sent_by') }}:
                                {{ delivery.sent_by }}
                            </div>
                        </div>
                    </div>
                </div>
            </Card>

            <button
                v-if="invoice.status === 'draft'"
                class="self-start text-xs text-error-red"
                @click="destroy"
            >
                {{ t('common.delete') }}
            </button>
        </div>

        <ModalOverlay
            :open="paymentOpen"
            labelled-by="invoice-payment-title"
            panel-class="max-w-xl"
            @close="closePayment"
        >
            <form class="grid gap-4" @submit.prevent="recordPayment">
                <div>
                    <h2
                        id="invoice-payment-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('payments.add') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{ t('payments.add_description') }}
                    </p>
                </div>
                <div
                    v-if="invoice.document_type === 'proforma' && is_vat_payer"
                    class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900"
                >
                    {{ t('proformas.vat_compliance_warning') }}
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <Label for="payment-amount" required>
                            {{ t('payments.amount') }}
                        </Label>
                        <Input
                            id="payment-amount"
                            v-model="paymentForm.amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            :invalid="Boolean(paymentErrors.amount)"
                            described-by="payment-amount-error"
                        />
                        <FieldError
                            id="payment-amount-error"
                            :message="paymentErrors.amount"
                        />
                    </div>
                    <div>
                        <Label for="payment-date" required>
                            {{ t('payments.paid_on') }}
                        </Label>
                        <Input
                            id="payment-date"
                            v-model="paymentForm.paid_on"
                            type="date"
                            required
                            :invalid="Boolean(paymentErrors.paid_on)"
                            described-by="payment-date-error"
                        />
                        <FieldError
                            id="payment-date-error"
                            :message="paymentErrors.paid_on"
                        />
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <Label for="payment-variable-symbol">
                            {{ t('payments.variable_symbol') }}
                        </Label>
                        <Input
                            id="payment-variable-symbol"
                            v-model="paymentForm.variable_symbol"
                            :invalid="Boolean(paymentErrors.variable_symbol)"
                            described-by="payment-variable-symbol-error"
                        />
                        <FieldError
                            id="payment-variable-symbol-error"
                            :message="paymentErrors.variable_symbol"
                        />
                    </div>
                    <div>
                        <Label for="payment-reference">
                            {{ t('payments.reference') }}
                        </Label>
                        <Input
                            id="payment-reference"
                            v-model="paymentForm.reference"
                            :invalid="Boolean(paymentErrors.reference)"
                            described-by="payment-reference-error"
                        />
                        <FieldError
                            id="payment-reference-error"
                            :message="paymentErrors.reference"
                        />
                    </div>
                </div>
                <div>
                    <Label for="payment-note">{{ t('fields.notes') }}</Label>
                    <textarea
                        id="payment-note"
                        v-model="paymentForm.note"
                        :aria-invalid="paymentErrors.note ? 'true' : undefined"
                        aria-describedby="payment-note-error"
                        class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none transition focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError
                        id="payment-note-error"
                        :message="paymentErrors.note"
                    />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="paymentProcessing"
                        @click="closePayment"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="paymentProcessing">
                        {{
                            paymentProcessing
                                ? t('payments.saving')
                                : t('payments.save')
                        }}
                    </Button>
                </div>
            </form>
        </ModalOverlay>

        <ModalOverlay
            :open="reversalOpen"
            labelled-by="payment-reversal-title"
            panel-class="max-w-md"
            @close="closeReversal"
        >
            <form class="grid gap-4" @submit.prevent="reversePayment">
                <div>
                    <h2
                        id="payment-reversal-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('payments.reverse') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{ t('payments.reverse_description') }}
                    </p>
                </div>
                <div>
                    <Label for="payment-reversal-reason" required>
                        {{ t('payments.reversal_reason') }}
                    </Label>
                    <textarea
                        id="payment-reversal-reason"
                        v-model="reversalForm.reason"
                        required
                        :aria-invalid="
                            reversalErrors.reason ? 'true' : undefined
                        "
                        aria-describedby="payment-reversal-reason-error"
                        class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none transition focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError
                        id="payment-reversal-reason-error"
                        :message="reversalErrors.reason"
                    />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="reversalProcessing"
                        @click="closeReversal"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="reversalProcessing">
                        {{
                            reversalProcessing
                                ? t('payments.reversing')
                                : t('payments.confirm_reverse')
                        }}
                    </Button>
                </div>
            </form>
        </ModalOverlay>

        <ModalOverlay
            :open="refundOpen"
            labelled-by="refund-title"
            panel-class="max-w-xl"
            @close="closeRefund"
        >
            <form class="grid gap-4" @submit.prevent="recordRefund">
                <div>
                    <h2
                        id="refund-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('refunds.add') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{ t('refunds.description') }}
                    </p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <Label for="refund-amount" required>{{
                            t('refunds.amount')
                        }}</Label>
                        <Input
                            id="refund-amount"
                            v-model="refundForm.amount"
                            type="number"
                            min="0.01"
                            :max="refundPayment?.refundable_amount"
                            step="0.01"
                            required
                            :invalid="Boolean(refundErrors.amount)"
                        />
                        <FieldError :message="refundErrors.amount" />
                    </div>
                    <div>
                        <Label for="refund-date" required>{{
                            t('refunds.refunded_on')
                        }}</Label>
                        <Input
                            id="refund-date"
                            v-model="refundForm.refunded_on"
                            :min="refundPayment?.paid_on"
                            :max="businessDate()"
                            type="date"
                            required
                            :invalid="Boolean(refundErrors.refunded_on)"
                        />
                        <FieldError :message="refundErrors.refunded_on" />
                    </div>
                </div>
                <div>
                    <Label for="refund-reason" required>{{
                        t('refunds.reason')
                    }}</Label>
                    <textarea
                        id="refund-reason"
                        v-model="refundForm.reason"
                        required
                        class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError :message="refundErrors.reason" />
                </div>
                <div>
                    <Label for="refund-reference">{{
                        t('refunds.reference')
                    }}</Label>
                    <Input
                        id="refund-reference"
                        v-model="refundForm.reference"
                        :invalid="Boolean(refundErrors.reference)"
                    />
                    <FieldError :message="refundErrors.reference" />
                </div>
                <div>
                    <Label for="refund-note">{{ t('refunds.note') }}</Label>
                    <textarea
                        id="refund-note"
                        v-model="refundForm.note"
                        class="min-h-20 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError :message="refundErrors.note" />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="refundProcessing"
                        @click="closeRefund"
                        >{{ t('common.cancel') }}</Button
                    >
                    <Button type="submit" :disabled="refundProcessing">{{
                        refundProcessing
                            ? t('refunds.saving')
                            : t('refunds.save')
                    }}</Button>
                </div>
            </form>
        </ModalOverlay>

        <ModalOverlay
            :open="refundReversalOpen"
            labelled-by="refund-reversal-title"
            panel-class="max-w-md"
            @close="closeRefundReversal"
        >
            <form class="grid gap-4" @submit.prevent="reverseRefund">
                <div>
                    <h2
                        id="refund-reversal-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('refunds.reverse') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{ t('refunds.reverse_description') }}
                    </p>
                </div>
                <div>
                    <Label for="refund-reversal-reason" required>{{
                        t('refunds.reversal_reason')
                    }}</Label>
                    <textarea
                        id="refund-reversal-reason"
                        v-model="refundReversalForm.reason"
                        required
                        class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError :message="refundReversalErrors.reason" />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="refundReversalProcessing"
                        @click="closeRefundReversal"
                        >{{ t('common.cancel') }}</Button
                    >
                    <Button
                        type="submit"
                        :disabled="refundReversalProcessing"
                        >{{
                            refundReversalProcessing
                                ? t('refunds.reversing')
                                : t('refunds.confirm_reverse')
                        }}</Button
                    >
                </div>
            </form>
        </ModalOverlay>

        <ModalOverlay
            :open="emailOpen"
            labelled-by="invoice-email-title"
            panel-class="max-w-xl"
            @close="closeEmail"
        >
            <form class="grid gap-4" novalidate @submit.prevent="sendEmail">
                <div>
                    <h2
                        id="invoice-email-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('invoice_email.title') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{ t('invoice_email.description') }}
                    </p>
                </div>
                <div>
                    <Label for="invoice-email-recipient" required>
                        {{ t('invoice_email.recipient') }}
                    </Label>
                    <Input
                        id="invoice-email-recipient"
                        v-model="emailForm.recipient"
                        type="email"
                        required
                        :invalid="Boolean(emailErrors.recipient)"
                        described-by="invoice-email-recipient-error"
                    />
                    <FieldError
                        id="invoice-email-recipient-error"
                        :message="emailErrors.recipient"
                    />
                </div>
                <div>
                    <Label for="invoice-email-subject" required>
                        {{ t('invoice_email.subject') }}
                    </Label>
                    <Input
                        id="invoice-email-subject"
                        v-model="emailForm.subject"
                        required
                        :invalid="Boolean(emailErrors.subject)"
                        described-by="invoice-email-subject-error"
                    />
                    <FieldError
                        id="invoice-email-subject-error"
                        :message="emailErrors.subject"
                    />
                </div>
                <div>
                    <Label for="invoice-email-body" required>
                        {{ t('invoice_email.message') }}
                    </Label>
                    <textarea
                        id="invoice-email-body"
                        v-model="emailForm.body"
                        required
                        :aria-invalid="emailErrors.body ? 'true' : undefined"
                        aria-describedby="invoice-email-body-error"
                        class="min-h-40 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none transition focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError
                        id="invoice-email-body-error"
                        :message="emailErrors.body"
                    />
                </div>
                <div
                    class="rounded-xl border border-outline-glass bg-surface-container-low p-3 text-xs"
                >
                    <strong>{{ t('invoice_email.attachment') }}</strong>
                    <div class="mt-1 text-on-surface-variant">
                        {{
                            invoice.document_type === 'credit_note'
                                ? 'credit-note'
                                : invoice.document_type === 'proforma'
                                  ? 'proforma'
                                  : 'invoice'
                        }}-{{ invoice.number }}.pdf · application/pdf
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="emailProcessing"
                        @click="closeEmail"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="emailProcessing">
                        {{
                            emailProcessing
                                ? t('invoice_email.sending')
                                : t('invoice_email.send')
                        }}
                    </Button>
                </div>
            </form>
        </ModalOverlay>

        <ModalOverlay
            :open="cancellationOpen"
            labelled-by="invoice-cancellation-title"
            panel-class="max-w-md"
            @close="closeCancellation"
        >
            <form class="grid gap-4" @submit.prevent="cancelInvoice">
                <div>
                    <h2
                        id="invoice-cancellation-title"
                        class="font-heading text-xl font-bold"
                    >
                        {{ t('corrections.cancel_invoice') }}
                    </h2>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        {{
                            t(
                                invoice.document_type === 'proforma'
                                    ? 'proformas.cancel_description'
                                    : 'corrections.cancel_description',
                            )
                        }}
                    </p>
                </div>
                <div>
                    <Label for="invoice-cancellation-reason" required>
                        {{ t('corrections.reason') }}
                    </Label>
                    <textarea
                        id="invoice-cancellation-reason"
                        v-model="cancellationForm.reason"
                        required
                        class="min-h-24 w-full rounded-xl border border-outline-glass bg-white p-3 text-xs outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/20"
                    />
                    <FieldError :message="cancellationErrors.reason" />
                </div>
                <div class="flex justify-end gap-2">
                    <Button
                        class="border-outline-glass bg-white text-on-surface shadow-none"
                        :disabled="cancellationProcessing"
                        @click="closeCancellation"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="cancellationProcessing">
                        {{ t('corrections.confirm_cancel') }}
                    </Button>
                </div>
            </form>
        </ModalOverlay>
    </AppLayout>
</template>
