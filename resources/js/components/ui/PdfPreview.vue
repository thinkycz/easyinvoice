<script setup lang="ts">
import { ref, onBeforeUnmount } from 'vue';
import { useI18n } from 'vue-i18n';
defineProps<{ filename: string; closeLabel: string }>();
const { t } = useI18n();
const dialog = ref<HTMLDialogElement>();
const url = ref('');
function release() {
    if (url.value) URL.revokeObjectURL(url.value);
    url.value = '';
}
function show(blob: Blob) {
    release();
    url.value = URL.createObjectURL(blob);
    dialog.value?.showModal();
}
onBeforeUnmount(release);
defineExpose({ show });
</script>
<template>
    <dialog
        ref="dialog"
        aria-label="PDF"
        @close="release"
        class="m-auto w-[94vw] max-w-4xl bg-surface-container-lowest text-on-surface rounded-xl p-3 backdrop:bg-black/40"
    >
        <div class="flex justify-between p-2 text-sm">
            <button @click="dialog?.close()">{{ closeLabel }}</button><a
                :href="url"
                :download="filename"
                class="text-primary font-semibold"
                >{{ t('ui.download_pdf') }}</a
            >
        </div>
        <iframe v-if="url" :src="url" title="PDF" class="h-[75dvh] w-full" />
    </dialog>
</template>
