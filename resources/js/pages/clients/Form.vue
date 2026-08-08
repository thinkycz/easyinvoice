<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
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
                    <div class="sm:col-span-2">
                        <Label for="name" required>{{ t('fields.name') }}</Label
                        ><Input id="name" v-model="form.name" required />
                    </div>
                    <div>
                        <Label for="registration_number">{{
                            t('fields.registration_number')
                        }}</Label
                        ><Input
                            id="registration_number"
                            v-model="form.registration_number"
                        />
                    </div>
                    <div>
                        <Label for="vat_number">{{
                            t('fields.vat_number')
                        }}</Label
                        ><Input id="vat_number" v-model="form.vat_number" />
                    </div>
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
                        <Label for="email">{{ t('fields.email') }}</Label
                        ><Input id="email" v-model="form.email" type="email" />
                    </div>
                    <div>
                        <Label for="phone">{{ t('fields.phone') }}</Label
                        ><Input id="phone" v-model="form.phone" />
                    </div>
                    <div>
                        <Label for="payment_due_days">{{
                            t('fields.due_days')
                        }}</Label
                        ><Input
                            id="payment_due_days"
                            v-model="form.payment_due_days"
                            type="number"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <Label for="notes">{{ t('fields.notes') }}</Label
                        ><textarea
                            id="notes"
                            v-model="form.notes"
                            class="min-h-24 w-full rounded-xl border border-outline-glass p-3 text-xs"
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
