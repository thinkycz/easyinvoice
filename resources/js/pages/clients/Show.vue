<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import type { Client } from '@/types';
const props = defineProps<{
    client: Client;
    balance: string;
    recent: {
        id: number;
        number: string | null;
        total: string;
        currency: string;
    }[];
}>();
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
                        v-if="!client.archived_at"
                        :href="`/invoices/create?client_id=${client.id}`"
                        class="rounded-xl bg-primary px-4 py-2 text-xs text-white"
                        >{{ t('invoices.new') }}</Link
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
            ><Card
                ><div class="flex justify-between gap-3 font-semibold">
                    <Link :href="'/invoices?client_id=' + client.id">{{
                        t('nav.invoices')
                    }}</Link><span
                        >{{ t('invoicing.dashboard.unpaid') }} ·
                        {{ balance || '—' }}</span
                    >
                </div>
                <Link
                    v-for="entry in recent"
                    :key="entry.id"
                    :href="'/invoices/' + entry.id"
                    class="flex justify-between border-b py-3 text-sm"
                    >{{ entry.number ?? t('invoices.draft')
                    }}<span>{{ entry.total }} {{ entry.currency }}</span></Link
                ></Card
            >
        </div></AppLayout
    >
</template>
