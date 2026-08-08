<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ status: string }>();
const tone = computed(() =>
    props.status === 'paid' ||
    props.status === 'active' ||
    props.status === 'sent'
        ? 'bg-emerald-100 text-emerald-800'
        : props.status === 'issued' ||
            props.status === 'paused' ||
            props.status === 'queued'
          ? 'bg-amber-100 text-amber-800'
          : props.status === 'failed'
            ? 'bg-red-100 text-red-800'
            : 'bg-slate-100 text-slate-700',
);
</script>

<template>
    <span
        :class="[
            'rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide',
            tone,
        ]"
        ><slot>{{ status }}</slot></span
    >
</template>
