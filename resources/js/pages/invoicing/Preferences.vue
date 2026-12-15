<script setup lang="ts">
import { router, Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import Input from '@/components/ui/Input.vue';
import { useSharedProps } from '@/composables/useSharedProps';
const { t } = useI18n();
const { activeUrl, activeCompany } = useSharedProps();
const props = defineProps<{
    appearance: null | {
        template: string;
        accent: string;
        instructions: string | null;
        footer: string | null;
        logo: string | null;
    };
    items: {
        id: number;
        description: string;
        unit: string;
        unit_price_without_vat: number;
        vat_rate: number;
    }[];
    rates: string[];
}>();
const design = reactive({
    template: props.appearance?.template ?? 'classic',
    accent: props.appearance?.accent ?? '#00685f',
    footer: props.appearance?.footer ?? '',
    instructions: props.appearance?.instructions ?? '',
    logo: null as File | null,
    remove_logo: false,
});
const line = reactive({
    description: '',
    unit: 'ks',
    unit_price_without_vat: '0.00',
    vat_rate: activeCompany.value?.is_vat_payer ? '21.00' : '0.00',
});
function add() {
    router.post('/catalog', line, {
        onSuccess: () => {
            line.description = '';
            line.unit_price_without_vat = '0.00';
        },
    });
}
</script>
<template>
    <AppLayout :title="t('workspace.manage')"
        ><div
            class="mx-auto w-full max-w-3xl space-y-4 overflow-auto pb-10 text-sm"
        >
            <h1 class="text-2xl font-bold">
                {{
                    t(
                        activeUrl.startsWith('/catalog')
                            ? 'workspace.catalog'
                            : 'workspace.appearance',
                    )
                }}
            </h1>
            <div class="flex flex-wrap gap-5 font-semibold text-primary">
                <Link href="/invoicing/appearance">{{
                    t('workspace.appearance')
                }}</Link><Link href="/catalog">{{
                    t('workspace.catalog')
                }}</Link>
                <a href="/exports">{{ t('workspace.export') }}</a>
            </div>
            <FormErrors />
            <Card v-if="activeUrl.startsWith('/catalog')">
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="add">
                    <label
                        >{{ t('fields.description')
                        }}<Input v-model="line.description" required
                    /></label>
                    <label
                        >{{ t('fields.unit')
                        }}<Input v-model="line.unit" required
                    /></label>
                    <label
                        >{{ t('fields.unit_price')
                        }}<Input v-model="line.unit_price_without_vat" required
                    /></label>
                    <label v-if="activeCompany?.is_vat_payer"
                        >{{ t('fields.vat')
                        }}<select
                            v-model="line.vat_rate"
                            class="block rounded border p-2"
                        >
                            <option
                                v-for="rate in rates"
                                :key="rate"
                                :value="rate"
                            >
                                {{ rate }} %
                            </option>
                        </select></label
                    >
                    <Button type="submit">{{ t('common.save') }}</Button>
                </form>
                <div
                    v-for="item in items"
                    :key="item.id"
                    class="mt-4 flex flex-wrap justify-between gap-2 border-t pt-3"
                >
                    <strong>{{ item.description }}</strong><span
                        >{{ item.unit_price_without_vat }} CZK /
                        {{ item.unit }} · {{ item.vat_rate }}%</span
                    >
                    <button
                        class="text-error-red"
                        @click="router.post('/catalog/' + item.id + '/delete')"
                    >
                        {{ t('common.delete') }}
                    </button>
                </div>
            </Card>
            <Card v-else>
                <div
                    role="group"
                    :aria-label="t('workspace.preview')"
                    class="grid grid-cols-3 gap-3 mb-5 bg-surface-container-low p-3 rounded-xl"
                >
                    <button
                        v-for="key in ['classic', 'modern', 'minimal']"
                        :key="key"
                        :aria-pressed="design.template === key"
                        type="button"
                        class="bg-white text-slate-800 border-2 rounded-lg text-xs p-2"
                        :class="{ 'border-primary': key === design.template }"
                        @click="design.template = key"
                    >
                        <div class="bg-white rounded p-2">
                            <div
                                class="h-4 py-1 mb-2"
                                :style="{
                                    borderTop:
                                        key === 'minimal'
                                            ? 'none'
                                            : '3px solid ' + design.accent,
                                    background:
                                        key === 'modern' ? '#083f39' : 'white',
                                }"
                            >
                                <div
                                    class="h-1 w-2/3"
                                    :style="{
                                        background:
                                            key === 'modern'
                                                ? 'white'
                                                : design.accent,
                                    }"
                                />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="h-4 bg-slate-100" />
                                <div class="h-4 bg-slate-100" />
                            </div>
                            <div
                                v-for="n in 3"
                                :key="n"
                                class="mt-2 border-b border-slate-200"
                            />
                            <div
                                class="w-1/2 ml-auto mt-2 h-1"
                                :style="{ background: design.accent }"
                            />
                        </div>
                        <span class="text-on-surface">{{
                            t('workspace.' + key)
                        }}</span>
                    </button>
                </div>
                <form
                    class="grid gap-5 sm:grid-cols-2"
                    @submit.prevent="
                        router.post('/invoicing/appearance', design, {
                            forceFormData: true,
                        })
                    "
                >
                    <label
                        >{{ t('workspace.template')
                        }}<select
                            v-model="design.template"
                            class="block w-full rounded border p-2"
                        >
                            <option
                                v-for="key in ['classic', 'modern', 'minimal']"
                                :key="key"
                                :value="key"
                            >
                                {{ t('workspace.' + key) }}
                            </option>
                        </select></label
                    >
                    <label
                        >{{ t('workspace.accent')
                        }}<Input type="color" v-model="design.accent"
                    /></label>
                    <label class="sm:col-span-2"
                        >{{ t('workspace.logo')
                        }}<input
                            class="block w-full p-2"
                            type="file"
                            accept="image/png,image/jpeg"
                            @change="
                                design.logo =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                    /></label>
                    <div v-if="appearance?.logo" class="sm:col-span-2">
                        <img
                            :src="appearance.logo"
                            class="max-h-20"
                            alt=""
                        /><label
                            ><input
                                v-model="design.remove_logo"
                                type="checkbox"
                            />
                            {{ t('common.delete') }}</label
                        >
                    </div>
                    <label class="sm:col-span-2"
                        >{{ t('workspace.instructions')
                        }}<Input v-model="design.instructions"
                    /></label>
                    <label class="sm:col-span-2"
                        >{{ t('workspace.footer')
                        }}<Input v-model="design.footer"
                    /></label>
                    <Button type="submit">{{ t('common.save') }}</Button>
                </form>
            </Card>
        </div></AppLayout
    >
</template>
