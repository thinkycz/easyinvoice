<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ status: string }>();
const tone = computed(() =>
    props.status === 'paid' ||
    props.status === 'active' ||
    props.status === 'sent' ||
    props.status === 'settled'
        ? 'bg-success/10 text-success'
        : props.status === 'issued' ||
            props.status === 'paused' ||
            props.status === 'queued' ||
            props.status === 'partial'
          ? 'bg-primary/10 text-primary'
          : props.status === 'failed' || props.status === 'overpaid'
            ? 'bg-error-red/10 text-error-red'
            : 'bg-surface-container-low text-on-surface-variant',
);
</script>

<template>
    <span
        :class="[
            'rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
            tone,
        ]"
        ><slot>{{ status }}</slot></span
    >
</template>
