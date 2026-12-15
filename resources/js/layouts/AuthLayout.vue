<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Head, Link } from '@inertiajs/vue3';
import Brand from '@/components/ui/Brand.vue';
import FlashAlerts from '@/components/ui/FlashAlerts.vue';

const { t } = useI18n();

defineProps<{
    title: string;
    subtitle: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-surface-bg p-6 font-sans antialiased md:p-10"
    >
        <Head :title="title" />
        <div class="w-full max-w-md">
            <div
                class="space-y-6 rounded-2xl border border-outline-glass bg-surface-container-lowest p-8 shadow-sm md:p-10"
            >
                <!-- Brand Header -->
                <div class="flex flex-col items-center gap-4 text-center">
                    <Brand href="/" />

                    <div class="mt-2 space-y-1.5">
                        <h1
                            class="font-heading text-3xl leading-tight font-semibold text-on-surface"
                        >
                            {{ title }}
                        </h1>
                        <p
                            class="text-center text-sm leading-relaxed text-on-surface-variant"
                        >
                            {{ subtitle }}
                        </p>
                    </div>
                </div>

                <FlashAlerts />

                <!-- Form Slot -->
                <slot />
                <Link
                    href="/"
                    class="mt-6 block border-t border-outline-glass pt-4 text-center text-sm font-semibold text-primary"
                    >{{ t('guest.continue') }}</Link
                >
            </div>
        </div>
    </div>
</template>
