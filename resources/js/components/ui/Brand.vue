<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import { useSharedProps } from '@/composables/useSharedProps';

withDefaults(
    defineProps<{
        href?: string;
    }>(),
    {
        href: '/',
    },
);

const { app } = useSharedProps();
</script>

<template>
    <Link
        :href="href"
        class="inline-flex items-center gap-2 text-lg font-bold tracking-tight"
        ><img :src="'/mark.svg'" width="34" height="34" alt="" />{{
            app.name
        }}</Link
    >
</template>
