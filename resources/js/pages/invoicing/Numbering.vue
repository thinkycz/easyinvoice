<script setup lang="ts">
import { router, Link } from '@inertiajs/vue3';
import { computed, ref, reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
const { t } = useI18n();
type Series = {
    kind: string;
    prefix: string;
    monthly: number;
    separator: number;
    starting: number;
    padding: number;
    first_period: string;
    counters: string;
};
const props = defineProps<{
    importsEnabled: boolean;
    today: string;
    series: Series[];
}>();
const kind = ref('official');
const series = reactive({
    prefix: '',
    monthly: false,
    separator: false,
    padding: 4,
    starting: 1,
    date: props.today,
});
const selected = computed(() =>
    props.series.find((s) => s.kind === kind.value),
);
watch(
    [kind, selected],
    ([, s]) => {
        series.prefix =
            s?.prefix ??
            { proforma: 'ZAL-', correction: 'ODD-' }[kind.value] ??
            '';
        series.monthly = !!s?.monthly;
        series.separator = s ? !!s.separator : kind.value !== 'official';
        series.padding = s?.padding ?? (kind.value === 'official' ? 4 : 3);
        series.starting = s?.starting ?? 1;
        series.date = s
            ? s.first_period.slice(0, 4) +
              '-' +
              (s.first_period.slice(4) || '01') +
              '-01'
            : props.today;
    },
    { immediate: true },
);
const preview = computed(() => {
    const period = series.date
        .replace(/-/g, '')
        .slice(0, series.monthly ? 6 : 4);
    const counters = JSON.parse(selected.value?.counters ?? '{}') as Record<
        string,
        number
    >;
    return (
        series.prefix.toUpperCase() +
        period +
        (series.separator ? '-' : '') +
        String(Math.max(series.starting, (counters[period] ?? 0) + 1)).padStart(
            Math.min(7, series.padding),
            '0',
        )
    );
});
const saved = ref(false);
watch(series, () => (saved.value = false));
function save() {
    router.post(
        '/invoicing/numbering',
        { ...series, kind: kind.value, prefix: series.prefix.toUpperCase() },
        {
            preserveScroll: true,
            onSuccess: () => {
                saved.value = true;
            },
        },
    );
}
</script>
<template>
    <AppLayout :title="t('invoicing_tools.title')">
        <div class="h-full overflow-y-auto pb-16">
            <div
                class="mx-auto grid max-w-5xl gap-5 lg:grid-cols-2 items-start text-sm"
            >
                <FormErrors />
                <Card>
                    <form class="grid gap-4" @submit.prevent="save">
                        <h2 class="font-heading text-xl font-bold">
                            {{ t('invoicing_tools.numbering') }}
                        </h2>
                        <p class="text-on-surface-variant">
                            {{ t('invoicing_tools.keep') }}
                        </p>
                        <select
                            class="rounded-xl border border-current/20 p-3 bg-transparent"
                            :aria-label="t('invoicing_tools.numbering')"
                            v-model="kind"
                        >
                            <option
                                v-for="k in [
                                    'official',
                                    'proforma',
                                    'correction',
                                ]"
                                :key="k"
                                :value="k"
                            >
                                {{ t('invoicing_tools.' + k) }}
                            </option>
                        </select>
                        <div class="grid grid-cols-2 gap-3">
                            <label
                                >{{ t('invoicing_tools.prefix')
                                }}<Input
                                    v-model="series.prefix"
                                    maxlength="6"
                                    pattern="[a-zA-Z0-9\-]*"
                            /></label>
                            <label
                                >{{ t('invoicing_tools.padding')
                                }}<Input
                                    type="number"
                                    min="1"
                                    max="7"
                                    required
                                    v-model="series.padding"
                            /></label>
                            <label
                                >{{ t('invoicing_tools.start')
                                }}<Input
                                    type="number"
                                    min="1"
                                    max="9999999"
                                    required
                                    v-model="series.starting"
                            /></label>
                            <label
                                >{{ t('invoicing_tools.period')
                                }}<Input
                                    type="date"
                                    v-model="series.date"
                                    required
                            /></label>
                        </div>
                        <label
                            ><input type="checkbox" v-model="series.monthly" />
                            {{ t('invoicing_tools.monthly') }}</label
                        >
                        <label
                            ><input
                                type="checkbox"
                                v-model="series.separator"
                            />
                            {{ t('invoicing_tools.separator') }}</label
                        >
                        <div class="rounded-xl bg-teal-500/10 p-4">
                            {{ t('invoicing_tools.preview')
                            }}<output
                                class="block font-mono text-lg font-semibold break-all"
                                >{{ preview }}</output
                            >
                        </div>
                        <Button type="submit">{{
                            t('common.save')
                        }}</Button><span role="status" v-if="saved">{{
                            t('invoicing_tools.saved')
                        }}</span>
                    </form>
                </Card>
                <div class="grid gap-5">
                    <Link
                        v-if="importsEnabled"
                        href="/invoicing/import"
                        class="font-semibold underline"
                        >{{ t('invoicing_tools.import') }}</Link
                    >
                    <Card class="space-y-3"
                        ><h2 class="font-heading text-lg font-bold">
                            {{ t('invoicing_tools.backup') }}
                        </h2>
                        <p>{{ t('invoicing_tools.private') }}</p>
                        <a
                            href="/exports"
                            download
                            class="underline font-semibold"
                            >{{ t('workspace.export') }}</a
                        ></Card
                    >
                </div>
            </div>
        </div>
    </AppLayout>
</template>
