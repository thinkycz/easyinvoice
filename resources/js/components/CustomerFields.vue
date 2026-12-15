<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import type { blankCustomer } from '@/lib/parties';
import CompanyLookup from '@/components/CompanyLookup.vue';
const { t } = useI18n();
const { form, prefix = '' } = defineProps<{
    form: ReturnType<typeof blankCustomer>;
    prefix?: string;
}>();
</script>
<template>
    <div class="contents">
        <CompanyLookup :party="form" />
        <div class="sm:col-span-2">
            <Label :for="prefix + 'name'" required>{{
                t('fields.name')
            }}</Label><Input
                :id="prefix + 'name'"
                v-model="form.name"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'registration_number'">{{
                t('fields.registration_number')
            }}</Label><Input
                :id="prefix + 'registration_number'"
                v-model="form.registration_number"
            />
        </div>
        <div>
            <Label :for="prefix + 'vat_number'">{{
                t('fields.vat_number')
            }}</Label><Input
                :id="prefix + 'vat_number'"
                v-model="form.vat_number"
            />
        </div>
        <div class="sm:col-span-2">
            <Label :for="prefix + 'street'" required>{{
                t('fields.street')
            }}</Label><Input
                :id="prefix + 'street'"
                v-model="form.street"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'city'" required>{{
                t('fields.city')
            }}</Label><Input
                :id="prefix + 'city'"
                v-model="form.city"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'postal_code'" required>{{
                t('fields.postal_code')
            }}</Label><Input
                :id="prefix + 'postal_code'"
                v-model="form.postal_code"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'email'">{{ t('fields.email') }}</Label><Input
                :id="prefix + 'email'"
                v-model="form.email"
                type="email"
            />
        </div>
        <div>
            <Label :for="prefix + 'phone'">{{ t('fields.phone') }}</Label><Input
                :id="prefix + 'phone'"
                v-model="form.phone"
            />
        </div>
        <details
            class="col-span-full"
            :open="!prefix || !!form.notes || form.payment_due_days !== null"
        >
            <summary class="text-sm font-medium text-primary">
                {{ t('ui.details') }}
            </summary>
            <div class="grid grid-cols-2 gap-3 mt-2">
                <div>
                    <Label :for="prefix + 'payment_due_days'">{{
                        t('fields.due_days')
                    }}</Label><Input
                        :id="prefix + 'payment_due_days'"
                        v-model="form.payment_due_days"
                        type="number"
                    />
                </div>
                <div class="col-span-full">
                    <Label :for="prefix + 'notes'">{{
                        t('fields.notes')
                    }}</Label><textarea
                        :id="prefix + 'notes'"
                        v-model="form.notes"
                        class="min-h-24 w-full rounded-xl border border-outline-glass p-3 text-xs"
                    />
                </div>
            </div>
        </details>
    </div>
</template>
