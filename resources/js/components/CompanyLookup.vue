<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { workspaceRequest } from '@/lib/workspace';
const { t } = useI18n();
type Party = {
    registration_number: string;
    street: string;
    city: string;
    postal_code: string;
    legal_name?: string;
    name?: string;
};
const { party } = defineProps<{ party: Party }>();
const result = ref<Party | null>(null),
    failed = ref(false),
    busy = ref(false);
async function lookup() {
    busy.value = true;
    failed.value = false;
    result.value = null;
    try {
        const response = await workspaceRequest('/company-lookup', {
            ico: party.registration_number,
        });
        if (!response.ok) throw Error();
        result.value = await response.json();
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
function apply() {
    const value = result.value;
    if (!value) return;
    if ('legal_name' in party) party.legal_name = value.name;
    else party.name = value.name;
    for (const key of [
        'street',
        'city',
        'postal_code',
        'registration_number',
    ] as const)
        if (value[key]) party[key] = value[key];
    result.value = null;
}
</script>
<template>
    <div
        v-if="/^\d{8}$/.test(party.registration_number)"
        class="space-y-2 text-sm sm:col-span-2"
    >
        <button
            class="text-primary underline"
            type="button"
            :disabled="busy"
            @click="lookup"
        >
            {{ t('workspace.lookup') }}
        </button>
        <p v-if="failed">{{ t('workspace.lookupFail') }}</p>
        <div
            v-if="
                result &&
                result.registration_number === party.registration_number
            "
        >
            {{ result.name }} · {{ result.street }}, {{ result.postal_code }}
            {{ result.city }}
            <button type="button" class="text-primary underline" @click="apply">
                {{ t('workspace.apply') }}
            </button>
        </div>
    </div>
</template>
