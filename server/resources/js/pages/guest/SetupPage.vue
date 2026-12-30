<script setup lang="ts">
import { useRouter } from 'vue-router';
import { account } from '@/api/endpoints';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { setPageTitle } from '@/composables/usePageTitle';
import { homeWorkspace, loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { emailProblem, missing, PASSWORD_MINIMUM, passwordProblem } from '@/lib/rules';

const { t } = useText();
const router = useRouter();
const form = useForm({
    values: { workspaceName: '', name: '', email: '', password: '' },
    rules: {
        workspaceName: (values) => missing(values.workspaceName, t('setup.missingWorkspace')),
        name: (values) => missing(values.name, t('field.missingName')),
        email: (values) => emailProblem(values.email, t('field.missingEmail'), t('field.wrongEmail')),
        password: (values) =>
            passwordProblem(
                values.password,
                t('field.missingPassword'),
                t('field.shortPassword', { n: PASSWORD_MINIMUM }),
            ),
    },
    showsInTitle: true,
    save: async (values) => {
        await account.setup({ ...values, email: values.email.trim(), password_confirmation: values.password });
        const session = await loadSession();

        if (session.user === null) {
            await account.login({ email: values.email.trim(), password: values.password, remember: false });
            await loadSession();
        }

        const workspace = homeWorkspace();
        await router.push(workspace === null ? { name: 'home' } : { name: 'settings-projects', params: { workspace } });
    },
});

setPageTitle(() => t('setup.title'));
</script>

<template>
    <div>
        <h1 class="text-3xl font-semibold">{{ t('setup.title') }}</h1>
        <p class="mt-3 mb-8 text-ink-2">{{ t('setup.text') }}</p>
        <FormShell :form="form" :action="t('setup.action')">
            <TextField
                :id="fieldId(form.id, 'workspaceName')"
                v-model="form.values.workspaceName"
                :label="t('setup.workspace')"
                :hint="t('setup.workspaceHint')"
                autocomplete="organization"
                :error="form.errors.workspaceName"
            />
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
        </FormShell>
    </div>
</template>
