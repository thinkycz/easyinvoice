<script setup lang="ts">
withDefaults(
    defineProps<{
        for?: string;
        required?: boolean;
    }>(),
    {
        for: undefined,
        required: false,
    },
);
</script>

<template>
    <label
        :for="$props.for"
        class="mb-1 block text-[13px] font-medium text-on-surface-variant"
    >
        <slot />
        <span v-if="required" class="ml-0.5 text-error-red" aria-hidden="true"
            >*</span
        >
    </label>
</template>
