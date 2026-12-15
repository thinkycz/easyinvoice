<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive, computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import type { Client, Pagination as PaginationType } from '@/types';
const props = defineProps<{
    clients: PaginationType<Client>;
    filters: { search: string | null; archived: string };
}>();
const { t } = useI18n();
const filters = reactive({
    search: props.filters.search ?? '',
    archived: props.filters.archived,
});
const filtered = computed(
    () =>
        !!props.filters.search ||
        (props.filters.archived ?? 'active') !== 'active',
);
const search = () => router.get('/clients', filters, { preserveState: true });
</script>
<template>
    <AppLayout :title="t('clients.title')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="t('clients.title')"
                ><template #actions
                    ><Link
                        href="/clients/create"
                        class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white"
                        >{{ t('clients.new') }}</Link
                    ></template
                ></PageHeader
            >
            <form
                v-if="filtered || clients.data.length"
                class="flex flex-wrap gap-2"
                @submit.prevent="search"
            >
                <input
                    type="search"
                    v-model="filters.search"
                    class="h-10 min-w-44 flex-1 rounded-xl border border-outline-glass px-3 text-xs"
                    :aria-label="t('common.search')"
                    :placeholder="t('common.search')"
                /><select
                    v-model="filters.archived"
                    @change="search"
                    :aria-label="t('ui.filter_status')"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="active">{{ t('clients.active') }}</option>
                    <option value="archived">
                        {{ t('clients.archived') }}
                    </option>
                    <option value="all">{{ t('common.all') }}</option></select
                ><button class="rounded-xl bg-primary px-4 text-xs text-white">
                    {{ t('common.search') }}
                </button>
                <Link
                    v-if="filtered"
                    href="/clients"
                    class="self-center text-sm text-primary underline"
                    >{{ t('ui.clear') }}</Link
                >
            </form>
            <div
                v-if="clients.data.length"
                class="shrink-0 overflow-hidden rounded-xl border border-outline-glass bg-white"
            >
                <Link
                    v-for="client in clients.data"
                    :key="client.id"
                    :href="`/clients/${client.id}`"
                    class="flex items-center gap-3 [overflow-wrap:anywhere] hover:bg-surface-container-low justify-between border-b border-outline-glass p-4 text-sm last:border-0"
                    ><span
                        ><strong>{{ client.name }}</strong
                        ><small
                            v-if="client.registration_number"
                            class="block mt-1 text-on-surface-variant"
                            >{{ client.registration_number }}</small
                        ></span
                    ><span>{{ client.city }}</span></Link
                >
            </div>
            <EmptyState
                v-else
                :title="t('clients.empty')"
                :description="t(filtered ? 'ui.empty_hint' : 'ui.client_hint')"
            /><Pagination
                :current-page="clients.current_page"
                :last-page="clients.last_page"
                :previous="clients.prev_page_url"
                :next="clients.next_page_url"
            /></div
    ></AppLayout>
</template>
