<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>
<template>
    <div
        class="rounded-2xl border border-dashed border-outline-glass p-10 text-center"
    >
        <p class="font-heading font-bold text-on-surface">{{ title }}</p>
        <p v-if="description" class="mt-1 text-sm text-on-surface-variant">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-4"><slot /></div>
    </div>
</template>
