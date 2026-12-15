<script setup lang="ts">
import { router, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import FormErrors from '@/components/ui/FormErrors.vue';
type Report = {
    contacts: string[];
    invoices: {
        number: string;
        client: string;
        issued_on: string;
        currency: string;
        total: string;
        paid_on: string;
        pdf: boolean;
    }[];
    issues: [string, string][];
    next: string | null;
};
const props = defineProps<{
    preview: (Report & { digest: string }) | null;
    batches: { id: number; created_at: string; report: Report }[];
}>();
const { t } = useI18n();
const form = ref<HTMLFormElement>();
const review = ref(false),
    busy = ref(false),
    checked = ref(false);
function submit(confirm: boolean) {
    if (!form.value || busy.value) return;
    const data = new FormData(form.value);
    if (confirm && props.preview) data.append('digest', props.preview.digest);
    busy.value = true;
    router.post('/invoicing/import', data, {
        preserveState: true,
        onFinish: () => (busy.value = false),
        onError: () => (review.value = false),
        onSuccess: () => {
            review.value = !confirm;
            checked.value = false;
            if (confirm) form.value?.reset();
        },
    });
}
function remove(id: number) {
    if (window.confirm(t('invoicing_tools.confirm_remove')))
        router.post('/invoicing/import/' + id + '/delete');
}
function download(report: Report, id: number) {
    const url = URL.createObjectURL(
        new Blob([JSON.stringify(report, null, 2)], {
            type: 'application/json',
        }),
    );
    const a = document.createElement('a');
    a.href = url;
    a.download = 'fakturoid-' + id + '.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>
<template>
    <AppLayout :title="t('invoicing_tools.import')">
        <div class="h-full overflow-y-auto">
            <div class="mx-auto max-w-3xl space-y-5 pb-12 text-sm">
                <Link href="/invoicing/numbering" class="underline">{{
                    t('invoicing_tools.title')
                }}</Link>
                <FormErrors />
                <Card class="space-y-5">
                    <h2 class="text-xl font-bold">
                        {{ t('invoicing_tools.files') }}
                    </h2>
                    <p>{{ t('invoicing_tools.sandbox') }}</p>
                    <form
                        ref="form"
                        class="grid gap-4"
                        @change="review = false"
                        @submit.prevent="submit(false)"
                    >
                        <label
                            >{{ t('invoicing_tools.contacts') }} CSV<input
                                class="block max-w-full py-2"
                                type="file"
                                name="contacts"
                                accept=".csv"
                        /></label>
                        <label
                            >{{ t('invoicing_tools.invoices') }} XML<input
                                class="block max-w-full py-2"
                                type="file"
                                name="invoices"
                                accept=".xml"
                        /></label>
                        <label
                            >{{ t('invoicing_tools.originals')
                            }}<input
                                class="block max-w-full py-2"
                                type="file"
                                name="originals[]"
                                accept=".pdf"
                                multiple
                        /></label>
                        <Button type="submit" :disabled="busy">{{
                            t('invoicing_tools.inspect')
                        }}</Button>
                    </form>
                </Card>
                <Card v-if="review && preview" class="space-y-4">
                    <h2 class="text-xl font-bold">
                        {{ t('invoicing_tools.contacts') }} ({{
                            preview.contacts.length
                        }}) · {{ t('invoicing_tools.invoices') }} ({{
                            preview.invoices.length
                        }})
                    </h2>
                    <p>{{ preview.contacts.join(', ') }}</p>
                    <p v-for="doc in preview.invoices" :key="doc.number">
                        {{ doc.number }} · {{ doc.client }} ·
                        {{ doc.issued_on }} · {{ doc.total }} {{ doc.currency }}
                    </p>
                    <h3 class="font-bold">
                        {{ t('invoicing_tools.resolve') }}
                    </h3>
                    <ul>
                        <li
                            v-for="([reason, value], index) in preview.issues"
                            :key="index"
                        >
                            {{ value }} · {{ t('invoicing_tools.' + reason) }}
                        </li>
                    </ul>
                    <label class="block"
                        ><input type="checkbox" v-model="checked" />
                        {{ t('invoicing_tools.approve') }}</label
                    >
                    <Button
                        :disabled="
                            busy ||
                            !checked ||
                            !(preview.contacts.length + preview.invoices.length)
                        "
                        @click="submit(true)"
                        >{{ t('invoicing_tools.confirm') }}</Button
                    >
                </Card>
                <Card
                    v-for="batch in batches"
                    :key="batch.id"
                    class="space-y-3"
                >
                    <h2 class="font-bold">
                        {{ t('invoicing_tools.history') }} ·
                        {{ batch.created_at }}
                    </h2>
                    <p>
                        {{ t('invoicing_tools.contacts') }} ·
                        {{ batch.report.contacts.length }}
                    </p>
                    <p v-for="doc in batch.report.invoices" :key="doc.number">
                        {{ doc.number }} · {{ doc.client }} ·
                        {{ doc.issued_on }} · {{ doc.total }}
                        {{ doc.currency }} · {{ doc.paid_on }}
                        <a
                            v-if="doc.pdf"
                            :href="
                                '/invoicing/import/' +
                                batch.id +
                                '/original?number=' +
                                encodeURIComponent(doc.number)
                            "
                            download
                            class="underline"
                            >PDF</a
                        ><span v-else>{{ t('invoicing_tools.missing') }}</span>
                    </p>
                    <Link
                        v-if="batch.report.next"
                        href="/invoicing/numbering"
                        class="block underline"
                        >{{ t('invoicing_tools.suggest') }}
                        {{ batch.report.next }}</Link
                    >
                    <div class="flex flex-wrap gap-4">
                        <button
                            class="underline"
                            @click="download(batch.report, batch.id)"
                        >
                            {{ t('invoicing_tools.report') }}</button><button
                            class="text-error-red"
                            @click="remove(batch.id)"
                        >
                            {{ t('invoicing_tools.remove') }}
                        </button>
                    </div>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
