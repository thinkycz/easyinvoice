<script setup lang="ts">
import { ref } from 'vue';
import { router, usePage, Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import Card from '@/components/ui/Card.vue';
import Button from '@/components/ui/Button.vue';
import type { SharedProps } from '@/types';
import { workspaceRequest } from '@/lib/workspace';
const page = usePage<SharedProps>();
const { t } = useI18n();
const secret = ref(''),
    input = ref(''),
    failed = ref(false),
    busy = ref(false),
    confirmDelete = ref(false);
async function recovery(generate: boolean) {
    busy.value = true;
    failed.value = false;
    try {
        const response = await workspaceRequest(
            generate ? '/guest/recovery/generate' : '/guest/recovery',
            generate ? {} : { code: input.value.trim() },
        );
        if (!response.ok) throw Error();
        if (generate) secret.value = (await response.json()).code;
        else {
            input.value = '';
            secret.value = '';
            router.get('/');
        }
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <AppLayout :title="t('workspace.manage')"
        ><div
            class="mx-auto w-full max-w-2xl space-y-5 overflow-y-auto pb-10 text-sm"
        >
            <h1 class="text-2xl font-bold">{{ t('workspace.manage') }}</h1>
            <Link href="/" class="text-primary underline">{{
                t('nav.dashboard')
            }}</Link>
            <Card
                v-if="page.props.guest_until || page.props.auth.user"
                class="space-y-4"
            >
                <p v-if="page.props.guest_until">
                    {{ t('workspace.until', { date: page.props.guest_until }) }}
                </p>
                <a
                    href="/exports"
                    class="inline-block font-semibold text-primary underline"
                    >{{ t('workspace.export') }}</a
                >
            </Card>
            <template v-if="!page.props.auth.user">
                <Card class="space-y-4">
                    <h2 class="text-lg font-semibold">
                        {{ t('workspace.recovery') }}
                    </h2>
                    <p>{{ t('workspace.explain') }}</p>
                    <Button
                        v-if="page.props.guest_until"
                        :disabled="busy"
                        @click="recovery(true)"
                        >{{ t('workspace.generate') }}</Button
                    >
                    <div v-if="secret" class="space-y-2">
                        <code class="block break-all select-all">{{
                            secret
                        }}</code><a
                            class="text-primary underline"
                            :href="'data:text/plain;charset=utf-8,' + secret"
                            download="easyinvoice-recovery.txt"
                            >{{ t('workspace.download') }}</a
                        >
                    </div>
                    <form class="space-y-3" @submit.prevent="recovery(false)">
                        <label class="block"
                            >{{ t('workspace.recover')
                            }}<input
                                v-model="input"
                                type="password"
                                autocomplete="off"
                                required
                                maxlength="48"
                                minlength="48"
                                class="mt-2 block w-full rounded-lg border p-3"
                        /></label>
                        <Button type="submit" :disabled="busy">{{
                            t('workspace.restore')
                        }}</Button>
                        <p v-if="failed" role="alert" class="text-error-red">
                            {{ t('workspace.failed') }}
                        </p>
                    </form>
                </Card>
                <Card v-if="page.props.guest_until" class="space-y-3">
                    <label class="block"
                        ><input v-model="confirmDelete" type="checkbox" />
                        {{ t('workspace.warning') }}</label
                    >
                    <Button
                        :disabled="!confirmDelete"
                        @click="
                            router.post('/guest/workspace/delete', {
                                confirmed: true,
                            })
                        "
                        >{{ t('workspace.delete') }}</Button
                    >
                </Card>
            </template>
        </div></AppLayout
    >
</template>
