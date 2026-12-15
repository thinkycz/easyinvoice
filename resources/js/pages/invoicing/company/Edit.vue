<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import SupplierFields from '@/components/SupplierFields.vue';

import PageHeader from '@/components/ui/PageHeader.vue';
import type { Company } from '@/types';

const props = defineProps<{ company: Company | null }>();
const { t } = useI18n();
const form = reactive({
    effective_on: '',
    document_language: props.company?.document_language ?? 'cs',
    bic: props.company?.bic ?? '',
    register_entry: props.company?.register_entry ?? '',
    legal_name: props.company?.legal_name ?? '',
    display_name: props.company?.display_name ?? '',
    registration_number: props.company?.registration_number ?? '',
    vat_number: props.company?.vat_number ?? '',
    is_vat_payer: props.company?.is_vat_payer ?? false,
    street: props.company?.street ?? '',
    city: props.company?.city ?? '',
    postal_code: props.company?.postal_code ?? '',
    email: props.company?.email ?? '',
    phone: props.company?.phone ?? '',
    bank_account: props.company?.bank_account ?? '',
    bank_code: props.company?.bank_code ?? '',
    default_due_days: props.company?.default_due_days ?? 14,
});
const submit = () => router.post('/invoicing/company', form);
</script>
<template>
    <AppLayout :title="t('company.title')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="t('company.title')"
                :description="t('company.description')"
            /><Card
                ><form
                    class="grid gap-5 sm:grid-cols-2"
                    @submit.prevent="submit"
                >
                    <FormErrors /><label
                        v-if="
                            company &&
                            company.is_vat_payer !== form.is_vat_payer
                        "
                        class="sm:col-span-2"
                        >{{ t('invoicing_tools.effective')
                        }}<input
                            type="date"
                            v-model="form.effective_on"
                            required
                            class="block" /></label
                    ><SupplierFields :form="form" />
                    <div class="sm:col-span-2 flex justify-end">
                        <Button type="submit">{{ t('common.save') }}</Button>
                    </div>
                </form></Card
            >
        </div></AppLayout
    >
</template>
