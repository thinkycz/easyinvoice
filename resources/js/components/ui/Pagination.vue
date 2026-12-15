<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
defineProps<{
    currentPage: number;
    lastPage: number;
    previous: string | null;
    next: string | null;
}>();
const { t } = useI18n();
</script>
<template>
    <nav v-if="lastPage > 1" class="flex items-center justify-between text-xs">
        <Link
            v-if="previous"
            :href="previous"
            preserve-state
            class="text-primary"
            >{{ t('common.previous') }}</Link><span v-else /><span
            >{{ currentPage }} / {{ lastPage }}</span
        ><Link v-if="next" :href="next" preserve-state class="text-primary">{{
            t('common.next')
        }}</Link
        ><span v-else />
    </nav>
</template>
