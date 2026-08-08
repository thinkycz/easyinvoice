<script setup lang="ts">
defineProps<{ class?: string }>();
</script>

<template>
    <section
        :class="[
            'rounded-2xl border border-outline-glass bg-surface-container-lowest p-5 shadow-sm',
            $props.class,
        ]"
    >
        <slot />
    </section>
</template>
