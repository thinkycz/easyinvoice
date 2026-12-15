<script setup lang="ts">
import { ref, watchPostEffect } from 'vue';
const overlay = ref<HTMLDialogElement>();
const props = withDefaults(
    defineProps<{
        open: boolean;
        variant?: 'dialog' | 'drawer';
        labelledBy?: string;
        panelClass?: string;
    }>(),
    {
        variant: 'dialog',
        labelledBy: undefined,
        panelClass: '',
    },
);

const emit = defineEmits<{
    close: [];
}>();
watchPostEffect(() => {
    if (props.open) overlay.value?.showModal();
    else overlay.value?.close();
});
</script>

<template>
    <Teleport to="body">
        <dialog
            ref="overlay"
            @cancel.prevent="emit('close')"
            :aria-labelledby="labelledBy"
            class="m-0 h-dvh max-h-none w-screen max-w-none bg-transparent text-on-surface open:flex backdrop:bg-black/40"
            :class="
                variant === 'drawer'
                    ? 'justify-end'
                    : 'items-center justify-center p-4'
            "
            @click.self="emit('close')"
        >
            <div
                v-if="open"
                :class="[
                    variant === 'drawer'
                        ? 'flex h-dvh max-h-dvh w-full max-w-md flex-col overflow-y-auto bg-surface-container-lowest p-6 shadow-xl'
                        : 'max-h-[calc(100vh-2rem)] w-full max-w-md overflow-y-auto rounded-2xl border border-outline-glass bg-surface-container-lowest p-5 shadow-xl',
                    panelClass,
                ]"
            >
                <slot />
            </div>
        </dialog>
    </Teleport>
</template>
