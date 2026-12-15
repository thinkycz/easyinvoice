<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import CustomerFields from '@/components/CustomerFields.vue';

import PageHeader from '@/components/ui/PageHeader.vue';
import type { Client } from '@/types';
const props = defineProps<{ client: Client | null }>();
const { t } = useI18n();
const form = reactive({
    name: props.client?.name ?? '',
    registration_number: props.client?.registration_number ?? '',
    vat_number: props.client?.vat_number ?? '',
    street: props.client?.street ?? '',
    city: props.client?.city ?? '',
    postal_code: props.client?.postal_code ?? '',
    email: props.client?.email ?? '',
    phone: props.client?.phone ?? '',
    payment_due_days: props.client?.payment_due_days ?? null,
    notes: props.client?.notes ?? '',
});
const submit = () =>
    router.post(
        props.client ? `/clients/${props.client.id}` : '/clients',
        form,
    );
</script>
<template>
    <AppLayout :title="client ? t('clients.edit') : t('clients.new')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="client ? t('clients.edit') : t('clients.new')"
            /><Card
                ><form
                    class="grid gap-5 sm:grid-cols-2"
                    @submit.prevent="submit"
                >
                    <FormErrors /><CustomerFields :form="form" />
                    <div class="sm:col-span-2 flex justify-end">
                        <Button type="submit">{{ t('common.save') }}</Button>
                    </div>
                </form></Card
            >
        </div></AppLayout
    >
</template>
