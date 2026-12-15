<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="font-heading text-2xl font-bold text-on-surface">
                {{ title }}
            </h1>
            <p v-if="description" class="mt-1 text-sm text-on-surface-variant">
                {{ description }}
            </p>
        </div>
        <div class="flex min-w-0 flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>
