<script setup lang="ts">
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import type { Invoice } from '@/types';

const props = defineProps<{
    proforma: Invoice;
    defaults: { issue_date: string; tax_date: string; due_date: string };
    is_vat_payer: boolean;
}>();
const { t } = useI18n();
const form = reactive({ ...props.defaults });
const submit = () =>
    router.post('/proformas/' + props.proforma.id + '/convert', form);
const money = (value: string) =>
    new Intl.NumberFormat('cs-CZ', {
        style: 'currency',
        currency: 'CZK',
    }).format(Number(value));
</script>

<template>
    <AppLayout :title="t('proformas.convert')">
        <div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="t('proformas.convert')"
                :description="proforma.number ?? ''"
            />
            <Card class="border-amber-300 bg-amber-50 text-sm text-amber-900">
                <strong>{{ t('proformas.not_tax_document') }}</strong>
                <p v-if="is_vat_payer" class="mt-2">
                    {{ t('proformas.vat_compliance_warning') }}
                </p>
            </Card>
            <Card>
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.client') }}
                        </dt>
                        <dd>{{ proforma.client_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('invoices.total') }}
                        </dt>
                        <dd>{{ money(proforma.total_with_vat) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('payments.paid') }}
                        </dt>
                        <dd>
                            {{
                                money(
                                    proforma.payment_summary?.amount_paid ??
                                        '0',
                                )
                            }}
                        </dd>
                    </div>
                </dl>
            </Card>
            <form class="space-y-5" @submit.prevent="submit">
                <Card class="grid gap-5 sm:grid-cols-3">
                    <div>
                        <Label for="conversion_issue_date" required>
                            {{ t('fields.issue_date') }}
                        </Label>
                        <Input
                            id="conversion_issue_date"
                            v-model="form.issue_date"
                            type="date"
                            required
                        />
                    </div>
                    <div>
                        <Label for="conversion_tax_date" required>
                            {{ t('fields.tax_date') }}
                        </Label>
                        <Input
                            id="conversion_tax_date"
                            v-model="form.tax_date"
                            type="date"
                            required
                        />
                    </div>
                    <div>
                        <Label for="conversion_due_date" required>
                            {{ t('fields.due_date') }}
                        </Label>
                        <Input
                            id="conversion_due_date"
                            v-model="form.due_date"
                            type="date"
                            required
                        />
                    </div>
                </Card>
                <div class="flex justify-end gap-3">
                    <Link
                        :href="'/invoices/' + proforma.id"
                        class="rounded-xl border border-outline-glass px-4 py-2 text-xs"
                    >
                        {{ t('common.cancel') }}
                    </Link>
                    <Button type="submit">{{
                        t('proformas.create_final')
                    }}</Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
