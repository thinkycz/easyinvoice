<script setup lang="ts">
import { reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import type { Company, SharedProps } from '@/types';

const props = defineProps<{ company: Company | null }>();
const { t } = useI18n();
const page = usePage<SharedProps>();
const form = reactive({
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
                    <div class="sm:col-span-2">
                        <Label for="legal_name" required>{{
                            t('fields.legal_name')
                        }}</Label
                        ><Input
                            id="legal_name"
                            v-model="form.legal_name"
                            required
                        />
                        <p class="text-xs text-error-red">
                            {{ page.props.errors.legal_name }}
                        </p>
                    </div>
                    <div>
                        <Label for="registration_number" required>{{
                            t('fields.registration_number')
                        }}</Label
                        ><Input
                            id="registration_number"
                            v-model="form.registration_number"
                            required
                        />
                    </div>
                    <div>
                        <Label for="vat_number">{{
                            t('fields.vat_number')
                        }}</Label
                        ><Input id="vat_number" v-model="form.vat_number" />
                    </div>
                    <label class="sm:col-span-2 flex items-center gap-2 text-sm"
                        ><input v-model="form.is_vat_payer" type="checkbox" />{{
                            t('fields.vat_payer')
                        }}</label
                    >
                    <div class="sm:col-span-2">
                        <Label for="street" required>{{
                            t('fields.street')
                        }}</Label
                        ><Input id="street" v-model="form.street" required />
                    </div>
                    <div>
                        <Label for="city" required>{{ t('fields.city') }}</Label
                        ><Input id="city" v-model="form.city" required />
                    </div>
                    <div>
                        <Label for="postal_code" required>{{
                            t('fields.postal_code')
                        }}</Label
                        ><Input
                            id="postal_code"
                            v-model="form.postal_code"
                            required
                        />
                    </div>
                    <div>
                        <Label for="email" required>{{
                            t('fields.email')
                        }}</Label
                        ><Input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                        />
                    </div>
                    <div>
                        <Label for="phone">{{ t('fields.phone') }}</Label
                        ><Input id="phone" v-model="form.phone" />
                    </div>
                    <div>
                        <Label for="bank_account" required>{{
                            t('fields.bank_account')
                        }}</Label
                        ><Input
                            id="bank_account"
                            v-model="form.bank_account"
                            required
                        />
                    </div>
                    <div>
                        <Label for="bank_code" required>{{
                            t('fields.bank_code')
                        }}</Label
                        ><Input
                            id="bank_code"
                            v-model="form.bank_code"
                            required
                        />
                    </div>
                    <div>
                        <Label for="default_due_days" required>{{
                            t('fields.due_days')
                        }}</Label
                        ><Input
                            id="default_due_days"
                            v-model="form.default_due_days"
                            type="number"
                            required
                        />
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <Button type="submit">{{ t('common.save') }}</Button>
                    </div>
                </form></Card
            >
        </div></AppLayout
    >
</template>
