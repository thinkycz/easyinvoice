<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Select from '@/components/ui/Select.vue';
import type { Project } from '@/types';
const props = defineProps<{
    project: Project | null;
    clients: { id: number; name: string }[];
    statuses: string[];
}>();
const { t } = useI18n();
const form = reactive({
    client_id: props.project?.client_id ?? '',
    name: props.project?.name ?? '',
    project_number: props.project?.project_number ?? '',
    contract_number: props.project?.contract_number ?? '',
    hourly_rate: props.project?.hourly_rate ?? '',
    payment_due_days: props.project?.payment_due_days ?? null,
    status: props.project?.status ?? 'active',
    notes: props.project?.notes ?? '',
});
const clientOptions = computed(() =>
    props.clients.map((c) => ({ value: String(c.id), label: c.name })),
);
const statusOptions = computed(() =>
    props.statuses.map((s) => ({ value: s, label: t(`status.${s}`) })),
);
const submit = () =>
    router.post(
        props.project ? `/projects/${props.project.id}` : '/projects',
        form,
    );
</script>
<template>
    <AppLayout :title="project ? t('projects.edit') : t('projects.new')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader
                :title="project ? t('projects.edit') : t('projects.new')"
            /><Card
                ><form
                    class="grid gap-5 sm:grid-cols-2"
                    @submit.prevent="submit"
                >
                    <FormErrors />
                    <div>
                        <Label required>{{ t('fields.client') }}</Label><Select
                            v-model="form.client_id"
                            :options="clientOptions"
                            required
                        />
                    </div>
                    <div>
                        <Label required>{{ t('fields.status') }}</Label><Select
                            v-model="form.status"
                            :options="statusOptions"
                            required
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <Label required>{{ t('fields.name') }}</Label><Input
                            v-model="form.name"
                            required
                        />
                    </div>
                    <div>
                        <Label>{{ t('fields.project_number') }}</Label><Input
                            v-model="form.project_number"
                        />
                    </div>
                    <div>
                        <Label>{{ t('fields.contract_number') }}</Label><Input
                            v-model="form.contract_number"
                        />
                    </div>
                    <div>
                        <Label>{{ t('fields.hourly_rate') }}</Label><Input
                            v-model="form.hourly_rate"
                            type="number"
                        />
                    </div>
                    <div>
                        <Label>{{ t('fields.due_days') }}</Label><Input
                            v-model="form.payment_due_days"
                            type="number"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <Label>{{ t('fields.notes') }}</Label><textarea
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
