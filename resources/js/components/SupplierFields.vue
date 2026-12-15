<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import type { blankSupplier } from '@/lib/parties';
import CompanyLookup from '@/components/CompanyLookup.vue';
const { t } = useI18n();
const { form, prefix = '' } = defineProps<{
    form: ReturnType<typeof blankSupplier>;
    prefix?: string;
}>();
</script>
<template>
    <div class="contents">
        <CompanyLookup :party="form" />
        <div class="sm:col-span-2">
            <Label :for="prefix + 'legal_name'" required>{{
                t('fields.legal_name')
            }}</Label><Input
                :id="prefix + 'legal_name'"
                v-model="form.legal_name"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'registration_number'" required>{{
                t('fields.registration_number')
            }}</Label><Input
                :id="prefix + 'registration_number'"
                v-model="form.registration_number"
                required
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
            <Label :for="prefix + 'register_entry'" required>{{
                t('invoicing_tools.register')
            }}</Label><Input
                :id="prefix + 'register_entry'"
                required
                maxlength="255"
                v-model="form.register_entry"
                :placeholder="t('invoicing_tools.example')"
            />
        </div>
        <label class="sm:col-span-2 flex items-center gap-2 text-sm"
            ><input v-model="form.is_vat_payer" type="checkbox" />{{
                t('fields.vat_payer')
            }}</label
        >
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
        <div class="sm:col-span-2">
            <Label :for="prefix + 'email'" required>{{
                t('fields.email')
            }}</Label><Input
                :id="prefix + 'email'"
                v-model="form.email"
                type="email"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'bank_account'" required>{{
                t('fields.bank_account')
            }}</Label><Input
                :id="prefix + 'bank_account'"
                v-model="form.bank_account"
                required
            />
        </div>
        <div>
            <Label :for="prefix + 'bank_code'" required>{{
                t('fields.bank_code')
            }}</Label><Input
                :id="prefix + 'bank_code'"
                v-model="form.bank_code"
                required
            />
        </div>
        <details
            class="col-span-full"
            :open="
                !prefix || !!form.phone || Number(form.default_due_days) !== 14
            "
        >
            <summary class="text-sm font-medium text-primary">
                {{ t('ui.details') }}
            </summary>
            <div class="grid grid-cols-2 gap-3 mt-2">
                <div>
                    <Label :for="prefix + 'phone'">{{
                        t('fields.phone')
                    }}</Label><Input
                        :id="prefix + 'phone'"
                        v-model="form.phone"
                    />
                </div>
                <div>
                    <Label :for="prefix + 'default_due_days'" required>{{
                        t('fields.due_days')
                    }}</Label><Input
                        :id="prefix + 'default_due_days'"
                        v-model="form.default_due_days"
                        type="number"
                        required
                    />
                </div>
            </div>
        </details>
        <div>
            <Label :for="prefix + 'bic'">BIC / SWIFT</Label
            ><Input v-model="form.bic" :id="prefix + 'bic'" maxlength="11" />
        </div>
        <div>
            <Label :for="prefix + 'document_language'">{{
                t('invoicing_tools.language')
            }}</Label><select
                :id="prefix + 'document_language'"
                class="w-full"
                v-model="form.document_language"
            >
                <option value="cs">Čeština</option>
                <option value="sk">Slovenčina</option>
                <option value="en">English</option>
            </select>
        </div>
    </div>
</template>
