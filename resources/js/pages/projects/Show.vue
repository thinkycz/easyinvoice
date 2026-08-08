<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { Project } from '@/types';
defineProps<{ project: Project }>();
const { t } = useI18n();
</script>
<template>
    <AppLayout :title="project.name"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="project.name"
                ><template #actions
                    ><Link
                        :href="`/projects/${project.id}/edit`"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        >{{ t('common.edit') }}</Link
                    ></template
                ></PageHeader
            ><Card
                ><dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.client') }}
                        </dt>
                        <dd>{{ project.client_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.status') }}
                        </dt>
                        <dd>
                            <StatusBadge :status="project.status">{{
                                t(`status.${project.status}`)
                            }}</StatusBadge>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.project_number') }}
                        </dt>
                        <dd>{{ project.project_number || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.hourly_rate') }}
                        </dt>
                        <dd>{{ project.hourly_rate || '—' }}</dd>
                    </div>
                </dl></Card
            >
        </div></AppLayout
    >
</template>
