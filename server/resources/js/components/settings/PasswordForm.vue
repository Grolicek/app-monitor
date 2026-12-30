<script setup lang="ts">
import { account } from '@/api/endpoints';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import { missing, PASSWORD_MINIMUM, passwordProblem } from '@/lib/rules';

const { t } = useText();
const { succeed } = useNotice();
const empty = { current_password: '', password: '' };
const form = useForm({
    values: empty,
    rules: {
        current_password: (values) => missing(values.current_password, t('field.missingCurrentPassword')),
        password: (values) =>
            passwordProblem(
                values.password,
                t('field.missingPassword'),
                t('field.shortPassword', { n: PASSWORD_MINIMUM }),
            ),
    },
    save: async (values) => {
        await account.updatePassword({ ...values, password_confirmation: values.password });
        form.reset(empty);
        succeed(t('account.passwordSaved'));
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('account.savePassword')">
        <PasswordField
            :id="fieldId(form.id, 'current_password')"
            v-model="form.values.current_password"
            :label="t('field.currentPassword')"
            autocomplete="current-password"
            :error="form.errors.current_password"
        />
        <PasswordField
            :id="fieldId(form.id, 'password')"
            v-model="form.values.password"
            :label="t('field.newPassword')"
            :hint="t('field.passwordHint', { n: PASSWORD_MINIMUM })"
            autocomplete="new-password"
            :error="form.errors.password"
        />
    </FormShell>
</template>
