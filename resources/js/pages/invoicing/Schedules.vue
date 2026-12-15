<script setup lang="ts">
import { reactive, computed, ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
import { useSharedProps } from '@/composables/useSharedProps';
const { t } = useI18n();
const props = defineProps<{
    sources: { id: number; number: string; due_date: string }[];
    source: number;
    today: string;
    reminder: boolean;
    schedules: {
        id: number;
        invoice_id: number;
        frequency: string;
        mode: string;
        next_on: string;
        state: string;
    }[];
    history: {
        id: number;
        occurrence: string;
        invoice_id: number | null;
        result: string;
        invoice_schedule_id: number;
    }[];
}>();
const { auth } = useSharedProps();
const form = reactive({
    invoice_id: props.source || '',
    frequency: props.reminder ? 'once' : 'monthly',
    mode: props.reminder ? 'reminder' : 'draft',
    starts_on: props.today,
    ends_on: '',
    offset: 1,
    message: props.reminder
        ? t('workspace.notice', {
              number: '{number}',
              amount: '{amount}',
              due: '{due}',
          })
        : '',
});
const delivery = computed(() => ['email', 'reminder'].includes(form.mode));
const ready = computed(
    () => !delivery.value || !!auth.value.user?.email_verified_at,
);
const saving = ref(false);
function save() {
    if (busy.value) return;
    saving.value = true;
    router.post('/recurring-invoices', form, {
        preserveState: 'errors',
        onFinish: () => (saving.value = false),
    });
}
const busy = computed(
    () => saving.value || form.invoice_id === '' || !ready.value,
);
function change(id: number, state: string) {
    if (state === 'cancelled' && !window.confirm(t('workspace.cancel') + '?'))
        return;
    router.post('/recurring-invoices/' + id, { state });
}
</script>
<template>
    <AppLayout :title="t('workspace.schedules')"
        ><div
            class="mx-auto w-full max-w-3xl space-y-5 overflow-auto pb-10 text-sm"
        >
            <div class="flex flex-wrap gap-4 font-semibold text-primary">
                <Link href="/recurring-invoices">{{
                    t('workspace.schedules')
                }}</Link><Link href="/reminders">{{
                    t('workspace.reminder')
                }}</Link>
            </div>
            <Card>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                    <h1 class="text-xl font-semibold sm:col-span-2">
                        {{
                            t(
                                reminder
                                    ? 'workspace.reminder'
                                    : 'workspace.schedules',
                            )
                        }}
                    </h1>
                    <p class="sm:col-span-2">{{ t('workspace.eligible') }}</p>
                    <FormErrors />
                    <label
                        >{{ t('nav.invoices')
                        }}<select v-model="form.invoice_id" required>
                            <option value="" disabled>
                                {{ t('common.select') }}
                            </option>
                            <option
                                v-for="source in sources"
                                :key="source.id"
                                :value="source.id"
                            >
                                {{ source.number }} · {{ source.due_date }}
                            </option>
                        </select></label
                    >
                    <template v-if="!reminder">
                        <label
                            >{{ t('workspace.frequency')
                            }}<select v-model="form.frequency">
                                <option
                                    v-for="key in [
                                        'weekly',
                                        'monthly',
                                        'quarterly',
                                        'yearly',
                                    ]"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ t('workspace.' + key) }}
                                </option>
                            </select></label
                        >
                        <label
                            >{{ t('workspace.start')
                            }}<input
                                type="date"
                                :min="today"
                                v-model="form.starts_on"
                                required
                        /></label>
                        <label
                            >{{ t('workspace.end')
                            }}<input
                                type="date"
                                :min="form.starts_on"
                                v-model="form.ends_on"
                        /></label>
                        <label
                            >{{ t('workspace.mode')
                            }}<select v-model="form.mode">
                                <option value="draft">
                                    {{ t('workspace.draft') }}
                                </option>
                                <option value="issue">
                                    {{ t('workspace.autoIssue') }}
                                </option>
                                <option value="email">
                                    {{ t('workspace.email') }}
                                </option>
                            </select></label
                        >
                    </template>
                    <label v-else
                        >{{ t('workspace.offset')
                        }}<input
                            type="number"
                            v-model="form.offset"
                            min="-60"
                            max="180"
                            required
                    /></label>
                    <label v-if="delivery" class="sm:col-span-2"
                        >{{ t('workspace.message')
                        }}<textarea
                            v-model="form.message"
                            rows="3"
                            maxlength="2500"
                            :required="reminder"
                        ></textarea
                        ><code v-pre>{number} {amount} {due}</code></label
                    >
                    <Link
                        v-if="!ready"
                        href="/verify-email"
                        class="text-primary underline"
                        >{{ t('fields.email') }}</Link
                    >
                    <Button type="submit" :disabled="busy">{{
                        t('common.save')
                    }}</Button>
                </form>
            </Card>
            <Card v-for="row in schedules" :key="row.id" class="space-y-2">
                <strong
                    >#{{ row.id }} · {{ t('workspace.' + row.frequency) }} ·
                    {{
                        t(
                            'workspace.' +
                                (row.mode === 'issue' ? 'autoIssue' : row.mode),
                        )
                    }}</strong
                >
                <p>
                    <Link
                        :href="'/invoices/' + row.invoice_id"
                        class="underline"
                        >{{
                            sources.find((i) => i.id === row.invoice_id)
                                ?.number || row.invoice_id
                        }}</Link
                    >
                    · {{ row.next_on }} · {{ t('workspace.' + row.state) }}
                </p>
                <div
                    v-if="['active', 'paused'].includes(row.state)"
                    class="flex gap-4 text-primary"
                >
                    <button
                        @click="
                            change(
                                row.id,
                                row.state === 'active' ? 'paused' : 'active',
                            )
                        "
                    >
                        {{
                            t(
                                row.state === 'active'
                                    ? 'workspace.pause'
                                    : 'workspace.resume',
                            )
                        }}</button><button @click="change(row.id, 'cancelled')">
                        {{ t('workspace.cancel') }}
                    </button>
                </div></Card
            >
            <Card v-if="history.length"
                ><h2 class="mb-3 font-semibold">
                    {{ t('workspace.history') }}
                </h2>
                <p v-for="entry in history" :key="entry.id">
                    #{{ entry.invoice_schedule_id }} · {{ entry.occurrence }} ·
                    {{ t('workspace.' + entry.result) }}
                    <Link
                        v-if="entry.invoice_id"
                        :href="'/invoices/' + entry.invoice_id"
                        class="underline"
                        >{{ t('nav.invoices') }}</Link
                    >
                </p></Card
            >
        </div></AppLayout
    >
</template>
<style scoped>
input,
select,
textarea {
    display: block;
    width: 100%;
    margin-top: 0.4rem;
    border: 1px solid var(--color-outline-glass);
    border-radius: 0.7rem;
    padding: 0.6rem;
}
</style>
