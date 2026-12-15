<script setup lang="ts">
defineProps<{ class?: string }>();
</script>

<template>
    <section
        :class="[
            'rounded-xl border border-outline-glass bg-surface-container-lowest p-4 sm:p-5',
            $props.class,
        ]"
    >
        <slot />
    </section>
</template>
