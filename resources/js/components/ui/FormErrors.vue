<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import type { SharedProps } from '@/types';

const page = usePage<SharedProps>();
</script>

<template>
    <ul
        v-if="Object.keys(page.props.errors).length"
        class="col-span-full grid gap-1 rounded-xl border border-error-red/30 p-3 text-sm text-error-red"
        role="alert"
    >
        <li v-for="(message, field) in page.props.errors" :key="field">
            {{ message }}
        </li>
    </ul>
</template>
