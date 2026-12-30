<script setup lang="ts">
import { useRouter } from 'vue-router';
import { account } from '@/api/endpoints';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { emailProblem, missing, PASSWORD_MINIMUM, passwordProblem } from '@/lib/rules';
import { placeAfter } from '@/lib/setupSteps';
import { browserTimeZone } from '@/lib/zones';

const { t } = useText();
const router = useRouter();
const form = useForm({
    values: { name: '', email: '', password: '', workspaceName: '' },
    rules: {
        name: (values) => missing(values.name, t('field.missingName')),
        email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
        password: (values) =>
            passwordProblem(
                values.password,
                t('field.missingPassword'),
                t('field.shortPassword', { n: PASSWORD_MINIMUM }),
            ),
        workspaceName: (values) => missing(values.workspaceName, t('setup.missingWorkspace')),
    },
    showsInTitle: true,
    save: async (values) => {
        await account.setup({
            ...values,
            email: values.email.trim(),
            password_confirmation: values.password,
            timezone: browserTimeZone(),
        });
        const session = await loadSession();

        if (session.user === null) {
            await account.login({ email: values.email.trim(), password: values.password, remember: false });
            await loadSession();
        }

        await router.push(placeAfter('administrator'));
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('setup.action')" is-page>
        <FormSection :title="t('setup.you')" :text="t('setup.youText')">
            <TextField
                :id="fieldId(form.id, 'name')"
                v-model="form.values.name"
                :label="t('field.yourName')"
                autocomplete="name"
                :error="form.errors.name"
            />
            <TextField
                :id="fieldId(form.id, 'email')"
                v-model="form.values.email"
                :label="t('field.email')"
                type="email"
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                :error="form.errors.email"
            />
            <PasswordField
                :id="fieldId(form.id, 'password')"
                v-model="form.values.password"
                :label="t('field.choosePassword')"
                :hint="t('field.passwordHint', { n: PASSWORD_MINIMUM })"
                autocomplete="new-password"
                :error="form.errors.password"
            />
        </FormSection>
        <FormSection :title="t('setup.place')" :text="t('setup.placeText')">
            <TextField
                :id="fieldId(form.id, 'workspaceName')"
                v-model="form.values.workspaceName"
                :label="t('setup.workspace')"
                :hint="t('setup.workspaceHint')"
                autocomplete="organization"
                :error="form.errors.workspaceName"
            />
        </FormSection>
    </FormShell>
</template>
