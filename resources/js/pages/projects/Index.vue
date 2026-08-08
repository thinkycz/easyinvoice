<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import type { Pagination as PaginationType, Project } from '@/types';
const props = defineProps<{
    projects: PaginationType<Project>;
    filters: { search: string | null; status: string | null };
    statuses: string[];
}>();
const { t } = useI18n();
const filters = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
});
const search = () => router.get('/projects', filters, { preserveState: true });
</script>
<template>
    <AppLayout :title="t('projects.title')"
        ><div class="flex h-full flex-col gap-6 overflow-y-auto pb-8">
            <PageHeader :title="t('projects.title')"
                ><template #actions
                    ><Link
                        href="/projects/create"
                        class="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white"
                        >{{ t('projects.new') }}</Link
                    ></template
                ></PageHeader
            >
            <form class="flex gap-2" @submit.prevent="search">
                <input
                    v-model="filters.search"
                    class="h-10 flex-1 rounded-xl border border-outline-glass px-3 text-xs"
                    :placeholder="t('common.search')"
                /><select
                    v-model="filters.status"
                    class="rounded-xl border border-outline-glass px-3 text-xs"
                >
                    <option value="">{{ t('common.all') }}</option>
                    <option
                        v-for="status in statuses"
                        :key="status"
                        :value="status"
                    >
                        {{ t(`status.${status}`) }}
                    </option></select
                ><button class="rounded-xl bg-primary px-4 text-xs text-white">
                    {{ t('common.search') }}
                </button>
            </form>
            <div
                v-if="projects.data.length"
                class="overflow-hidden rounded-2xl border border-outline-glass bg-white"
            >
                <Link
                    v-for="project in projects.data"
                    :key="project.id"
                    :href="`/projects/${project.id}`"
                    class="flex items-center justify-between border-b border-outline-glass p-4 text-sm last:border-0"
                    ><span
                        ><strong>{{ project.name }}</strong
                        ><small class="ml-2 text-on-surface-variant">{{
                            project.client_name
                        }}</small></span
                    ><StatusBadge :status="project.status">{{
                        t(`status.${project.status}`)
                    }}</StatusBadge></Link
                >
            </div>
            <EmptyState v-else :title="t('projects.empty')" /><Pagination
                :current-page="projects.current_page"
                :last-page="projects.last_page"
                :previous="projects.prev_page_url"
                :next="projects.next_page_url"
            /></div
    ></AppLayout>
</template>
