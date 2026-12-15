<script setup lang="ts">
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        type?: 'button' | 'submit';
        class?: string;
        disabled?: boolean;
    }>(),
    {
        type: 'button',
        class: '',
        disabled: false,
    },
);
</script>

<template>
    <button
        :type="props.type"
        :disabled="props.disabled"
        :class="
            cn(
                'inline-flex h-10 items-center justify-center rounded-lg border border-primary/20 bg-primary px-4 text-sm font-semibold text-white shadow-xs transition hover:brightness-105 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer gap-2',
                props.class,
            )
        "
    >
        <slot />
    </button>
</template>
