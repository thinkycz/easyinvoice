<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import type { Client } from '@/types';
const props = defineProps<{ client: Client }>();
const { t } = useI18n();
const toggle = () =>
    router.post(
        `/clients/${props.client.id}/${props.client.archived_at ? 'restore' : 'archive'}`,
    );
</script>
<template>
    <AppLayout :title="client.name"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="client.name"
                ><template #actions
                    ><Link
                        :href="`/clients/${client.id}/edit`"
                        class="rounded-xl border border-primary px-4 py-2 text-xs text-primary"
                        >{{ t('common.edit') }}</Link
                    ><button
                        class="rounded-xl px-4 py-2 text-xs text-on-surface-variant"
                        @click="toggle"
                    >
                        {{
                            client.archived_at
                                ? t('clients.restore')
                                : t('clients.archive')
                        }}
                    </button></template
                ></PageHeader
            ><Card
                ><dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.registration_number') }}
                        </dt>
                        <dd>{{ client.registration_number || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.vat_number') }}
                        </dt>
                        <dd>{{ client.vat_number || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.address') }}
                        </dt>
                        <dd>
                            {{ client.street }}, {{ client.postal_code }}
                            {{ client.city }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-on-surface-variant">
                            {{ t('fields.email') }}
                        </dt>
                        <dd>{{ client.email || '—' }}</dd>
                    </div>
                </dl></Card
            >
        </div></AppLayout
    >
</template>
