<script setup lang="ts">
import { account } from '@/api/endpoints';
import type { SetupGate } from '@/api/types';
import CopyValue from '@/components/ui/CopyValue.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';

defineProps<{ gate: SetupGate; refusal: string | null }>();
const emit = defineEmits<{ accepted: [] }>();
const { t } = useText();
const form = useForm({
    values: { code: '' },
    rules: { code: (values) => missing(values.code, t('setup.missingCode')) },
    showsInTitle: true,
    save: async ({ code }) => {
        await account.sendSetupCode(codeIn(code));
        emit('accepted');
    },
});

/** People paste the whole link as well. */
function codeIn(text: string): string {
    return text.trim().split('#code=').at(-1) ?? '';
}
</script>

<template>
    <div class="card">
        <div v-if="refusal" class="px-5 pt-5 md:px-6" role="alert">
            <ResultNote status="critical" :text="refusal" />
        </div>
        <FormSection :title="t('setup.codeWhere')" :text="t('setup.codeWhereText')">
            <CopyValue v-if="gate.command" class="max-w-2xl" :label="t('setup.codeCommand')" :value="gate.command" />
        </FormSection>
        <FormSection :title="t('setup.codeEnter')" :text="t('setup.codeEnterText')">
            <FormShell :form="form" :action="t('setup.codeAction')">
                <PasswordField
                    :id="fieldId(form.id, 'code')"
                    v-model="form.values.code"
                    :label="t('setup.code')"
                    autocomplete="off"
                    :error="form.errors.code"
                />
            </FormShell>
        </FormSection>
    </div>
</template>
